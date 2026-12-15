<?php
/**
 * The "Duplicate" action for events.
 *
 * Core WordPress has no duplicate action for posts (the editor's own one
 * exists only in the Gutenberg plugin), so events get their own: a row
 * action on the events list and a button in the editor, both pointing to
 * one nonce-protected admin action.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Copies an event into a new draft.
 */
final class Duplicate {

	/**
	 * Admin action name, as in admin.php?action=datelark_duplicate.
	 */
	public const ACTION = 'datelark_duplicate';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'post_row_actions', array( self::class, 'row_action' ), 10, 2 );
		add_action( 'admin_action_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * The nonce-protected address that duplicates an event, not yet escaped
	 * (wp_nonce_url() would return it HTML-escaped, which breaks it in JavaScript).
	 *
	 * @param int $post_id Event post ID.
	 */
	public static function url( int $post_id ): string {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'post'     => $post_id,
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $post_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether the current user may duplicate an event.
	 *
	 * @param int $post_id Event post ID.
	 */
	public static function can( int $post_id ): bool {
		$type = get_post_type_object( PostTypes::EVENT );
		return PostTypes::EVENT === get_post_type( $post_id )
			&& current_user_can( 'edit_post', $post_id )
			&& $type && current_user_can( $type->cap->create_posts );
	}

	/**
	 * Adds "Duplicate" to the events list row actions.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public static function row_action( array $actions, \WP_Post $post ): array {
		if ( PostTypes::EVENT !== $post->post_type || 'trash' === $post->post_status || ! self::can( $post->ID ) ) {
			return $actions;
		}
		$actions[ self::ACTION ] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( self::url( $post->ID ) ),
			/* translators: %s: event title. */
			esc_attr( sprintf( __( 'Duplicate “%s”', 'datelark' ), get_the_title( $post ) ) ),
			esc_html__( 'Duplicate', 'datelark' )
		);
		return $actions;
	}

	/**
	 * Handles admin.php?action=datelark_duplicate&post=ID and opens the copy.
	 */
	public static function handle(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line.
		check_admin_referer( self::ACTION . '_' . $post_id );

		if ( ! self::can( $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to duplicate this event.', 'datelark' ), '', array( 'response' => 403 ) );
		}

		$copy_id = Series::copy( $post_id, array(), get_current_user_id() );
		if ( is_wp_error( $copy_id ) ) {
			wp_die( esc_html( $copy_id->get_error_message() ), '', array( 'response' => 500 ) );
		}

		wp_safe_redirect( (string) get_edit_post_link( $copy_id, 'raw' ) );
		exit;
	}
}
