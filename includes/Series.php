<?php
/**
 * One-date edits of a repeating event ("Edit only this date") and event copies.
 *
 * A one-date edit is an ordinary event post that remembers the series and the
 * day it came from. It starts as a draft; while it is a draft the series still
 * shows that day. Once it is published, the series drops that day on its next
 * rebuild and the edit takes its place. The link is stored on the edit only,
 * so the series never holds a second copy that could fall out of step.
 *
 *   series (rule) ──detach(day)──> copy (draft, no rule, series_id + series_date)
 *        ^                               │ publish / unpublish / trash / delete
 *        └──── rebuild: drop days of published copies ◄─┘
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Detaches single dates from a series and copies events.
 */
final class Series {

	/**
	 * Meta on a one-date edit: the series it came from.
	 */
	public const SERIES_ID_META = '_datelark_series_id';

	/**
	 * Meta on a one-date edit: the day (Y-m-d) of the series it replaces.
	 */
	public const SERIES_DATE_META = '_datelark_series_date';

	/**
	 * Meta on a one-date edit that was moved to the Trash with its series,
	 * so restoring the series restores it too.
	 */
	public const TRASHED_WITH_META = '_datelark_trashed_with_series';

	/**
	 * Statuses in which a one-date edit replaces its day in the series: only
	 * published, because the calendar shows published events only. A scheduled
	 * or private edit leaves the day on the series until it is published.
	 */
	public const LIVE_STATUSES = array( 'publish' );

