<?php
/**
 * Featured events: the "Featured event" setting, its label in lists and
 * calendars, and the "Featured" mark in the events admin list.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * The featured mark.
 */
final class Featured {

	/**
	 * Boolean event meta, stored as "1" when set.
	 */
	public const META = '_datelark_featured';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'display_post_states', array( self::class, 'post_states' ), 10, 2 );
	}

	/**
	 * Whether an event is featured.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function is( int $event_id ): bool {
		return (bool) get_post_meta( $event_id, self::META, true );
	}

	/**
	 * Query arguments for Occurrences: only featured events.
	 *
	 * @return array<string, string>
	 */
	public static function query_meta(): array {
		return array( self::META => '1' );
	}

	/**
	 * The "Featured" label shown next to a title.
	 *
	 * @param bool $icon A star with the word for screen readers only, for small spaces.
	 * @return string HTML, escaped.
	 */
	public static function label_html( bool $icon = false ): string {
		$word = __( 'Featured', 'datelark' );
		if ( $icon ) {
			return '<span class="datelark-featured is-icon"><span aria-hidden="true">★</span><span class="screen-reader-text">' . esc_html( $word ) . '</span></span>';
		}
		return '<span class="datelark-featured">' . esc_html( $word ) . '</span>';
	}

	/**
	 * Adds "Featured" after the title in the events admin list.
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
			$states['datelark_featured'] = __( 'Featured', 'datelark' );
		}
		return $states;
	}
}
