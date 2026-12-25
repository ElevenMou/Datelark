<?php
/**
 * Block registration and shared rendering helpers.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the blocks built into build/blocks/.
 */
final class Blocks {

	/**
	 * How often unique_name() gave out each name on this request.
	 *
	 * @var array<string, int>
	 */
	private static array $names = array();

	/**
	 * Most pages an upcoming list goes to, so deep offsets are never scanned.
	 */
	public const MAX_LIST_PAGES = 20;

	/**
	 * The stylesheet of the calendar's open layout, loaded only where it is used.
	 */
	public const OPEN_STYLE = 'datelark-calendar-open';

	/**
	 * Registers every block in one call from the manifest that
	 * `wp-scripts build --blocks-manifest` generates (WordPress 6.8+).
	 */
	public static function register(): void {
		$manifest = DATELARK_DIR . 'build/blocks-manifest.php';
		if ( ! file_exists( $manifest ) ) {
			return; // Not built yet: run `npm run build`.
		}
		wp_register_block_types_from_metadata_collection( DATELARK_DIR . 'build/blocks', $manifest );
		// Printed inline when small enough, like the blocks' own styles.
		wp_register_style( self::OPEN_STYLE, plugins_url( 'build/styles/calendar-open.css', DATELARK_FILE ), array(), DATELARK_VERSION );
		wp_style_add_data( self::OPEN_STYLE, 'path', DATELARK_DIR . 'build/styles/calendar-open.css' );
		// The editor's preview comes from a REST request, which prints no styles.
		add_action(
			'enqueue_block_assets',
			static function (): void {
				if ( is_admin() ) {
					wp_enqueue_style( self::OPEN_STYLE );
				}
			}
		);
	}

	/**
	 * A name for a part of the page, such as "Calendar view", with a number
	 * from the second one on, so screen reader users can tell several
	 * calendars or lists on one page apart.
	 *
	 * @param string $name Name.
	 */
	public static function unique_name( string $name ): string {
		// SEO plugins may render the content once more in the page's head.
		if ( doing_action( 'wp_head' ) ) {
			return $name;
		}
		$count = ( self::$names[ $name ] ?? 0 ) + 1;

		self::$names[ $name ] = $count;
		/* translators: 1: name of a part of the page, such as "Calendar view", 2: its number on the page. */
		return 1 === $count ? $name : sprintf( __( '%1$s (%2$d)', 'datelark' ), $name, $count );
	}

	/**
	 * Forgets the names given out, as a new request does.
	 */
	public static function reset_names(): void {
		self::$names = array();
	}

	/**
	 * Formats a stored local wall time (Y-m-d H:i:s) for display, without shifting it.
	 *
	 * @param string $local  Local wall time.
	 * @param string $format PHP date format; defaults to the site's time format.
	 */
	public static function format_local( string $local, string $format = '' ): string {
		$utc  = new \DateTimeZone( 'UTC' );
		$date = \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, $local, $utc );
		if ( ! $date ) {
			return '';
		}
		// Treat the wall time as UTC and print it in UTC, so wp_date() only translates names.
		return (string) wp_date( '' !== $format ? $format : (string) get_option( 'time_format' ), $date->getTimestamp(), $utc );
	}

	/**
	 * Whether the site writes the month before the day, as in "February 2".
	 *
	 * Read from its date format, for dates with other parts than that format
	 * has. A format that starts with the year says nothing about them: those
	 * dates then follow the translation.
	 */
	public static function month_first(): bool {
		// A letter after a backslash is printed as it is.
		$format = (string) preg_replace( '/\\\\./u', '', (string) get_option( 'date_format' ) );
		$month  = strcspn( $format, 'FMmn' );
		$day    = strcspn( $format, 'dj' );
		$year   = strcspn( $format, 'YyoXx' );
		return $day < strlen( $format ) && $month < $day && $month < $year;
	}

	/**
	 * Reads a category list from block attributes.
	 *
	 * @param mixed $value Attribute value.
	 * @return int[]
	 */
	public static function category_ids( $value ): array {
		return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
	}

	/**
	 * The address argument holding an upcoming list's page number.
	 *
	 * @param string $list_id The list's ID, set when the block is inserted.
	 */
	public static function list_page_var( string $list_id ): string {
		$list_id = substr( sanitize_key( $list_id ), 0, 20 );
		return '' !== $list_id ? 'datelark_list_' . $list_id : 'datelark_list';
	}

	/**
	 * The page an upcoming list is asked to show, from 1 to MAX_LIST_PAGES.
	 *
	 * @param string $page_var Address argument.
	 */
	public static function list_page( string $page_var ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$page = isset( $_GET[ $page_var ] ) ? (int) sanitize_text_field( wp_unslash( $_GET[ $page_var ] ) ) : 1;
		return min( self::MAX_LIST_PAGES, max( 1, $page ) );
	}

	/**
	 * Loads the posts, meta, venues and images of list rows in a few queries
	 * instead of a few per row.
	 *
	 * @param array<int, object> $rows   Occurrence rows.
	 * @param bool               $images Also load featured images.
	 */
	public static function prime_list_caches( array $rows, bool $images ): void {
		$ids = array_values( array_unique( array_map( static fn( $row ) => (int) $row->event_id, $rows ) ) );
		if ( ! $ids ) {
			return;
		}
		_prime_post_caches( $ids, false, true );

		$more = array();
		foreach ( $ids as $id ) {
			$more[] = (int) get_post_meta( $id, '_datelark_venue_id', true );
			if ( $images ) {
				$more[] = (int) get_post_meta( $id, '_thumbnail_id', true );
			}
		}
		$more = array_values( array_filter( array_unique( $more ) ) );
		if ( $more ) {
			_prime_post_caches( $more, false, true );
		}
	}
}
