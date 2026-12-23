<?php
/**
 * Keeps old event addresses working after a switch from The Events Calendar.
 *
 * Only steps in when a request would otherwise be "not found", so while the
 * old plugin is active and serving its own pages nothing changes.
 *
 *   /{single}/{slug}/             ──► the copied event
 *   /{single}/{slug}/{Y-m-d}/     ──► that date of the copied series
 *   /{single}/{slug}/all/         ──► the copied event
 *   /{events}/category/{slug}/    ──► the Datelark category
 *   /{events}/tag/{slug}/         ──► the tag
 *   /{events}/list|month|…/       ──► the events list
 *   /venue/{slug}/, /organizer/…  ──► the events list
 *
 * The copy is found by its source mark and slug, so no list of addresses is stored.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects from the old plugin's addresses: 301, or 302 for a date that moved
 * to another event since the import, because that can be undone.
 */
final class Redirects {

	/**
	 * View words the old plugin put after its list address.
	 */
	private const VIEWS = array( 'list', 'month', 'today', 'day', 'week', 'photo', 'map', 'upcoming', 'past', 'summary' );

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Before redirect_canonical() (priority 10), which would guess a wrong page for a "not found" address.
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ), 5 );
	}

	/**
	 * Sends a "not found" request for an old address to its new page.
	 */
	public static function maybe_redirect(): void {
		if ( ! is_404() || ! Importer::redirects_enabled() ) {
			return;
		}
		$path   = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		$status = 301;
		$url    = self::target( $path, $status );
		if ( '' !== $url ) {
			wp_safe_redirect( $url, $status, 'Datelark' );
			exit;
		}
	}

	/**
	 * The new address for an old path, or '' when there is none.
	 *
	 * @param string $path   Request path, such as /event/summer-fair/.
	 * @param int    $status Redirect status; becomes 302 when the address may change back.
	 */
	public static function target( string $path, int &$status = 301 ): string {
		$option = get_option( Importer::REDIRECTS_OPTION, array() );
		$slugs  = is_array( $option ) && isset( $option['slugs'] ) && is_array( $option['slugs'] ) ? $option['slugs'] : TecSource::slugs();
		$single = (string) ( $slugs['single'] ?? 'event' );
		$events = (string) ( $slugs['events'] ?? 'events' );

		// Drop the site's own folder, if WordPress lives in one.
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home && '/' !== $home && str_starts_with( $path, $home ) ) {
			$path = '/' . substr( $path, strlen( $home ) );
		}
		$parts = array_values( array_filter( explode( '/', strtolower( rawurldecode( $path ) ) ), 'strlen' ) );
		if ( ! $parts ) {
			return '';
		}
		$parts = array_map( 'sanitize_title', $parts );

		if ( $parts[0] === $single && isset( $parts[1] ) ) {
			return self::event_target( $parts[1], $parts[2] ?? '', $status );
		}

		if ( $parts[0] === $events ) {
			$second = $parts[1] ?? '';
			if ( 'category' === $second && isset( $parts[2] ) ) {
				// Nested categories put each parent in the path; the last part is the category.
				$term = get_term_by( 'slug', end( $parts ), PostTypes::CATEGORY );
				if ( $term instanceof \WP_Term ) {
					$link = get_term_link( $term );
					return is_string( $link ) ? $link : '';
				}
				return self::archive();
			}
			if ( 'tag' === $second && isset( $parts[2] ) ) {
				$tag = get_term_by( 'slug', $parts[2], 'post_tag' );
				if ( $tag instanceof \WP_Term ) {
					$link = get_tag_link( $tag );
					return is_string( $link ) ? $link : '';
				}
				return self::archive();
			}
			if ( in_array( $second, self::VIEWS, true ) || preg_match( '/^\d{4}-\d{2}(-\d{2})?$/', $second ) || 'page' === $second ) {
				return self::archive();
			}
			return '';
		}

		if ( 'series' === $parts[0] && isset( $parts[1] ) ) {
			return self::series_target( $parts[1] );
		}

		if ( in_array( $parts[0], array( (string) ( $slugs['venue'] ?? 'venue' ), (string) ( $slugs['organizer'] ?? 'organizer' ) ), true ) && isset( $parts[1] ) ) {
			return self::archive();
		}
		return '';
	}

	/**
	 * The new address for an old event, or ''.
	 *
	 * @param string $slug   Old event slug.
	 * @param string $extra  What followed it: a date, "all" or nothing.
	 * @param int    $status Redirect status; see target().
	 */
	private static function event_target( string $slug, string $extra, int &$status ): string {
		$event_id = self::copied_event( $slug );
		if ( ! $event_id ) {
			return '';
		}
		if ( Permalinks::is_day( $extra ) ) {
			$row = Occurrences::on_day( $event_id, $extra );
			if ( $row ) {
				return Permalinks::occurrence_url( $event_id, (string) $row->start_local );
			}
			// A date changed since the import, alone or with the later ones, has another page.
			$moved = Permalinks::moved_url( $event_id, $extra );
			if ( '' !== $moved ) {
				$status = 302;
				return $moved;
			}
		}
		return (string) get_permalink( $event_id );
	}

	/**
	 * The published copy of an old event with this slug, or 0.
	 *
	 * @param string $slug Old slug, kept on the copy.
	 */
	public static function copied_event( string $slug ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only on "not found" pages, indexed by post_name.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value LIKE %s
				WHERE p.post_name = %s AND p.post_type = %s AND p.post_status = 'publish'
				ORDER BY p.ID ASC LIMIT 1",
				Importer::SOURCE_META,
				$wpdb->esc_like( 'tec:event:' ) . '%',
				$slug,
				PostTypes::EVENT
			)
		);
	}

	/**
	 * The new address for an old Pro series page: the copy of its first event,
	 * or the events list when none of its events was copied.
	 *
	 * @param string $slug Old series slug.
	 */
	private static function series_target( string $slug ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only on "not found" pages, indexed by post_name.
		$series_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND post_status <> 'trash' ORDER BY ID ASC LIMIT 1", $slug, TecReport::PRO_SERIES ) );
		if ( ! $series_id ) {
			return '';
		}

		$table = TecSource::table( 'tec_series_relationships' );
		if ( null !== $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$copy = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT m.post_id FROM %i r
					INNER JOIN {$wpdb->postmeta} m ON m.meta_key = %s AND m.meta_value = CONCAT('tec:event:', r.event_post_id)
					INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s AND p.post_status = 'publish'
					WHERE r.series_post_id = %d
					ORDER BY r.event_post_id ASC LIMIT 1",
					$table,
					Importer::SOURCE_META,
					PostTypes::EVENT,
					$series_id
				)
			);
			if ( $copy ) {
				return (string) get_permalink( $copy );
			}
		}
		return self::archive();
	}

	/**
	 * The events list.
	 */
	private static function archive(): string {
		$link = get_post_type_archive_link( PostTypes::EVENT );
		return is_string( $link ) ? $link : home_url( '/' );
	}
}
