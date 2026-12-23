<?php
/**
 * Reads an .ics calendar file into its events, as raw properties.
 *
 * Follows RFC 5545: long lines are folded, a property has a name, parameters
 * and a value, and components sit between BEGIN and END. Only the properties
 * an event page can use are kept. Guests, the organizer's address, conference
 * details, X- properties and attachments never leave this class.
 *
 * A damaged event is kept with the reason, so it can be reported while the
 * rest of the file is still read.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a calendar file into events.
 */
final class IcsReader {

	/**
	 * Properties kept from an event.
	 */
	private const KEPT = array( 'UID', 'SEQUENCE', 'DTSTAMP', 'DTSTART', 'DTEND', 'DURATION', 'RRULE', 'EXRULE', 'RDATE', 'EXDATE', 'RECURRENCE-ID', 'SUMMARY', 'DESCRIPTION', 'LOCATION', 'CATEGORIES', 'URL', 'STATUS', 'CLASS', 'X-DATELARK-STATUS', 'X-DATELARK-TITLE' );

	/**
	 * Parameters kept with them.
	 */
	private const PARAMETERS = array( 'TZID', 'VALUE', 'RANGE' );

	/**
	 * Whether a file looks like a calendar file, whatever its name.
	 *
	 * @param string $bytes File contents.
	 */
	public static function is_calendar( string $bytes ): bool {
		return 0 === strncasecmp( ltrim( self::without_bom( substr( $bytes, 0, 200 ) ) ), 'BEGIN:VCALENDAR', 15 );
	}

	/**
	 * Reads a file's contents.
	 *
	 * Events with the same UID come together as one unit: a series and the
	 * changes of its dates. Units keep the order of the file.
	 *
	 * An event is an array: line (where it begins), zone (the calendar's own
	 * time zone, as written), error (why it cannot be used, or "") and props
	 * (name => list of value and parameters).
	 *
	 * @param string $bytes File contents.
	 * @return array{units: array<int, array<int, array<string, mixed>>>, count: int}|\WP_Error
	 */
	public static function read( string $bytes ) {
		if ( strlen( $bytes ) > CsvReader::MAX_BYTES ) {
			/* translators: %s: size, such as "5 MB". */
			return self::error( sprintf( __( 'This file is too big. The limit is %s. Split it into smaller files.', 'datelark' ), size_format( CsvReader::MAX_BYTES ) ) );
		}
		if ( str_starts_with( $bytes, "PK\x03\x04" ) ) {
			return self::error( __( 'This is a .zip file. Unzip it first, then choose the .ics file inside.', 'datelark' ) );
		}
		$bytes = self::without_bom( $bytes );
		if ( '' === trim( $bytes ) ) {
			return self::error( __( 'This file is empty.', 'datelark' ) );
		}
		if ( ! self::is_calendar( $bytes ) ) {
			return self::error( __( 'This is not a calendar file: it does not begin with BEGIN:VCALENDAR. Export the calendar again, then choose the new file.', 'datelark' ) );
		}

		$events = self::events( $bytes );
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		if ( ! $events ) {
			return self::error( __( 'There are no events in this calendar file.', 'datelark' ) );
		}
		$units = array();
		foreach ( $events as $event ) {
			$uid = trim( (string) ( $event['props']['UID'][0]['value'] ?? '' ) );
			// Without an ID nothing ties two events together.
			$units[ '' === $uid ? 'line ' . $event['line'] : 'uid ' . $uid ][] = $event;
		}
		return array(
			'units' => array_values( $units ),
			'count' => count( $events ),
		);
	}

