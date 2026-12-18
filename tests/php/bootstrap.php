<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite, then Datelark.
 *
 * Run through wp-env, which ships the WordPress test suite for the installed
 * WordPress version and points WP_TESTS_DIR at it:
 *     npm run test:php
 *
 * @package Datelark
 */

$datelark_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $datelark_tests_dir ) {
	$datelark_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $datelark_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find the WordPress test suite in {$datelark_tests_dir}. Run the tests with `npm run test:php`." . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The polyfills must load before the WordPress test suite.
require_once dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

require_once $datelark_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/datelark.php';
	}
);

// Run activation once the plugin is loaded, so the occurrences table exists.
tests_add_filter(
	'plugins_loaded',
	static function () {
		Datelark\Installer::create_tables();
	},
	20
);

require $datelark_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/support/TecData.php';
