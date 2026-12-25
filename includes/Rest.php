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
 * three editor endpoints: the dates preview, "Edit only this date" and
 * "Change this and later dates".
 */
final class Rest {

	public const ROUTE_NAMESPACE = 'datelark/v1';

	/**
	 * Most dates one preview call returns.
	 */
	public const PREVIEW_MAX = 50;

	/**
	 * Longest range one occurrences request may ask for, in days.
	 */
	public const MAX_RANGE_DAYS = 100;

	/**
	 * Registers routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/occurrences',
			array(
				'schema' => array( self::class, 'occurrence_schema' ),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_occurrences' ),
					'permission_callback' => '__return_true', // Public data: published events only.
					'args'                => array(
						'start'     => array(
							'description'       => __( 'Range start, Y-m-d, in the site time zone.', 'datelark' ),
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => array( self::class, 'validate_date' ),
						),
						'end'       => array(
							'description'       => __( 'Range end, Y-m-d, in the site time zone (exclusive).', 'datelark' ),
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => array( self::class, 'validate_date' ),
						),
						'cat'       => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
						'series'    => array(
							'description' => __( 'Only events in one of these event series, by term ID.', 'datelark' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'default'     => array(),
						),
						'venue'     => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'organizer' => array(
							'description' => __( 'Only events of this organizer, by post ID.', 'datelark' ),
							'type'        => 'integer',
							'default'     => 0,
						),
						'search'    => array(
							'description' => __( 'Only events whose title, description, venue name or venue city contains these words.', 'datelark' ),
							'type'        => 'string',
							'default'     => '',
							'maxLength'   => 100,
						),
						'featured'  => array(
							'description' => __( 'Only featured events.', 'datelark' ),
							'type'        => 'boolean',
							'default'     => false,
						),
						'per_page'  => array(
							'type'    => 'integer',
							'default' => 100,
							'minimum' => 1,
							'maximum' => 500,
						),
						'page'      => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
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

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/events/(?P<id>\d+)/split',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'split_event' ),
				'permission_callback' => array( self::class, 'can_detach' ), // The same rights: edit this event, create events.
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
		$fields = array(
			'start'    => $start,
			'end'      => Meta::sanitize_datetime( $request['end'] ),
			'all_day'  => (bool) $request['all_day'],
			'timezone' => $timezone,
			'rrule'    => $rrule,
			'rdates'   => $rdates,
			'exdates'  => Meta::sanitize_exdates( $request['exdates'] ),
			'detached' => $post_id ? Series::detached_dates( $post_id ) : array(),
			'stop'     => $post_id ? Continuation::stop_day( $post_id ) : '',
		);
		$series = Recurrence::expand_fields( $fields, $post_id );
		// The day after which "Change this and later dates" is offered.
		$after = $post_id && '' !== $rrule ? Continuation::after_day( $fields, $post_id ) : '';

		$now    = Clock::now()->format( Meta::DATETIME_FORMAT );
		$extra  = array_flip( array_map( static fn( $d ) => substr( $d, 0, 10 ), $rdates ) );
		$coming = array_values(
			array_filter(
				$series['rows'],
				static fn( $row ) => $row['end_utc'] >= $now
			)
		);
		// The editor says so: skipping and one-date edits work by day, on all its times.
		$days  = array_map( static fn( $row ) => substr( $row['start_local'], 0, 10 ), $coming );
		$today = Clock::now()->setTimezone( $timezone )->format( 'Y-m-d' );
		$away  = array_filter( array_merge( $fields['exdates'], $fields['detached'] ), static fn( $day ) => $day >= $today && isset( $extra[ $day ] ) );
		$often = count( array_unique( $days ) ) < count( $days ) || array() !== $away;
		$limit = (int) $request['limit'];
		$dates = array_map(
			static fn( $row ) => array(
				'start_local' => $row['start_local'],
				'end_local'   => $row['end_local'],
				'all_day'     => (bool) $row['all_day'],
				'extra'       => isset( $extra[ substr( $row['start_local'], 0, 10 ) ] ),
				'can_split'   => '' !== $after && substr( $row['start_local'], 0, 10 ) > $after && ! isset( $extra[ substr( $row['start_local'], 0, 10 ) ] ),
			),
			array_slice( $coming, 0, $limit )
		);

		return rest_ensure_response(
			array(
				'dates'         => $dates,
				'has_more'      => count( $coming ) > $limit,
				'several_times' => $often,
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
	 * POST /events/{id}/split {date}: creates the event that takes over from that
	 * day on (a draft), or returns the one that exists.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function split_event( \WP_REST_Request $request ) {
		$part_id = Continuation::start_part( (int) $request['id'], (string) $request['date'] );
		if ( is_wp_error( $part_id ) ) {
			return $part_id;
		}
		return rest_ensure_response(
			array(
				'id'        => $part_id,
				'edit_link' => (string) get_edit_post_link( $part_id, 'raw' ),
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
	 * GET /occurrences?start=&end=&cat=&venue=&featured=&per_page=&page=
	 *
	 * Returns published occurrences that overlap the range, soonest first,
	 * with X-WP-Total and X-WP-TotalPages headers like core endpoints.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_occurrences( \WP_REST_Request $request ) {
		$site_tz = wp_timezone();
		$utc     = new \DateTimeZone( 'UTC' );
		$start   = new \DateTimeImmutable( (string) $request['start'], $site_tz );
		$end     = new \DateTimeImmutable( (string) $request['end'], $site_tz );
		if ( $end <= $start ) {
			return new \WP_Error( 'datelark_bad_range', __( 'The end must be after the start.', 'datelark' ), array( 'status' => 400 ) );
		}
		if ( $start->diff( $end )->days > self::MAX_RANGE_DAYS ) {
			return new \WP_Error(
				'datelark_range_too_long',
				/* translators: %d: number of days. */
				sprintf( __( 'Ask for at most %d days at a time.', 'datelark' ), self::MAX_RANGE_DAYS ),
				array( 'status' => 400 )
			);
		}

		$limit = (int) $request['per_page'];
		$page  = (int) $request['page'];
		$from  = $start->setTimezone( $utc )->format( Meta::DATETIME_FORMAT );
		$to    = $end->setTimezone( $utc )->format( Meta::DATETIME_FORMAT );
		$args  = array(
			'categories'   => (array) $request['cat'],
			'event_series' => (array) $request['series'],
			'venue'        => (int) $request['venue'],
			'organizer'    => (int) $request['organizer'],
			'search'       => (string) $request['search'],
		);
		if ( $request['featured'] ) {
			$args['meta'] = Featured::query_meta();
		}

		$rows = Occurrences::between(
			$from,
			$to,
			$args + array(
				'limit'  => $limit,
				'offset' => ( $page - 1 ) * $limit,
			)
		);
		MonthView::prime( $rows );

		$data = array();
		foreach ( $rows as $row ) {
			$item   = self::prepare_occurrence( $row );
			$data[] = rest_filter_response_by_context( $item, self::occurrence_schema(), 'view' );
		}

		$response = rest_ensure_response( $data );
		$total    = Occurrences::count_between( $from, $to, $args );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / max( 1, $limit ) ) );
		return $response;
	}

	/**
	 * One occurrence as the endpoint returns it.
	 *
	 * @param object $row Occurrence row.
	 * @return array<string, mixed>
	 */
	public static function prepare_occurrence( object $row ): array {
		$event_id = (int) $row->event_id;
		$span     = Details::span( $row );
		$open     = ! post_password_required( $event_id );

		$categories = array();
		$terms      = get_the_terms( $event_id, PostTypes::CATEGORY );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$categories[] = array(
					'id'    => (int) $term->term_id,
					'name'  => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'slug'  => $term->slug,
					'color' => MonthView::term_color( (int) $term->term_id ),
				);
			}
		}

		$groups = array();
		$terms  = get_the_terms( $event_id, PostTypes::EVENT_SERIES );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$groups[] = array(
				'id'   => (int) $term->term_id,
				'name' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'slug' => $term->slug,
			);
		}

		$venue    = null;
		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $open && $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$venue = array(
				'id'   => $venue_id,
				'name' => html_entity_decode( wp_strip_all_tags( get_the_title( $venue_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			);
		}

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
			'multi_day'   => $span['start_day'] !== $span['end_day'],
			'timezone'    => Meta::event_timezone( $event_id )->getName(),
			'status'      => Meta::sanitize_status( get_post_meta( $event_id, '_datelark_status', true ) ),
			'featured'    => Featured::is( $event_id ),
			'categories'  => $categories,
			'series'      => $groups,
			'venue'       => $venue,
		);
	}

	/**
	 * Schema of one occurrence, so the route describes itself and `_fields` works.
	 *
	 * @return array<string, mixed>
	 */
	public static function occurrence_schema(): array {
		$date = static fn( string $description ): array => array(
			'description' => $description,
			'type'        => 'string',
			'context'     => array( 'view' ),
			'readonly'    => true,
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'datelark-occurrence',
			'type'       => 'object',
			'properties' => array(
				'id'          => array(
					'description' => __( 'Occurrence ID.', 'datelark' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'event_id'    => array(
					'description' => __( 'Event post ID.', 'datelark' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'title'       => $date( __( 'Event title, as HTML.', 'datelark' ) ),
				'link'        => array(
					'description' => __( 'Address of the event page for this date.', 'datelark' ),
					'type'        => 'string',
					'format'      => 'uri',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'start_utc'   => $date( __( 'Start in UTC, Y-m-d H:i:s.', 'datelark' ) ),
				'end_utc'     => $date( __( 'End in UTC, Y-m-d H:i:s.', 'datelark' ) ),
				'start_local' => $date( __( 'Start in the event time zone, Y-m-d H:i:s.', 'datelark' ) ),
				'end_local'   => $date( __( 'End in the event time zone, Y-m-d H:i:s.', 'datelark' ) ),
				'all_day'     => array(
					'description' => __( 'Whether the date is all day.', 'datelark' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'multi_day'   => array(
					'description' => __( 'Whether the date covers more than one day.', 'datelark' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'timezone'    => $date( __( 'IANA time zone of the event.', 'datelark' ) ),
				'status'      => array(
					'description' => __( 'Event status.', 'datelark' ),
					'type'        => 'string',
					'enum'        => Meta::STATUSES,
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'featured'    => array(
					'description' => __( 'Whether the event is featured.', 'datelark' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'categories'  => array(
					'description' => __( 'Event categories, with their calendar colors.', 'datelark' ),
					'type'        => 'array',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'id'    => array( 'type' => 'integer' ),
							'name'  => array( 'type' => 'string' ),
							'slug'  => array( 'type' => 'string' ),
							'color' => array( 'type' => 'string' ),
						),
					),
				),
				'series'      => array(
					'description' => __( 'Event series the event belongs to.', 'datelark' ),
					'type'        => 'array',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'id'   => array( 'type' => 'integer' ),
							'name' => array( 'type' => 'string' ),
							'slug' => array( 'type' => 'string' ),
						),
					),
				),
				'venue'       => array(
					'description' => __( 'The published venue, or null.', 'datelark' ),
					'type'        => array( 'object', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => array(
						'id'   => array( 'type' => 'integer' ),
						'name' => array( 'type' => 'string' ),
					),
				),
			),
		);
	}
}
