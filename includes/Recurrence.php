<?php
/**
 * Turns an event's dates and repeat rule into occurrence rows.
 *
 * @package Datelark
 */

namespace Datelark;

use Datelark\Vendor\RRule\RRule;

defined( 'ABSPATH' ) || exit;

/**
 * Expands events into dated occurrences.
 *
 * How a saved event becomes rows:
 *
 *   start, end, all-day, time zone ──> length (local wall time)
 *   rule ──RuleParser──> parts ──php-rrule, from the first start, in the
 *          event's time zone, up to the rule's end or the window end──> local starts
 *   + rdates, - exdates (by day), duplicates merged, sorted
 *   - every day from the stop day on, when another event took over (see Continuation)
 *   cap: at most MAX_ROWS, oldest past dates dropped first
 *   each start + length ──> local end; both converted to UTC ──> rows
 *
 * Working in local wall time keeps a 7 pm event at 7 pm across daylight-saving
 * changes, and keeps a multi-day event the same length on every repeat.
 */
final class Recurrence {

	/**
	 * Rolling window for open-ended series, from today.
	 */
	public const WINDOW = '+2 years';

	/**
	 * Hard cap on rows per event.
	 */
	public const MAX_ROWS = 1000;

	/**
	 * How far ahead rule_has_dates() looks before calling a rule impossible.
	 * Eight years covers rules such as "29 February" that skip years.
	 */
	private const NO_DATES_HORIZON_YEARS = 8;

	/**
	 * Safety stop for walking a rule, whatever the rule and start.
	 */
	private const MAX_ITERATIONS = 50000;

	/**
	 * Earliest start year whose rule is expanded. Older starts are kept as one-off dates.
	 */
	private const MIN_YEAR = 1900;

	/**
	 * Whether the renamed php-rrule library is loaded.
	 */
	public static function library_available(): bool {
		return class_exists( RRule::class );
	}

	/**
	 * Builds the occurrence rows for one event.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<int, array{start_local: string, end_local: string, start_utc: string, end_utc: string, all_day: int}>
	 */
	public static function expand( int $event_id ): array {
		return self::expand_series( $event_id )['rows'];
	}

	/**
	 * Builds the rows for one event, and says how far ahead they were filled.
	 *
	 * @param int $event_id Event post ID.
	 * @return array{rows: array<int, array{start_local: string, end_local: string, start_utc: string, end_utc: string, all_day: int}>, filled_until: string|null}
	 *         filled_until is the UTC window end when the rule has more dates after it, so the daily job
	 *         must top the series up later; null when every date is already stored.
	 */
	public static function expand_series( int $event_id ): array {
		return self::expand_fields( self::saved_fields( $event_id ), $event_id );
	}

	/**
	 * An event's saved dates and repeat settings, as expand_fields() takes them.
	 *
	 * @param int  $event_id Event post ID.
	 * @param bool $edits    Look up the days with a one-date edit. False saves a query when they do not matter.
	 * @return array{start: string, end: string, all_day: bool, timezone: \DateTimeZone, rrule: string, rdates: string[], exdates: string[], detached: string[], stop: string}
	 */
	public static function saved_fields( int $event_id, bool $edits = true ): array {
		return array(
			'start'    => (string) get_post_meta( $event_id, '_datelark_start', true ),
			'end'      => (string) get_post_meta( $event_id, '_datelark_end', true ),
			'all_day'  => (bool) get_post_meta( $event_id, '_datelark_all_day', true ),
			'timezone' => Meta::event_timezone( $event_id ),
			'rrule'    => (string) get_post_meta( $event_id, '_datelark_rrule', true ),
			'rdates'   => array_map( 'strval', (array) get_post_meta( $event_id, '_datelark_rdates', true ) ),
			'exdates'  => array_map( 'strval', (array) get_post_meta( $event_id, '_datelark_exdates', true ) ),
			'detached' => $edits ? Series::detached_dates( $event_id ) : array(),
			'stop'     => Continuation::stop_day( $event_id ),
		);
	}

