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
	 * Registers all meta keys.
	 */
	public static function register(): void {
		foreach ( self::event_fields() as $key => $args ) {
			self::register_one( PostTypes::EVENT, $key, $args );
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
				'type'    => 'integer',
				'default' => 0,
			),
			'_datelark_organizer_ids' => array(
				'type'         => 'array',
				'default'      => array(),
				'show_in_rest' => array(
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
			// iCalendar RRULE without the "RRULE:" prefix, e.g. FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270630.
			'_datelark_rrule'         => array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_rrule' ),
			),
			// Dates (Y-m-d) removed from the series.
			'_datelark_exdates'       => array(
				'type'         => 'array',
				'default'      => array(),
				'show_in_rest' => array(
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
				'type'         => 'array',
				'default'      => array(),
				'show_in_rest' => array(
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
		);
	}

	/**
	 * Organizer meta.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function organizer_fields(): array {
		return array(
			'_datelark_phone'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'_datelark_email'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
			),
			'_datelark_website' => array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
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
	 * Allows only the characters an RRULE can contain.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_rrule( $value ): string {
		$value = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
		$value = preg_replace( '/^RRULE:/', '', $value );
		return (string) preg_replace( '/[^A-Z0-9=;,\-+]/', '', (string) $value );
	}

	/**
	 * The event's time zone, falling back to the site's.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function event_timezone( int $event_id ): \DateTimeZone {
		$name = (string) get_post_meta( $event_id, '_datelark_timezone', true );
		return '' !== $name ? new \DateTimeZone( $name ) : wp_timezone();
	}
}
