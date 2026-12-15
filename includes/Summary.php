<?php
/**
 * A repeat rule in plain words, on the server: "Every Tuesday and Thursday until 30 June 2027".
 *
 * Mirrors describeRule() in src/shared/rrule.js phrase for phrase, so both
 * share one set of translations. tests/fixtures/summaries.json holds the
 * examples both test suites check, so the two cannot drift apart unnoticed.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Describes repeat rules.
 */
final class Summary {

	/**
	 * Day codes of iCalendar, Sunday first (PHP's 'w' order).
	 */
	private const DAY_CODES = array( 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' );

	/**
	 * Monday-first order used to list days.
	 */
	private const DAY_ORDER = array( 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' );

	/**
	 * Describes a rule for an event starting at a local time.
	 *
	 * @param string $rule  Rule text.
	 * @param string $start Local start, Y-m-d H:i:s.
	 * @return string Summary; '' for no repeat or a refused rule.
	 */
	public static function describe( string $rule, string $start ): string {
		$parts = '' !== trim( $rule ) ? RuleParser::parse( $rule ) : null;
		if ( null === $parts ) {
			return '';
		}
		if ( isset( $parts['COUNT'] ) && '1' === $parts['COUNT'] ) {
			return __( 'Once (no repeat)', 'datelark' );
		}
		if ( isset( $parts['BYSETPOS'] ) || ! self::is_describable( $parts ) ) {
			return self::with_end( __( 'Custom repeat', 'datelark' ), $parts );
		}

		global $wp_locale;
		$info     = self::start_info( $start );
		$interval = (int) ( $parts['INTERVAL'] ?? 1 );
		$byday    = array();
		if ( isset( $parts['BYDAY'] ) ) {
			foreach ( explode( ',', $parts['BYDAY'] ) as $item ) {
				preg_match( '/^([+-]?\d{1,2})?([A-Z]{2})$/', $item, $m );
				$byday[] = array(
					'position' => '' !== ( $m[1] ?? '' ) ? (int) $m[1] : 0,
					'name'     => $wp_locale->get_weekday( (int) array_search( $m[2], self::DAY_CODES, true ) ),
					'code'     => $m[2],
				);
			}
		}

		$on_what = static function () use ( $parts, $byday, $info ): string {
			if ( isset( $parts['BYMONTHDAY'] ) ) {
				return self::join( array_map( static fn( $d ) => self::month_day( (int) $d ), explode( ',', $parts['BYMONTHDAY'] ) ) );
			}
			if ( $byday ) {
				return self::join( array_map( static fn( $d ) => $d['position'] ? self::ordinal_day( $d['position'], $d['name'] ) : $d['name'], $byday ) );
			}
			return $info ? self::month_day( $info['day'] ) : '';
		};

		$base = '';
		switch ( $parts['FREQ'] ) {
			case 'DAILY':
				$base = 1 === $interval
					? __( 'Every day', 'datelark' )
					/* translators: %d: number of days, 2 or more. */
					: sprintf( _n( 'Every %d day', 'Every %d days', $interval, 'datelark' ), $interval );
				break;

			case 'WEEKLY':
				$codes = $byday ? array_column( $byday, 'code' ) : array( $info['code'] ?? 'MO' );
				$codes = array_values( array_filter( self::DAY_ORDER, static fn( $c ) => in_array( $c, $codes, true ) ) );
				$names = array_map( static fn( $c ) => $wp_locale->get_weekday( (int) array_search( $c, self::DAY_CODES, true ) ), $codes );
				if ( 1 === $interval ) {
					$base = array( 'MO', 'TU', 'WE', 'TH', 'FR' ) === $codes
						? __( 'Every weekday (Monday to Friday)', 'datelark' )
						/* translators: %s: one or more week days, such as "Tuesday and Thursday". */
						: sprintf( __( 'Every %s', 'datelark' ), self::join( $names ) );
				} else {
					$base = sprintf(
						/* translators: 1: number of weeks, 2 or more, 2: one or more week days, such as "Tuesday and Thursday". */
						_n( 'Every %1$d week on %2$s', 'Every %1$d weeks on %2$s', $interval, 'datelark' ),
						$interval,
						self::join( $names )
					);
				}
				break;

			case 'MONTHLY':
				$base = 1 === $interval
					/* translators: %s: when in the month, such as "day 15" or "the third Tuesday". */
					? sprintf( __( 'Monthly on %s', 'datelark' ), $on_what() )
					: sprintf(
						/* translators: 1: number of months, 2 or more, 2: when in the month, such as "day 15". */
						_n( 'Every %1$d month on %2$s', 'Every %1$d months on %2$s', $interval, 'datelark' ),
						$interval,
						$on_what()
					);
				break;

			case 'YEARLY':
				$months      = isset( $parts['BYMONTH'] ) ? array_map( 'intval', explode( ',', $parts['BYMONTH'] ) ) : array( $info['month'] ?? 1 );
				$month_names = self::join( array_map( static fn( $n ) => $wp_locale->get_month( $n ), $months ) );
				$single_day  = isset( $parts['BYMONTHDAY'] ) && ! str_contains( $parts['BYMONTHDAY'], ',' ) && (int) $parts['BYMONTHDAY'] > 0;
				if ( $single_day || ( ! isset( $parts['BYMONTHDAY'] ) && ! $byday ) ) {
					$when = sprintf(
						/* translators: 1: day of the month, such as 5, 2: month, such as January. Change the order if your language needs it. */
						_x( '%1$d %2$s', 'yearly repeat date', 'datelark' ),
						$single_day ? (int) $parts['BYMONTHDAY'] : (int) ( $info['day'] ?? 1 ),
						$month_names
					);
				} else {
					$when = sprintf(
						/* translators: 1: when in the month, such as "the third Tuesday", 2: month, such as March. */
						_x( '%1$s of %2$s', 'yearly repeat', 'datelark' ),
						$on_what(),
						$month_names
					);
				}
				$base = 1 === $interval
					/* translators: %s: date in the year, such as "5 January" or "the third Tuesday of March". */
					? sprintf( __( 'Every year on %s', 'datelark' ), $when )
					: sprintf(
						/* translators: 1: number of years, 2 or more, 2: date in the year, such as "5 January". */
						_n( 'Every %1$d year on %2$s', 'Every %1$d years on %2$s', $interval, 'datelark' ),
						$interval,
						$when
					);
				break;
		}
		return self::with_end( $base, $parts );
	}

	/**
	 * Whether every part of the rule can be said in words (see the JavaScript twin).
	 *
	 * @param array<string, string> $parts Parsed parts.
	 */
	private static function is_describable( array $parts ): bool {
		$positioned = ! isset( $parts['BYDAY'] ) || array() === array_filter( explode( ',', $parts['BYDAY'] ), static fn( $d ) => ! preg_match( '/^[+-]?\d/', $d ) );
		$day_and_md = isset( $parts['BYDAY'], $parts['BYMONTHDAY'] );
		switch ( $parts['FREQ'] ) {
			case 'DAILY':
				return ! isset( $parts['BYDAY'] ) && ! isset( $parts['BYMONTHDAY'] ) && ! isset( $parts['BYMONTH'] );
			case 'WEEKLY':
				return ! isset( $parts['BYMONTHDAY'] ) && ! isset( $parts['BYMONTH'] );
			case 'MONTHLY':
				return ! isset( $parts['BYMONTH'] ) && ! $day_and_md && $positioned;
			default:
				return ! $day_and_md && $positioned;
		}
	}

	/**
	 * Adds the end: "…, 10 times" or "… until June 30, 2027".
	 *
	 * @param string                $base  Repeat phrase.
	 * @param array<string, string> $parts Parsed parts.
	 */
	private static function with_end( string $base, array $parts ): string {
		if ( isset( $parts['COUNT'] ) ) {
			$count = (int) $parts['COUNT'];
			/* translators: 1: how the event repeats, such as "Every Tuesday", 2: number of times. */
			return sprintf( _n( '%1$s, %2$d time', '%1$s, %2$d times', $count, 'datelark' ), $base, $count );
		}
		if ( isset( $parts['UNTIL'] ) && preg_match( '/^(\d{4})(\d{2})(\d{2})/', $parts['UNTIL'], $m ) ) {
			$date = Blocks::format_local( "{$m[1]}-{$m[2]}-{$m[3]} 00:00:00", (string) get_option( 'date_format' ) );
			/* translators: 1: how the event repeats, such as "Every Tuesday", 2: last date. */
			return sprintf( __( '%1$s until %2$s', 'datelark' ), $base, $date );
		}
		return $base;
	}

	/**
	 * "the third Tuesday", "the last Friday".
	 *
	 * @param int    $position 1 to 5, or -1 to -5.
	 * @param string $weekday  Translated week day name.
	 */
	private static function ordinal_day( int $position, string $weekday ): string {
		switch ( $position ) {
			case 1:
				/* translators: %s: week day, such as Tuesday. */
				return sprintf( _x( 'the first %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
			case 2:
				/* translators: %s: week day, such as Tuesday. */
				return sprintf( _x( 'the second %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
			case 3:
				/* translators: %s: week day, such as Tuesday. */
				return sprintf( _x( 'the third %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
			case 4:
				/* translators: %s: week day, such as Tuesday. */
				return sprintf( _x( 'the fourth %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
			case 5:
				/* translators: %s: week day, such as Tuesday. */
				return sprintf( _x( 'the fifth %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
			case -1:
				/* translators: %s: week day, such as Friday. */
				return sprintf( _x( 'the last %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
			case -2:
				/* translators: %s: week day, such as Friday. */
				return sprintf( _x( 'the second to last %s', 'repeat on a week day of the month', 'datelark' ), $weekday );
		}
		/* translators: 1: position counted from the start (or from the end when negative), 2: week day. */
		return sprintf( _x( 'week day %1$d: %2$s', 'repeat on a week day of the month', 'datelark' ), $position, $weekday );
	}

	/**
	 * "day 15", "the last day".
	 *
	 * @param int $day -31 to 31, not 0.
	 */
	private static function month_day( int $day ): string {
		if ( -1 === $day ) {
			return _x( 'the last day', 'repeat on a day of the month', 'datelark' );
		}
		if ( $day < 0 ) {
			$before = abs( $day ) - 1;
			/* translators: %d: days before the last day of the month, such as 2. */
			return sprintf( _n( '%d day before the last day', '%d days before the last day', $before, 'datelark' ), $before );
		}
		/* translators: %d: day of the month, such as 15. */
		return sprintf( _x( 'day %d', 'repeat on a day of the month', 'datelark' ), $day );
	}

	/**
	 * Joins names with core's translated list words: "Tuesday and Thursday".
	 *
	 * @param string[] $items Names.
	 */
	private static function join( array $items ): string {
		return wp_sprintf( '%l', array_values( $items ) );
	}

	/**
	 * Day, month and week day code of a local start.
	 *
	 * @param string $start Local start.
	 * @return array{day: int, month: int, code: string}|null
	 */
	private static function start_info( string $start ): ?array {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $start, 0, 10 ), new \DateTimeZone( 'UTC' ) );
		if ( ! $date ) {
			return null;
		}
		return array(
			'day'   => (int) $date->format( 'j' ),
			'month' => (int) $date->format( 'n' ),
			'code'  => self::DAY_CODES[ (int) $date->format( 'w' ) ],
		);
	}
}
