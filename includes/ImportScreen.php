<?php
/**
 * The import screen, Datelark > Import, with a tab per source: a file, or The
 * Events Calendar. Both are also listed on Tools > Import.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the importers, their screen and the notice that points to it.
 */
final class ImportScreen {

	/**
	 * Importer ID on Tools > Import, and the screen's page slug.
	 */
	public const SLUG = 'datelark-import';

	/**
	 * Importer ID on Tools > Import for events from a file.
	 */
	public const FILE_SLUG = 'datelark-import-file';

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
		add_action( 'load-importer-' . self::FILE_SLUG, array( self::class, 'enqueue_on_importer' ) );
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
			__( 'Copy events, venues, organizers, categories and event series from The Events Calendar. The old data is left untouched.', 'datelark' ),
			array( self::class, 'render' )
		);
		register_importer(
			self::FILE_SLUG,
			__( 'Events from a file to Datelark', 'datelark' ),
			__( 'Add events from a CSV file made in a spreadsheet, or from a calendar file (.ics) of Google Calendar, Outlook or Apple Calendar. See every event before anything is added.', 'datelark' ),
			array( self::class, 'render' )
		);
	}

	/**
	 * Adds Datelark > Import.
	 */
	public static function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::EVENT,
			__( 'Import events', 'datelark' ),
			__( 'Import', 'datelark' ),
			'import',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * The tab to show: the one asked for, else The Events Calendar when the site has its events.
	 *
	 * @return string "file" or "tec".
	 */
	private static function tab(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks which tab to show.
		if ( isset( $_GET['import'] ) ) {
			return self::FILE_SLUG === $_GET['import'] ? 'file' : 'tec';
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
		// phpcs:enable
		if ( in_array( $tab, array( 'file', 'tec' ), true ) ) {
			return $tab;
		}
		return TecSource::has_data() ? 'tec' : 'file';
	}

	/**
	 * Prints the screen. The app fills it in.
	 */
	public static function render(): void {
		$current = self::tab();
		$file    = 'file' === $current;
		$url     = admin_url( 'edit.php?post_type=' . PostTypes::EVENT . '&page=' . self::SLUG );
		$tabs    = array(
			'file' => __( 'From a file', 'datelark' ),
			'tec'  => __( 'From The Events Calendar', 'datelark' ),
		);

		echo '<div class="wrap"><h1>' . esc_html( $file ? __( 'Import events from a file', 'datelark' ) : __( 'Import from The Events Calendar', 'datelark' ) ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Where to import from', 'datelark' ) . '" style="margin-bottom:16px">';
		foreach ( $tabs as $tab => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( add_query_arg( 'tab', $tab, $url ) ),
				$tab === $current ? ' nav-tab-active' : '',
				$tab === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		echo '<div id="' . esc_attr( $file ? 'datelark-file-importer' : 'datelark-importer' ) . '"><p>' . esc_html__( 'Loading…', 'datelark' ) . '</p></div>';
		$note = $file
			? __( 'The importer needs JavaScript. You can also run it from the command line with: wp datelark import-file events.csv', 'datelark' )
			: __( 'The importer needs JavaScript. You can also run it from the command line with: wp datelark import-tec', 'datelark' );
		echo '<noscript><p>' . esc_html( $note ) . '</p></noscript>';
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
		$file       = 'file' === self::tab();
		$name       = $file ? 'file-importer' : 'importer';
		$asset_file = DATELARK_DIR . 'build/admin/' . $name . '.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset  = require $asset_file;
		$handle = 'datelark-' . $name;
		wp_enqueue_script( $handle, DATELARK_URL . 'build/admin/' . $name . '.js', $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( $handle, 'datelark' );
		$settings = array(
			'eventsUrl'  => admin_url( 'edit.php?post_type=' . PostTypes::EVENT ),
			'pluginsUrl' => admin_url( 'plugins.php' ),
			'archiveUrl' => (string) get_post_type_archive_link( PostTypes::EVENT ),
		);
		if ( $file ) {
			$settings['fields']   = FileColumns::labels();
			$settings['required'] = FileColumns::REQUIRED;
			$settings['template'] = FileColumns::template();
			$settings['maxBytes'] = min( CsvReader::MAX_BYTES, wp_max_upload_size() );
			$settings['maxRows']  = CsvReader::MAX_ROWS;
			$settings['timezone'] = str_replace( '_', ' ', '+00:00' === wp_timezone_string() ? 'UTC' : wp_timezone_string() );
		}
		wp_add_inline_script( $handle, 'window.datelarkImporter = ' . wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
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
		$ours = in_array( $screen->post_type, array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ), true ) || in_array( $screen->taxonomy, PostTypes::LISTED_TAXONOMIES, true );
		if ( ! $ours || str_ends_with( (string) $screen->id, self::SLUG ) || get_user_meta( get_current_user_id(), self::HIDE_META, true ) ) {
			return;
		}
		$state = Importer::state();
		if ( $state['kept'] || 'none' !== $state['status'] || ! TecSource::has_data() ) {
			return;
		}

		$import = admin_url( 'edit.php?post_type=' . PostTypes::EVENT . '&page=' . self::SLUG . '&tab=tec' );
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