	/**
	 * Every VEVENT of the file.
	 *
	 * @param string $bytes File contents.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	private static function events( string $bytes ) {
		$events = array();
		$event  = null;    // The event being read.
		$inside = array(); // Components open inside it, or beside it in the calendar.
		$first  = 0;       // The calendar's first event.
		$zone   = '';

		$close = static function ( string $error = '' ) use ( &$events, &$event, &$inside ): void {
			if ( '' !== $error && '' === $event['error'] ) {
				$event['error'] = $error;
			}
			$events[] = self::checked( $event );
			$event    = null;
			$inside   = array();
		};

		foreach ( self::lines( $bytes ) as $number => $line ) {
			$length = strcspn( $line, ';:' );
			$name   = strtoupper( substr( $line, 0, $length ) );
			$what   = 'BEGIN' === $name || 'END' === $name ? strtoupper( trim( substr( $line, $length + 1 ) ) ) : '';

			if ( 'BEGIN' === $name && in_array( $what, array( 'VEVENT', 'VCALENDAR' ), true ) ) {
				if ( $event ) {
					$close( self::unfinished() );
				}
				$inside = array();
				if ( 'VCALENDAR' === $what ) {
					self::set_zone( $events, $first, $zone );
					$first = count( $events );
					$zone  = '';
					continue;
				}
				if ( count( $events ) >= CsvReader::MAX_ROWS ) {
					/* translators: %s: number of events. */
					return self::error( sprintf( __( 'This file has more than %s events. Split it into smaller files.', 'datelark' ), number_format_i18n( CsvReader::MAX_ROWS ) ) );
				}
				$event = array(
					'line'  => $number,
					'zone'  => '',
					'error' => '',
					'props' => array(),
				);
			} elseif ( 'END' === $name && $event && in_array( $what, array( 'VEVENT', 'VCALENDAR' ), true ) ) {
				$close( 'VEVENT' === $what && ! $inside ? '' : self::unfinished() );
			} elseif ( 'BEGIN' === $name ) {
				$inside[] = $what;
			} elseif ( 'END' === $name ) {
				if ( end( $inside ) === $what ) {
					array_pop( $inside );
				} elseif ( $event && '' === $event['error'] ) {
					$event['error'] = self::unreadable( $number );
				}
			} elseif ( $inside ) {
				continue; // A reminder, a task or a time zone's own rules.
			} elseif ( $event ) {
				self::add( $event, $name, $line, $number );
			} elseif ( 'X-WR-TIMEZONE' === $name ) {
				$zone = trim( substr( $line, strpos( $line, ':' ) + 1 ) );
			}
		}
		if ( $event ) {
			$close( self::unfinished() );
		}
		self::set_zone( $events, $first, $zone );
		return $events;
	}

	/**
	 * Adds one property to an event.
	 *
	 * @param array<string, mixed> $event  Event, changed in place.
	 * @param string               $name   Property name, upper case.
	 * @param string               $line   Whole line.
	 * @param int                  $number Its line number.
	 */
	private static function add( array &$event, string $name, string $line, int $number ): void {
		if ( ! in_array( $name, self::KEPT, true ) ) {
			// Not needed, but a line that is no property means the event is damaged.
			if ( '' === $event['error'] && ( ! preg_match( '/^[A-Z0-9-]+$/D', $name ) || ! str_contains( $line, ':' ) ) ) {
				$event['error'] = self::unreadable( $number );
			}
			return;
		}
		$parameters = array();
		$at         = strlen( $name );
		while ( ';' === ( $line[ $at ] ?? '' ) && preg_match( '/;([A-Za-z0-9-]+)=((?:"[^"]*"|[^";:,]*)(?:,(?:"[^"]*"|[^";:,]*))*)/A', $line, $found, 0, $at ) ) {
			$key = strtoupper( $found[1] );
			if ( in_array( $key, self::PARAMETERS, true ) ) {
				$parameters[ $key ] = trim( $found[2], '"' );
			}
			$at += strlen( $found[0] );
		}
		if ( ':' !== ( $line[ $at ] ?? '' ) ) {
			$event['error'] = '' === $event['error'] ? self::unreadable( $number ) : $event['error'];
			return;
		}
		$event['props'][ $name ][] = array( 'value' => substr( $line, $at + 1 ) ) + $parameters;
	}

	/**
	 * An event whose texts can be stored: anything that is not UTF-8 is refused.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, mixed>
	 */
	private static function checked( array $event ): array {
		foreach ( $event['props'] as $name => $values ) {
			foreach ( $values as $value ) {
				if ( 1 !== preg_match( '//u', implode( '', $value ) ) ) {
					unset( $event['props'][ $name ] );
					if ( '' === $event['error'] ) {
						$event['error'] = __( 'Its text has letters that cannot be read. Export the calendar again as UTF-8.', 'datelark' );
					}
					break;
				}
			}
		}
		return $event;
	}

	/**
	 * Writes the calendar's time zone on its events: it may be named after them.
	 *
	 * @param array<int, array<string, mixed>> $events Events, changed in place.
	 * @param int                              $first  The calendar's first event.
	 * @param string                           $zone   Time zone as written.
	 */
	private static function set_zone( array &$events, int $first, string $zone ): void {
		$count = count( $events );
		$zone  = 1 === preg_match( '//u', $zone ) ? $zone : '?';
		for ( $at = $first; $at < $count; $at++ ) {
			$events[ $at ]['zone'] = $zone;
		}
	}

	/**
	 * The unfolded lines, by the number of the line they begin on.
	 *
	 * Lines are joined as bytes: a fold may cut a letter in two.
	 *
	 * @param string $bytes File contents.
	 * @return \Generator<int, string>
	 */
	private static function lines( string $bytes ): \Generator {
		$bytes  = str_replace( "\r", "\n", str_replace( "\r\n", "\n", $bytes ) );
		$number = 0;
		$begin  = 0;
		$line   = '';
		foreach ( explode( "\n", $bytes ) as $part ) {
			++$number;
			if ( '' !== $part && ( ' ' === $part[0] || "\t" === $part[0] ) ) {
				$line .= substr( $part, 1 );
				continue;
			}
			if ( '' !== trim( $line ) ) {
				yield $begin => $line;
			}
			$line  = $part;
			$begin = $number;
		}
		if ( '' !== trim( $line ) ) {
			yield $begin => $line;
		}
	}

	/**
	 * Text without the invisible mark some programs put first.
	 *
	 * @param string $bytes File contents.
	 */
	private static function without_bom( string $bytes ): string {
		return str_starts_with( $bytes, "\xEF\xBB\xBF" ) ? substr( $bytes, 3 ) : $bytes;
	}

	/**
	 * Reason for a line that cannot be read.
	 *
	 * @param int $number Line number.
	 */
	private static function unreadable( int $number ): string {
		/* translators: %d: line number in the file. */
		return sprintf( __( 'Line %d of the file is damaged.', 'datelark' ), $number );
	}

	/**
	 * Reason for an event that stops halfway.
	 */
	private static function unfinished(): string {
		return __( 'This event has no proper end in the file, so part of it may be missing.', 'datelark' );
	}

	/**
	 * An error about the whole file.
	 *
	 * @param string $message Message.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'datelark_file', $message, array( 'status' => 400 ) );
	}
}
