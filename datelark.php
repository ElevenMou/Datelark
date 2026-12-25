<?php
/**
 * Plugin Name:       Datelark
 * Plugin URI:        https://github.com/ElevenMou/Datelark
 * Description:       A light, block-editor-first events calendar with recurring events, month and list blocks, and calendar export.
 * Version:           1.12.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Moussa Saidi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       datelark
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;

define( 'DATELARK_VERSION', '1.12.0' );
define( 'DATELARK_FILE', __FILE__ );
define( 'DATELARK_DIR', plugin_dir_path( __FILE__ ) );
define( 'DATELARK_URL', plugin_dir_url( __FILE__ ) );

/*
 * Third-party code, copied into vendor-prefixed/ under the Datelark\Vendor\
 * namespace by Strauss (see composer.json), so it never clashes with another
 * plugin's copy. Built by `composer install`; shipped in the release zip.
 * If it is missing, repeat rules are ignored and an admin notice says so.
 */
if ( is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}

/*
 * Small PSR-4 style autoloader for our own classes: Datelark\Foo\Bar -> includes/Foo/Bar.php.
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

if ( ! function_exists( 'datelark_event_details' ) ) {
	/**
	 * Prints an event's details: date, time, repeat, venue and more.
	 *
	 * For classic themes that turned off the automatic details with the
	 * `datelark_inject_details` filter and want them somewhere else.
	 *
	 * @param int|WP_Post|null $post    Event; the current post by default.
	 * @param bool             $compact Date, time and venue only.
	 */
	function datelark_event_details( $post = null, bool $compact = false ): void {
		$post = get_post( $post );
		if ( ! $post ) {
			return;
		}
		echo Datelark\Templates::wrap( Datelark\Details::html( $post->ID, $compact ), $compact ? 'is-compact' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Details::html().
	}
}
