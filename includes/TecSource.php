<?php
/**
 * Read-only access to data left by The Events Calendar.
 *
 * Every read is a prepared SELECT on the core tables (and the old plugin's
 * occurrence tables when they exist), so it works whether the old plugin is
 * active or not: once it is deactivated its post types and category are no
 * longer registered, and normal WordPress queries skip them. Nothing here
 * ever writes.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads old events, venues, organizers, categories and settings.
 */
final class TecSource {

	public const EVENT     = 'tribe_events';
	public const VENUE     = 'tribe_venue';
	public const ORGANIZER = 'tribe_organizer';

	/**
	 * Our post types for the old venues and organizers => the old ones.
	 */
	public const CONTACTS = array(
		PostTypes::VENUE     => self::VENUE,
		PostTypes::ORGANIZER => self::ORGANIZER,
	);
	public const CATEGORY = 'tribe_events_cat';

	/**
	 * A page that groups events, in The Events Calendar Pro 6 and later. Unlike
	 * series_dates() and series_ids(), which are about one event that repeats.
	 */
	public const EVENT_SERIES = 'tribe_event_series';

	/*
	 * Copied post statuses: publish, future, draft, pending and private. The
	 * queries below spell the list out in SQL. Trashed posts are skipped.
	 */

	/**
	 * Option where the old plugin keeps its settings.
	 */
	public const SETTINGS_OPTION = 'tribe_events_calendar_options';

	/**
	 * Post types of the separate ticketing plugin. They are only counted.
	 */
	private const TICKET_TYPES = array( 'tribe_rsvp_tickets', 'tec_tc_ticket', 'tribe_tpp_tickets' );

	/**
	 * Whether the occurrences table exists, per table name.
	 *
	 * @var array<string, bool>
	 */
	private static array $tables = array();

