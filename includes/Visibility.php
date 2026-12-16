<?php
/**
 * Which events may appear in public data: feeds, Google event data, the
 * occurrences endpoint and the calendars.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * One answer to "may anyone see this event?", whoever is asking.
 */
final class Visibility {

	/**
	 * Whether an event is public to everyone: an event, published, of a public
	 * type, and without a password. Unlike post_password_required(), the
	 * answer does not change for a visitor who typed the password, so a cached
	 * feed or calendar can never carry a protected event.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function is_public( int $event_id ): bool {
		$post = get_post( $event_id );
		return $post instanceof \WP_Post
			&& PostTypes::EVENT === $post->post_type
			&& 'publish' === $post->post_status
			&& '' === (string) $post->post_password
			&& is_post_publicly_viewable( $post );
	}
}
