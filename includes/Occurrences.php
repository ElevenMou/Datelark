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
	 * Registers hooks that keep the table in step with events.
	 */
	public static function hooks(): void {
		// Fires after the post, its terms and its meta are saved, including REST saves from the block editor.
		add_action( 'wp_after_insert_post', array( self::class, 'on_save' ), 10, 2 );
		add_action( 'before_delete_post', array( self::class, 'on_delete' ) );
		add_action( 'datelark_extend_occurrences', array( self::class, 'extend_open_series' ) );
		add_action( 'init', array( self::class, 'schedule_cron' ) );
	}

	/**
	 * Schedules the daily window extension once. Also runs on activation;
	 * the wp_next_scheduled() check stops duplicates. Unscheduled on deactivation.
	 */
	public static function schedule_cron(): void {
		if ( ! wp_next_scheduled( 'datelark_extend_occurrences' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'datelark_extend_occurrences' );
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
	 * @param int $event_id Event post ID.
	 * @return int Number of rows written.
	 */
	public static function rebuild( int $event_id ): int {
		global $wpdb;

		self::delete_for_event( $event_id );

		$rows = Recurrence::expand( $event_id );
		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				Installer::occurrences_table(),
				array(
					'event_id'         => $event_id,
					'start_utc'        => $row['start_utc'],
					'end_utc'          => $row['end_utc'],
					'start_local'      => $row['start_local'],
					'end_local'        => $row['end_local'],
					'is_override'      => 0,
					'override_post_id' => 0,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%d', '%d' )
			);
		}

		self::flush_cache();
		return count( $rows );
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
		self::flush_cache();
	}

	/**
	 * Daily cron: rebuilds open-ended series so the rolling window keeps moving forward.
	 */
	public static function extend_open_series(): void {
		$ids = get_posts(
			array(
				'post_type'      => PostTypes::EVENT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cron only, never on the front end.
				'meta_query'     => array(
					array(
						'key'     => '_datelark_rrule',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			self::rebuild( (int) $id );
		}
	}

	/**
	 * Published occurrences that overlap a UTC range, joined with their event.
	 *
	 * @param string               $start_utc Range start, Y-m-d H:i:s UTC.
	 * @param string               $end_utc   Range end, Y-m-d H:i:s UTC.
	 * @param array<string, mixed> $args {
	 *     Optional filters.
	 *
	 *     @type int[] $categories Category term IDs.
	 *     @type int   $venue      Venue post ID.
	 *     @type int   $limit      Max rows, default 500.
	 *     @type int   $offset     Rows to skip.
	 * }
	 * @return array<int, object> Rows with id, event_id, start_utc, end_utc, start_local, end_local, post_title.
	 */
	public static function between( string $start_utc, string $end_utc, array $args = array() ): array {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'categories' => array(),
				'venue'      => 0,
				'limit'      => 500,
				'offset'     => 0,
			)
		);

		$cache_key = 'occ_' . md5( wp_json_encode( array( $start_utc, $end_utc, $args ) ) ) . '_' . self::cache_version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false === $cached ) {
			$cached = get_transient( 'datelark_' . $cache_key );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$table = Installer::occurrences_table();
		$joins = '';
		$where = array(
			"p.post_status = 'publish'",
			$wpdb->prepare( 'o.start_utc < %s', $end_utc ),
			$wpdb->prepare( 'o.end_utc >= %s', $start_utc ),
		);

		$categories = array_filter( array_map( 'absint', (array) $args['categories'] ) );
		if ( $categories ) {
			$joins  .= " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id";
			$where[] = $wpdb->prepare( 'tt.taxonomy = %s', PostTypes::CATEGORY );
			$where[] = 'tt.term_id IN (' . implode( ',', $categories ) . ')';
		}

		$venue = absint( $args['venue'] );
		if ( $venue ) {
			$joins  .= " INNER JOIN {$wpdb->postmeta} vm ON vm.post_id = p.ID AND vm.meta_key = '_datelark_venue_id'";
			$where[] = $wpdb->prepare( 'vm.meta_value = %d', $venue );
		}

		$sql = "SELECT DISTINCT o.id, o.event_id, o.start_utc, o.end_utc, o.start_local, o.end_local, p.post_title
			FROM {$table} o
			INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id
			{$joins}
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY o.start_utc ASC, o.id ASC
			LIMIT ' . absint( $args['limit'] ) . ' OFFSET ' . absint( $args['offset'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every value above is prepared or cast.
		$rows = (array) $wpdb->get_results( $sql );

		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		set_transient( 'datelark_' . $cache_key, $rows, HOUR_IN_SECONDS );

		return $rows;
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
		$now   = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin screen only; the table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT start_utc, end_utc, start_local, end_local, 0 AS is_past FROM {$table} WHERE event_id = %d AND end_utc >= %s ORDER BY start_utc ASC LIMIT 1", $event_id, $now ) );
		if ( ! $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin screen only; the table name is ours.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT start_utc, end_utc, start_local, end_local, 1 AS is_past FROM {$table} WHERE event_id = %d ORDER BY start_utc DESC LIMIT 1", $event_id ) );
		}
		if ( ! $row ) {
			return null;
		}
		$row->is_past = (bool) (int) $row->is_past;
		return $row;
	}

	/**
	 * Cache version. Changing it makes every cached query stale at once.
	 */
	private static function cache_version(): string {
		return (string) get_option( 'datelark_cache_version', '1' );
	}

	/**
	 * Invalidates every cached query. Old transients expire on their own.
	 */
	public static function flush_cache(): void {
		update_option( 'datelark_cache_version', (string) microtime( true ), false );
	}
}
