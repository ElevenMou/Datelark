<?php
/**
 * Plugin Name:       Datelark
 * Description:       A light, block-editor-first events calendar with recurring events, month and list blocks, and calendar export.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            Moussa Saidi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       datelark
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;

define( 'DATELARK_VERSION', '0.1.0' );
define( 'DATELARK_FILE', __FILE__ );
define( 'DATELARK_DIR', plugin_dir_path( __FILE__ ) );
define( 'DATELARK_URL', plugin_dir_url( __FILE__ ) );

/*
 * Small PSR-4 style autoloader: Datelark\Foo\Bar -> includes/Foo/Bar.php.
 * Swap for Composer's autoloader once third-party libraries are added.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Datelark\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = DATELARK_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( Datelark\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Datelark\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Datelark\Plugin::class, 'instance' ) );
