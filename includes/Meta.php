<?php
/**
 * Registered post meta.
 *
 * Every key is registered with show_in_rest, so the block editor reads and
 * writes it through the core /wp/v2 endpoints with no custom code.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers meta for events, venues and organizers.
 */
final class Meta {

	/**
	 * Local wall-time format used for start and end.
	 */
	public const DATETIME_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Allowed event status values. They map to schema.org eventStatus
	 * (and "sold_out" to offer availability) in the SEO data of Part 8.
	 */
	public const STATUSES = array( 'scheduled', 'cancelled', 'postponed', 'moved_online', 'sold_out' );

	/**
	 * Registers all meta keys.
	 */
	public static function register(): void {
		// Events support revisions, so their details are kept with each revision (WordPress 6.4+).
		foreach ( self::event_fields() as $key => $args ) {
			self::register_one( PostTypes::EVENT, $key, array_merge( array( 'revisions_enabled' => true ), $args ) );
		}
		foreach ( self::venue_fields() as $key => $args ) {
			self::register_one( PostTypes::VENUE, $key, $args );
		}
		foreach ( self::organizer_fields() as $key => $args ) {
			self::register_one( PostTypes::ORGANIZER, $key, $args );
		}
	}

	/**
	 * Event meta. Start and end are local wall time in the event's own time zone.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function event_fields(): array {
		return array(
			'_datelark_start'         => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_datetime' ),
			),
			'_datelark_end'           => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_datetime' ),
			),
			'_datelark_all_day'       => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'_datelark_timezone'      => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_timezone' ),
			),
			'_datelark_venue_id'      => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => array( self::class, 'sanitize_venue_id' ),
			),
			'_datelark_organizer_ids' => array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_organizer_ids' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			),
			'_datelark_cost'          => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'_datelark_url'           => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			'_datelark_online_url'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			'_datelark_status'        => array(
				'type'              => 'string',
				'default'           => 'scheduled',
				'sanitize_callback' => array( self::class, 'sanitize_status' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => self::STATUSES,
					),
				),
			),
			// Why the status changed. Only editors read it over REST: core's public route
			// would also give it out for protected events, and after the event is back on.
			'_datelark_status_reason' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => array(
					'schema' => array(
						'type'    => 'string',
						'context' => array( 'edit' ),
					),
				),
			),
			// Left out of every list, calendar and feed; the event's own page still works (see Hidden).
			'_datelark_hidden'        => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// Highlighted in lists and calendars; "Only featured events" lists show these alone.
			'_datelark_featured'      => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// iCalendar RRULE without the "RRULE:" prefix, e.g. FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270630.
			'_datelark_rrule'         => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_rrule' ),
			),
			// Dates (Y-m-d) removed from the series.
			'_datelark_exdates'       => array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_exdates' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'   => 'string',
							'format' => 'date',
						),
					),
				),
			),
			// Extra one-off dates (Y-m-d H:i:s local) added to the series.
			'_datelark_rdates'        => array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_rdates' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			),
		);
	}

	/**
	 * Venue meta.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function venue_fields(): array {
		$text   = array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		);
		$number = array( 'type' => 'number' );

		return array(
			'_datelark_address'  => $text,
			'_datelark_city'     => $text,
			'_datelark_region'   => $text,
			'_datelark_postcode' => $text,
			'_datelark_country'  => $text,
			'_datelark_phone'    => $text,
			'_datelark_website'  => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			'_datelark_lat'      => $number,
			'_datelark_lng'      => $number,
			HiddenText::META     => self::hide_text(),
		);
	}

	/**
	 * Organizer meta. Only editors read the phone number, the email address and
	 * whether visitors see them over REST: they may be a person's own, and
	 * WordPress's public route would give them out whatever the owner chose.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function organizer_fields(): array {
		$editors = static fn( string $type ): array => array(
			'schema' => array(
				'type'    => $type,
				'context' => array( 'edit' ),
			),
		);
		return array(
			'_datelark_phone'      => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => $editors( 'string' ),
			),
			'_datelark_email'      => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
				'show_in_rest'      => $editors( 'string' ),
			),
			'_datelark_website'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
			// Off until the owner says otherwise, also for imported organizers.
			ContactPage::SHOW_META => array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => $editors( 'boolean' ),
			),
			HiddenText::META       => self::hide_text(),
		);
	}

	/**
	 * The mark that keeps a text and picture from visitors. Only editors read it.
	 *
	 * @return array<string, mixed>
	 */
	private static function hide_text(): array {
		return array(
			'type'         => 'boolean',
			'default'      => false,
			'show_in_rest' => array(
				'schema' => array(
					'type'    => 'boolean',
					'context' => array( 'edit' ),
				),
			),
		);
	}

