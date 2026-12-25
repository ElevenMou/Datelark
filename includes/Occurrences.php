<?php
/**
 * The occurrences table: one row per dated occurrence.
 *
 * Calendar and list queries read this table with a single indexed range query
 * instead of slow meta queries on dates.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and reads occurrence rows.
 */
final class Occurrences {

	/**
	 * Cache group for query results.
	 */
	public const CACHE_GROUP = 'datelark';

	/**
	 * Arguments of between() about when a date begins. An add-on can check that
	 * this is defined to know that they work.
	 */
	public const DATE_FILTERS = array( 'weekdays', 'times', 'all_day' );

	/**
	 * Answers of next_or_last() for this request.
	 *
	 * @var array<string, object|null>
	 */
	private static array $next_memo = array();

	/**
	 * Answers of shared_days() for this request.
	 *
	 * @var array<string, array<string, string[]>>
	 */
	private static array $days_memo = array();

	/**
	 * Daily job that tops up open-ended series.
	 */
	public const CRON_HOOK = 'datelark_extend_occurrences';

	/**
	 * One-time follow-up run when more series are waiting than one run handles.
	 */
	public const CRON_MORE_HOOK = 'datelark_extend_occurrences_more';

	/**
	 * Series topped up per run. Short runs matter: WP-Cron runs during a visitor's page load.
	 */
	public const BATCH = 50;

	/**
	 * Most seconds one background run keeps taking batches.
	 */
	public const RUN_SECONDS = 10;

	/**
	 * A series whose dates reach less far ahead than this is topped up.
	 * Two years are filled on each rebuild, so a series needs work about once a month.
	 */
	public const TOP_UP_BEFORE = '+23 months';

	/**
	 * Event meta: UTC time up to which an open-ended series has rows.
	 * Absent when every date of the event is already stored.
	 */
	public const FILLED_UNTIL_META = '_datelark_filled_until';

	/**
	 * FILLED_UNTIL_META value that asks the background job to rebuild an event
	 * as soon as possible: after a schema upgrade, or when the repeat-rule
	 * library was missing during the last rebuild.
	 */
	public const REBUILD_PENDING = '1970-01-01 00:00:00';

	/**
	 * Rows per INSERT statement, to stay well under max_allowed_packet on old hosts.
	 */
	private const INSERT_CHUNK = 500;

	/**
	 * Registers hooks that keep the table in step with events.
	 */
	public static function hooks(): void {
		// Fires after the post, its terms and its meta are saved, including REST saves from the block editor.
		add_action( 'wp_after_insert_post', array( self::class, 'on_save' ), 10, 2 );
		add_action( 'before_delete_post', array( self::class, 'on_delete' ) );
		add_action( self::CRON_HOOK, array( self::class, 'run_background' ) );
		add_action( self::CRON_MORE_HOOK, array( self::class, 'run_background' ) );
		add_action( 'init', array( self::class, 'schedule_cron' ) );

		// Events without their own time zone follow the site's: their UTC times move with it.
		add_action( 'update_option_timezone_string', array( self::class, 'on_site_timezone_change' ) );
		add_action( 'update_option_gmt_offset', array( self::class, 'on_site_timezone_change' ) );
		// Cached months and feeds print dates in the site's formats and week.
		foreach ( array( 'start_of_week', 'date_format', 'time_format' ) as $option ) {
			add_action( 'update_option_' . $option, array( self::class, 'flush_cache' ) );
		}
	}