	/**
	 * Meta never copied to a duplicate or a one-date edit.
	 */
	private const NOT_COPIED = array(
		Occurrences::FILLED_UNTIL_META,
		self::SERIES_ID_META,
		self::SERIES_DATE_META,
		self::TRASHED_WITH_META,
	);

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'transition_post_status', array( self::class, 'on_status_change' ), 10, 3 );
		add_action( 'before_delete_post', array( self::class, 'on_delete' ), 5 );
		add_action( 'rest_api_init', array( self::class, 'register_rest_field' ) );
		add_filter( 'wp_untrash_post_status', array( self::class, 'untrash_status' ), 10, 3 );
	}

	/**
	 * An edit restored together with its series gets back the status it had,
	 * instead of WordPress's default "draft", so restoring a series never
	 * quietly undoes its edited dates.
	 *
	 * @param string $new_status      Status WordPress would restore.
	 * @param int    $post_id         Post ID.
	 * @param string $previous_status Status before the Trash.
	 */
	public static function untrash_status( string $new_status, int $post_id, string $previous_status ): string {
		if ( get_post_meta( $post_id, self::TRASHED_WITH_META, true ) && '' !== $previous_status ) {
			return $previous_status;
		}
		return $new_status;
	}

	/**
	 * The series an event is a one-date edit of, or 0.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function series_of( int $event_id ): int {
		return (int) get_post_meta( $event_id, self::SERIES_ID_META, true );
	}

	/**
	 * One-date edits of a series.
	 *
	 * @param int      $series_id Series post ID.
	 * @param string[] $statuses  Post statuses to include.
	 * @return int[] Post IDs.
	 */
	public static function edits( int $series_id, array $statuses ): array {
		if ( $series_id <= 0 ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'        => PostTypes::EVENT,
				'post_status'      => $statuses,
				'posts_per_page'   => Recurrence::MAX_ROWS,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'meta_key'         => self::SERIES_ID_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- runs on save and in the editor, never on the front end.
				'meta_value'       => (string) $series_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			)
		);
		$ids = array_map( 'intval', $ids );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
		}
		return $ids;
	}

	/**
	 * Days (Y-m-d) of a series that have a published one-date edit.
	 *
	 * @param int $series_id Series post ID.
	 * @return string[] Days.
	 */
	public static function detached_dates( int $series_id ): array {
		if ( self::series_of( $series_id ) ) {
			return array(); // A one-date edit has no edits of its own.
		}
		$days = array();
		foreach ( self::edits( $series_id, self::LIVE_STATUSES ) as $id ) {
			$day = (string) get_post_meta( $id, self::SERIES_DATE_META, true );
			if ( '' !== $day ) {
				$days[] = $day;
			}
		}
		return $days;
	}

	/**
	 * Creates the one-date edit for a day of a series, or returns the one that exists.
	 *
	 * @param int    $series_id Series post ID.
	 * @param string $day       Day of the series, Y-m-d.
	 * @return int|\WP_Error New or existing edit's post ID.
	 */
	public static function detach( int $series_id, string $day ) {
		global $wpdb;

		if ( PostTypes::EVENT !== get_post_type( $series_id ) || self::series_of( $series_id ) || '' === (string) get_post_meta( $series_id, '_datelark_rrule', true ) ) {
			return new \WP_Error( 'datelark_not_a_series', __( 'Only a repeating event can have one-date edits.', 'datelark' ), array( 'status' => 400 ) );
		}

		// One detach per series at a time, so a double click never makes two copies.
		$lock = $wpdb->prefix . 'datelark_detach_' . $series_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$locked = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );

		$result = self::detach_locked( $series_id, $day );

		if ( $locked ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		return $result;
	}

	/**
	 * The work of detach(), inside its lock.
	 *
	 * @param int    $series_id Series post ID.
	 * @param string $day       Day, Y-m-d.
	 * @return int|\WP_Error
	 */
	private static function detach_locked( int $series_id, string $day ) {
		global $wpdb;

		// An edit of this day already exists: open it, bringing it back from the Trash if needed,
		// so a day never gets two edits.
		$statuses = array_values( array_diff( array_keys( get_post_stati() ), array( 'auto-draft', 'inherit' ) ) );
		foreach ( self::edits( $series_id, $statuses ) as $id ) {
			if ( get_post_meta( $id, self::SERIES_DATE_META, true ) === $day ) {
				if ( 'trash' === get_post_status( $id ) ) {
					delete_post_meta( $id, self::TRASHED_WITH_META );
					wp_untrash_post( $id );
				}
				return $id;
			}
		}

		$table = Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT start_local, end_local FROM {$table} WHERE event_id = %d AND start_local >= %s AND start_local <= %s ORDER BY start_local ASC LIMIT 1", $series_id, $day . ' 00:00:00', $day . ' 23:59:59' ) );
		if ( ! $row ) {
			return new \WP_Error( 'datelark_not_a_date', __( 'This day is not one of the event’s dates.', 'datelark' ), array( 'status' => 400 ) );
		}

		$series = get_post( $series_id );
		return self::copy(
			$series_id,
			array(
				'_datelark_start'      => $row->start_local,
				'_datelark_end'        => $row->end_local,
				'_datelark_rrule'      => '',
				'_datelark_rdates'     => array(),
				'_datelark_exdates'    => array(),
				self::SERIES_ID_META   => $series_id,
				self::SERIES_DATE_META => $day,
			),
			$series ? (int) $series->post_author : get_current_user_id()
		);
	}

	/**
	 * Copies an event into a new draft: post fields, categories, tags, featured
	 * image and every Datelark detail. Used by Duplicate and by detach().
	 *
	 * @param int                  $source_id Event to copy.
	 * @param array<string, mixed> $meta      Meta to set on the copy, over the copied values.
	 * @param int                  $author    Author of the copy.
	 * @return int|\WP_Error New post ID.
	 */
	public static function copy( int $source_id, array $meta, int $author ) {
		$source = get_post( $source_id );
		if ( ! $source || PostTypes::EVENT !== $source->post_type ) {
			return new \WP_Error( 'datelark_not_an_event', __( 'This event no longer exists.', 'datelark' ), array( 'status' => 404 ) );
		}

		$copied = array();
		foreach ( array_keys( Meta::event_fields() ) as $key ) {
			if ( metadata_exists( 'post', $source_id, $key ) ) {
				$copied[ $key ] = get_post_meta( $source_id, $key, true );
			}
		}
		$thumbnail = (int) get_post_thumbnail_id( $source_id );
		if ( $thumbnail ) {
			$copied['_thumbnail_id'] = $thumbnail;
		}
		$copied = array_diff_key( array_merge( $copied, $meta ), array_flip( array_diff( self::NOT_COPIED, array_keys( $meta ) ) ) );

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => PostTypes::EVENT,
					'post_status'    => 'draft',
					'post_title'     => $source->post_title,
					'post_content'   => $source->post_content,
					'post_excerpt'   => $source->post_excerpt,
					'post_author'    => $author,
					'comment_status' => $source->comment_status,
					'ping_status'    => $source->ping_status,
					'post_password'  => $source->post_password,
					'menu_order'     => $source->menu_order,
					'meta_input'     => $copied,
				)
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		foreach ( get_object_taxonomies( PostTypes::EVENT ) as $taxonomy ) {
			$terms = wp_get_object_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $new_id, $terms, $taxonomy );
			}
		}
		return (int) $new_id;
	}

	/**
	 * Keeps a series in step with its one-date edits, and takes edits along
	 * when the series goes to the Trash or comes back.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_status_change( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( PostTypes::EVENT !== $post->post_type || $new_status === $old_status ) {
			return;
		}

		$series_id = self::series_of( $post->ID );
		if ( $series_id ) {
			// The day moves between the series and its edit only when the edit goes live or stops being live.
			if ( in_array( $new_status, self::LIVE_STATUSES, true ) !== in_array( $old_status, self::LIVE_STATUSES, true ) ) {
				Occurrences::rebuild( $series_id );
			}
			return;
		}

		if ( 'trash' === $new_status ) {
			foreach ( self::edits( $post->ID, array_values( array_diff( array_keys( get_post_stati() ), array( 'trash', 'auto-draft', 'inherit' ) ) ) ) as $id ) {
				update_post_meta( $id, self::TRASHED_WITH_META, 1 );
				wp_trash_post( $id );
			}
		} elseif ( 'trash' === $old_status ) {
			foreach ( self::edits( $post->ID, array( 'trash' ) ) as $id ) {
				if ( get_post_meta( $id, self::TRASHED_WITH_META, true ) ) {
					wp_untrash_post( $id ); // untrash_status() restores its old status.
					delete_post_meta( $id, self::TRASHED_WITH_META );
				}
			}
		}
	}

	/**
	 * When a one-date edit is deleted for good, its day goes back to the series.
	 * When a series is deleted for good, its edits stay as ordinary events.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete( int $post_id ): void {
		if ( PostTypes::EVENT !== get_post_type( $post_id ) ) {
			return;
		}
		$series_id = self::series_of( $post_id );
		if ( ! $series_id ) {
			// A series deleted for good: its edits become ordinary events.
			foreach ( self::edits( $post_id, array_keys( get_post_stati() ) ) as $id ) {
				delete_post_meta( $id, self::SERIES_ID_META );
				delete_post_meta( $id, self::SERIES_DATE_META );
				delete_post_meta( $id, self::TRASHED_WITH_META );
			}
			return;
		}
		if ( $series_id ) {
			$was_live = in_array( get_post_status( $post_id ), self::LIVE_STATUSES, true );
			delete_post_meta( $post_id, self::SERIES_ID_META );
			if ( $was_live ) {
				Occurrences::rebuild( $series_id );
			}
		}
	}

	/**
	 * Adds a read-only "datelark_series" field to events in the edit context:
	 * the series of a one-date edit, and the one-date edits of a series.
	 *
	 * A separate field, not registered meta, because the editor sends all
	 * registered meta back on every save, and this link must only change here.
	 */
	public static function register_rest_field(): void {
		register_rest_field(
			PostTypes::EVENT,
			'datelark_series',
			array(
				'get_callback' => array( self::class, 'rest_value' ),
				'schema'       => array(
					'description' => __( 'The series of a one-date edit, and the one-date edits of a series.', 'datelark' ),
					'type'        => array( 'object', 'null' ),
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * Value of the datelark_series REST field.
	 *
	 * @param array<string, mixed> $data    Prepared post data.
	 * @param string               $field   Field name.
	 * @param \WP_REST_Request     $request Request.
	 * @return array<string, mixed>|null
	 */
	public static function rest_value( array $data, string $field, \WP_REST_Request $request ): ?array {
		if ( 'edit' !== $request['context'] || empty( $data['id'] ) || ! current_user_can( 'edit_post', (int) $data['id'] ) ) {
			return null;
		}
		$id        = (int) $data['id'];
		$series_id = self::series_of( $id );
		$describe  = static function ( int $post_id ): array {
			return array(
				'id'        => $post_id,
				'title'     => get_the_title( $post_id ),
				'status'    => (string) get_post_status( $post_id ),
				'date'      => (string) get_post_meta( $post_id, self::SERIES_DATE_META, true ),
				'edit_link' => current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
			);
		};

		$statuses = array_values( array_diff( array_keys( get_post_stati() ), array( 'trash', 'auto-draft', 'inherit' ) ) );
		return array(
			'series' => $series_id && get_post( $series_id ) ? $describe( $series_id ) : null,
			'date'   => $series_id ? (string) get_post_meta( $id, self::SERIES_DATE_META, true ) : '',
			'edits'  => $series_id ? array() : array_map(
				$describe,
				array_values(
					array_filter(
						self::edits( $id, $statuses ),
						static fn( $edit_id ) => current_user_can( 'read_post', $edit_id )
					)
				)
			),
		);
	}
}
