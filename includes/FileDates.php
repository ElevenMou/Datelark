<?php
/**
 * Reads dates and times written by people and spreadsheets.
 *
 * Never guesses: a date that could mean two days is only read once the order
 * is known, and anything else that is unclear is refused with a reason.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Date and time cells to "Y-m-d" and "H:i:s".
 */
final class FileDates {

	/**
	 * Ways to order a date written in numbers with the year last.
	 */
	public const ORDERS = array( 'dmy', 'mdy' );

	/**
	 * English month names, by their first three letters.
	 */
	private const MONTHS = array( 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec' );

	/**
	 * Works out from every date in the file whether the day or the month comes first.
	 *
	 * @param iterable $cells Date cells, as text.
	 * @return array{order: string, unclear: bool, example: string} Order "" when it does not matter or is unclear.
	 */
	public static function order( iterable $cells ): array {
		$votes   = array();
		$example = '';
		foreach ( $cells as $cell ) {
			$numbers = self::year_last( self::split_time( $cell )[0] );
			if ( ! $numbers ) {
				continue;
			}
			list( $first, $second ) = $numbers;
			if ( $first > 12 && $second <= 12 ) {
				$votes['dmy'] = true;
			} elseif ( $second > 12 && $first <= 12 ) {
				$votes['mdy'] = true;
			} elseif ( $first !== $second && '' === $example ) {
				$example = trim( $cell );
			}
		}
		// Every date is clear by itself, or the whole file agrees.
		if ( 1 === count( $votes ) ) {
			return array(
				'order'   => (string) key( $votes ),
				'unclear' => false,
				'example' => '',
			);
		}
		// Some dates say one thing and some the other, or none says anything.
		return array(
			'order'   => '',
			'unclear' => '' !== $example,
			'example' => $example,
		);
	}

	/**
	 * Reads a date cell. It may also hold a time, as "2026-05-30 19:30".
	 *
	 * @param string $cell  Cell.
	 * @param string $order "dmy", "mdy", or "" when no date in the file needs it.
	 * @return array{date: string, time: string}|string The date and time ("" when none), or the reason it was refused.
	 */
	public static function date( string $cell, string $order ) {
		list( $day, $clock ) = self::split_time( $cell );

		$time = '';
		if ( '' !== $clock ) {
			if ( preg_match( '/(?:z|[+\-]\d{2}:?\d{2})$/i', $clock ) ) {
				/* translators: %s: date as written in the file. */
				return sprintf( __( 'The date "%s" holds a UTC offset. Write the local time, and the time zone in its own column.', 'datelark' ), $cell );
			}
			$time = self::time( $clock );
			if ( null === $time ) {
				/* translators: %s: date as written in the file. */
				return sprintf( __( 'The date "%s" could not be read.', 'datelark' ), $cell );
			}
			// Spreadsheets add midnight to a date that has no time.
			$time = '00:00:00' === $time ? '' : $time;
		}

		$parts = self::parts( $day, $order );
		if ( is_string( $parts ) ) {
			return $parts;
		}
		list( $year, $month, $number ) = $parts;
		if ( $year < 1900 || $year > 2199 || ! checkdate( $month, $number, $year ) ) {
			/* translators: %s: date as written in the file. */
			return sprintf( __( 'The date "%s" does not exist.', 'datelark' ), $cell );
		}
		return array(
			'date' => sprintf( '%04d-%02d-%02d', $year, $month, $number ),
			'time' => $time,
		);
	}

	/**
	 * Reads a time cell, such as "19:30", "7:30 PM" or "19.30".
	 *
	 * @param string $cell Cell.
	 * @return string|null "H:i:s", or null when it is not a time.
	 */
	public static function time( string $cell ): ?string {
		// Some spreadsheets put a narrow or non-breaking space before AM and PM.
		$cell = strtolower( trim( (string) preg_replace( '/[\s\x{00A0}\x{202F}]+/u', ' ', $cell ) ) );
		if ( ! preg_match( '/^(\d{1,2})(?:[:.h](\d{2}))?(?::(\d{2}))?(?: ?([ap])\.?m\.?)?$/', $cell, $found, PREG_UNMATCHED_AS_NULL ) ) {
			return null;
		}
		$hour   = (int) $found[1];
		$minute = (int) $found[2];
		$second = (int) $found[3];
		$half   = $found[4];
		// A number alone is not a time.
		if ( null === $found[2] && null === $half ) {
			return null;
		}
		if ( null !== $half ) {
			if ( $hour < 1 || $hour > 12 ) {
				return null;
			}
			$hour = $hour % 12 + ( 'p' === $half ? 12 : 0 );
		}
		if ( $hour > 23 || $minute > 59 || $second > 59 ) {
			return null;
		}
		return sprintf( '%02d:%02d:%02d', $hour, $minute, $second );
	}

	/**
	 * Year, month and day of a date without a time.
	 *
	 * @param string $day   Date.
	 * @param string $order "dmy", "mdy" or "".
	 * @return array{0: int, 1: int, 2: int}|string Parts, or the reason it was refused.
	 */
	private static function parts( string $day, string $order ) {
		// Year first can only mean year, month, day.
		if ( preg_match( '#^(\d{4})([/.\-])(\d{1,2})\2(\d{1,2})$#', $day, $found ) ) {
			return array( (int) $found[1], (int) $found[3], (int) $found[4] );
		}
		if ( preg_match( '/^((?:19|20|21)\d{2})(\d{2})(\d{2})$/', $day, $found ) ) {
			return array( (int) $found[1], (int) $found[2], (int) $found[3] );
		}

		$numbers = self::year_last( $day );
		if ( $numbers ) {
			list( $first, $second, $year ) = $numbers;
			if ( '' === $order && $first !== $second && $first <= 12 && $second <= 12 ) {
				/* translators: %s: date as written in the file. */
				return sprintf( __( 'It is not clear which is the day and which the month in "%s".', 'datelark' ), $day );
			}
			$day_first = 'dmy' === $order || ( '' === $order && $first > 12 );
			return $day_first ? array( $year, $second, $first ) : array( $year, $first, $second );
		}

		if ( preg_match( '#^\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2}$#', $day ) ) {
			/* translators: %s: date as written in the file. */
			return sprintf( __( 'The date "%s" has a year of two digits. Write all four.', 'datelark' ), $day );
		}

		// A month by name, such as 30 May 2026 or Sat, May 30th, 2026.
		$plain = strtolower( (string) preg_replace( '/^(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?,?\s+/i', '', $day ) );
		$found = array();
		if ( preg_match( '/^(\d{1,2})(?:st|nd|rd|th)?[\s.\-]+([a-z]{3,9})\.?,?[\s\-]+(\d{4})$/', $plain, $found ) ) {
			$name = $found[2];
			$date = (int) $found[1];
		} elseif ( preg_match( '/^([a-z]{3,9})\.?[\s\-]+(\d{1,2})(?:st|nd|rd|th)?,?[\s\-]+(\d{4})$/', $plain, $found ) ) {
			$name = $found[1];
			$date = (int) $found[2];
		}
		$month = isset( $name ) ? self::month( $name ) : 0;
		if ( $month ) {
			return array( (int) $found[3], $month, $date );
		}
		/* translators: %s: date as written in the file. */
		return sprintf( __( 'The date "%s" could not be read. Write it as 2026-05-30.', 'datelark' ), $day );
	}

	/**
	 * The three numbers of a date with the year last, or null for any other date.
	 *
	 * @param string $day Date without a time.
	 * @return array{0: int, 1: int, 2: int}|null
	 */
	private static function year_last( string $day ): ?array {
		if ( ! preg_match( '#^(\d{1,2})([/.\-])(\d{1,2})\2(\d{4})$#', $day, $found ) ) {
			return null;
		}
		return array( (int) $found[1], (int) $found[3], (int) $found[4] );
	}

	/**
	 * Month number of an English name or its short form, or 0.
	 *
	 * @param string $name Name, in lower case.
	 */
	private static function month( string $name ): int {
		$index = array_search( substr( $name, 0, 3 ), self::MONTHS, true );
		if ( false === $index ) {
			return 0;
		}
		$full = strtolower( gmdate( 'F', gmmktime( 0, 0, 0, (int) $index + 1, 1, 2026 ) ) );
		return str_starts_with( $full, $name ) || 'sept' === $name ? (int) $index + 1 : 0;
	}

	/**
	 * Splits "2026-05-30 19:30" or "2026-05-30T19:30:00Z" in two.
	 *
	 * @param string $cell Cell.
	 * @return array{0: string, 1: string} Date, and time or "".
	 */
	private static function split_time( string $cell ): array {
		$cell = trim( (string) preg_replace( '/[\s\x{00A0}\x{202F}]+/u', ' ', $cell ) );
		if ( preg_match( '/^(.*\d{4}|\d{4}\D.*\d)(?:t|,? )(\d{1,2}(?:[:.]\d{2}){1,2}.*|\d{1,2} ?[ap]\.?m\.?)$/i', $cell, $found ) ) {
			return array( $found[1], trim( $found[2] ) );
		}
		return array( $cell, '' );
	}
}