	/**
	 * Rebuilds events that follow the site's time zone after it changes.
	 *
	 * Their local times stay as entered; their UTC times are worked out again.
	 * The first BATCH events are rebuilt right away, the rest by the background job.
	 */
	public static function on_site_timezone_change(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- runs only when the site's time zone changes.
		$marked = (int) $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT p.ID, %s, %s FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} tz ON tz.post_id = p.ID AND tz.meta_key = '_datelark_timezone'
				LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = %s
				WHERE p.post_type = %s AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
				AND ( tz.meta_value IS NULL OR tz.meta_value = '' ) AND f.meta_id IS NULL",
				self::FILLED_UNTIL_META,
				self::REBUILD_PENDING,
				self::FILLED_UNTIL_META,
				PostTypes::EVENT
			)
		);
		// Open-ended series already carry the meta: move them to the front of the queue too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$marked += (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} f
				INNER JOIN {$wpdb->posts} p ON p.ID = f.post_id AND p.post_type = %s
				LEFT JOIN {$wpdb->postmeta} tz ON tz.post_id = p.ID AND tz.meta_key = '_datelark_timezone'
				SET f.meta_value = %s
				WHERE f.meta_key = %s AND ( tz.meta_value IS NULL OR tz.meta_value = '' )",
				PostTypes::EVENT,
				self::REBUILD_PENDING,
				self::FILLED_UNTIL_META
			)
		);
		wp_cache_flush_group( 'post_meta' );

		if ( $marked > 0 ) {
			self::extend_open_series();
		}
		self::flush_cache();
	}

	/**
	 * Schedules the daily window extension once. Also runs on activation;
	 * the wp_next_scheduled() check stops duplicates. Unscheduled on deactivation.
	 */
	public static function schedule_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Rebuilds rows when an event is saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function on_save( int $post_id, \WP_Post $post ): void {
		if ( PostTypes::EVENT !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::rebuild( $post_id );
	}

	/**
	 * Removes rows when an event is deleted for good.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete( int $post_id ): void {
		if ( PostTypes::EVENT === get_post_type( $post_id ) ) {
			self::delete_for_event( $post_id );
		}
	}

	/**
	 * Deletes and re-creates every row for one event.
	 *
	 * No explicit transaction: MySQL commits any open transaction when a new one
	 * starts, which would break callers (and the WordPress test suite) that
	 * already hold one. The old rows are deleted and the new ones written in as
	 * few statements as possible, and readers use the cache cleared at the end.
	 *
	 * @param int  $event_id    Event post ID.
	 * @param bool $flush_cache Clear the query cache afterwards. The daily job clears it once per run instead.
	 * @return int Number of rows written.
	 */
	public static function rebuild( int $event_id, bool $flush_cache = true ): int {
		self::$days_memo = array();
		global $wpdb;
		self::$next_memo = array();
		Fields::reset();

		$table = Installer::occurrences_table();

		// One rebuild of an event at a time, so a save and the daily job can never mix their rows.
		$lock   = 'rebuild_' . $event_id;
		$locked = Lock::take( $lock, 10 );

		// Read the event inside the lock, so the newest saved rule wins.
		Continuation::forget();
		$series = Recurrence::expand_series( $event_id );
		$rows   = $series['rows'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'event_id' => $event_id ), array( '%d' ) );

		// Rows of a one-date edit are marked, with the series they came from, so lists can tell them apart.
		$series_id = Series::series_of( $event_id );

		$written = 0;
		foreach ( array_chunk( $rows, self::INSERT_CHUNK ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $row ) {
				$values[] = $wpdb->prepare(
					'(%d, %s, %s, %s, %s, %d, %d, %d)',
					$event_id,
					$row['start_utc'],
					$row['end_utc'],
					$row['start_local'],
					$row['end_local'],
					$row['all_day'],
					$series_id ? 1 : 0,
					$series_id
				);
			}
			// IGNORE: if two saves of the same event overlap, the unique key keeps one copy of each date.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every value is prepared above; the table name is ours.
			$written += (int) $wpdb->query( "INSERT IGNORE INTO {$table} (event_id, start_utc, end_utc, start_local, end_local, all_day, is_override, override_post_id) VALUES " . implode( ', ', $values ) );
		}

		if ( null !== $series['filled_until'] ) {
			update_post_meta( $event_id, self::FILLED_UNTIL_META, $series['filled_until'] );
		} else {
			delete_post_meta( $event_id, self::FILLED_UNTIL_META );
		}

		if ( $locked ) {
			Lock::release( $lock );
		}

		if ( $flush_cache ) {
			self::flush_cache();
		}
		return $written;
	}

	/**
	 * Deletes every row for one event.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function delete_for_event( int $event_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( Installer::occurrences_table(), array( 'event_id' => $event_id ), array( '%d' ) );
		self::$next_memo = array();
		self::$days_memo = array();
		Fields::reset();
		self::flush_cache();
	}

	/**
	 * Background job: works through waiting events in batches for up to
	 * RUN_SECONDS, so a big site catches up after a time zone change in a few
	 * runs instead of one batch a minute.
	 *
	 * @return int Number of events rebuilt.
	 */
	public static function run_background(): int {
		$start = microtime( true );
		$done  = 0;
		do {
			$count = self::extend_open_series();
			$done += $count;
		} while ( self::BATCH === $count && microtime( true ) - $start < self::RUN_SECONDS );
		return $done;
	}

	/**
	 * Daily job: tops up open-ended series whose dates are running out.
	 *
	 * Handles BATCH series per run, the ones closest to running out first. When
	 * more are waiting, it schedules a one-time follow-up run a minute later
	 * instead of running long.
	 *
	 * @return int Number of series topped up.
	 */
	public static function extend_open_series(): int {
		$threshold = Clock::now()->modify( self::TOP_UP_BEFORE )->format( Meta::DATETIME_FORMAT );

		$ids = get_posts(
			array(
				'post_type'      => PostTypes::EVENT,
				// Drafts and scheduled events too: the admin list shows their dates.
				'post_status'    => 'any',
				'posts_per_page' => self::BATCH + 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::FILLED_UNTIL_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- cron only, never on the front end.
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron only, never on the front end.
				'meta_query'     => array(
					array(
						'key'     => self::FILLED_UNTIL_META,
						'value'   => $threshold,
						'compare' => '<',
						'type'    => 'DATETIME',
					),
				),
			)
		);

		$more = count( $ids ) > self::BATCH;
		$ids  = array_slice( $ids, 0, self::BATCH );
		foreach ( $ids as $id ) {
			self::rebuild( (int) $id, false );
		}
		if ( $ids ) {
			self::flush_cache();
		}
		if ( $more && ! wp_next_scheduled( self::CRON_MORE_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_MORE_HOOK );
		}
		return count( $ids );
	}

	/**
	 * Marks every event for a rebuild by the background job and starts it.
	 *
	 * Used after a schema upgrade. The job works through the events BATCH at a
	 * time, so a big site is never rebuilt in a single request.
	 */
	public static function queue_full_rebuild(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off upgrade step.
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::FILLED_UNTIL_META ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT ID, %s, %s FROM {$wpdb->posts}
				WHERE post_type = %s AND post_status NOT IN ('trash', 'auto-draft', 'inherit')",
				self::FILLED_UNTIL_META,
				self::REBUILD_PENDING,
				PostTypes::EVENT
			)
		);
		wp_cache_flush_group( 'post_meta' );

		if ( ! wp_next_scheduled( self::CRON_MORE_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_MORE_HOOK );
		}
	}

	/**
	 * Published occurrences that overlap a UTC range, joined with their event.
	 * Protected events and events hidden from lists are left out.
	 *
	 * @param string               $start_utc Range start, Y-m-d H:i:s UTC.
	 * @param string               $end_utc   Range end, Y-m-d H:i:s UTC.
	 * @param array<string, mixed> $args {
	 *     Optional filters.
	 *
	 *     @type int[]                 $categories Category term IDs.
	 *     @type int[]                 $event_series Event series term IDs; an event in any of them matches.
	 *     @type int                   $venue      Venue post ID.
	 *     @type int                   $organizer  Organizer post ID.
	 *     @type string                $search     Words the event's title or description, or its published venue's name or city, must contain.
	 *     @type string                $keyword    The same match, set by the calendar's owner; applies together with $search.
	 *     @type array<string, string> $meta       Event meta key => exact value, all of which must match.
	 *     @type string                $from_day   Only dates that are on this day (Y-m-d) or later, by their own local days.
	 *     @type string                $ended_by   Only dates that were over by this moment (Y-m-d H:i:s UTC), latest first.
	 *     @type int[]                 $weekdays   Only dates that begin on one of these days, 0 (Sunday) to 6, by their own local start.
	 *     @type array<int, string[]>  $times      Only dates that begin in one of these [from, to) pairs of H:i, by their own local start.
	 *                                             A pair may run past midnight. All-day dates have no time, so none of them matches.
	 *     @type bool|null             $all_day    True for all-day dates only, false for dates with a time only.
	 *     @type bool                  $once       Only the first date of each event within the range, default false.
	 *     @type int                   $limit      Max rows, default 500.
	 *     @type int                   $offset     Rows to skip.
	 * }
	 * @return array<int, object> Rows with id, event_id, start_utc, end_utc, start_local, end_local, all_day, post_title.
	 */
	public static function between( string $start_utc, string $end_utc, array $args = array() ): array {
		global $wpdb;

		$args = self::query_args( $args, $start_utc, $end_utc, 'between' );
		// Visitors can search for anything: their results never fill the options table.
		$store = '' === $args['search'];

		$cache_key = 'occ_' . md5( wp_json_encode( array( $start_utc, $end_utc, $args ) ) ) . '_' . self::cache_version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false === $cached && $store ) {
			$cached = get_transient( 'datelark_' . $cache_key );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$table             = Installer::occurrences_table();
		[ $joins, $where ] = self::range_clauses( $start_utc, $end_utc, $args );
		if ( $args['once'] ) {
			$joins .= self::first_dates_join( $start_utc, $end_utc, $args );
		}

		$sql = "SELECT DISTINCT o.id, o.event_id, o.start_utc, o.end_utc, o.start_local, o.end_local, o.all_day, p.post_title
			FROM {$table} o
			INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id
			{$joins}
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY ' . ( '' !== $args['ended_by'] ? 'o.start_utc DESC, o.id DESC' : 'o.start_utc ASC, o.id ASC' ) . '
			LIMIT ' . absint( $args['limit'] ) . ' OFFSET ' . absint( $args['offset'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every value above is prepared or cast.
		$rows = (array) $wpdb->get_results( $sql );

		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		if ( $store ) {
			set_transient( 'datelark_' . $cache_key, $rows, HOUR_IN_SECONDS );
		}

		return $rows;
	}

	/**
	 * How many published occurrences overlap a UTC range, with the same
	 * filters as between(); with "once", how many events have one.
	 *
	 * @param string               $start_utc Range start, Y-m-d H:i:s UTC.
	 * @param string               $end_utc   Range end, Y-m-d H:i:s UTC.
	 * @param array<string, mixed> $args      Filters: categories, event_series, venue, organizer, search, keyword, meta, ended_by, weekdays, times, all_day, once.
	 */
	public static function count_between( string $start_utc, string $end_utc, array $args = array() ): int {
		global $wpdb;
		$args = self::query_args( $args, $start_utc, $end_utc, 'count' );
		unset( $args['limit'], $args['offset'] );
		$store = '' === $args['search']; // As in between().

		$cache_key = 'cnt_' . md5( wp_json_encode( array( $start_utc, $end_utc, $args ) ) ) . '_' . self::cache_version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false === $cached && $store ) {
			$cached = get_transient( 'datelark_' . $cache_key );
		}
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$table             = Installer::occurrences_table();
		[ $joins, $where ] = self::range_clauses( $start_utc, $end_utc, $args );
		$counted           = $args['once'] ? 'o.event_id' : 'o.id';
		$sql               = "SELECT COUNT(DISTINCT {$counted}) FROM {$table} o INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id {$joins} WHERE " . implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every value is prepared or cast in range_clauses().
		$count = (int) $wpdb->get_var( $sql );

		wp_cache_set( $cache_key, $count, self::CACHE_GROUP, HOUR_IN_SECONDS );
		if ( $store ) {
			set_transient( 'datelark_' . $cache_key, $count, HOUR_IN_SECONDS );
		}
		return $count;
	}

	/**
	 * Fills in default query arguments, lets add-ons change them, and cleans
	 * the result, so a filter can never break the query.
	 *
	 * @param array<string, mixed> $args      Arguments as given.
	 * @param string               $start_utc Range start.
	 * @param string               $end_utc   Range end.
	 * @param string               $context   "between" or "count".
	 * @return array<string, mixed>
	 */
	private static function query_args( array $args, string $start_utc, string $end_utc, string $context ): array {
		$defaults = array(
			'categories'   => array(),
			'event_series' => array(),
			'venue'        => 0,
			'organizer'    => 0,
			'search'       => '',
			'keyword'      => '',
			'meta'         => array(),
			'from_utc'     => '',
			'to_utc'       => '',
			'from_day'     => '',
			'ended_by'     => '',
			'weekdays'     => array(),
			'times'        => array(),
			'all_day'      => null,
			'once'         => false,
			'limit'        => 500,
			'offset'       => 0,
		);

		/**
		 * Filters the arguments of an occurrence query, before it runs and
		 * before its cache key is made. Used by the calendar and list blocks
		 * and by the datelark/v1/occurrences REST route.
		 *
		 * @param array<string, mixed> $args      Arguments: categories, event_series, venue, organizer, search, keyword, meta, from_utc, to_utc, from_day, ended_by, weekdays, times, all_day, once, limit, offset.
		 * @param string               $start_utc Range start, Y-m-d H:i:s UTC.
		 * @param string               $end_utc   Range end, Y-m-d H:i:s UTC.
		 * @param string               $context   "between" for rows, "count" for a count.
		 */
		$args = apply_filters( 'datelark_occurrence_query_args', wp_parse_args( $args, $defaults ), $start_utc, $end_utc, $context );
		$args = wp_parse_args( is_array( $args ) ? $args : array(), $defaults );

		$meta = array();
		foreach ( is_array( $args['meta'] ) ? $args['meta'] : array() as $key => $value ) {
			$key = is_string( $key ) ? sanitize_key( $key ) : '';
			if ( '' !== $key && is_scalar( $value ) ) {
				$meta[ $key ] = (string) $value;
			}
		}
		ksort( $meta );

		// Narrower bounds, Y-m-d H:i:s UTC; anything else is dropped.
		$bound = static function ( $value ): string {
			return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ? $value : '';
		};

		$words = static function ( $value ): string {
			return is_scalar( $value ) ? trim( mb_substr( sanitize_text_field( (string) $value ), 0, 100 ) ) : '';
		};

		return array(
			'categories'   => array_values( array_filter( array_map( 'absint', (array) $args['categories'] ) ) ),
			'event_series' => array_values( array_filter( array_map( 'absint', (array) $args['event_series'] ) ) ),
			'venue'        => absint( $args['venue'] ),
			'organizer'    => absint( $args['organizer'] ),
			'search'       => $words( $args['search'] ),
			'keyword'      => $words( $args['keyword'] ),
			'meta'         => $meta,
			'from_utc'     => $bound( $args['from_utc'] ),
			'to_utc'       => $bound( $args['to_utc'] ),
			'from_day'     => is_string( $args['from_day'] ) && Permalinks::is_day( $args['from_day'] ) ? $args['from_day'] : '',
			'ended_by'     => $bound( $args['ended_by'] ),
			'weekdays'     => self::weekdays( $args['weekdays'] ),
			'times'        => self::times( $args['times'] ),
			'all_day'      => null === $args['all_day'] ? null : (bool) $args['all_day'],
			'once'         => (bool) $args['once'],
			'limit'        => absint( $args['limit'] ),
			'offset'       => absint( $args['offset'] ),
		);
	}

	/**
	 * Days of the week, 0 (Sunday) to 6, sorted, without anything else.
	 *
	 * @param mixed $value Days.
	 * @return int[]
	 */
	private static function weekdays( $value ): array {
		$days = array();
		foreach ( is_array( $value ) ? $value : array() as $day ) {
			if ( is_numeric( $day ) && in_array( (int) $day, range( 0, 6 ), true ) ) {
				$days[] = (int) $day;
			}
		}
		$days = array_values( array_unique( $days ) );
		sort( $days );
		return $days;
	}

	/**
	 * Pairs of times, H:i, without those that are not times or hold none.
	 *
	 * @param mixed $value Pairs: from, and up to but not including.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function times( $value ): array {
		$pairs = array();
		foreach ( is_array( $value ) ? $value : array() as $pair ) {
			$pair = is_array( $pair ) ? array_values( $pair ) : array();
			if ( 2 !== count( $pair ) || $pair[0] === $pair[1] ) {
				continue;
			}
			$valid = array_filter( $pair, static fn( $time ): bool => is_string( $time ) && 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/D', $time ) );
			if ( 2 === count( $valid ) ) {
				$pairs[] = array( $pair[0], $pair[1] );
			}
		}
		return $pairs;
	}

	/**
	 * SQL conditions on the event (posts table alias "p") that every public list
	 * shares. A password-protected event is left out of every calendar and feed,
	 * whoever is looking (see Visibility::is_public()). So is an event its owner
	 * hides from lists (see Hidden).
	 *
	 * @return string[] Prepared conditions.
	 */
	private static function public_clauses(): array {
		global $wpdb;
		return array(
			"p.post_status = 'publish'",
			"p.post_password = ''",
			$wpdb->prepare( "NOT EXISTS (SELECT 1 FROM %i h WHERE h.post_id = p.ID AND h.meta_key = %s AND h.meta_value = '1')", $wpdb->postmeta, Hidden::META ),
		);
	}

	/**
	 * The range after from_utc and to_utc, which only ever narrow it.
	 *
	 * @param string               $start_utc Range start.
	 * @param string               $end_utc   Range end.
	 * @param array<string, mixed> $args      Filters.
	 * @return array{0: string, 1: string}
	 */
	private static function narrowed( string $start_utc, string $end_utc, array $args ): array {
		return array(
			max( $start_utc, $args['from_utc'] ?? '' ),
			'' !== ( $args['to_utc'] ?? '' ) ? min( $end_utc, $args['to_utc'] ) : $end_utc,
		);
	}

	/**
	 * Conditions on a date itself, whatever its event.
	 *
	 * @param array<string, mixed> $args  Filters, cleaned.
	 * @param string               $alias Alias of the occurrences table.
	 * @return string[] Prepared conditions.
	 */
	private static function date_clauses( array $args, string $alias ): array {
		global $wpdb;
		$where = array();
		if ( '' !== $args['from_day'] ) {
			// As in Details::span(): a date that ends at midnight is not on the day that begins then.
			$midnight = $args['from_day'] . ' 00:00:00';
			$where[]  = $wpdb->prepare( '( %i.start_local >= %s OR %i.end_local > %s )', $alias, $midnight, $alias, $midnight );
		}
		if ( '' !== $args['ended_by'] ) {
			$where[] = $wpdb->prepare( '%i.end_utc < %s', $alias, $args['ended_by'] );
		}
		if ( $args['weekdays'] ) {
			// MySQL counts from 1, Sunday.
			$where[] = $wpdb->prepare( 'DAYOFWEEK( %i.start_local ) IN (', $alias ) . implode( ',', array_map( static fn( int $day ): int => $day + 1, $args['weekdays'] ) ) . ')';
		}
		if ( $args['times'] ) {
			$ranges = array();
			foreach ( $args['times'] as [ $from, $to ] ) {
				$ranges[] = $from < $to
					? $wpdb->prepare( '( TIME( %i.start_local ) >= %s AND TIME( %i.start_local ) < %s )', $alias, $from . ':00', $alias, $to . ':00' )
					: $wpdb->prepare( '( TIME( %i.start_local ) >= %s OR TIME( %i.start_local ) < %s )', $alias, $from . ':00', $alias, $to . ':00' );
			}
			$where[] = $wpdb->prepare( '%i.all_day = 0', $alias );
			$where[] = '( ' . implode( ' OR ', $ranges ) . ' )';
		}
		if ( null !== $args['all_day'] ) {
			$where[] = $wpdb->prepare( '%i.all_day = %d', $alias, (int) $args['all_day'] );
		}
		return $where;
	}

	/**
	 * A join that keeps only the first date of each event in the range; the
	 * last one when only dates that are over are asked for, latest first.
	 *
	 * The first dates are found in one pass over the range and then joined. A
	 * lookup per row would read a long series over and over. The conditions on
	 * dates are used here too, so it is the first date that matches them. Every
	 * other filter is about the event and does not change which date that is.
	 *
	 * @param string               $start_utc Range start.
	 * @param string               $end_utc   Range end.
	 * @param array<string, mixed> $args      Filters.
	 */
	private static function first_dates_join( string $start_utc, string $end_utc, array $args ): string {
		global $wpdb;
		[ $start_utc, $end_utc ] = self::narrowed( $start_utc, $end_utc, $args );
		$pick                    = '' !== $args['ended_by'] ? 'MAX' : 'MIN';
		$where                   = array_merge( array( $wpdb->prepare( 'd.start_utc < %s AND d.end_utc >= %s', $end_utc, $start_utc ) ), self::date_clauses( $args, 'd' ) );
		return $wpdb->prepare( " INNER JOIN ( SELECT d.event_id, {$pick}(d.start_utc) AS start_utc FROM %i d WHERE ", Installer::occurrences_table() ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one of two words written here.
			. implode( ' AND ', $where ) . ' GROUP BY d.event_id ) f ON f.event_id = o.event_id AND f.start_utc = o.start_utc';
	}

	/**
	 * Joins and conditions shared by between() and count_between().
	 *
	 * @param string               $start_utc Range start.
	 * @param string               $end_utc   Range end.
	 * @param array<string, mixed> $args      Filters.
	 * @return array{0: string, 1: string[]}
	 */
	private static function range_clauses( string $start_utc, string $end_utc, array $args ): array {
		global $wpdb;
		[ $start_utc, $end_utc ] = self::narrowed( $start_utc, $end_utc, $args );

		$joins = '';
		$where = array_merge(
			self::public_clauses(),
			array(
				$wpdb->prepare( 'o.start_utc < %s', $end_utc ),
				$wpdb->prepare( 'o.end_utc >= %s', $start_utc ),
			)
		);
		$where = array_merge( $where, self::date_clauses( $args, 'o' ) );

		$categories = array_filter( array_map( 'absint', (array) $args['categories'] ) );
		if ( $categories ) {
			$joins  .= " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id";
			$where[] = $wpdb->prepare( 'tt.taxonomy = %s', PostTypes::CATEGORY );
			$where[] = 'tt.term_id IN (' . implode( ',', $categories ) . ')';
		}

		if ( $args['event_series'] ) {
			// EXISTS, not a join, so an event in two of them never comes back twice.
			$where[] = $wpdb->prepare( "EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} er INNER JOIN {$wpdb->term_taxonomy} et ON et.term_taxonomy_id = er.term_taxonomy_id WHERE er.object_id = p.ID AND et.taxonomy = %s AND et.term_id IN (" . implode( ',', array_map( 'absint', $args['event_series'] ) ) . ') )', PostTypes::EVENT_SERIES ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the IDs are whole numbers.
		}

		$venue = absint( $args['venue'] );
		if ( $venue ) {
			$joins  .= " INNER JOIN {$wpdb->postmeta} vm ON vm.post_id = p.ID AND vm.meta_key = '_datelark_venue_id'";
			$where[] = $wpdb->prepare( 'vm.meta_value = %d', $venue );
		}

		if ( $args['organizer'] ) {
			// A join, so MySQL can start from the few events of the organizer. Its key holds each event once.
			$joins .= $wpdb->prepare( ' INNER JOIN %i eo ON eo.organizer_id = %d AND eo.event_id = o.event_id', OrganizerIndex::table(), $args['organizer'] );
		}

		// Plain LIKE on the rows the indexed date range already picked out.
		foreach ( array_filter( array( $args['search'], $args['keyword'] ), 'strlen' ) as $words ) {
			$like = '%' . $wpdb->esc_like( $words ) . '%';
			// EXISTS, not a join, so an event never comes back twice. The cast lets
			// MySQL look the venue up by its key.
			$where[] = $wpdb->prepare(
				"( p.post_title LIKE %s OR p.post_content LIKE %s OR EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} sm
					INNER JOIN {$wpdb->posts} sv ON sv.ID = CAST( sm.meta_value AS UNSIGNED ) AND sv.post_type = %s AND sv.post_status = 'publish'
					LEFT JOIN {$wpdb->postmeta} sc ON sc.post_id = sv.ID AND sc.meta_key = '_datelark_city'
					WHERE sm.post_id = p.ID AND sm.meta_key = '_datelark_venue_id' AND ( sv.post_title LIKE %s OR sc.meta_value LIKE %s )
				) )",
				$like,
				$like,
				PostTypes::VENUE,
				$like,
				$like
			);
		}

		foreach ( array_keys( $args['meta'] ) as $i => $key ) {
			$value   = $args['meta'][ $key ];
			$alias   = 'qm' . $i;
			$joins  .= $wpdb->prepare( ' INNER JOIN %i AS %i ON %i.post_id = p.ID AND %i.meta_key = %s', $wpdb->postmeta, $alias, $alias, $alias, $key );
			$where[] = $wpdb->prepare( '%i.meta_value = %s', $alias, $value );
		}
		return array( $joins, $where );
	}

	/**
	 * The event's next occurrence that has not ended, or its last one if all have ended.
	 *
	 * @param int $event_id Event post ID.
	 * @return object|null Row with start_utc, end_utc, start_local, end_local and is_past, or null if the event has no dates.
	 */
	public static function next_or_last( int $event_id ): ?object {
		global $wpdb;
		$table = Installer::occurrences_table();
		$now   = Clock::now()->format( Meta::DATETIME_FORMAT );

		// A page can ask for the same event many times (details block, bound
		// blocks); answer each event once per request and clock reading.
		$memo_key = get_current_blog_id() . '|' . $event_id . '|' . $now . '|' . self::cache_version();
		if ( array_key_exists( $memo_key, self::$next_memo ) ) {
			return self::$next_memo[ $memo_key ] ? clone self::$next_memo[ $memo_key ] : null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed row by (event_id, start_utc); the answer moves with the clock, so it is not cached. The table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT start_utc, end_utc, start_local, end_local, all_day, 0 AS is_past FROM %i WHERE event_id = %d AND end_utc >= %s ORDER BY start_utc ASC LIMIT 1', $table, $event_id, $now ) );
		if ( ! $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed row; see above. The table name is ours.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT start_utc, end_utc, start_local, end_local, all_day, 1 AS is_past FROM %i WHERE event_id = %d ORDER BY start_utc DESC LIMIT 1', $table, $event_id ) );
		}
		if ( $row ) {
			$row->is_past = (bool) (int) $row->is_past;
		}
		self::$next_memo[ $memo_key ] = $row ? $row : null;
		return $row ? clone $row : null;
	}

	/**
	 * The dates of other events right before and right after one date, among
	 * published events without a password that are not hidden from lists.
	 *
	 * Dates are ordered by start, then event ID, so events that start together
	 * are neither skipped nor repeated. Kept in the object cache only: one
	 * transient per event page would fill the options table.
	 *
	 * @param int    $event_id  Event post ID, left out of the answer.
	 * @param string $start_utc Start of the date, Y-m-d H:i:s UTC.
	 * @return array{previous: ?object, next: ?object} Rows with event_id, start_utc, end_utc, start_local, end_local and all_day.
	 */
	public static function neighbours( int $event_id, string $start_utc ): array {
		$cache_key = 'near_' . $event_id . '_' . md5( $start_utc ) . '_' . self::cache_version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rows = array(
			'previous' => self::neighbour( $event_id, $start_utc, false ),
			'next'     => self::neighbour( $event_id, $start_utc, true ),
		);
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * The nearest date of another event on one side of a date.
	 *
	 * Three small lookups on the start_utc index instead of one query that sorts
	 * by start and event ID: that one sorts every later date, or makes MySQL and
	 * MariaDB pick another index and read most of the table (measured with
	 * 30,000 dates). The index is named in the middle one, because MySQL 8 would
	 * otherwise walk it from its far end instead of from this date.
	 *
	 * @param int    $event_id  Event post ID.
	 * @param string $start_utc Start of the date, Y-m-d H:i:s UTC.
	 * @param bool   $after     True for the next one, false for the previous one.
	 */
	private static function neighbour( int $event_id, string $start_utc, bool $after ): ?object {
		global $wpdb;
		// Events that start at the same moment come first, in the order of their IDs.
		$row = self::first_at( $start_utc, $event_id, $after, true );
		if ( $row ) {
			return $row;
		}
		$compare = $after ? '>' : '<';
		$order   = $after ? 'ASC' : 'DESC';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- cached in neighbours(); the parts are fixed words (< or >, ASC or DESC) and prepared conditions.
		$nearest = $wpdb->get_var( $wpdb->prepare( "SELECT o.start_utc FROM %i o FORCE INDEX (start_utc) WHERE o.start_utc {$compare} %s AND ", Installer::occurrences_table(), $start_utc ) . self::other_public_event( $event_id ) . " ORDER BY o.start_utc {$order} LIMIT 1" );
		return $nearest ? self::first_at( (string) $nearest, $event_id, $after, false ) : null;
	}

	/**
	 * The first date of another event among those with one start: the lowest
	 * event ID going forward, the highest going back.
	 *
	 * @param string $start_utc Start, Y-m-d H:i:s UTC.
	 * @param int    $event_id  Event post ID, left out.
	 * @param bool   $after     Going forward.
	 * @param bool   $beyond    Only events after this one (or before it, going back).
	 */
	private static function first_at( string $start_utc, int $event_id, bool $after, bool $beyond ): ?object {
		global $wpdb;
		$compare = $after ? '>' : '<';
		$order   = $after ? 'ASC' : 'DESC';
		$side    = $beyond ? $wpdb->prepare( "o.event_id {$compare} %d AND ", $event_id ) : ''; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- "<" or ">".
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- cached in neighbours(); the parts are fixed words (< or >, ASC or DESC) and prepared conditions.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT o.event_id, o.start_utc, o.end_utc, o.start_local, o.end_local, o.all_day FROM %i o WHERE o.start_utc = %s AND ', Installer::occurrences_table(), $start_utc ) . $side . self::other_public_event( $event_id ) . " ORDER BY o.event_id {$order} LIMIT 1" );
		return $row ? $row : null;
	}

	/**
	 * SQL condition: the date (alias "o") belongs to another event that is in the
	 * public lists. A count, not a join: a join lets the database start from the
	 * posts table and read every date of every event.
	 *
	 * @param int $event_id Event post ID, left out.
	 */
	private static function other_public_event( int $event_id ): string {
		global $wpdb;
		return $wpdb->prepare( '( SELECT COUNT(*) FROM %i p WHERE p.ID = o.event_id AND p.ID <> %d AND ', $wpdb->posts, $event_id ) . implode( ' AND ', self::public_clauses() ) . ' ) = 1';
	}

	/**
	 * The event's occurrence that starts on a local day, or null. The first one
	 * when several do: see all_on_day().
	 *
	 * Uses the unique (event_id, start_local) key.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Local day, Y-m-d.
	 * @return object|null Row with start_utc, end_utc, start_local, end_local and all_day.
	 */
	public static function on_day( int $event_id, string $day ): ?object {
		global $wpdb;
		$next = gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC +1 day' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed lookup per date page; the table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT start_utc, end_utc, start_local, end_local, all_day FROM %i WHERE event_id = %d AND start_local >= %s AND start_local < %s ORDER BY start_local ASC LIMIT 1', Installer::occurrences_table(), $event_id, $day . ' 00:00:00', $next . ' 00:00:00' ) );
		return $row ? $row : null;
	}

	/**
	 * Every occurrence of an event that starts on a local day, in order.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Local day, Y-m-d.
	 * @return object[] Rows as in on_day().
	 */
	public static function all_on_day( int $event_id, string $day ): array {
		global $wpdb;
		$next = gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC +1 day' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed lookup, for an address with a time; the table name is ours.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT start_utc, end_utc, start_local, end_local, all_day FROM %i WHERE event_id = %d AND start_local >= %s AND start_local < %s ORDER BY start_local ASC', Installer::occurrences_table(), $event_id, $day . ' 00:00:00', $next . ' 00:00:00' ) );
	}

	/**
	 * The event's occurrence that starts at one time of a local day, or null.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Local day, Y-m-d.
	 * @param string $time     Local time as in addresses, H-i.
	 * @return object|null Row as in on_day().
	 */
	public static function at( int $event_id, string $day, string $time ): ?object {
		foreach ( self::all_on_day( $event_id, $day ) as $row ) {
			if ( self::address_time( $row->start_local ) === $time ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * The time of a local start as written in addresses: 13-30.
	 *
	 * @param string $start_local Local start, Y-m-d H:i:s.
	 */
	public static function address_time( string $start_local ): string {
		return str_replace( ':', '-', substr( $start_local, 11, 5 ) );
	}

	/**
	 * The local days on which an event starts more than once, with their starts
	 * in order. Every link to a date asks this, so events that cannot have such
	 * a day are answered without a query: a rule gives one start a day, and only
	 * an extra date (or an add-on's filter) can bring another.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<string, string[]> Day (Y-m-d) => local starts.
	 */
	public static function shared_days( int $event_id ): array {
		global $wpdb;
		$rule   = (string) get_post_meta( $event_id, '_datelark_rrule', true );
		$starts = array_filter( (array) get_post_meta( $event_id, '_datelark_rdates', true ), 'is_string' );
		if ( '' !== $rule ) {
			if ( ! $starts && ! has_filter( 'datelark_expand_rrule' ) ) {
				return array();
			}
		} else {
			$starts[] = (string) get_post_meta( $event_id, '_datelark_start', true );
			$days     = array_map( static fn( string $start ): string => substr( $start, 0, 10 ), $starts );
			if ( count( array_unique( $days ) ) === count( $days ) ) {
				return array();
			}
		}

		$memo_key = get_current_blog_id() . '|' . $event_id;
		if ( ! isset( self::$days_memo[ $memo_key ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed lookup, kept for the request; the table name is ours.
			$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT start_local FROM %i WHERE event_id = %d ORDER BY start_local ASC', Installer::occurrences_table(), $event_id ) );
			$days = array();
			foreach ( $rows as $start ) {
				$days[ substr( (string) $start, 0, 10 ) ][] = (string) $start;
			}
			self::$days_memo[ $memo_key ] = array_filter( $days, static fn( array $on_day ): bool => count( $on_day ) > 1 );
		}
		return self::$days_memo[ $memo_key ];
	}

	/**
	 * The first and last local start stored for an event, or null when it has no rows.
	 *
	 * @param int $event_id Event post ID.
	 * @return array{0: string, 1: string}|null
	 */
	public static function local_range( int $event_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- only for a dated address with no row; the table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT MIN(start_local) AS first_start, MAX(start_local) AS last_start FROM %i WHERE event_id = %d', Installer::occurrences_table(), $event_id ) );
		if ( ! $row || null === $row->first_start ) {
			return null;
		}
		return array( (string) $row->first_start, (string) $row->last_start );
	}

	/**
	 * Published event IDs for the events lists, in list order, without events hidden from lists.
	 *
	 * Upcoming: events with a date that has not ended, soonest next date first.
	 * Past: events whose dates have all ended, most recently ended first.
	 * "Now" is rounded down to the hour so the cached list is reused; the cache
	 * version changes whenever an event is saved, so new events show at once.
	 *
	 * @param bool $past Past events instead of upcoming ones.
	 * @return int[]
	 */
	public static function list_event_ids( bool $past ): array {
		global $wpdb;

		$now       = Clock::now()->format( 'Y-m-d H:00:00' );
		$cache_key = 'ids_' . ( $past ? 'past' : 'next' ) . '_' . md5( $now ) . '_' . self::cache_version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false === $cached ) {
			$cached = get_transient( 'datelark_' . $cache_key );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$table = Installer::occurrences_table();
		if ( $past ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached below; the table name is ours.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT o.event_id FROM %i o INNER JOIN %i p ON p.ID = o.event_id AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS (SELECT 1 FROM %i h WHERE h.post_id = p.ID AND h.meta_key = %s AND h.meta_value = '1') GROUP BY o.event_id HAVING MAX(o.end_utc) < %s ORDER BY MAX(o.end_utc) DESC, o.event_id DESC", $table, $wpdb->posts, $wpdb->postmeta, Hidden::META, $now ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached below; the table name is ours.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT o.event_id FROM %i o INNER JOIN %i p ON p.ID = o.event_id AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS (SELECT 1 FROM %i h WHERE h.post_id = p.ID AND h.meta_key = %s AND h.meta_value = '1') WHERE o.end_utc >= %s GROUP BY o.event_id ORDER BY MIN(o.start_utc) ASC, o.event_id ASC", $table, $wpdb->posts, $wpdb->postmeta, Hidden::META, $now ) );
		}
		$ids = array_map( 'intval', (array) $ids );

		wp_cache_set( $cache_key, $ids, self::CACHE_GROUP, HOUR_IN_SECONDS );
		set_transient( 'datelark_' . $cache_key, $ids, HOUR_IN_SECONDS );
		return $ids;
	}

	/**
	 * The venues or organizers that have events in the next two years, among the
	 * events in public lists.
	 *
	 * @param string $what "venue" or "organizer".
	 * @return int[]
	 */
	public static function upcoming_contacts( string $what ): array {
		global $wpdb;
		$now       = Clock::now();
		$from      = $now->format( 'Y-m-d H:00:00' );
		$cache_key = 'busy_' . $what . '_' . md5( $from ) . '_' . self::cache_version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		[ $id, $join ] = 'venue' === $what
			? array( 'c.meta_value', $wpdb->prepare( "%i c ON c.post_id = p.ID AND c.meta_key = '_datelark_venue_id'", $wpdb->postmeta ) )
			: array( 'c.organizer_id', $wpdb->prepare( '%i c ON c.event_id = p.ID', OrganizerIndex::table() ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- cached below; the parts are fixed words and prepared conditions.
		$ids = $wpdb->get_col( "SELECT DISTINCT {$id} FROM {$wpdb->posts} p INNER JOIN {$join} WHERE p.ID IN (" . $wpdb->prepare( 'SELECT o.event_id FROM %i o WHERE o.end_utc >= %s AND o.start_utc < %s', Installer::occurrences_table(), $from, $now->modify( '+2 years' )->format( 'Y-m-d 00:00:00' ) ) . ') AND ' . implode( ' AND ', self::public_clauses() ) );
		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		wp_cache_set( $cache_key, $ids, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $ids;
	}

	/**
	 * Cache version. Changing it makes every cached query stale at once.
	 */
	public static function cache_version(): string {
		// With the plugin's version, so an update never shows lists made by the old one.
		return get_option( 'datelark_cache_version', '1' ) . '_' . DATELARK_VERSION;
	}

	/**
	 * Invalidates every cached query. Old transients expire on their own.
	 */
	public static function flush_cache(): void {
		self::$next_memo = array();
		self::$days_memo = array();
		Continuation::forget();
		Fields::reset();
		// Autoloaded: every calendar, list and feed reads it.
		update_option( 'datelark_cache_version', (string) microtime( true ), true );
	}
}
