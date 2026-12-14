<?php
/**
 * Plugin bootstrap.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every part of the plugin to WordPress hooks.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Returns the single instance, creating it on first call.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 *
	 * No load_plugin_textdomain(): since WordPress 4.6, translations for plugins
	 * hosted on wordpress.org load automatically, just in time.
	 */
	private function boot(): void {
		Installer::maybe_upgrade();

		add_action( 'init', array( PostTypes::class, 'register' ) );
		add_action( 'init', array( Meta::class, 'register' ) );
		add_action( 'init', array( Blocks::class, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( Editor::class, 'enqueue' ) );
		add_action( 'rest_api_init', array( Rest::class, 'register_routes' ) );
		add_filter( 'rest_pre_insert_' . PostTypes::EVENT, array( Meta::class, 'validate_rest_event' ), 10, 2 );

		AdminList::hooks();

		Occurrences::hooks();
	}
}
