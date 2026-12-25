<?php
/**
 * Which events an organizer has, as rows that a query can look up.
 *
 * An event keeps its organizers as one list in its meta, which is how the
 * editor reads and writes them. A list cannot be searched by an index, so this
 * table holds the same thing the other way round: one row for each organizer
 * of an event. It is only a copy: whenever an event's list changes, its rows
 * are written again, and backfill() makes all of them from the lists.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the organizer lookup table in step with the events.
 */
final class OrganizerIndex {

	/**
	 * Event meta with the list of organizer IDs.
	 */
	public const META = '_datelark_organizer_ids';

	/**
	 * Lists read, and rows written, at once.
	 */
	private const CHUNK = 1000;

	/**
	 * Registers hooks. Meta hooks, not the save of an event: imports, restored
	 * revisions and WP-CLI change the list without one.
	 */
	public static function hooks(): void {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $action ) {
			add_action( $action, array( self::class, 'on_meta_change' ), 10, 3 );
		}
		add_action( 'deleted_post', array( self::class, 'on_delete' ), 10, 2 );
	}

	/**
	 * Full name of the table, with the site prefix.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'datelark_event_organizers';
	}

	/**
	 * Writes an event's rows again when its list changed.
	 *
	 * @param int|int[] $meta_id  Meta ID, or IDs when deleted.
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( self::META !== $meta_key || PostTypes::EVENT !== get_post_type( (int) $post_id ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- our own table.
		$wpdb->delete( self::table(), array( 'event_id' => (int) $post_id ), array( '%d' ) );
		self::insert( self::pairs( (int) $post_id, get_post_meta( (int) $post_id, self::META, true ) ) );
		Occurrences::flush_cache();
	}

	/**
	 * Removes the rows of an event deleted for good.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    The deleted post.
	 */
	public static function on_delete( $post_id, $post ): void {
		if ( $post instanceof \WP_Post && PostTypes::EVENT === $post->post_type ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- our own table.
			$wpdb->delete( self::table(), array( 'event_id' => (int) $post_id ), array( '%d' ) );
		}
	}

	/**
	 * Makes every row again from the lists saved with the events. Runs when the
	 * table is created, before post types are registered.
	 */
	public static function backfill(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off upgrade step.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		$after = 0;
		do {
			$lists = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT m.meta_id, m.post_id, m.meta_value FROM {$wpdb->postmeta} m
					INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s
					WHERE m.meta_key = %s AND m.meta_id > %d ORDER BY m.meta_id ASC LIMIT %d",
					PostTypes::EVENT,
					self::META,
					$after,
					self::CHUNK
				)
			);
			$pairs = array();
			foreach ( $lists as $list ) {
				$after = (int) $list->meta_id;
				$pairs = array_merge( $pairs, self::pairs( (int) $list->post_id, maybe_unserialize( $list->meta_value ) ) );
			}
			self::insert( $pairs );
			$full = self::CHUNK === count( $lists );
		} while ( $full );
		// phpcs:enable
	}

	/**
	 * An event's list as rows.
	 *
	 * @param int   $event_id Event post ID.
	 * @param mixed $saved    Saved list.
	 * @return array<int, array{0: int, 1: int}> Organizer ID and event ID.
	 */
	private static function pairs( int $event_id, $saved ): array {
		$ids = array_filter( array_unique( array_map( 'absint', is_array( $saved ) ? array_filter( $saved, 'is_scalar' ) : array() ) ) );
		return array_values( array_map( static fn( int $id ): array => array( $id, $event_id ), $ids ) );
	}

	/**
	 * Writes rows.
	 *
	 * @param array<int, array{0: int, 1: int}> $pairs Organizer ID and event ID.
	 */
	private static function insert( array $pairs ): void {
		global $wpdb;
		foreach ( array_chunk( $pairs, self::CHUNK ) as $chunk ) {
			$values = implode( ', ', array_map( static fn( array $pair ): string => sprintf( '(%d, %d)', $pair[0], $pair[1] ), $chunk ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- whole numbers only. IGNORE: an event has an organizer once.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (organizer_id, event_id) VALUES ', self::table() ) . $values );
		}
	}
}
