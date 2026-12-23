<?php
/**
 * Reads and checks iCalendar repeat rules (RRULE).
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a rule into its parts and refuses anything the engine cannot handle safely.
 *
 * Accepted: FREQ (daily, weekly, monthly, yearly), INTERVAL, COUNT, UNTIL,
 * BYDAY, BYMONTHDAY, BYMONTH, BYSETPOS and WKST, within the limits below.
 * Refused: hourly and shorter repeats, BYHOUR, BYMINUTE, BYSECOND, BYWEEKNO,
 * BYYEARDAY, COUNT together with UNTIL, and unknown or repeated parts.
 */
final class RuleParser {

	/**
	 * Repeat frequencies an events calendar needs.
	 */
	public const FREQUENCIES = array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' );

	/**
	 * Most dates a COUNT may ask for, the same as the row cap per event.
	 */
	public const MAX_COUNT = 1000;

	/**
	 * Largest INTERVAL.
	 */
	public const MAX_INTERVAL = 99;

	/**
	 * Week day codes.
	 */
	private const DAYS = array( 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' );

	/**
	 * Parts in the order they are written back.
	 */
	private const ORDER = array( 'FREQ', 'INTERVAL', 'BYMONTH', 'BYMONTHDAY', 'BYDAY', 'BYSETPOS', 'WKST', 'COUNT', 'UNTIL' );

	/**
	 * Splits and checks a rule.
	 *
	 * @param string $rule Rule without the "RRULE:" prefix, e.g. FREQ=MONTHLY;BYDAY=-1FR.
	 * @return array<string, string>|null Parts keyed by name, or null when the rule is refused.
	 */
	public static function parse( string $rule ): ?array {
		$rule = strtoupper( trim( $rule ) );
		$rule = (string) preg_replace( '/^RRULE:/', '', $rule );
		if ( '' === $rule ) {
			return null;
		}

		$parts = array();
		foreach ( explode( ';', rtrim( $rule, ';' ) ) as $pair ) {
			$bits = explode( '=', $pair );
			if ( 2 !== count( $bits ) || '' === $bits[1] || isset( $parts[ $bits[0] ] ) || ! in_array( $bits[0], self::ORDER, true ) ) {
				return null;
			}
			$parts[ $bits[0] ] = $bits[1];
		}

		if ( ! isset( $parts['FREQ'] ) || ! in_array( $parts['FREQ'], self::FREQUENCIES, true ) ) {
			return null;
		}
		if ( isset( $parts['COUNT'], $parts['UNTIL'] ) ) {
			return null;
		}
		if ( isset( $parts['INTERVAL'] ) && ! self::is_int_in( $parts['INTERVAL'], 1, self::MAX_INTERVAL ) ) {
			return null;
		}
		if ( isset( $parts['COUNT'] ) && ! self::is_int_in( $parts['COUNT'], 1, self::MAX_COUNT ) ) {
			return null;
		}
		if ( isset( $parts['UNTIL'] ) && null === self::parse_until_parts( $parts['UNTIL'] ) ) {
			return null;
		}
		if ( isset( $parts['WKST'] ) && ! in_array( $parts['WKST'], self::DAYS, true ) ) {
			return null;
		}
		if ( isset( $parts['BYMONTH'] ) && ! self::all( $parts['BYMONTH'], static fn( $v ) => self::is_int_in( $v, 1, 12 ) ) ) {
			return null;
		}
		if ( isset( $parts['BYMONTHDAY'] ) ) {
			// The standard does not allow BYMONTHDAY with a weekly rule.
			if ( 'WEEKLY' === $parts['FREQ'] || ! self::all( $parts['BYMONTHDAY'], static fn( $v ) => self::is_signed_in( $v, 31 ) ) ) {
				return null;
			}
		}
		if ( isset( $parts['BYDAY'] ) && ! self::valid_byday( $parts['BYDAY'], $parts['FREQ'] ) ) {
			return null;
		}
		if ( isset( $parts['BYSETPOS'] ) ) {
			// BYSETPOS only means something next to another BYxxx part.
			$has_by = isset( $parts['BYDAY'] ) || isset( $parts['BYMONTHDAY'] ) || isset( $parts['BYMONTH'] );
			if ( ! $has_by || ! self::all( $parts['BYSETPOS'], static fn( $v ) => self::is_signed_in( $v, 5 ) ) ) {
				return null;
			}
		}

		$ordered = array();
		foreach ( self::ORDER as $key ) {
			if ( isset( $parts[ $key ] ) ) {
				$ordered[ $key ] = $parts[ $key ];
			}
		}
		return $ordered;
	}

	/**
	 * The rule in a tidy, standard form, or '' when it is refused.
	 *
	 * @param string $rule Raw rule.
	 */
	public static function normalize( string $rule ): string {
		$parts = self::parse( $rule );
		if ( null === $parts ) {
			return '';
		}
		return self::join( $parts );
	}

	/**
	 * Writes parts from parse() back as a rule.
	 *
	 * @param array<string, string> $parts Parts keyed by name.
	 */
	public static function join( array $parts ): string {
		$pairs = array();
		foreach ( $parts as $key => $value ) {
			$pairs[] = $key . '=' . $value;
		}
		return implode( ';', $pairs );
	}

	/**
	 * The UNTIL value as a time in the event's time zone.
	 *
	 * A date alone (20270630) means the end of that day in the event's time zone.
	 * A UTC time (20270630T225959Z) is converted to the event's time zone.
	 *
	 * @param string        $until UNTIL value.
	 * @param \DateTimeZone $tz    Event time zone.
	 */
	public static function until_in( string $until, \DateTimeZone $tz ): ?\DateTimeImmutable {
		$bits = self::parse_until_parts( $until );
		if ( null === $bits ) {
			return null;
		}
		if ( null === $bits['time'] ) {
			return new \DateTimeImmutable( $bits['date'] . ' 23:59:59', $tz );
		}
		return ( new \DateTimeImmutable( $bits['date'] . ' ' . $bits['time'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $tz );
	}

	/**
	 * Splits an UNTIL value into a Y-m-d date and an optional H:i:s UTC time.
	 *
	 * Local times without "Z" are refused: the standard requires UTC once the
	 * start has a time zone, and guessing would shift the end by hours.
	 *
	 * @param string $until UNTIL value.
	 * @return array{date: string, time: string|null}|null
	 */
	private static function parse_until_parts( string $until ): ?array {
		if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})Z)?$/D', $until, $m ) ) {
			return null;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$time = null;
		if ( isset( $m[4] ) && '' !== $m[4] ) {
			if ( (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59 ) {
				return null;
			}
			$time = "{$m[4]}:{$m[5]}:{$m[6]}";
		}
		return array(
			'date' => "{$m[1]}-{$m[2]}-{$m[3]}",
			'time' => $time,
		);
	}

	/**
	 * Checks BYDAY: week days, with a position (-5 to 5, not 0) only for monthly and yearly rules.
	 *
	 * @param string $value BYDAY value, e.g. TU,TH or -1FR.
	 * @param string $freq  FREQ value.
	 */
	private static function valid_byday( string $value, string $freq ): bool {
		foreach ( explode( ',', $value ) as $day ) {
			if ( ! preg_match( '/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/D', $day, $m ) ) {
				return false;
			}
			if ( isset( $m[1] ) && '' !== $m[1] ) {
				if ( ! in_array( $freq, array( 'MONTHLY', 'YEARLY' ), true ) || ! self::is_signed_in( $m[1], 5 ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Whether every comma-separated item passes a check.
	 *
	 * @param string   $value List.
	 * @param callable $check Check for one item.
	 */
	private static function all( string $value, callable $check ): bool {
		foreach ( explode( ',', $value ) as $item ) {
			if ( ! $check( $item ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a string is a whole number between two limits.
	 *
	 * @param string $value Value.
	 * @param int    $min   Lowest allowed.
	 * @param int    $max   Highest allowed.
	 */
	private static function is_int_in( string $value, int $min, int $max ): bool {
		return 1 === preg_match( '/^\d{1,4}$/D', $value ) && (int) $value >= $min && (int) $value <= $max;
	}

	/**
	 * Whether a string is a whole number from -$max to $max, not 0.
	 *
	 * @param string $value Value.
	 * @param int    $max   Largest size.
	 */
	private static function is_signed_in( string $value, int $max ): bool {
		if ( ! preg_match( '/^[+-]?\d{1,2}$/D', $value ) ) {
			return false;
		}
		$n = abs( (int) $value );
		return $n >= 1 && $n <= $max;
	}
}
