<?php
/**
 * Keeps old event addresses working after a switch from The Events Calendar.
 *
 * Pages only step in when a request would otherwise be "not found", so while the
 * old plugin is active and serving its own pages nothing changes.
 *
 *   /{single}/{slug}/             ──► the copied event
 *   /{single}/{slug}/{Y-m-d}/     ──► that date of the copied series
 *   /{single}/{slug}/{Y-m-d}/{n}/ ──► its first, second … time that day
 *   /{single}/{slug}/all/         ──► the copied event
 *   /{events}/category/{slug}/    ──► the Datelark category
 *   /{events}/tag/{slug}/         ──► the tag
 *   /{events}/list|month|…/       ──► the events list
 *   /{events}/                    ──► the events list, with a 302: the owner may
 *                                     still make a page there (see CalendarPage)
 *   /series/{slug}/               ──► the event series, or its first event if it was not imported
 *   /venue/{slug}/, /organizer/…  ──► the copied venue or organizer; without a copy the
 *                                     events list, with a 302: there may be one later
 *
 * With ?ical=1 or ?outlook-ical=1 the same addresses were calendar files that
 * people subscribed to. They go to Datelark's files, also when the page exists,
 * because a calendar app cannot read a page:
 *
 *   /{events}/, /{events}/list|month|…/, /?post_type=tribe_events
 *                                 ──► the feed of all events
 *   /{events}/category/{slug}/    ──► that category's feed
 *   /{single}/{slug}/[{Y-m-d}/[{n}/]] ──► the .ics file of that event or date
 *
 * The copy is found by its source mark and slug, so no list of addresses is stored.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects from the old plugin's addresses: 301, or 302 for one that may get
 * another answer later: a date that moved to another event since the import,
 * and the old calendar's own address.
 */
final class Redirects {

	/**
	 * View words the old plugin put after its list address.
	 */
	private const VIEWS = array( 'list', 'month', 'today', 'day', 'week', 'photo', 'map', 'upcoming', 'past', 'summary' );

