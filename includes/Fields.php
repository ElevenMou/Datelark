<?php
/**
 * Event fields as plain text: one list of fields, one place that works out
 * their values, for the block bindings source and the editor.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * The event field registry.
 */
final class Fields {

	/**
	 * Values already worked out on this request, by event and date.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $memo = array();

	/**
	 * Every field: key => label and kind ("text" for words, "url" for an address).
	 *
	 * @return array<string, array{label: string, kind: string}>
	 */
	public static function all(): array {
		$fields = array(
			'date'          => array( __( 'Event date', 'datelark' ), 'text' ),
			'time'          => array( __( 'Event time', 'datelark' ), 'text' ),
			'datetime'      => array( __( 'Event date and time', 'datelark' ), 'text' ),
			'repeat'        => array( __( 'Repeat summary', 'datelark' ), 'text' ),
			'venue'         => array( __( 'Venue name', 'datelark' ), 'text' ),
			'venue_address' => array( __( 'Venue address', 'datelark' ), 'text' ),
			'organizers'    => array( __( 'Organizers', 'datelark' ), 'text' ),
			'event_series'  => array( __( 'Event series', 'datelark' ), 'text' ),
			'cost'          => array( __( 'Cost', 'datelark' ), 'text' ),
			'status'        => array( __( 'Status notice', 'datelark' ), 'text' ),
			'website'       => array( __( 'Event website', 'datelark' ), 'url' ),
			'online'        => array( __( 'Online event link', 'datelark' ), 'url' ),
			'series_page'   => array( __( 'Event series page', 'datelark' ), 'url' ),
			'google'        => array( __( 'Add to Google Calendar link', 'datelark' ), 'url' ),
			'outlook_365'   => array( __( 'Add to Outlook (Microsoft 365) link', 'datelark' ), 'url' ),
			'outlook_com'   => array( __( 'Add to Outlook.com link', 'datelark' ), 'url' ),
			'ics'           => array( __( 'Download .ics link', 'datelark' ), 'url' ),
		);
		$fields = array_map(
			static function ( array $field ): array {
				return array(
					'label' => $field[0],
					'kind'  => $field[1],
				);
			},
			$fields
		);

		/**
		 * Filters the fields of the "datelark/event" block bindings source.
		 * Add-ons add their own here and give their values with the
		 * `datelark_binding_values` filter.
		 *
		 * @param array<string, array{label: string, kind: string}> $fields Key => label and kind ("text" or "url").
		 */
		$filtered = apply_filters( 'datelark_binding_fields', $fields );
		$fields   = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $field ) {
			$key = is_string( $key ) ? sanitize_key( $key ) : '';
			if ( '' === $key || ! is_array( $field ) || ! isset( $field['label'] ) || ! is_scalar( $field['label'] ) ) {
				continue;
			}
			$fields[ $key ] = array(
				'label' => (string) $field['label'],
				'kind'  => 'url' === ( $field['kind'] ?? 'text' ) ? 'url' : 'text',
			);
		}
		return $fields;
	}

	/**
	 * Whether an event's details may be shown to the current visitor: a
	 * Datelark event, not behind a password, and either public or readable
	 * by the current user (so editors still see previews of drafts).
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function can_show( int $event_id ): bool {
		if ( ! $event_id || PostTypes::EVENT !== get_post_type( $event_id ) || post_password_required( $event_id ) ) {
			return false;
		}
		return is_post_publicly_viewable( $event_id ) || current_user_can( 'read_post', $event_id );
	}

	/**
	 * One field's value for the date shown, as plain text (not escaped).
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $field    Field key.
	 * @return string '' when the event has no value for it.
	 */
	public static function value( int $event_id, string $field ): string {
		return self::values( $event_id )[ $field ] ?? '';
	}

	/**
	 * Every field's value for one date of an event.
	 *
	 * @param int         $event_id Event post ID.
	 * @param object|null $row      Occurrence; the date shown on this request by default.
	 * @return array<string, string>
	 */
	public static function values( int $event_id, ?object $row = null ): array {
		$row = $row ?? Permalinks::occurrence_for( $event_id );
		// Calendar links depend on the clock; the site matters after switch_to_blog().
		$key = get_current_blog_id() . '|' . $event_id . '|' . ( $row ? $row->start_local : '' ) . '|' . determine_locale() . '|' . Clock::now()->format( 'YmdHi' );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}

		$values = array_fill_keys( array_keys( self::all() ), '' );

		if ( $row ) {
			$values = array_merge( $values, self::when( $event_id, $row ) );
			if ( Calendar::offers( $event_id, $row ) ) {
				$values['google']      = Calendar::google_url( $event_id, $row );
				$values['outlook_365'] = Calendar::outlook_url( $event_id, $row, 'outlook_365' );
				$values['outlook_com'] = Calendar::outlook_url( $event_id, $row, 'outlook_com' );
				$values['ics']         = Calendar::ics_url( $event_id, $row );
			}
		}

		if ( Permalinks::is_series( $event_id ) ) {
			$values['repeat'] = Summary::describe( Continuation::shown_rule( $event_id ), (string) get_post_meta( $event_id, '_datelark_start', true ) );
		}

		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$values['venue']         = self::plain( get_the_title( $venue_id ) );
			$values['venue_address'] = self::venue_address( $venue_id );
		}

		$organizers = array();
		foreach ( (array) get_post_meta( $event_id, '_datelark_organizer_ids', true ) as $organizer_id ) {
			$organizer_id = (int) $organizer_id;
			if ( $organizer_id && 'publish' === get_post_status( $organizer_id ) ) {
				$title = self::plain( get_the_title( $organizer_id ) );
				if ( '' !== $title ) {
					$organizers[] = $title;
				}
			}
		}
		$values['organizers'] = implode( ', ', $organizers );

		$groups = get_the_terms( $event_id, PostTypes::EVENT_SERIES );
		if ( is_array( $groups ) && $groups ) {
			usort( $groups, static fn( \WP_Term $a, \WP_Term $b ): int => strnatcasecmp( $a->name, $b->name ) );
			$values['event_series'] = implode( ', ', array_map( static fn( \WP_Term $term ): string => self::plain( $term->name ), $groups ) );
			// A link has one address: the first series named.
			$link                  = get_term_link( $groups[0] );
			$values['series_page'] = is_string( $link ) ? $link : '';
		}

		$values['cost']    = (string) get_post_meta( $event_id, '_datelark_cost', true );
		$values['website'] = (string) get_post_meta( $event_id, '_datelark_url', true );
		$values['online']  = (string) get_post_meta( $event_id, '_datelark_online_url', true );

		$labels           = Details::status_labels();
		$status           = (string) get_post_meta( $event_id, '_datelark_status', true );
		$values['status'] = $labels[ $status ] ?? '';

		/**
		 * Filters the field values of one date of an event, as plain text (not
		 * escaped). Add-ons fill in the fields they added with the
		 * `datelark_binding_fields` filter.
		 *
		 * @param array<string, string> $values   Field key => value; '' when the event has none.
		 * @param int                   $event_id Event post ID.
		 * @param object|null           $row      Occurrence shown, if any.
		 */
		$filtered = apply_filters( 'datelark_binding_values', $values, $event_id, $row );
		foreach ( is_array( $filtered ) ? $filtered : array() as $field => $value ) {
			if ( isset( $values[ $field ] ) && is_scalar( $value ) ) {
				$values[ $field ] = (string) $value;
			}
		}

		self::$memo[ $key ] = $values;
		return $values;
	}

	/**
	 * Forgets values worked out on this request. For tests, and after a save.
	 */
	public static function reset(): void {
		self::$memo = array();
	}

	/**
	 * Date, time and "date and time" texts for one occurrence.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @return array{date: string, time: string, datetime: string}
	 */
	private static function when( int $event_id, object $row ): array {
		$date_format = (string) get_option( 'date_format' );
		$span        = Details::span( $row );
		$start_date  = Blocks::format_local( $row->start_local, $date_format );
		$tz          = Details::event_timezone_label( $event_id );
		$with_tz     = static function ( string $text ) use ( $tz ): string {
			return '' !== $tz ? $text . ' (' . $tz . ')' : $text;
		};

		$date = $start_date;
		if ( $span['end_day'] > $span['start_day'] ) {
			$date = sprintf(
				/* translators: 1: first date, 2: last date of an event that runs over several days. */
				__( '%1$s to %2$s', 'datelark' ),
				$start_date,
				Blocks::format_local( $span['end_local'], $date_format )
			);
		}

		if ( $span['all_day'] ) {
			return array(
				'date'     => $date,
				'time'     => __( 'All day', 'datelark' ),
				'datetime' => $date,
			);
		}

		$time = $with_tz( Details::time_range( $row ) );

		if ( $span['end_day'] > $span['start_day'] ) {
			$datetime = $with_tz(
				sprintf(
					/* translators: 1: first date, 2: last date of an event that runs over several days. */
					__( '%1$s to %2$s', 'datelark' ),
					Details::date_and_time_text( $row->start_local, $date_format ),
					Details::date_and_time_text( $row->end_local, $date_format )
				)
			);
		} else {
			$datetime = sprintf(
				/* translators: 1: a date, 2: a time of day. */
				__( '%1$s, %2$s', 'datelark' ),
				$start_date,
				$time
			);
		}

		return array(
			'date'     => $date,
			'time'     => $time,
			'datetime' => $datetime,
		);
	}

	/**
	 * A venue's address on one line.
	 *
	 * @param int $venue_id Venue post ID.
	 */
	public static function venue_address( int $venue_id ): string {
		$parts = array();
		foreach ( array( '_datelark_address', '_datelark_city', '_datelark_region', '_datelark_postcode', '_datelark_country' ) as $meta_key ) {
			$value = trim( (string) get_post_meta( $venue_id, $meta_key, true ) );
			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * A post title as plain text: get_the_title() returns texturized HTML.
	 *
	 * @param string $title Title HTML.
	 */
	public static function plain( string $title ): string {
		return html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
