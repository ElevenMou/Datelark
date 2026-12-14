<?php
/**
 * Turns an event's dates and rule into occurrence rows.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Expands events into dated occurrences.
 *
 * Starter version: handles the first date, extra dates (rdates) and excluded
 * dates (exdates). Expanding the RRULE itself is week 3 of the plan, with a
 * Composer RRULE library prefixed through Strauss. Until then a series yields
 * its first date plus its rdates, and the "datelark_expand_rrule" filter is
 * the place the library plugs in.
 */
final class Recurrence {

	/**
	 * Rolling window for open-ended series.
	 */
	public const WINDOW = '+2 years';

	/**
	 * Hard cap on rows per event.
	 */
	public const MAX_ROWS = 1000;

	/**
	 * Builds the occurrence rows for one event.
	 *
	 * Dates are generated in the event's own time zone and then converted to UTC,
	 * so a 7 pm event stays at 7 pm across daylight-saving changes.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<int, array{start_local: string, end_local: string, start_utc: string, end_utc: string}>
	 */
	public static function expand( int $event_id ): array {
		$start = (string) get_post_meta( $event_id, '_datelark_start', true );
		if ( '' === $start ) {
			return array();
		}

		$tz      = Meta::event_timezone( $event_id );
		$all_day = (bool) get_post_meta( $event_id, '_datelark_all_day', true );
		$end     = (string) get_post_meta( $event_id, '_datelark_end', true );
		$first   = \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, $start, $tz );
		$last    = '' !== $end ? \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, $end, $tz ) : false;

		if ( ! $first ) {
			return array();
		}
		if ( $all_day ) {
			$first = $first->setTime( 0, 0, 0 );
			$last  = ( $last ? $last : $first )->setTime( 23, 59, 59 );
		}
		if ( ! $last || $last < $first ) {
			$last = $first->modify( '+1 hour' );
		}

		$duration = $first->diff( $last );

		// Local start times, keyed by Y-m-d H:i:s to drop duplicates.
		$starts = array( $first->format( Meta::DATETIME_FORMAT ) => $first );

		$rrule = (string) get_post_meta( $event_id, '_datelark_rrule', true );
		if ( '' !== $rrule ) {
			$until = ( new \DateTimeImmutable( 'now', $tz ) )->modify( self::WINDOW );

			/**
			 * Expands an RRULE into local start times.
			 *
			 * @param \DateTimeImmutable[] $dates Local start times; empty until a library is added.
			 * @param string               $rrule The rule, e.g. FREQ=WEEKLY;BYDAY=TU.
			 * @param \DateTimeImmutable   $first First local start.
			 * @param \DateTimeImmutable   $until End of the rolling window.
			 * @param int                  $event_id Event post ID.
			 */
			$dates = (array) apply_filters( 'datelark_expand_rrule', array(), $rrule, $first, $until, $event_id );
			foreach ( $dates as $date ) {
				if ( $date instanceof \DateTimeImmutable ) {
					$local = $date->setTimezone( $tz );
					$starts[ $local->format( Meta::DATETIME_FORMAT ) ] = $local;
				}
			}
		}

		foreach ( (array) get_post_meta( $event_id, '_datelark_rdates', true ) as $rdate ) {
			$date = \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, (string) $rdate, $tz );
			if ( $date ) {
				$starts[ $date->format( Meta::DATETIME_FORMAT ) ] = $date;
			}
		}

		$exdates = array_flip( array_map( 'strval', (array) get_post_meta( $event_id, '_datelark_exdates', true ) ) );

		ksort( $starts );

		$utc  = new \DateTimeZone( 'UTC' );
		$rows = array();
		foreach ( $starts as $local_start ) {
			if ( isset( $exdates[ $local_start->format( 'Y-m-d' ) ] ) ) {
				continue;
			}
			$local_end = $local_start->add( $duration );
			$rows[]    = array(
				'start_local' => $local_start->format( Meta::DATETIME_FORMAT ),
				'end_local'   => $local_end->format( Meta::DATETIME_FORMAT ),
				'start_utc'   => $local_start->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ),
				'end_utc'     => $local_end->setTimezone( $utc )->format( Meta::DATETIME_FORMAT ),
			);
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}
		}

		return $rows;
	}
}
