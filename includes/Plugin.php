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
		add_action( 'rest_api_init', array( ImportRest::class, 'register_routes' ) );
		add_action( 'rest_api_init', array( FileImportRest::class, 'register_routes' ) );
		add_filter( 'rest_pre_insert_' . PostTypes::EVENT, array( Meta::class, 'validate_rest_event' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . PostTypes::VENUE, array( Meta::class, 'validate_rest_contact' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . PostTypes::ORGANIZER, array( Meta::class, 'validate_rest_contact' ), 10, 2 );

		AdminList::hooks();
		VenueList::hooks();
		Featured::hooks();
		Hidden::hooks();
		OrganizerIndex::hooks();
		ContactPage::hooks();
		HiddenText::hooks();
		Permalinks::hooks();
		Templates::hooks();
		Bindings::hooks();
		Calendar::hooks();
		Patterns::hooks();
		Month::hooks();
		Colors::hooks();
		Feed::hooks();
		Schema::hooks();
		Privacy::hooks();
		Subscribe::hooks();
		Search::hooks();
		DateField::hooks();
		VenueMap::hooks();
		Shortcodes::hooks();
		OldShortcodes::hooks();
		ImportScreen::hooks();
		FileImport::hooks();
		Redirects::hooks();
		ProPage::hooks();
		Abilities::hooks();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli::register();
		}

		Occurrences::hooks();
		Continuation::hooks();
		Series::hooks();
		Duplicate::hooks();

		if ( ! Recurrence::library_available() ) {
			add_action( 'admin_notices', array( self::class, 'missing_library_notice' ) );
		}

		/**
		 * Fires once Datelark has registered its hooks, on `plugins_loaded`.
		 * Add-ons such as Datelark Pro start from here, so they never run
		 * without the free plugin.
		 *
		 * @param string $version Datelark's version.
		 */
		do_action( 'datelark_loaded', DATELARK_VERSION );
	}

	/**
	 * Warns admins when the bundled repeat-rule library is missing, which only
	 * happens with a copy built from source without `composer install`.
	 */
	public static function missing_library_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		wp_admin_notice(
			esc_html__( 'Datelark is missing its bundled files, so repeating events show only their first date. Please reinstall the plugin from wordpress.org.', 'datelark' ),
			array( 'type' => 'error' )
		);
	}
}
