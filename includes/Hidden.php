<?php
/**
 * Events hidden from lists: the "Hide from lists" setting and its mark in the
 * events admin list.
 *
 * A hidden event is left out of every calendar, list, archive and feed. Its
 * own page, dated pages, .ics link and Google event data keep working, so
 * this is not a privacy setting: a password is (see Visibility).
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * The "hide from lists" mark.
 */
final class Hidden {

	/**
	 * Boolean event meta, stored as "1" when set.
	 */
	public const META = '_datelark_hidden';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'display_post_states', array( self::class, 'post_states' ), 10, 2 );
		// Saving an event clears the caches already. These cover the meta changing
		// after or without a save: a restored revision, WP-CLI, other plugins.
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $action ) {
			add_action( $action, array( self::class, 'on_meta_change' ), 10, 3 );
		}
	}

	/**
	 * Whether an event is hidden from lists.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function is( int $event_id ): bool {
		return (bool) get_post_meta( $event_id, self::META, true );
	}

	/**
	 * Leaves hidden events out of a WordPress query, for the lists that do not
	 * take their events from Occurrences::list_event_ids().
	 *
	 * @param \WP_Query $query Query, before it runs.
	 */
	public static function leave_out( \WP_Query $query ): void {
		$ours  = array(
			'relation' => 'OR',
			array(
				'key'     => self::META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::META,
				'value'   => '1',
				'compare' => '!=',
			),
		);
		$given = $query->get( 'meta_query' );
		$query->set(
			'meta_query',
			is_array( $given ) && $given ? array(
				'relation' => 'AND',
				$given,
				$ours,
			) : array( $ours )
		);
	}

	/**
	 * Clears cached lists when the mark changes.
	 *
	 * @param int|int[] $meta_id  Meta ID, or IDs when deleted.
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( in_array( $meta_key, array( self::META, '_datelark_status' ), true ) && PostTypes::EVENT === get_post_type( (int) $post_id ) ) {
			Occurrences::flush_cache();
		}
	}

	/**
	 * Adds "Hidden from lists" after the title in the events admin list.
	 *
	 * @param array<string, string> $states Post states.
	 * @param \WP_Post|mixed        $post   Post.
	 * @return array<string, string>
	 */
	public static function post_states( $states, $post ) {
		if ( ! is_array( $states ) || ! $post instanceof \WP_Post || PostTypes::EVENT !== $post->post_type ) {
			return $states;
		}
		if ( self::is( (int) $post->ID ) ) {
			$states['datelark_hidden'] = __( 'Hidden from lists', 'datelark' );
		}
		return $states;
	}
}