	/**
	 * Builds rows from dates and repeat settings, saved or not.
	 *
	 * The editor's preview passes unsaved values here, so what it shows is
	 * exactly what a save would write.
	 *
	 * Fields, as saved_fields() gives them. "detached" holds the days (Y-m-d)
	 * that have their own published one-date edit; they are dropped like skipped days.
	 * "stop" (optional) is the day (Y-m-d) from which another event took over; dates
	 * on or after it are dropped, extra dates too.
	 * "window_end" (optional) is a \DateTimeImmutable to stop at instead of the
	 * rolling window, for checks over another period. Never pass it for rows that are stored.
	 *
	 * @param array<string, mixed> $fields   Event fields.
	 * @param int                  $event_id Event post ID, or 0 for an unsaved event.
	 * @return array{rows: array<int, array{start_local: string, end_local: string, start_utc: string, end_utc: string, all_day: int}>, filled_until: string|null}
	 */
	public static function expand_fields( array $fields, int $event_id = 0 ): array {
		$empty = array(
			'rows'         => array(),
			'filled_until' => null,
		);

		$start = $fields['start'];
		if ( '' === $start ) {
			return $empty;
		}

		$tz      = $fields['timezone'];
		$all_day = $fields['all_day'];
		$end     = $fields['end'];
		$first   = \DateTimeImmutable::createFromFormat( '!' . Meta::DATETIME_FORMAT, $start, $tz );
		$last    = '' !== $end ? \DateTimeImmutable::createFromFormat( '!' . Meta::DATETIME_FORMAT, $end, $tz ) : false;

		if ( ! $first ) {
			return $empty;
		}
		if ( $all_day ) {
			$first = $first->setTime( 0, 0, 0 );
			$last  = ( $last ? $last : $first )->setTime( 23, 59, 59 );
		}
		if ( ! $last || $last < $first ) {
			$last = $first->modify( '+1 hour' );
		}

		// The length in wall-clock terms (days, hours, minutes), so it survives clock changes.
		$duration = self::wall_clock_diff( $first, $last );

		// Local start times, keyed by Y-m-d H:i:s to drop duplicates.
		$starts       = array( $first->format( Meta::DATETIME_FORMAT ) => $first );
		$filled_until = null;
		$stop         = (string) ( $fields['stop'] ?? '' );

		$rrule = $fields['rrule'];
		if ( '' !== $rrule ) {
			$window_end = $fields['window_end'] ?? Clock::now()->setTimezone( $tz )->modify( self::WINDOW );
			$stopped    = false;
			if ( '' !== $stop ) {
				// Walk no further than the stop day: the rest is dropped anyway, and a series
				// that stopped long ago keeps its past dates as the window moves on.
				$stop_start = new \DateTimeImmutable( $stop . ' 00:00:00', $tz );
				$stopped    = $stop_start <= $window_end;
				$window_end = min( $stop_start, $window_end );
			}
			$parts = RuleParser::parse( $rrule );
			$dates = array();
			if ( null !== $parts && (int) $first->format( 'Y' ) < self::MIN_YEAR ) {
				$parts = null;
			}
			if ( null !== $parts && self::library_available() ) {
				$result = self::rule_dates( $parts, $first, $window_end );
				$dates  = $result['dates'];

				// The standard counts the first start as one of the COUNT dates, even when the rule does not match it.
				if ( isset( $parts['COUNT'] ) && count( $dates ) >= (int) $parts['COUNT'] && ! self::contains( $dates, $first ) ) {
					array_pop( $dates );
				}
				if ( $result['cut'] && ! $stopped ) {
					$filled_until = $window_end->setTimezone( new \DateTimeZone( 'UTC' ) )->format( Meta::DATETIME_FORMAT );
				}
			} elseif ( null !== $parts ) {
				// The library is missing: rebuild this series once it is back.
				$filled_until = Occurrences::REBUILD_PENDING;
			}

			/**
			 * Filters the local start times made from a repeat rule.
			 *
			 * @param \DateTimeImmutable[] $dates      Local start times from the rule.
			 * @param string               $rrule      The rule, e.g. FREQ=WEEKLY;BYDAY=TU.
			 * @param \DateTimeImmutable   $first      First local start.
			 * @param \DateTimeImmutable   $window_end End of the rolling window.
			 * @param int                  $event_id   Event post ID.
			 */
			$dates = (array) apply_filters( 'datelark_expand_rrule', $dates, $rrule, $first, $window_end, $event_id );
			foreach ( $dates as $date ) {
				if ( $date instanceof \DateTimeImmutable ) {
					$local = $date->setTimezone( $tz );
					$starts[ $local->format( Meta::DATETIME_FORMAT ) ] = $local;
				}
			}
		}

		foreach ( $fields['rdates'] as $rdate ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . Meta::DATETIME_FORMAT, (string) $rdate, $tz );
			if ( $date ) {
				if ( $all_day ) {
					$date = $date->setTime( 0, 0, 0 );
				}
				$starts[ $date->format( Meta::DATETIME_FORMAT ) ] = $date;
			}
		}

