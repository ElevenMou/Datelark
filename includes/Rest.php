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
 * Public read-only occurrences endpoint for the blocks and other developers.
 */
final class Rest {

	public const ROUTE_NAMESPACE = 'datelark/v1';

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
					'link'        => get_permalink( $event_id ),
					'start_utc'   => $row->start_utc,
					'end_utc'     => $row->end_utc,
					'start_local' => $row->start_local,
					'end_local'   => $row->end_local,
					'all_day'     => (bool) get_post_meta( $event_id, '_datelark_all_day', true ),
					'timezone'    => Meta::event_timezone( $event_id )->getName(),
				);
			},
			$rows
		);

		return rest_ensure_response( $data );
	}
}
