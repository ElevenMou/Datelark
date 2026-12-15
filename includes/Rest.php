<?php
/**
 * REST routes under /wp-json/datelark/v1.
 *
 * Editing uses the core /wp/v2/datelark_event endpoints, since all meta is registered.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * The public occurrences endpoint for the blocks and other developers, and
 * two editor endpoints: the dates preview and "Edit only this date".
 */
final class Rest {

	public const ROUTE_NAMESPACE = 'datelark/v1';

	/**
	 * Most dates one preview call returns.
	 */
	public const PREVIEW_MAX = 50;

	/**
	 * Registers routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/occurrences',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_occurrences' ),
				'permission_callback' => '__return_true', // Public data: published events only.
				'args'                => array(
					'start'    => array(
						'description'       => __( 'Range start, Y-m-d, in the site time zone.', 'datelark' ),
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( self::class, 'validate_date' ),
					),
					'end'      => array(
						'description'       => __( 'Range end, Y-m-d, in the site time zone (exclusive).', 'datelark' ),
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( self::class, 'validate_date' ),
					),
					'cat'      => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'integer' ),
						'default' => array(),
					),
					'venue'    => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 100,
						'minimum' => 1,
						'maximum' => 500,
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( self::class, 'can_preview' ),
				'args'                => array(
					'post_id'  => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'start'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'end'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'all_day'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'timezone' => array(
						'type'    => 'string',
						'default' => '',
					),
					'rrule'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'rdates'   => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'exdates'  => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'limit'    => array(
						'type'    => 'integer',
						'default' => 10,
						'minimum' => 1,
						'maximum' => self::PREVIEW_MAX,
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/events/(?P<id>\d+)/detach',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'detach' ),
				'permission_callback' => array( self::class, 'can_detach' ),
				'args'                => array(
					'id'   => array(
						'type'     => 'integer',
						'required' => true,
					),
					'date' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( self::class, 'validate_date' ),
					),
				),
			)
		);
	}

	/**
	 * Only people who can edit events may preview dates.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function can_preview( \WP_REST_Request $request ): bool {
		$post_id = (int) $request['post_id'];
		if ( $post_id ) {
			return PostTypes::EVENT === get_post_type( $post_id ) && current_user_can( 'edit_post', $post_id );
		}
		$type = get_post_type_object( PostTypes::EVENT );
		return $type && current_user_can( $type->cap->edit_posts );
	}

	/**
	 * POST /preview: the coming dates of unsaved event settings, from the same
	 * code that writes the occurrence rows. Nothing is saved.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function preview( \WP_REST_Request $request ) {
		$post_id  = (int) $request['post_id'];
		$start    = Meta::sanitize_datetime( $request['start'] );
		$timezone = Meta::sanitize_timezone( $request['timezone'] );
		$timezone = '' !== $timezone ? new \DateTimeZone( $timezone ) : wp_timezone();
		$raw_rule = trim( (string) $request['rrule'] );
		$rrule    = Meta::sanitize_rrule( $raw_rule );

		if ( '' === $start ) {
			return new \WP_Error( 'datelark_no_start', __( 'Choose when the event starts.', 'datelark' ), array( 'status' => 400 ) );
		}
		if ( '' !== $raw_rule && ! Meta::is_usable_rrule( $rrule, $start, $timezone ) ) {
			return new \WP_Error( 'datelark_invalid_rrule', __( 'This repeat rule is not supported, or it never matches a date.', 'datelark' ), array( 'status' => 400 ) );
		}

		$rdates = Meta::sanitize_rdates( $request['rdates'] );
		$series = Recurrence::expand_fields(
			array(
				'start'    => $start,
				'end'      => Meta::sanitize_datetime( $request['end'] ),
				'all_day'  => (bool) $request['all_day'],
				'timezone' => $timezone,
				'rrule'    => $rrule,
				'rdates'   => $rdates,
				'exdates'  => Meta::sanitize_exdates( $request['exdates'] ),
				'detached' => $post_id ? Series::detached_dates( $post_id ) : array(),
			),
			$post_id
		);

		$now    = Clock::now()->format( Meta::DATETIME_FORMAT );
		$extra  = array_flip( array_map( static fn( $d ) => substr( $d, 0, 10 ), $rdates ) );
		$coming = array_values(
			array_filter(
				$series['rows'],
				static fn( $row ) => $row['end_utc'] >= $now
			)
		);
		$limit  = (int) $request['limit'];
		$dates  = array_map(
			static fn( $row ) => array(
				'start_local' => $row['start_local'],
				'end_local'   => $row['end_local'],
				'all_day'     => (bool) $row['all_day'],
				'extra'       => isset( $extra[ substr( $row['start_local'], 0, 10 ) ] ),
			),
			array_slice( $coming, 0, $limit )
		);

		return rest_ensure_response(
			array(
				'dates'    => $dates,
				'has_more' => count( $coming ) > $limit,
			)
		);
	}

	/**
	 * Detaching needs the right to edit the series and to create events.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function can_detach( \WP_REST_Request $request ): bool {
		$id   = (int) $request['id'];
		$type = get_post_type_object( PostTypes::EVENT );
		return PostTypes::EVENT === get_post_type( $id )
			&& current_user_can( 'edit_post', $id )
			&& $type && current_user_can( $type->cap->create_posts );
	}

	/**
	 * POST /events/{id}/detach {date}: creates the one-date edit for that day
	 * (a draft), or returns the one that exists.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function detach( \WP_REST_Request $request ) {
		$edit_id = Series::detach( (int) $request['id'], (string) $request['date'] );
		if ( is_wp_error( $edit_id ) ) {
			return $edit_id;
		}
		return rest_ensure_response(
			array(
				'id'        => $edit_id,
				'edit_link' => (string) get_edit_post_link( $edit_id, 'raw' ),
			)
		);
	}

	/**
	 * Accepts only real calendar dates written as Y-m-d.
	 *
	 * The REST schema has no "date" format, so this check is done here.
	 *
	 * @param mixed $value Raw value.
	 * @return true|\WP_Error
	 */
	public static function validate_date( $value ) {
		$value = is_string( $value ) ? $value : '';
		$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		if ( $date && $date->format( 'Y-m-d' ) === $value ) {
			return true;
		}
		return new \WP_Error(
			'rest_invalid_param',
			__( 'Dates must be real dates written as YYYY-MM-DD.', 'datelark' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * GET /occurrences?start=&end=&cat=&venue=&per_page=&page=
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function get_occurrences( \WP_REST_Request $request ): \WP_REST_Response {
		$site_tz = wp_timezone();
		$utc     = new \DateTimeZone( 'UTC' );
		$start   = ( new \DateTimeImmutable( (string) $request['start'], $site_tz ) )->setTimezone( $utc );
		$end     = ( new \DateTimeImmutable( (string) $request['end'], $site_tz ) )->setTimezone( $utc );
		$limit   = (int) $request['per_page'];

		$rows = Occurrences::between(
			$start->format( Meta::DATETIME_FORMAT ),
			$end->format( Meta::DATETIME_FORMAT ),
			array(
				'categories' => (array) $request['cat'],
				'venue'      => (int) $request['venue'],
				'limit'      => $limit,
				'offset'     => ( (int) $request['page'] - 1 ) * $limit,
			)
		);

		$data = array_map(
			static function ( $row ) {
				$event_id = (int) $row->event_id;
				return array(
					'id'          => (int) $row->id,
					'event_id'    => $event_id,
					'title'       => get_the_title( $event_id ),
					'link'        => Permalinks::occurrence_url( $event_id, $row->start_local ),
					'start_utc'   => $row->start_utc,
					'end_utc'     => $row->end_utc,
					'start_local' => $row->start_local,
					'end_local'   => $row->end_local,
					'all_day'     => (bool) (int) $row->all_day,
					'timezone'    => Meta::event_timezone( $event_id )->getName(),
				);
			},
			$rows
		);

		return rest_ensure_response( $data );
	}
}
