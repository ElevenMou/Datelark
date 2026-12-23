<?php
/**
 * Works out the dates of a repeating event in a calendar file, and the form
 * Datelark keeps them in.
 *
 * The file's own rule says which dates are right. Datelark's engine accepts
 * fewer rules, and skips whole days. So a rule is only kept after both gave the
 * same dates. Otherwise the dates themselves are kept, up to two years ahead.
 *
 *   rules, extra dates ──starts()──> every start ──minus skipped ones──> right dates
 *   candidate rules ──Recurrence::expand_fields()──> dates ──the same?──> keep the rule
 *                                                       └──no──> keep a list
 *
 * Starts are local times in the event's zone, Y-m-d H:i:s, so they sort as text.
 *
 * @package Datelark
 */

namespace Datelark;

use Datelark\Vendor\RRule\RRule;

defined( 'ABSPATH' ) || exit;

/**
 * Dates of a series from a file.
 */
final class IcsRepeat {

	/**
	 * Most dates worked out for one rule. Enough for 80 years of every day.
	 */
	private const MAX_STEPS = 30000;

	/**
	 * Most dates a rule may make in one day.
	 */
	private const MAX_PER_DAY = 24;

	/**
	 * Prepares a rule as written in the file: drops what changes nothing and
	 * gives UNTIL the form Datelark reads.
	 *
	 * @param string        $text    Rule, without its name.
	 * @param \DateTimeZone $zone    The event's time zone.
	 * @param bool          $all_day All-day event.
	 * @return array<string, string>|null Parts, or null for a rule nobody can read or that repeats too often.
	 */
	public static function parts( string $text, \DateTimeZone $zone, bool $all_day ): ?array {
		$parts = array();
		foreach ( explode( ';', trim( strtoupper( $text ), "; \t" ) ) as $pair ) {
			$bits = array_map( 'trim', explode( '=', $pair ) );
			if ( 2 !== count( $bits ) || '' === $bits[1] || isset( $parts[ $bits[0] ] ) ) {
				return null;
			}
			$parts[ $bits[0] ] = $bits[1];
		}
		if ( 'GREGORIAN' === ( $parts['RSCALE'] ?? '' ) && 'OMIT' === ( $parts['SKIP'] ?? 'OMIT' ) ) {
			unset( $parts['RSCALE'], $parts['SKIP'] );
		}
		if ( ! in_array( $parts['FREQ'] ?? '', array( 'HOURLY', 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
			return null;
		}
		$per_day = 1;
		foreach ( array( 'BYHOUR', 'BYMINUTE', 'BYSECOND' ) as $key ) {
			$per_day *= isset( $parts[ $key ] ) ? substr_count( $parts[ $key ], ',' ) + 1 : 1;
		}
		if ( $per_day > self::MAX_PER_DAY || ( 'HOURLY' === $parts['FREQ'] && $per_day > 1 && ! isset( $parts['BYHOUR'] ) ) ) {
			return null;
		}
		if ( isset( $parts['UNTIL'] ) ) {
			if ( ! preg_match( '/^(\d{8})(?:T(\d{6})(Z?))?$/D', $parts['UNTIL'], $found ) ) {
				return null;
			}
			if ( $all_day ) {
				$parts['UNTIL'] = $found[1];
			} elseif ( isset( $found[2] ) && '' === $found[3] ) {
				// The standard asks for universal time here, but some programs write the event's own.
				$local = \DateTimeImmutable::createFromFormat( '!Ymd His', $found[1] . ' ' . $found[2], $zone );
				if ( ! $local ) {
					return null;
				}
				$parts['UNTIL'] = self::utc( $local );
			}
			if ( null === RuleParser::until_in( $parts['UNTIL'], $zone ) ) {
				return null;
			}
		}
		return $parts;
	}

	/**
	 * Every start a rule makes, the first one included.
	 *
	 * @param array<string, string> $parts Parts from parts().
	 * @param \DateTimeImmutable    $first First start, in the event's zone.
	 * @param \DateTimeImmutable    $until Work out dates up to here.
	 * @return array<string, true>|string Starts in order, or the reason to refuse the rule.
	 */
	public static function rule_starts( array $parts, \DateTimeImmutable $first, \DateTimeImmutable $until ) {
		$args = array( 'DTSTART' => $first ) + $parts;
		if ( isset( $parts['UNTIL'] ) ) {
			$args['UNTIL'] = RuleParser::until_in( $parts['UNTIL'], $first->getTimezone() );
		}
		$own    = $first->format( Meta::DATETIME_FORMAT );
		$starts = array( $own => true );
		$limit  = isset( $parts['COUNT'] ) ? (int) $parts['COUNT'] : PHP_INT_MAX;
		$steps  = 0;
		try {
			foreach ( new RRule( $args ) as $date ) {
				if ( $date > $until || ( count( $starts ) >= $limit && $date->format( Meta::DATETIME_FORMAT ) !== $own ) ) {
					break;
				}
				if ( ++$steps > self::MAX_STEPS ) {
					return __( 'It repeats too often to work out its dates.', 'datelark' );
				}
				$starts[ $date->format( Meta::DATETIME_FORMAT ) ] = true;
			}
		} catch ( \Throwable $e ) { // The library also fails on years after 9999.
			return __( 'Its repeat rule could not be read.', 'datelark' );
		}
		return $starts;
	}

	/**
	 * The form Datelark keeps a series in: a rule with extra and skipped dates
	 * when that gives exactly the right dates, else a list of dates.
	 *
	 * @param \DateTimeImmutable  $first  First start, in the event's zone.
	 * @param \DateTimeImmutable  $last   Its end, in the same zone.
	 * @param bool                $all_day All-day event.
	 * @param string[]            $rules  Rules to try, best first.
	 * @param array<string, true> $starts Right starts, skipped ones left out, in order.
	 * @param string[]            $extra  Those of them the rule does not make.
	 * @param string[]            $skip   Skipped starts.
	 * @return array{start: string, end: string, rrule: string, rdates: string[], exdates: string[]}|null Null when no date is left.
	 */
	public static function form( \DateTimeImmutable $first, \DateTimeImmutable $last, bool $all_day, array $rules, array $starts, array $extra, array $skip ): ?array {
		$right = array_keys( $starts );
		// Whole days are worked out in universal time here, but shown in the site's zone.
		$zone   = $all_day ? wp_timezone() : $first->getTimezone();
		$window = Clock::now()->setTimezone( $zone )->modify( Recurrence::WINDOW )->format( Meta::DATETIME_FORMAT );
		$saved  = array(
			'start'   => $first->format( Meta::DATETIME_FORMAT ),
			'end'     => $last->format( Meta::DATETIME_FORMAT ),
			'rrule'   => '',
			'rdates'  => array_values( $extra ),
			'exdates' => array_values( array_unique( array_map( static fn( $start ) => substr( $start, 0, 10 ), $skip ) ) ),
		);
		if ( count( $saved['rdates'] ) <= Recurrence::MAX_ROWS && count( $saved['exdates'] ) <= Recurrence::MAX_ROWS ) {
			foreach ( $rules as $rule ) {
				$saved['rrule'] = RuleParser::normalize( $rule );
				if ( Meta::is_usable_rrule( $saved['rrule'], $saved['start'], $zone ) && self::is_same( $saved, $zone, $all_day, $right, $window ) ) {
					return $saved;
				}
			}
		}
		return self::listed( $first, $last, $right, $zone );
	}

	/**
	 * Whether Datelark makes the right dates from a saved form.
	 *
	 * @param array<string, mixed> $saved   Form.
	 * @param \DateTimeZone        $zone    Time zone.
	 * @param bool                 $all_day All-day event.
	 * @param string[]             $right   Right starts.
	 * @param string               $window  End of the stretch Datelark fills in.
	 */
	private static function is_same( array $saved, \DateTimeZone $zone, bool $all_day, array $right, string $window ): bool {
		$dates = Recurrence::expand_fields(
			$saved + array(
				'all_day'  => $all_day,
				'timezone' => $zone,
				'detached' => array(),
			)
		);
		$made  = array_column( $dates['rows'], 'start_local' );
		if ( ! $made ) {
			// Every date so far is skipped; fine as long as later ones come.
			return null !== $dates['filled_until'];
		}
		// A rule's dates stop at the window. Single dates after it are kept whatever the rule.
		$near  = static fn( array $starts ) => array_values( array_filter( $starts, static fn( $start ) => $start <= $window ) );
		$made  = $near( $made );
		$right = $near( $right );
		if ( count( $made ) < count( $right ) ) {
			// Only the newest dates of a long series are kept. It must reach back past today.
			$today = Clock::now()->setTimezone( $zone )->format( Meta::DATETIME_FORMAT );
			if ( count( $made ) < Recurrence::MAX_ROWS - count( $saved['exdates'] ) || $made[0] > $today ) {
				return false;
			}
			$right = array_slice( $right, -count( $made ) );
		}
		return $made === $right;
	}

	/**
	 * A series as a list of dates: all that are left, or when there are more
	 * than Datelark keeps, the next ones and the latest past ones.
	 *
	 * @param \DateTimeImmutable $first First start.
	 * @param \DateTimeImmutable $last  Its end.
	 * @param string[]           $right Right starts, in order.
	 * @param \DateTimeZone      $zone  Time zone.
	 * @return array{start: string, end: string, rrule: string, rdates: string[], exdates: string[]}|null
	 */
	private static function listed( \DateTimeImmutable $first, \DateTimeImmutable $last, array $right, \DateTimeZone $zone ): ?array {
		if ( ! $right ) {
			return null;
		}
		$now  = Clock::now()->setTimezone( $zone )->format( Meta::DATETIME_FORMAT );
		$past = count( array_filter( $right, static fn( $start ) => $start < $now ) );
		$from = max( 0, min( $past, count( $right ) - Recurrence::MAX_ROWS ) );
		$kept = array_slice( $right, $from, Recurrence::MAX_ROWS );
		return array(
			'start'   => $kept[0],
			'end'     => self::moved( $last->format( Meta::DATETIME_FORMAT ), $first->format( Meta::DATETIME_FORMAT ), $kept[0] ),
			'rrule'   => '',
			'rdates'  => array_slice( $kept, 1 ),
			'exdates' => array(),
		);
	}

	/**
	 * A local time moved as far on the clock as another one moved.
	 *
	 * @param string $time Time to move.
	 * @param string $from Where the other one was.
	 * @param string $to   Where it is now.
	 */
	public static function moved( string $time, string $from, string $to ): string {
		$utc = new \DateTimeZone( 'UTC' );
		$by  = ( new \DateTimeImmutable( $from, $utc ) )->diff( new \DateTimeImmutable( $to, $utc ) );
		// Counted in days, hours, minutes and seconds: months differ in length.
		$by = sprintf( '%1$s%2$d days %1$s%3$d hours %1$s%4$d minutes %1$s%5$d seconds', $by->invert ? '-' : '+', $by->days, $by->h, $by->i, $by->s );
		return ( new \DateTimeImmutable( $time, $utc ) )->modify( $by )->format( Meta::DATETIME_FORMAT );
	}

	/**
	 * Rules to try for a later part of a series: its count shortened, its week
	 * days and its end moved along with the dates.
	 *
	 * @param array<string, string> $parts   The series' rule.
	 * @param int                   $before  Dates the rule makes before this part.
	 * @param string                $was     The part's first start before the move.
	 * @param string                $now     Its first start now.
	 * @param \DateTimeZone         $zone    Time zone.
	 * @param bool                  $all_day All-day part.
	 * @param string                $stop    Last start when the part ends early, or "".
	 * @return string[]
	 */
	public static function later_rules( array $parts, int $before, string $was, string $now, \DateTimeZone $zone, bool $all_day, string $stop = '' ): array {
		if ( '' !== $stop ) {
			unset( $parts['COUNT'] );
			$parts['UNTIL'] = self::until( $stop, $zone, $all_day );
		} elseif ( isset( $parts['COUNT'] ) ) {
			$parts['COUNT'] = (string) max( 1, (int) $parts['COUNT'] - $before );
		} elseif ( isset( $parts['UNTIL'] ) && $was !== $now ) {
			$until          = RuleParser::until_in( $parts['UNTIL'], $zone );
			$parts['UNTIL'] = self::until( self::moved( $until->format( Meta::DATETIME_FORMAT ), $was, $now ), $zone, $all_day );
		}
		$rules = array( RuleParser::join( $parts ) );
		$days  = (int) ( new \DateTimeImmutable( substr( $was, 0, 10 ) ) )->diff( new \DateTimeImmutable( substr( $now, 0, 10 ) ) )->format( '%r%a' );
		if ( 0 !== $days % 7 && 'WEEKLY' === $parts['FREQ'] && isset( $parts['BYDAY'] ) ) {
			$week  = array( 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' );
			$moved = array();
			foreach ( explode( ',', $parts['BYDAY'] ) as $day ) {
				$at      = array_search( $day, $week, true );
				$moved[] = $week[ ( ( (int) $at + $days ) % 7 + 7 ) % 7 ];
			}
			$parts['BYDAY'] = implode( ',', $moved );
			$rules[]        = RuleParser::join( $parts );
		}
		return $rules;
	}

	/**
	 * A last start as an UNTIL value.
	 *
	 * @param string        $local   Local time.
	 * @param \DateTimeZone $zone    Time zone.
	 * @param bool          $all_day All-day event.
	 */
	private static function until( string $local, \DateTimeZone $zone, bool $all_day ): string {
		$date = new \DateTimeImmutable( $local, $zone );
		return $all_day ? $date->format( 'Ymd' ) : self::utc( $date );
	}

	/**
	 * A time as the standard writes universal time.
	 *
	 * @param \DateTimeImmutable $date Time.
	 */
	private static function utc( \DateTimeImmutable $date ): string {
		return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}
}