		// Skipped days, and days that have their own published one-date edit, are dropped alike.
		$exdates = array_flip( array_map( 'strval', array_merge( $fields['exdates'], $fields['detached'] ) ) );
		foreach ( $starts as $key => $local_start ) {
			$local_day = $local_start->format( 'Y-m-d' );
			if ( isset( $exdates[ $local_day ] ) || ( '' !== $stop && $local_day >= $stop ) ) {
				unset( $starts[ $key ] );
			}
		}

		ksort( $starts );

		// Over the cap: drop the oldest dates, so future dates are never lost.
		if ( count( $starts ) > self::MAX_ROWS ) {
			$starts = array_slice( $starts, -self::MAX_ROWS, null, true );
		}

		$utc  = new \DateTimeZone( 'UTC' );
		$rows = array();
		foreach ( $starts as $local_start ) {
			if ( $all_day ) {
				$row    = self::all_day_row( $local_start->format( 'Y-m-d' ), (int) $duration->days, $tz );
				$rows[] = $row;
				continue;
			}
			$local_end = self::add_wall_clock( $local_start, $duration );
			$rows[]    = array(
				'start_local' => $local_start->format( Meta::DATETIME_FORMAT ),
				'end_local'   => $local_end->format( Meta::DATETIME_FORMAT ),
				'start_utc'   => $local_start->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ),
				'end_utc'     => $local_end->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ),
				'all_day'     => $all_day ? 1 : 0,
			);
		}

		return array(
			'rows'         => $rows,
			'filled_until' => $filled_until,
		);
	}

	/**
	 * Whether a rule matches at least one date from the given start.
	 *
	 * Catches rules that are well formed but impossible, such as the 31st of February.
	 *
	 * @param string             $rrule Rule accepted by RuleParser.
	 * @param \DateTimeImmutable $first First local start.
	 */
	public static function rule_has_dates( string $rrule, \DateTimeImmutable $first ): bool {
		$parts = RuleParser::parse( $rrule );
		if ( null === $parts ) {
			return false;
		}
		// Rules with a big INTERVAL can wait years for their first match.
		$years = self::NO_DATES_HORIZON_YEARS * max( 1, (int) ( $parts['INTERVAL'] ?? 1 ) );
		$found = self::rule_dates( $parts, $first, $first->modify( '+' . $years . ' years' ), 1 );
		return array() !== $found['dates'];
	}

	/**
	 * Local start times a rule makes, from the first start up to the rule's end or the window end.
	 *
	 * @param array<string, string> $parts      Parts from RuleParser::parse().
	 * @param \DateTimeImmutable    $first      First local start.
	 * @param \DateTimeImmutable    $window_end End of the rolling window, local.
	 * @param int                   $limit      Stop after this many dates; 0 for no limit.
	 * @return array{dates: \DateTimeImmutable[], cut: bool} cut is true when the window stopped a rule that had more dates.
	 */
	private static function rule_dates( array $parts, \DateTimeImmutable $first, \DateTimeImmutable $window_end, int $limit = 0 ): array {
		$tz   = $first->getTimezone();
		$args = $parts;

		$args['DTSTART'] = 0 === $limit ? self::catch_up_start( $parts, $first, $window_end ) : $first;
		if ( isset( $parts['UNTIL'] ) ) {
			$args['UNTIL'] = RuleParser::until_in( $parts['UNTIL'], $tz );
		}

		try {
			$rule = new RRule( $args );
		} catch ( \InvalidArgumentException $e ) {
			// RuleParser already refuses what the library would; this is a last guard.
			return array(
				'dates' => array(),
				'cut'   => false,
			);
		}

		$dates = array();
		$cut   = false;
		$steps = 0;
		foreach ( $rule as $date ) {
			if ( ++$steps > self::MAX_ITERATIONS ) {
				break;
			}
			if ( $date > $window_end ) {
				$cut = true;
				break;
			}
			$dates[] = \DateTimeImmutable::createFromInterface( $date )->setTimezone( $tz );
			if ( $limit && count( $dates ) >= $limit ) {
				break;
			}
			// Keep memory flat for long-running series; only the newest dates survive the cap.
			if ( count( $dates ) > 2 * self::MAX_ROWS ) {
				$dates = array_slice( $dates, -self::MAX_ROWS );
			}
		}

		return array(
			'dates' => $dates,
			'cut'   => $cut,
		);
	}

	/**
	 * A later start for walking an open-ended daily or weekly rule that began long ago.
	 *
	 * The library keeps every date it has produced in memory, so walking a daily
	 * rule from 1990 to today would hold thousands of dates that the cap drops
	 * anyway. Moving the start forward by whole repeat periods gives exactly
	 * the same later dates. Monthly and yearly rules make few enough dates to
	 * walk in full, and COUNT rules must start from the first date.
	 *
	 * @param array<string, string> $parts      Parts from RuleParser::parse().
	 * @param \DateTimeImmutable    $first      First local start.
	 * @param \DateTimeImmutable    $window_end End of the rolling window, local.
	 */
	private static function catch_up_start( array $parts, \DateTimeImmutable $first, \DateTimeImmutable $window_end ): \DateTimeImmutable {
		if ( isset( $parts['COUNT'] ) || ! in_array( $parts['FREQ'], array( 'DAILY', 'WEEKLY' ), true ) ) {
			return $first;
		}
		$period    = max( 1, (int) ( $parts['INTERVAL'] ?? 1 ) ) * ( 'WEEKLY' === $parts['FREQ'] ? 7 : 1 );
		$keep_from = $window_end->modify( '-' . ( ( self::MAX_ROWS + 1 ) * $period ) . ' days' );
		$gap_days  = (int) $first->diff( $keep_from )->format( '%r%a' );
		$periods   = intdiv( $gap_days, $period );

		// Step back a period if the new start falls in an hour skipped by a clock change.
		for ( ; $periods > 0; $periods-- ) {
			$date  = ( new \DateTimeImmutable( $first->format( 'Y-m-d' ), new \DateTimeZone( 'UTC' ) ) )->modify( '+' . ( $periods * $period ) . ' days' );
			$start = new \DateTimeImmutable( $date->format( 'Y-m-d' ) . ' ' . $first->format( 'H:i:s' ), $first->getTimezone() );
			if ( $start->format( 'H:i:s' ) === $first->format( 'H:i:s' ) ) {
				return $start;
			}
		}
		return $first;
	}

	/**
	 * Whether a list of dates holds a given time.
	 *
	 * @param \DateTimeImmutable[] $dates Dates.
	 * @param \DateTimeImmutable   $date  Date to find.
	 */
	private static function contains( array $dates, \DateTimeImmutable $date ): bool {
		foreach ( $dates as $item ) {
			if ( $item == $date ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same moment in time.
				return true;
			}
		}
		return false;
	}

	/**
	 * One all-day row: midnight on the first day to 23:59:59 on the last, written as plain dates.
	 *
	 * Plain dates avoid a time shift in places where a clock change skips
	 * midnight, such as Cairo or Santiago.
	 *
	 * @param string        $first_day First day, Y-m-d.
	 * @param int           $days      Extra days after the first.
	 * @param \DateTimeZone $tz        Event time zone.
	 * @return array{start_local: string, end_local: string, start_utc: string, end_utc: string, all_day: int}
	 */
	private static function all_day_row( string $first_day, int $days, \DateTimeZone $tz ): array {
		$utc         = new \DateTimeZone( 'UTC' );
		$last_day    = ( new \DateTimeImmutable( $first_day, $utc ) )->modify( '+' . $days . ' days' )->format( 'Y-m-d' );
		$start_local = $first_day . ' 00:00:00';
		$end_local   = $last_day . ' 23:59:59';
		return array(
			'start_local' => $start_local,
			'end_local'   => $end_local,
			'start_utc'   => ( new \DateTimeImmutable( $start_local, $tz ) )->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ),
			'end_utc'     => ( new \DateTimeImmutable( $end_local, $tz ) )->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ),
			'all_day'     => 1,
		);
	}

	/**
	 * Wall-clock difference between two local times.
	 *
	 * Both times are read as if they were UTC, so a clock change between them
	 * does not add or remove an hour from the length.
	 *
	 * @param \DateTimeImmutable $from Start.
	 * @param \DateTimeImmutable $to   End.
	 */
	private static function wall_clock_diff( \DateTimeImmutable $from, \DateTimeImmutable $to ): \DateInterval {
		$utc = new \DateTimeZone( 'UTC' );
		$a   = new \DateTimeImmutable( $from->format( Meta::DATETIME_FORMAT ), $utc );
		$b   = new \DateTimeImmutable( $to->format( Meta::DATETIME_FORMAT ), $utc );
		return $a->diff( $b );
	}

	/**
	 * Adds a wall-clock length to a local time.
	 *
	 * @param \DateTimeImmutable $start    Local start.
	 * @param \DateInterval      $duration Length from wall_clock_diff().
	 */
	private static function add_wall_clock( \DateTimeImmutable $start, \DateInterval $duration ): \DateTimeImmutable {
		$utc = new \DateTimeZone( 'UTC' );
		$end = ( new \DateTimeImmutable( $start->format( Meta::DATETIME_FORMAT ), $utc ) )->add( $duration );
		return new \DateTimeImmutable( $end->format( Meta::DATETIME_FORMAT ), $start->getTimezone() );
	}
}
