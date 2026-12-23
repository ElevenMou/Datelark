<?php
/**
 * Turns one row of an events file into an event, or a reason to refuse it.
 *
 * The event is a plain array, the same whatever file it came from:
 *
 *  - id          string   The file's own ID, or "". Matches the event on the next import.
 *  - title       string
 *  - start, end  string   Local time in the event's time zone, Y-m-d H:i:s.
 *  - all_day     bool     Start is then 00:00:00 and end 23:59:59.
 *  - timezone    string   Named time zone, or "" for the site's.
 *  - private     bool     Arrives as a draft.
 *
 * The rest are only there when the file has them. A field that is missing is
 * left as it is on an event that was imported before; an empty one is emptied.
 *
 *  - description, excerpt               string    Safe HTML.
 *  - venue                              string[]  name, address, city, region, postcode, country.
 *  - organizers, categories, tags       string[]  Names.
 *  - cost, status_reason                string
 *  - url, online_url                    string    Full http(s) address, or "".
 *  - status                             string    One of Meta::STATUSES.
 *  - featured, hidden                   bool
 *  - rrule                              string    Repeat rule Datelark accepts, or "".
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads rows with a column match and a date order.
 */
final class CsvEvents {

	/**
	 * Words for yes and no, with what spreadsheets write in a few languages.
	 */
	private const YES = array( '1', 'true', 'yes', 'y', 'x', 'on', 'wahr', 'ja', 'vrai', 'oui', 'verdadero', 'sí', 'si', 'vero', 'verdadeiro', 'sim', 'waar' );
	private const NO  = array( '', '0', 'false', 'no', 'n', 'off', 'falsch', 'nein', 'faux', 'non', 'falso', 'não', 'onwaar', 'nee' );

	/**
	 * Reads one row.
	 *
	 * @param string[]           $cells Cells.
	 * @param array<string, int> $map   Field => column number.
	 * @param string             $order Date order, see FileDates.
	 * @return array{event: array<string, mixed>|null, title: string, notes: string[], error: string}
	 */
	public static function read( array $cells, array $map, string $order ): array {
		$cell   = static fn( string $field ): string => isset( $map[ $field ] ) ? trim( (string) ( $cells[ $map[ $field ] ] ?? '' ) ) : '';
		$result = array(
			'event' => null,
			'title' => sanitize_text_field( $cell( 'title' ) ),
			'notes' => array(),
			'error' => '',
		);
		$event  = array(
			'id'    => sanitize_text_field( $cell( 'id' ) ),
			'title' => $result['title'],
		);
		if ( '' === $event['title'] ) {
			$result['error'] = __( 'The title is missing.', 'datelark' );
			return $result;
		}

		// Yes or no cells: anything else is refused, or a private event could go public.
		$answers = array();
		foreach ( array( 'all_day', 'private', 'featured', 'hidden' ) as $field ) {
			$word = function_exists( 'mb_strtolower' ) ? mb_strtolower( $cell( $field ), 'UTF-8' ) : strtolower( $cell( $field ) );
			if ( ! in_array( $word, array_merge( self::YES, self::NO ), true ) ) {
				/* translators: 1: field, such as "Private (yes or no)", 2: text in the file. */
				$result['error'] = sprintf( __( '%1$s: "%2$s" is neither yes nor no.', 'datelark' ), FileColumns::labels()[ $field ], $cell( $field ) );
				return $result;
			}
			$answers[ $field ] = in_array( $word, self::YES, true );
		}

		$event['timezone'] = '';
		if ( '' !== $cell( 'timezone' ) ) {
			$event['timezone'] = self::timezone( $cell( 'timezone' ) );
			if ( '' === $event['timezone'] ) {
				/* translators: %s: time zone as written in the file. */
				$result['error'] = sprintf( __( 'The time zone "%s" is not known. Write a name such as Europe/Paris.', 'datelark' ), $cell( 'timezone' ) );
				return $result;
			}
		}

		$when = self::when( $cell, $order, $answers['all_day'], $result['notes'] );
		if ( is_string( $when ) ) {
			$result['error'] = $when;
			return $result;
		}
		$event            = array_merge( $event, $when );
		$event['private'] = $answers['private'];

		foreach ( array( 'featured', 'hidden' ) as $field ) {
			if ( isset( $map[ $field ] ) ) {
				$event[ $field ] = $answers[ $field ];
			}
		}
		if ( isset( $map['rrule'] ) ) {
			$event['rrule'] = '';
			if ( '' !== $cell( 'rrule' ) ) {
				$zone           = '' !== $event['timezone'] ? new \DateTimeZone( $event['timezone'] ) : wp_timezone();
				$event['rrule'] = Meta::sanitize_rrule( (string) preg_replace( '/^RRULE:/i', '', $cell( 'rrule' ) ) );
				if ( ! Meta::is_usable_rrule( $event['rrule'], $event['start'], $zone ) ) {
					/* translators: %s: repeat rule as written in the file. */
					$result['error'] = sprintf( __( 'The repeat rule "%s" is not supported, or never matches a date.', 'datelark' ), $cell( 'rrule' ) );
					return $result;
				}
			}
		}
		if ( isset( $map['status'] ) ) {
			$status = self::status( $cell( 'status' ) );
			if ( null === $status ) {
				/* translators: %s: status as written in the file. */
				$result['error'] = sprintf( __( 'The status "%s" is not known. Use scheduled, cancelled, postponed, moved online or sold out.', 'datelark' ), $cell( 'status' ) );
				return $result;
			}
			$event['status'] = $status;
		}

		$result['event'] = array_merge( $event, self::texts( $cell, $map, $result['notes'] ) );
		return $result;
	}