	/**
	 * Whether any old event, venue or organizer exists.
	 */
	public static function has_data(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed row; the answer changes as the old data does.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s, %s, %s) AND post_status <> 'trash' LIMIT 1", self::EVENT, self::VENUE, self::ORGANIZER ) );
	}

	/**
	 * What the scan shows: how much old data there is.
	 *
	 * @return array{events: int, upcoming: int, past: int, series: int, event_series: int, venues: int, two_venues: int, organizers: int, categories: int, tickets: int}
	 */
	public static function counts(): array {
		global $wpdb;
		$now = Clock::now()->format( Meta::DATETIME_FORMAT );

		$events   = self::count_events();
		$upcoming = self::count_upcoming( $now );

		return array(
			'events'       => $events,
			'upcoming'     => min( $upcoming, $events ),
			'past'         => max( 0, $events - $upcoming ),
			'series'       => count( self::series_ids() ),
			'event_series' => self::count_event_series(),
			'venues'       => self::count_posts( self::VENUE ),
			'two_venues'   => self::count_several_venues(),
			'organizers'   => self::count_posts( self::ORGANIZER ),
			'categories'   => count( self::categories() ),
			'tickets'      => self::count_tickets(),
		);
	}

	/**
	 * How many of the events to copy have a date that is not over: their own,
	 * or for a series any of its dates, which newer versions keep in the
	 * occurrences table and older ones as child events.
	 *
	 * @param string $now Current UTC time, Y-m-d H:i:s.
	 */
	private static function count_upcoming( string $now ): int {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT COALESCE(parent.ID, p.ID) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent AND parent.post_type = %s
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_EventEndDateUTC'
				WHERE p.post_type = %s AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
				AND (parent.ID IS NULL OR parent.post_status IN ('publish', 'future', 'draft', 'pending', 'private')) AND m.meta_value >= %s",
				self::EVENT,
				self::EVENT,
				$now
			)
		);

		$table = self::occurrences_table();
		if ( null !== $table ) {
			$more = (array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT o.post_id FROM %i o
					INNER JOIN {$wpdb->posts} p ON p.ID = o.post_id AND p.post_type = %s AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
					LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent AND parent.post_type = %s
					WHERE parent.ID IS NULL AND o.end_date_utc >= %s",
					$table,
					self::EVENT,
					self::EVENT,
					$now
				)
			);
			$ids  = array_merge( $ids, $more );
		}
		// phpcs:enable
		return count( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * How many of the events to copy have more than one venue, which the old
	 * Pro plugin allows. Venues that were deleted do not count.
	 */
	private static function count_several_venues(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent AND parent.post_type = %s
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_EventVenueID'
				INNER JOIN {$wpdb->posts} v ON v.ID = m.meta_value AND v.post_type = %s AND v.post_status <> 'trash'
				WHERE p.post_type = %s AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND parent.ID IS NULL
				GROUP BY p.ID HAVING COUNT(DISTINCT v.ID) > 1",
				self::EVENT,
				self::VENUE,
				self::EVENT
			)
		);
		return count( $found );
	}

	/**
	 * How many old events will be copied (one per series).
	 */
	public static function count_events(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent AND parent.post_type = %s
				WHERE p.post_type = %s AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND parent.ID IS NULL",
				self::EVENT,
				self::EVENT
			)
		);
	}

	/**
	 * How many posts of one old type will be copied.
	 *
	 * @param string $post_type Old post type.
	 */
	public static function count_posts( string $post_type ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish', 'future', 'draft', 'pending', 'private')", $post_type ) );
	}

	/**
	 * Tickets and RSVPs made with the separate ticketing plugin. Only counted:
	 * they are not copied.
	 */
	public static function count_tickets(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s, %s) AND post_status <> 'trash'", self::TICKET_TYPES[0], self::TICKET_TYPES[1], self::TICKET_TYPES[2] ) );
		// Tickets sold through WooCommerce are products linked to an event.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- scan only, run by an admin.
		$woo = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", '_tribe_wooticket_for_event' ) );
		return $posts + $woo;
	}

	/**
	 * Old posts of one type, in ID order, after a given ID. Old-style series
	 * dates (child events) are left out: their parent carries the series.
	 *
	 * @param string $post_type Old post type.
	 * @param int    $after_id  Return IDs greater than this.
	 * @param int    $limit     Most posts.
	 * @return array<int, object> Rows of the posts table, keyed by ID.
	 */
	public static function posts( string $post_type, int $after_id, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.* FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent AND parent.post_type = %s AND p.post_type = %s
				WHERE p.post_type = %s AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND parent.ID IS NULL AND p.ID > %d
				ORDER BY p.ID ASC LIMIT %d",
				self::EVENT,
				self::EVENT,
				$post_type,
				$after_id,
				$limit
			)
		);
		$posts = array();
		foreach ( $rows as $row ) {
			$posts[ (int) $row->ID ] = $row;
		}
		return $posts;
	}

	/**
	 * One old post of any type, or null when it is missing or trashed.
	 *
	 * @param int $post_id Old post ID.
	 */
	public static function post( int $post_id ): ?object {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d AND post_status <> 'trash'", $post_id ) );
		return $row ? $row : null;
	}

	/**
	 * Meta of several posts at once, in the order it was saved.
	 *
	 * @param int[] $post_ids Old post IDs.
	 * @return array<int, array<string, string[]>> Post ID => key => values.
	 */
	public static function meta( array $post_ids ): array {
		global $wpdb;
		$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		$meta     = array_fill_keys( $post_ids, array() );
		if ( ! $post_ids ) {
			return $meta;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ') ORDER BY meta_id ASC', ...$post_ids ) );
		foreach ( $rows as $row ) {
			$meta[ (int) $row->post_id ][ (string) $row->meta_key ][] = (string) $row->meta_value;
		}
		return $meta;
	}

	/**
	 * Term IDs linked to several posts, per taxonomy.
	 *
	 * @param int[]  $post_ids Old post IDs.
	 * @param string $taxonomy Taxonomy name, e.g. tribe_events_cat or post_tag.
	 * @return array<int, int[]> Post ID => term IDs.
	 */
	public static function term_ids( array $post_ids, string $taxonomy ): array {
		global $wpdb;
		$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		$terms    = array_fill_keys( $post_ids, array() );
		if ( ! $post_ids ) {
			return $terms;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per ID, spread below.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE tt.taxonomy = %s AND tr.object_id IN (" . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ')
				ORDER BY tr.term_order ASC, tt.term_id ASC',
				$taxonomy,
				...$post_ids
			)
		);
		// phpcs:enable
		foreach ( $rows as $row ) {
			$terms[ (int) $row->object_id ][] = (int) $row->term_id;
		}
		return $terms;
	}

	/**
	 * Every old category, parents before their children.
	 *
	 * @return array<int, object> Term ID => object with term_id, name, slug, description, parent.
	 */
	public static function categories(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.description, tt.parent FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
				WHERE tt.taxonomy = %s ORDER BY t.term_id ASC",
				self::CATEGORY
			)
		);
		$by_id = array();
		foreach ( $rows as $row ) {
			$row->term_id                 = (int) $row->term_id;
			$row->parent                  = (int) $row->parent;
			$by_id[ (int) $row->term_id ] = $row;
		}

		// Parents first, so each child finds its parent's copy.
		$sorted = array();
		$visit  = static function ( int $id, int $depth ) use ( &$visit, &$sorted, $by_id ): void {
			if ( isset( $sorted[ $id ] ) || ! isset( $by_id[ $id ] ) || $depth > 50 ) {
				return;
			}
			$parent = $by_id[ $id ]->parent;
			if ( $parent && isset( $by_id[ $parent ] ) ) {
				$visit( $parent, $depth + 1 );
			}
			$sorted[ $id ] = $by_id[ $id ];
		};
		foreach ( array_keys( $by_id ) as $id ) {
			$visit( $id, 0 );
		}
		return $sorted;
	}

	/**
	 * How many published series pages there are.
	 */
	public static function count_event_series(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", self::EVENT_SERIES ) );
	}

	/**
	 * Published series pages, in ID order, after a given ID.
	 *
	 * @param int $after_id Return IDs greater than this.
	 * @param int $limit    Most pages.
	 * @return array<int, object> Rows of the posts table, keyed by ID.
	 */
	public static function event_series( int $after_id, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", self::EVENT_SERIES, $after_id, $limit ) );
		return array_column( $rows, null, 'ID' );
	}

	/**
	 * The published series pages each of several events belongs to.
	 *
	 * @param int[] $post_ids Old event IDs.
	 * @return array<int, array<int, string>> Event ID => series ID => series title. Only events that have one.
	 */
	public static function event_series_of( array $post_ids ): array {
		global $wpdb;
		$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		$table    = self::table( 'tec_series_relationships' );
		if ( ! $post_ids || null === $table ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per ID, spread below.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT r.event_post_id, s.ID, s.post_title FROM %i r
				INNER JOIN {$wpdb->posts} s ON s.ID = r.series_post_id AND s.post_type = %s AND s.post_status = 'publish'
				WHERE r.event_post_id IN (" . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ')
				ORDER BY s.ID ASC',
				$table,
				self::EVENT_SERIES,
				...$post_ids
			)
		);
		// phpcs:enable
		$found = array();
		foreach ( $rows as $row ) {
			$found[ (int) $row->event_post_id ][ (int) $row->ID ] = (string) $row->post_title;
		}
		return $found;
	}

	/**
	 * Comments on an old post, oldest first. Trashed and spam comments are left out.
	 *
	 * @param int $post_id Old post ID.
	 * @return array<int, object> Rows of the comments table.
	 */
	public static function comments( int $post_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_approved IN ('0', '1') ORDER BY comment_ID ASC", $post_id ) );
	}

	/**
	 * Dates of each old event that is a series.
	 *
	 * Version 6 and later keep one row per date in the occurrences table, for
	 * every event; more than one row for a post means a series. Older sites
	 * kept each date as a child event under the first one.
	 *
	 * @param int[] $post_ids Old event IDs to look up.
	 * @return array<int, array<int, array{start: string, end: string, start_utc: string}>> Post ID => dates, in time order.
	 */
	public static function series_dates( array $post_ids ): array {
		global $wpdb;
		$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		if ( ! $post_ids ) {
			return array();
		}
		$dates = array();

		$table = self::occurrences_table();
		if ( null !== $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per ID.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, start_date, end_date, start_date_utc FROM %i WHERE post_id IN (' . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ') ORDER BY post_id ASC, start_date_utc ASC, occurrence_id ASC', $table, ...$post_ids ) );
			foreach ( $rows as $row ) {
				$dates[ (int) $row->post_id ][] = array(
					'start'     => (string) $row->start_date,
					'end'       => (string) $row->end_date,
					'start_utc' => (string) $row->start_date_utc,
				);
			}
		}

		// Old style: child events under a parent event.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per ID, spread below.
		$children = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.ID, c.post_parent FROM {$wpdb->posts} c
				WHERE c.post_type = %s AND c.post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND c.post_parent IN (" . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ')
				ORDER BY c.ID ASC',
				self::EVENT,
				...$post_ids
			)
		);
		// phpcs:enable
		if ( $children ) {
			$by_parent = array();
			foreach ( $children as $child ) {
				$by_parent[ (int) $child->post_parent ][] = (int) $child->ID;
			}
			$all_ids = array_merge( array_keys( $by_parent ), array_merge( ...array_values( $by_parent ) ) );
			$meta    = self::meta( $all_ids );
			foreach ( $by_parent as $parent_id => $child_ids ) {
				$list = array();
				foreach ( array_merge( array( $parent_id ), $child_ids ) as $id ) {
					$start = $meta[ $id ]['_EventStartDate'][0] ?? '';
					if ( '' === $start ) {
						continue;
					}
					$list[] = array(
						'start'     => $start,
						'end'       => $meta[ $id ]['_EventEndDate'][0] ?? $start,
						'start_utc' => $meta[ $id ]['_EventStartDateUTC'][0] ?? $start,
					);
				}
				usort(
					$list,
					static function ( $a, $b ) {
						return strcmp( $a['start_utc'], $b['start_utc'] );
					}
				);
				// A newer site may also hold rows for the parent; the children are the full list.
				$dates[ $parent_id ] = $list;
			}
		}

		return array_filter(
			$dates,
			static function ( $found ) {
				return count( $found ) > 1;
			}
		);
	}

	/**
	 * IDs of every old event that is a series.
	 *
	 * @return int[]
	 */
	public static function series_ids(): array {
		global $wpdb;
		$ids   = array();
		$table = self::occurrences_table();
		if ( null !== $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i GROUP BY post_id HAVING COUNT(*) > 1', $table ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$parents = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT c.post_parent FROM {$wpdb->posts} c
				INNER JOIN {$wpdb->posts} p ON p.ID = c.post_parent AND p.post_type = %s AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
				WHERE c.post_type = %s AND c.post_status IN ('publish', 'future', 'draft', 'pending', 'private')",
				self::EVENT,
				self::EVENT
			)
		);
		$ids     = array_unique( array_map( 'intval', array_merge( $ids, $parents ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * The repeat rule set kept for an event by version 6 and later, or ''.
	 *
	 * @param int $post_id Old event ID.
	 */
	public static function rule_set( int $post_id ): string {
		global $wpdb;
		$table = self::table( 'tec_events' );
		if ( null === $table ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$columns = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		if ( ! in_array( 'rset', $columns, true ) ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT rset FROM %i WHERE post_id = %d LIMIT 1', $table, $post_id ) );
	}

	/**
	 * The word in the addresses of the old plugin's venues or organizers while
	 * it is active, or ''. It has no setting for them, but a translation or a
	 * small plugin can change them.
	 *
	 * @param string $post_type Our venue or organizer post type.
	 */
	public static function live_slug( string $post_type ): string {
		$type = get_post_type_object( self::CONTACTS[ $post_type ] ?? '' );
		return $type && is_array( $type->rewrite ) ? trim( (string) ( $type->rewrite['slug'] ?? '' ), '/' ) : '';
	}

	/**
	 * The old plugin's address words, from its saved settings, and from the
	 * plugin itself while it is active.
	 *
	 * @return array{single: string, events: string, venue: string, organizer: string}
	 */
	public static function slugs(): array {
		$settings  = get_option( self::SETTINGS_OPTION, array() );
		$settings  = is_array( $settings ) ? $settings : array();
		$single    = isset( $settings['singleEventSlug'] ) ? sanitize_title( (string) $settings['singleEventSlug'] ) : '';
		$events    = isset( $settings['eventsSlug'] ) ? sanitize_title( (string) $settings['eventsSlug'] ) : '';
		$venue     = self::live_slug( PostTypes::VENUE );
		$organizer = self::live_slug( PostTypes::ORGANIZER );
		return array(
			'single'    => '' !== $single ? $single : 'event',
			'events'    => '' !== $events ? $events : 'events',
			'venue'     => '' !== $venue ? $venue : 'venue',
			'organizer' => '' !== $organizer ? $organizer : 'organizer',
		);
	}

	/**
	 * The view the old calendar opened in, or "list" for one Datelark does not
	 * have. That is also where it opened when nobody chose a view.
	 */
	public static function first_view(): string {
		$settings = get_option( self::SETTINGS_OPTION, array() );
		$view     = is_array( $settings ) ? ( $settings['viewOption'] ?? '' ) : '';
		return in_array( $view, Month::VIEWS, true ) ? $view : 'list';
	}

	/**
	 * Pages and posts that still hold the old calendar's blocks or shortcodes.
	 *
	 * @param int $limit Most items.
	 * @return array<int, array{id: int, title: string, type: string, content: string}>
	 */
	public static function pages_with_old_content( int $limit = 100 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts}
				WHERE post_type NOT IN (%s, %s, %s, 'revision', 'nav_menu_item')
				AND post_status NOT IN ('trash', 'auto-draft', 'inherit')
				AND (post_content LIKE %s OR post_content REGEXP %s)
				ORDER BY ID ASC LIMIT %d",
				self::EVENT,
				self::VENUE,
				self::ORGANIZER,
				'%' . $wpdb->esc_like( '<!-- wp:tribe/' ) . '%',
				'\\[(' . implode( '|', OldShortcodes::known() ) . ')[^a-z_-]',
				$limit
			)
		);
		return array_map(
			static function ( $row ) {
				return array(
					'id'      => (int) $row->ID,
					'title'   => (string) $row->post_title,
					'type'    => (string) $row->post_type,
					'content' => (string) $row->post_content,
				);
			},
			$rows
		);
	}

	/**
	 * The occurrences table of version 6 and later, or null when it does not exist.
	 */
	public static function occurrences_table(): ?string {
		return self::table( 'tec_occurrences' );
	}

	/**
	 * A table's full name when it exists, or null.
	 *
	 * @param string $name Name without the prefix.
	 */
	public static function table( string $name ): ?string {
		global $wpdb;
		$full = $wpdb->prefix . $name;
		if ( ! array_key_exists( $full, self::$tables ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::$tables[ $full ] = $full === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $full ) ) );
		}
		return self::$tables[ $full ] ? $full : null;
	}

	/**
	 * Forgets which tables exist. For tests that add or drop them.
	 */
	public static function reset(): void {
		self::$tables = array();
	}
}