	/**
	 * Query arguments that asked the old plugin for some of the events only.
	 * Datelark has no feed for those, and all events would be the wrong answer.
	 */
	private const NARROWING = array( 'p', 'page_id', 'name', 'pagename', 's', 'tag', 'tag_id', 'featured', 'tribe-bar-search', 'tribe_venue', 'tribe_organizer' );

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Before redirect_canonical() (priority 10), which would guess a wrong page for a "not found" address.
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ), 5 );
	}

	/**
	 * Sends a request for an old address to its new page or calendar file.
	 */
	public static function maybe_redirect(): void {
		if ( ! Importer::redirects_enabled() ) {
			return;
		}
		$path   = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		$status = 301;
		$url    = self::asks_for_old_feed() ? self::feed_target( $path, wp_unslash( $_GET ), $status ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; values are sanitized where they are used.
		if ( '' === $url && is_404() ) {
			$status = 301;
			$url    = self::target( $path, $status );
		}
		if ( '' !== $url ) {
			wp_safe_redirect( $url, $status, 'Datelark' );
			exit;
		}
	}

	/**
	 * Whether a request asks for a calendar file the way the old plugin's
	 * addresses did, and nobody else answers it.
	 */
	private static function asks_for_old_feed(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( $_SERVER['REQUEST_METHOD'] ) : 'get';
		return ( ! empty( $_GET['ical'] ) || ! empty( $_GET['outlook-ical'] ) )
			&& in_array( $method, array( 'get', 'head' ), true )
			&& ! isset( $_GET[ Calendar::QUERY_VAR ] )
			&& ! is_feed()
			&& ! post_type_exists( TecSource::EVENT );
		// phpcs:enable
	}

	/**
	 * The new address for an old calendar file, or '' when there is none.
	 *
	 * @param string               $path   Request path, such as /events/list/.
	 * @param array<string, mixed> $query  Query arguments, unslashed.
	 * @param int                  $status Redirect status; becomes 302 when the address may change back.
	 */
	public static function feed_target( string $path, array $query, int &$status = 301 ): string {
		$slugs = self::slugs();
		$parts = self::parts( $path );
		$first = $parts[0] ?? '';
		$word  = static fn( string $name ): string => is_string( $query[ $name ] ?? null ) ? $query[ $name ] : '';

		$event = $first === $slugs['single'] ? ( $parts[1] ?? '' ) : '';
		if ( ! $parts ) {
			$event = sanitize_title( $word( TecSource::EVENT ) );
		}
		if ( '' !== $event ) {
			$url = self::event_target( $event, $parts[2] ?? $word( 'eventDate' ), $parts[3] ?? $word( 'eventSequence' ), $status );
			if ( '' !== $url ) {
				return add_query_arg( Calendar::QUERY_VAR, '1', $url );
			}
			if ( ! $parts ) {
				return '';
			}
		}

		if ( $parts ? $first !== $slugs['events'] : TecSource::EVENT !== $word( 'post_type' ) ) {
			return '';
		}
		foreach ( self::NARROWING as $name ) {
			if ( ! empty( $query[ $name ] ) ) {
				return '';
			}
		}

		$rest = array_slice( $parts, 1 );
		$cat  = 'category' === ( $rest[0] ?? '' ) ? array_slice( $rest, 1 ) : array();
		if ( ! $cat && ! empty( $query[ TecSource::CATEGORY ] ) ) {
			$cat = self::split( $word( TecSource::CATEGORY ) );
			$cat = $cat ? $cat : array( '' );
		}
		if ( $cat ) {
			// A category that is gone must not turn into a calendar full of everything.
			$term = self::category( $cat );
			return $term ? Feed::url( $term->term_id ) : '';
		}
		foreach ( $rest as $i => $part ) {
			if ( ! self::is_view( $part, $rest[ $i - 1 ] ?? '' ) ) {
				return '';
			}
		}
		return Feed::url();
	}

	/**
	 * The old plugin's words in addresses, as they were at the import.
	 *
	 * @return array{single: string, events: string, venue: string, organizer: string}
	 */
	private static function slugs(): array {
		$option = get_option( Importer::REDIRECTS_OPTION, array() );
		$slugs  = is_array( $option ) && isset( $option['slugs'] ) && is_array( $option['slugs'] ) ? $option['slugs'] : TecSource::slugs();
		return array(
			'single'    => (string) ( $slugs['single'] ?? 'event' ),
			'events'    => (string) ( $slugs['events'] ?? 'events' ),
			'venue'     => (string) ( $slugs['venue'] ?? 'venue' ),
			'organizer' => (string) ( $slugs['organizer'] ?? 'organizer' ),
		);
	}

	/**
	 * The old calendar's word in addresses, such as "events".
	 */
	public static function calendar_slug(): string {
		return self::slugs()['events'];
	}

	/**
	 * The parts of a request path, without the site's own folder if WordPress
	 * lives in one, and without the "index.php" of sites whose addresses need it.
	 *
	 * @param string $path Request path.
	 * @return string[]
	 */
	private static function parts( string $path ): array {
		global $wp_rewrite;
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home && '/' !== $home && str_starts_with( $path, $home ) ) {
			$path = '/' . substr( $path, strlen( $home ) );
		}
		$path = (string) preg_replace( '#^/' . preg_quote( $wp_rewrite->index, '#' ) . '(?=/|$)#', '', rawurldecode( $path ) );
		return self::split( $path );
	}

	/**
	 * A path as clean slugs.
	 *
	 * @param string $path Path, such as music/jazz.
	 * @return string[]
	 */
	private static function split( string $path ): array {
		return array_map( 'sanitize_title', array_values( array_filter( explode( '/', strtolower( $path ) ), 'strlen' ) ) );
	}

	/**
	 * Whether a part of an old list address only says how the events were shown:
	 * a view, a month, a day or a page number.
	 *
	 * @param string $part   Part.
	 * @param string $before The part before it.
	 */
	private static function is_view( string $part, string $before ): bool {
		return in_array( $part, self::VIEWS, true )
			|| 'page' === $part
			|| ( 'page' === $before && ctype_digit( $part ) )
			|| 1 === preg_match( '/^\d{4}-\d{2}(-\d{2})?$/D', $part );
	}

	/**
	 * The category of an old category address, or null.
	 *
	 * @param string[] $parts What followed "category": parents first, then the
	 *                        category, then perhaps a view, date or page number.
	 */
	private static function category( array $parts ): ?\WP_Term {
		while ( $parts ) {
			$last   = (string) array_pop( $parts );
			$before = (string) end( $parts );
			$view   = self::is_view( $last, $before );
			$term   = get_term_by( 'slug', $last, PostTypes::CATEGORY );
			if ( $term instanceof \WP_Term ) {
				$parent = $term->parent ? get_term( $term->parent, PostTypes::CATEGORY ) : null;
				// A category may be called "list" too: it is one when it stands alone or under its own parent.
				if ( ! $view || ! $parts || ( $parent instanceof \WP_Term && $parent->slug === $before ) ) {
					return $term;
				}
			}
			if ( ! $view ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * The new address for an old path, or '' when there is none.
	 *
	 * @param string $path   Request path, such as /event/summer-fair/.
	 * @param int    $status Redirect status; becomes 302 when the address may change back.
	 */
	public static function target( string $path, int &$status = 301 ): string {
		$slugs = self::slugs();
		$parts = self::parts( $path );
		if ( ! $parts ) {
			return '';
		}

		if ( $parts[0] === $slugs['single'] && isset( $parts[1] ) ) {
			return self::event_target( $parts[1], $parts[2] ?? '', $parts[3] ?? '', $status );
		}

		if ( $parts[0] === $slugs['events'] ) {
			if ( ! isset( $parts[1] ) ) {
				// The events list itself can be "not found" too, for example until its rules are written: never send it to itself.
				if ( self::same_path( $path, self::archive() ) ) {
					return '';
				}
				$status = 302;
				return self::archive();
			}
			$second = $parts[1];
			if ( 'category' === $second && isset( $parts[2] ) ) {
				$term = self::category( array_slice( $parts, 2 ) );
				if ( $term ) {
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
			if ( self::is_view( $second, '' ) ) {
				return self::archive();
			}
			return '';
		}

		if ( 'series' === $parts[0] && isset( $parts[1] ) ) {
			return self::series_target( $parts[1] );
		}

		foreach ( ContactPage::TYPES as $post_type => $word ) {
			$base = self::split( $slugs[ $word ] );
			if ( array_slice( $parts, 0, count( $base ) ) === $base && isset( $parts[ count( $base ) ] ) ) {
				$copy = self::copied_contact( $post_type, $parts[ count( $base ) ] );
				$url  = $copy ? (string) get_permalink( $copy ) : '';
				if ( '' === $url ) {
					$status = 302;
					return self::archive();
				}
				return self::same_path( $path, $url ) ? '' : $url;
			}
		}
		return '';
	}

	/**
	 * The published copy of an old venue or organizer, or 0.
	 *
	 * @param string $post_type Venue or organizer.
	 * @param string $slug      Old slug, perhaps from before a rename.
	 */
	private static function copied_contact( string $post_type, string $slug ): int {
		global $wpdb;
		$word = ContactPage::TYPES[ $post_type ];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only on "not found" pages, by indexed columns.

		// By the slug kept at the import: the owner may have renamed the copy, or deleted the old data.
		$copy = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s AND p.post_status = 'publish' WHERE m.meta_key = %s AND m.meta_value = %s ORDER BY p.ID ASC LIMIT 1", $post_type, Importer::SLUG_META, $slug ) );
		if ( $copy ) {
			return $copy;
		}

		// By the old venue itself, under its last slug or an earlier one: imports by older versions kept no slug.
		$old = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s ORDER BY ID ASC", $slug, TecSource::CONTACTS[ $post_type ] ) );
		$old = array_merge( $old, $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s ORDER BY p.ID ASC", TecSource::CONTACTS[ $post_type ], $slug ) ) );
		foreach ( $old as $old_id ) {
			$copy = ImportCopies::post_copy( "tec:{$word}:{$old_id}" );
			if ( $copy && 'publish' === get_post_status( $copy ) ) {
				return $copy;
			}
		}

		// By the copy's own slug, now or before a rename.
		$copy = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND post_status = 'publish' LIMIT 1", $slug, $post_type ) );
		return $copy ? $copy : (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s AND p.post_status = 'publish' WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s ORDER BY p.ID ASC LIMIT 1", $post_type, $slug ) );
		// phpcs:enable
	}

	/**
	 * The new address for an old event, or ''.
	 *
	 * @param string $slug   Old event slug.
	 * @param string $extra  What followed it: a date, "all" or nothing.
	 * @param string $nth    What followed the date: 1 for its first time that day, 2 for the second …, or nothing.
	 * @param int    $status Redirect status; see target().
	 */
	private static function event_target( string $slug, string $extra, string $nth, int &$status ): string {
		$event_id = self::copied_event( $slug );
		if ( ! $event_id ) {
			return '';
		}
		if ( Permalinks::is_day( $extra ) ) {
			$url = self::nth_url( $event_id, $extra, $nth );
			if ( '' !== $url ) {
				return $url;
			}
			// A date changed since the import, alone or with the later ones, has another page.
			$moved = Permalinks::moved_to( $event_id, $extra );
			if ( $moved ) {
				$status = 302;
				$url    = self::nth_url( $moved, $extra, $nth );
				return '' !== $url ? $url : (string) get_permalink( $moved );
			}
		}
		return (string) get_permalink( $event_id );
	}

	/**
	 * The address of the nth time of an event on a day; of its first time when
	 * there is no such one; '' when the event does not start that day.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day, Y-m-d.
	 * @param string $nth      Number as written in the old address, from 1, or ''.
	 */
	private static function nth_url( int $event_id, string $day, string $nth ): string {
		$rows = Occurrences::all_on_day( $event_id, $day );
		$row  = ( ctype_digit( $nth ) ? $rows[ (int) $nth - 1 ] ?? null : null ) ?? $rows[0] ?? null;
		return $row ? Permalinks::occurrence_url( $event_id, (string) $row->start_local ) : '';
	}

	/**
	 * The address an old event has or had, or null when it cannot be told.
	 *
	 * @param int $old_id Old event.
	 */
	public static function old_event_url( int $old_id ): ?string {
		if ( post_type_exists( TecSource::EVENT ) ) {
			$url = get_permalink( $old_id );
			return $url ? $url : null;
		}
		$old = TecSource::post( $old_id );
		if ( ! $old || '' === (string) get_option( 'permalink_structure' ) ) {
			return null;
		}
		global $wp_rewrite;
		return home_url( user_trailingslashit( '/' . $wp_rewrite->root . self::slugs()['single'] . '/' . $old->post_name ) );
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
	 * The new address for an old Pro series page: the event series made for it.
	 * Without one, such as after an import by an older version, the copy of its
	 * first event, or the events list when none of its events was copied.
	 *
	 * @param string $slug Old series slug.
	 */
	private static function series_target( string $slug ): string {
		global $wpdb;

		// By the slug kept at the import: the owner may have renamed the series, or deleted the old data.
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::EVENT_SERIES,
				'hide_empty' => false,
				'number'     => 1,
				'orderby'    => 'term_id',
				'meta_key'   => Importer::SLUG_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only on "not found" pages.
				'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( is_array( $terms ) && $terms ) {
			$link = get_term_link( $terms[0] );
			return is_string( $link ) ? $link : '';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only on "not found" pages, indexed by post_name.
		$series_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND post_status <> 'trash' ORDER BY ID ASC LIMIT 1", $slug, TecSource::EVENT_SERIES ) );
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
	 * Whether a request path is an address's own path.
	 *
	 * @param string $path Request path.
	 * @param string $url  Address.
	 */
	private static function same_path( string $path, string $url ): bool {
		$own = (string) wp_parse_url( $url, PHP_URL_PATH );
		return untrailingslashit( rawurldecode( $path ) ) === untrailingslashit( rawurldecode( $own ) );
	}

	/**
	 * The events list.
	 */
	private static function archive(): string {
		$link = get_post_type_archive_link( PostTypes::EVENT );
		return is_string( $link ) ? $link : home_url( '/' );
	}
}