	/**
	 * Start, end and all-day of a row.
	 *
	 * @param callable $cell    Reads a field's cell.
	 * @param string   $order   Date order.
	 * @param bool     $all_day Whether the file says so.
	 * @param string[] $notes   Notes, added to.
	 * @return array{start: string, end: string, all_day: bool}|string Dates, or the reason to refuse the row.
	 */
	private static function when( callable $cell, string $order, bool $all_day, array &$notes ) {
		if ( '' === $cell( 'start_date' ) ) {
			return __( 'The start date is missing.', 'datelark' );
		}
		$start = FileDates::date( $cell( 'start_date' ), $order );
		if ( is_string( $start ) ) {
			return $start;
		}
		$end = array(
			'date' => '',
			'time' => '',
		);
		if ( '' !== $cell( 'end_date' ) ) {
			$end = FileDates::date( $cell( 'end_date' ), $order );
			if ( is_string( $end ) ) {
				return $end;
			}
		}
		$no_end_date = '' === $end['date'];
		$end['date'] = $no_end_date ? $start['date'] : $end['date'];

		if ( ! $all_day ) {
			foreach ( array( 'start_time', 'end_time' ) as $field ) {
				if ( '' === $cell( $field ) ) {
					continue;
				}
				$time = FileDates::time( $cell( $field ) );
				if ( null === $time ) {
					/* translators: %s: time as written in the file. */
					return sprintf( __( 'The time "%s" could not be read. Write it as 19:30 or 7:30 PM.', 'datelark' ), $cell( $field ) );
				}
				if ( 'start_time' === $field ) {
					$start['time'] = $time;
				} else {
					$end['time'] = $time;
				}
			}
			if ( '' === $start['time'] ) {
				if ( '' !== $end['time'] ) {
					return __( 'There is an end time but no start time.', 'datelark' );
				}
				if ( '' !== $cell( 'all_day' ) ) {
					return __( 'The start time is missing, and the file says this is not an all-day event.', 'datelark' );
				}
				$all_day = true;
				$notes[] = __( 'No times in the file, so this is an all-day event.', 'datelark' );
			}
		}

		if ( $all_day ) {
			$from = $start['date'] . ' 00:00:00';
			$to   = $end['date'] . ' 23:59:59';
		} else {
			$from = $start['date'] . ' ' . $start['time'];
			if ( '' !== $end['time'] ) {
				$to = $end['date'] . ' ' . $end['time'];
				if ( $no_end_date && $to < $from ) {
					$to      = self::later( $to, '+1 day' );
					$notes[] = __( 'It ends before it starts, so the end is on the next day.', 'datelark' );
				}
			} elseif ( $end['date'] === $start['date'] ) {
				$to      = self::later( $from, '+1 hour' );
				$notes[] = __( 'No end time in the file, so it lasts one hour.', 'datelark' );
			} else {
				return __( 'The event ends on another day, but the end time is missing.', 'datelark' );
			}
		}
		if ( $to < $from ) {
			return __( 'The event ends before it starts.', 'datelark' );
		}
		return array(
			'start'   => $from,
			'end'     => $to,
			'all_day' => $all_day,
		);
	}