	/**
	 * Registers one key. Keys start with "_" so they stay out of the Custom Fields box,
	 * which means an auth_callback is needed for REST writes.
	 *
	 * @param string               $post_type Post type.
	 * @param string               $key       Meta key.
	 * @param array<string, mixed> $args      Overrides.
	 */
	private static function register_one( string $post_type, string $key, array $args ): void {
		$defaults = array(
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
				return current_user_can( 'edit_post', $post_id );
			},
		);
		register_post_meta( $post_type, $key, array_merge( $defaults, $args ) );
	}

	/**
	 * Accepts "Y-m-d H:i:s", "Y-m-d\TH:i" or "Y-m-d\TH:i:s" and stores "Y-m-d H:i:s".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_datetime( $value ): string {
		$value = is_string( $value ) ? trim( str_replace( 'T', ' ', $value ) ) : '';
		if ( '' === $value ) {
			return '';
		}
		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i' ) as $format ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value );
			if ( $date && $date->format( $format ) === $value ) {
				return $date->format( self::DATETIME_FORMAT );
			}
		}
		return '';
	}

	/**
	 * Keeps only valid IANA time zone names (e.g. Africa/Casablanca). Empty means "site time zone".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_timezone( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return in_array( $value, timezone_identifiers_list(), true ) ? $value : '';
	}

	/**
	 * Keeps a venue ID only when it points to a venue.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_venue_id( $value ): int {
		$id = absint( $value );
		return $id && PostTypes::VENUE === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Keeps only IDs that point to organizers, once each, in the given order.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public static function sanitize_organizer_ids( $value ): array {
		$ids = array_unique( array_map( 'absint', (array) $value ) );
		$ids = array_filter(
			$ids,
			static function ( $id ) {
				return $id && PostTypes::ORGANIZER === get_post_type( $id );
			}
		);
		return array_values( $ids );
	}

	/**
	 * Keeps only a known status; anything else becomes "scheduled".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_status( $value ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		return in_array( $value, self::STATUSES, true ) ? $value : 'scheduled';
	}

	/**
	 * Refuses a REST save where the event would end before it starts.
	 *
	 * Runs on rest_pre_insert_datelark_event, so it covers the block editor,
	 * imports through the API and apps. Fields not sent keep their saved value.
	 *
	 * @param \stdClass|\WP_Error $prepared_post Post about to be saved.
	 * @param \WP_REST_Request    $request       Request.
	 * @return \stdClass|\WP_Error
	 */
	public static function validate_rest_event( $prepared_post, \WP_REST_Request $request ) {
		if ( is_wp_error( $prepared_post ) ) {
			return $prepared_post;
		}
		$meta    = $request->get_param( 'meta' );
		$meta    = is_array( $meta ) ? $meta : array();
		$post_id = isset( $prepared_post->ID ) ? (int) $prepared_post->ID : 0;

		$value = static function ( string $key ) use ( $meta, $post_id ) {
			if ( array_key_exists( $key, $meta ) ) {
				return $meta[ $key ];
			}
			return $post_id ? get_post_meta( $post_id, $key, true ) : '';
		};

		$start   = self::sanitize_datetime( $value( '_datelark_start' ) );
		$end     = self::sanitize_datetime( $value( '_datelark_end' ) );
		$all_day = rest_sanitize_boolean( $value( '_datelark_all_day' ) );

		if ( ! self::is_valid_range( $start, $end, (bool) $all_day ) ) {
			return new \WP_Error(
				'datelark_end_before_start',
				__( 'The event cannot end before it starts.', 'datelark' ),
				array( 'status' => 400 )
			);
		}

		$rrule = $value( '_datelark_rrule' );
		if ( $post_id && Series::series_of( $post_id ) && is_string( $rrule ) && '' !== trim( $rrule ) ) {
			return new \WP_Error(
				'datelark_edit_has_rule',
				__( 'One date of a series cannot repeat. Change the repeat on the series instead.', 'datelark' ),
				array( 'status' => 400 )
			);
		}
		if ( is_string( $rrule ) && '' !== trim( $rrule ) ) {
			$timezone = self::sanitize_timezone( $value( '_datelark_timezone' ) );
			$timezone = '' !== $timezone ? new \DateTimeZone( $timezone ) : wp_timezone();
			if ( ! self::is_usable_rrule( self::sanitize_rrule( $rrule ), $start, $timezone ) ) {
				return new \WP_Error(
					'datelark_invalid_rrule',
					__( 'This repeat rule is not supported, or it never matches a date.', 'datelark' ),
					array( 'status' => 400 )
				);
			}
		}
		return $prepared_post;
	}

	/**
	 * Refuses a REST save of a venue or organizer with a wrong website or email.
	 *
	 * Runs on rest_pre_insert_datelark_venue and rest_pre_insert_datelark_organizer.
	 * Without it, the sanitize callbacks would silently store something else.
	 *
	 * @param \stdClass|\WP_Error $prepared_post Post about to be saved.
	 * @param \WP_REST_Request    $request       Request.
	 * @return \stdClass|\WP_Error
	 */
	public static function validate_rest_contact( $prepared_post, \WP_REST_Request $request ) {
		if ( is_wp_error( $prepared_post ) ) {
			return $prepared_post;
		}
		$meta    = $request->get_param( 'meta' );
		$meta    = is_array( $meta ) ? $meta : array();
		$website = trim( (string) ( $meta['_datelark_website'] ?? '' ) );
		$email   = trim( (string) ( $meta['_datelark_email'] ?? '' ) );

		if ( '' !== $website && ! self::is_web_address( $website ) ) {
			return new \WP_Error(
				'datelark_invalid_website',
				__( 'Enter a full web address, starting with https://', 'datelark' ),
				array( 'status' => 400 )
			);
		}
		if ( '' !== $email && ! is_email( $email ) ) {
			return new \WP_Error(
				'datelark_invalid_email',
				__( 'Enter an email address, such as name@example.com.', 'datelark' ),
				array( 'status' => 400 )
			);
		}
		return self::check_position( $prepared_post, $request, $meta );
	}

	/**
	 * Refuses half a map position or one that is not on the globe, and turns
	 * an empty one into a delete of both numbers.
	 *
	 * @param \stdClass            $prepared_post Post about to be saved.
	 * @param \WP_REST_Request     $request       Request; its meta is changed when the position is emptied.
	 * @param array<string, mixed> $meta          Meta sent.
	 * @return \stdClass|\WP_Error
	 */
	private static function check_position( \stdClass $prepared_post, \WP_REST_Request $request, array $meta ) {
		$keys = array( '_datelark_lat', '_datelark_lng' );
		if ( PostTypes::VENUE !== ( $prepared_post->post_type ?? '' ) || ! array_intersect( $keys, array_keys( $meta ) ) ) {
			return $prepared_post;
		}
		$post_id = isset( $prepared_post->ID ) ? (int) $prepared_post->ID : 0;
		$sent    = array();
		$saved   = array();
		foreach ( $keys as $key ) {
			$saved[ $key ] = $post_id ? get_post_meta( $post_id, $key, true ) : '';
			$sent[ $key ]  = array_key_exists( $key, $meta ) ? $meta[ $key ] : $saved[ $key ];
		}
		list( $lat, $lng ) = array_values( $sent );

		// The REST API gives 0 for a number that was never saved, and the
		// editor sends all meta back. Values as they were given are left as
		// they are, so that a venue with no or a broken position still saves.
		$is_same = static fn( string $key ): bool => is_numeric( $sent[ $key ] ) && ( is_numeric( $saved[ $key ] ) ? (float) $saved[ $key ] : 0.0 ) === (float) $sent[ $key ];
		if ( $is_same( $keys[0] ) && $is_same( $keys[1] ) ) {
			$request->set_param( 'meta', array_diff_key( $meta, $sent ) );
			return $prepared_post;
		}

		$is_empty = static fn( $value ): bool => null === $value || '' === $value || ( is_numeric( $value ) && 0.0 === (float) $value );
		if ( $is_empty( $lat ) && $is_empty( $lng ) ) {
			foreach ( $keys as $key ) {
				unset( $meta[ $key ] );
				// Null deletes, but WordPress refuses it when no number is saved.
				if ( is_numeric( $saved[ $key ] ) ) {
					$meta[ $key ] = null;
				}
			}
			$request->set_param( 'meta', $meta );
			return $prepared_post;
		}
		if ( ! VenueMap::pair( $lat, $lng ) ) {
			return new \WP_Error(
				'datelark_invalid_position',
				__( 'A map position needs a latitude from -90 to 90 and a longitude from -180 to 180.', 'datelark' ),
				array( 'status' => 400 )
			);
		}
		return $prepared_post;
	}

	/**
	 * Whether a value is a full http(s) address, by the same rule as
	 * isValidWebAddress() in the editor.
	 *
	 * @param string $value Address.
	 */
	public static function is_web_address( string $value ): bool {
		return 1 === preg_match( '#^https?://[^\s/?\#]+(?:[/?\#]|$)#i', $value )
			&& (bool) wp_parse_url( $value, PHP_URL_HOST );
	}

	/**
	 * Whether a sanitized rule is accepted and gives at least one date after the start.
	 *
	 * @param string        $rrule    Rule from sanitize_rrule(); empty when it was refused.
	 * @param string        $start    Local start, Y-m-d H:i:s, or empty.
	 * @param \DateTimeZone $timezone Event time zone.
	 */
	public static function is_usable_rrule( string $rrule, string $start, \DateTimeZone $timezone ): bool {
		if ( '' === $rrule ) {
			return false;
		}
		if ( '' === $start || ! Recurrence::library_available() ) {
			return true;
		}
		return Recurrence::rule_has_dates( $rrule, new \DateTimeImmutable( $start, $timezone ) );
	}

	/**
	 * Whether an end is on or after its start. Empty values always pass.
	 * All-day events compare whole days only.
	 *
	 * @param string $start   Local start, Y-m-d H:i:s.
	 * @param string $end     Local end, Y-m-d H:i:s.
	 * @param bool   $all_day All-day event.
	 */
	public static function is_valid_range( string $start, string $end, bool $all_day ): bool {
		if ( '' === $start || '' === $end ) {
			return true;
		}
		if ( $all_day ) {
			return substr( $end, 0, 10 ) >= substr( $start, 0, 10 );
		}
		// Same fixed format, so string order is time order.
		return $end >= $start;
	}

	/**
	 * Keeps valid extra dates only, as Y-m-d H:i:s, once each, sorted, at most
	 * Recurrence::MAX_ROWS of them. A date without a time means midnight.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function sanitize_rdates( $value ): array {
		$dates = array();
		foreach ( (array) $value as $item ) {
			$item = is_string( $item ) ? trim( $item ) : '';
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $item ) ) {
				$item .= ' 00:00:00';
			}
			$date = self::sanitize_datetime( $item );
			if ( '' !== $date ) {
				$dates[ $date ] = $date;
			}
		}
		ksort( $dates );
		return array_slice( array_values( $dates ), 0, Recurrence::MAX_ROWS );
	}

	/**
	 * Keeps valid skipped days only, as Y-m-d, once each, sorted, at most
	 * Recurrence::MAX_ROWS of them.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function sanitize_exdates( $value ): array {
		$days = array();
		foreach ( (array) $value as $item ) {
			$item = is_string( $item ) ? substr( trim( $item ), 0, 10 ) : '';
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $item );
			if ( $date && $date->format( 'Y-m-d' ) === $item ) {
				$days[ $item ] = $item;
			}
		}
		ksort( $days );
		return array_slice( array_values( $days ), 0, Recurrence::MAX_ROWS );
	}

	/**
	 * Keeps a repeat rule only when the engine accepts it (see RuleParser), in a tidy standard form.
	 * A refused rule is stored as empty, so the event stays a one-off. REST saves get a clear
	 * error instead, from validate_rest_event().
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_rrule( $value ): string {
		$value = is_string( $value ) ? $value : '';
		// Spaces and stray characters are dropped before the rule is read.
		$value = (string) preg_replace( '/[^A-Za-z0-9=;,:\-+]/', '', $value );
		return RuleParser::normalize( $value );
	}

	/**
	 * The event's time zone, falling back to the site's.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function event_timezone( int $event_id ): \DateTimeZone {
		$name = self::sanitize_timezone( get_post_meta( $event_id, '_datelark_timezone', true ) );
		return '' !== $name ? new \DateTimeZone( $name ) : wp_timezone();
	}
}
