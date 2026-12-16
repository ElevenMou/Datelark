<?php
/**
 * The importer screen: Tools > Import and Datelark > Import.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the importer, its screen and the notice that points to it.
 */
final class ImportScreen {

	/**
	 * Importer ID on Tools > Import, and the screen's page slug.
	 */
	public const SLUG = 'datelark-import';

	/**
	 * User meta set when the notice is hidden.
	 */
	public const HIDE_META = 'datelark_hide_import_notice';

	/**
	 * Action that hides the notice.
	 */
	private const HIDE_ACTION = 'datelark_hide_import_notice';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'admin_init', array( self::class, 'register_importer' ) );
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'load-importer-' . self::SLUG, array( self::class, 'enqueue_on_importer' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_' . self::HIDE_ACTION, array( self::class, 'hide_notice' ) );
	}

	/**
	 * Lists the importer on Tools > Import.
	 */
	public static function register_importer(): void {
		if ( ! function_exists( 'register_importer' ) ) {
			return;
		}
		register_importer(
			self::SLUG,
			__( 'The Events Calendar to Datelark', 'datelark' ),
			__( 'Copy events, venues, organizers and categories from The Events Calendar. The old data is left untouched.', 'datelark' ),
			array( self::class, 'render' )
		);
	}

	/**
	 * Adds Datelark > Import.
	 */
	public static function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::EVENT,
			__( 'Import from The Events Calendar', 'datelark' ),
			__( 'Import', 'datelark' ),
			'import',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Prints the screen. The app fills it in.
	 */
	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Import from The Events Calendar', 'datelark' ) . '</h1>';
		echo '<div id="datelark-importer"><p>' . esc_html__( 'Loading…', 'datelark' ) . '</p></div>';
		echo '<noscript><p>' . esc_html__( 'The importer needs JavaScript. You can also run it from the command line with: wp datelark import-tec', 'datelark' ) . '</p></noscript>';
		echo '</div>';
	}

	/**
	 * Loads the app on Datelark > Import.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( PostTypes::EVENT . '_page_' . self::SLUG === $hook ) {
			self::enqueue_app();
		}
	}

	/**
	 * Loads the app on the Tools > Import page, before its header prints.
	 */
	public static function enqueue_on_importer(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_app' ) );
	}

	/**
	 * Enqueues the app's script and styles.
	 */
	public static function enqueue_app(): void {
		$asset_file = DATELARK_DIR . 'build/admin/importer.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_script( 'datelark-importer', DATELARK_URL . 'build/admin/importer.js', $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( 'datelark-importer', 'datelark' );
		wp_add_inline_script(
			'datelark-importer',
			'window.datelarkImporter = ' . wp_json_encode(
				array(
					'eventsUrl'  => admin_url( 'edit.php?post_type=' . PostTypes::EVENT ),
					'pluginsUrl' => admin_url( 'plugins.php' ),
					'archiveUrl' => (string) get_post_type_archive_link( PostTypes::EVENT ),
				)
			) . ';',
			'before'
		);
		wp_enqueue_style( 'wp-components' );
	}

	/**
	 * Points to the importer on Datelark's own screens, when old events exist
	 * and no import was kept yet.
	 */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! current_user_can( 'import' ) ) {
			return;
		}
		$ours = in_array( $screen->post_type, array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ), true ) || PostTypes::CATEGORY === $screen->taxonomy;
		if ( ! $ours || str_ends_with( (string) $screen->id, self::SLUG ) || get_user_meta( get_current_user_id(), self::HIDE_META, true ) ) {
			return;
		}
		$state = Importer::state();
		if ( $state['kept'] || 'none' !== $state['status'] || ! TecSource::has_data() ) {
			return;
		}

		$import = admin_url( 'edit.php?post_type=' . PostTypes::EVENT . '&page=' . self::SLUG );
		$hide   = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::HIDE_ACTION ), self::HIDE_ACTION );
		wp_admin_notice(
			sprintf(
				'%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a>',
				esc_html__( 'Events from The Events Calendar were found on this site.', 'datelark' ),
				esc_url( $import ),
				esc_html__( 'Copy them into Datelark', 'datelark' ),
				esc_url( $hide ),
				esc_html__( 'Hide this notice', 'datelark' )
			),
			array(
				'type'           => 'info',
				'paragraph_wrap' => true,
			)
		);
	}

	/**
	 * Hides the notice for the current user, then goes back.
	 */
	public static function hide_notice(): void {
		check_admin_referer( self::HIDE_ACTION );
		if ( current_user_can( 'import' ) ) {
			update_user_meta( get_current_user_id(), self::HIDE_META, '1' );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . PostTypes::EVENT ) );
		exit;
	}
}