	/**
	 * Texts, names and addresses, for the columns the file has.
	 *
	 * @param callable           $cell  Reads a field's cell.
	 * @param array<string, int> $map   Field => column number.
	 * @param string[]           $notes Notes, added to.
	 * @return array<string, mixed>
	 */
	private static function texts( callable $cell, array $map, array &$notes ): array {
		$event = array();
		foreach ( array( 'description', 'excerpt' ) as $field ) {
			if ( isset( $map[ $field ] ) ) {
				$event[ $field ] = self::clean_html( $cell( $field ) );
			}
		}
		foreach ( array( 'organizers', 'categories', 'tags' ) as $field ) {
			if ( isset( $map[ $field ] ) ) {
				$event[ $field ] = self::names( $cell( $field ) );
			}
		}
		if ( isset( $map['cost'] ) ) {
			$event['cost'] = TecMapper::cost( $cell( 'cost' ), $cell( 'currency' ), strtolower( $cell( 'currency_position' ) ) );
		}
		if ( isset( $map['status_reason'] ) ) {
			$event['status_reason'] = sanitize_text_field( $cell( 'status_reason' ) );
		}
		foreach ( array( 'url', 'online_url' ) as $field ) {
			if ( isset( $map[ $field ] ) ) {
				$event[ $field ] = self::address( $cell( $field ) );
				if ( '' === $event[ $field ] && '' !== $cell( $field ) ) {
					/* translators: 1: field, such as "Website", 2: text in the file. */
					$notes[] = sprintf( __( '%1$s left out: "%2$s" is not a full web address starting with https://.', 'datelark' ), FileColumns::labels()[ $field ], $cell( $field ) );
				}
			}
		}

		if ( isset( $map['venue'] ) ) {
			$name = $cell( 'venue' );
			// Google Calendar's location is often the link of an online meeting.
			$link = self::address( $name );
			if ( '' !== $link && empty( $event['online_url'] ) ) {
				$event['online_url'] = $link;
				$name                = '';
				$notes[]             = __( 'The place is a web address, so it became the online link.', 'datelark' );
			}
			$event['venue'] = array( 'name' => sanitize_text_field( $name ) );
			foreach ( array( 'address', 'city', 'region', 'postcode', 'country' ) as $part ) {
				$event['venue'][ $part ] = sanitize_text_field( $cell( 'venue_' . $part ) );
			}
			if ( '' === $event['venue']['name'] && '' !== implode( '', $event['venue'] ) ) {
				$notes[] = __( 'The venue has an address but no name, so it was left out.', 'datelark' );
			}
		}
		return $event;
	}

	/**
	 * Safe HTML from a file: WordPress's rules for posts, whoever imports, and
	 * no blocks or shortcodes, which could run code of other plugins.
	 *
	 * @param string $html Text or HTML from the file.
	 */
	public static function clean_html( string $html ): string {
		$html = str_replace( "\r", "\n", str_replace( "\r\n", "\n", $html ) );
		do {
			$before = $html;
			// Blocks are written as comments. Removing one can join two halves of another.
			$html = wp_kses_post( (string) preg_replace( '/<!--.*?(?:-->|$)/s', '', $html ) );
		} while ( $before !== $html && str_contains( $html, '<!--' ) );
		return trim( str_replace( '[', '&#91;', $html ) );
	}

	/**
	 * A full http or https address, or "".
	 *
	 * @param string $value Text.
	 */
	private static function address( string $value ): string {
		return Meta::is_web_address( $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
	}

	/**
	 * Names separated by commas, once each.
	 *
	 * @param string $value Text.
	 * @return string[]
	 */
	private static function names( string $value ): array {
		$names = array();
		foreach ( explode( ',', $value ) as $name ) {
			$name = sanitize_text_field( $name );
			if ( '' !== $name ) {
				$names[ strtolower( $name ) ] = $name;
			}
		}
		return array_values( $names );
	}

	/**
	 * A time zone's proper name, or "" when it is not known.
	 *
	 * @param string $value Text.
	 */
	private static function timezone( string $value ): string {
		$value = strtolower( str_replace( ' ', '_', $value ) );
		foreach ( timezone_identifiers_list() as $name ) {
			if ( strtolower( $name ) === $value ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Datelark's status for a word in English or the site's language, or null.
	 *
	 * @param string $value Text.
	 */
	private static function status( string $value ): ?string {
		$value = strtolower( trim( $value ) );
		if ( in_array( $value, array( '', 'confirmed', 'canceled' ), true ) ) {
			return 'canceled' === $value ? 'cancelled' : 'scheduled';
		}
		$slug = str_replace( array( ' ', '-' ), '_', $value );
		if ( in_array( $slug, Meta::STATUSES, true ) ) {
			return $slug;
		}
		foreach ( Details::status_labels() as $status => $label ) {
			if ( strtolower( $label ) === $value ) {
				return $status;
			}
		}
		return null;
	}

	/**
	 * A local time moved by days or hours on the clock.
	 *
	 * @param string $local Y-m-d H:i:s.
	 * @param string $by    Such as "+1 day".
	 */
	private static function later( string $local, string $by ): string {
		$date = new \DateTimeImmutable( $local, new \DateTimeZone( 'UTC' ) );
		return $date->modify( $by )->format( Meta::DATETIME_FORMAT );
	}
}
