<?php
/**
 * Markup of the Event Calendar block's summary view, and of the Upcoming
 * Events block's summary layout: a dense list grouped by date, one line per
 * event (time, title, Featured label).
 *
 * Unlike the List view, an event over several days is listed once, on its
 * first day, with its date range. (The class name Summary is taken by the
 * repeat-rule text.)
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the summary markup.
 */
final class SummaryView {

	/**
	 * Groups occurrence rows by the day each one is listed on: its first
	 * day, or the first day shown when it began earlier. With no last day, an
	 * event that ended before the first day shown is on its own last day: "now"
	 * can already be the next day here while it still runs in its time zone.
	 *
	 * @param array<int, object> $rows      Occurrence rows.
	 * @param string             $first_day First day shown, Y-m-d; '' for no limit.
	 * @param string             $after_day Day after the last day shown, Y-m-d; '' for no limit.
	 * @return array<string, array<int, array{row: object, first: bool, last: bool, start_day: string, end_day: string, long: bool}>>
	 */
	public static function group( array $rows, string $first_day = '', string $after_day = '' ): array {
		$days = array();
		foreach ( $rows as $row ) {
			$span  = Details::span( $row );
			$start = $span['start_day'];
			$end   = $span['end_day'] < $start ? $start : $span['end_day'];
			$day   = '' !== $first_day ? max( $start, $first_day ) : $start;
			if ( '' === $after_day ) {
				$day = min( $day, $end );
			} elseif ( $day >= $after_day || ( '' !== $first_day && $end < $first_day ) ) {
				continue;
			}
			$days[ $day ][] = array(
				'row'       => $row,
				'first'     => $day === $start,
				'last'      => $day === $end,
				'start_day' => $start,
				'end_day'   => $end,
				'long'      => $span['all_day'] || $end !== $start,
			);
		}
		foreach ( $days as &$entries ) {
			usort(
				$entries,
				static function ( array $a, array $b ): int {
					return array( $a['long'] ? 0 : 1, $a['row']->start_local, (int) $a['row']->id )
						<=> array( $b['long'] ? 0 : 1, $b['row']->start_local, (int) $b['row']->id );
				}
			);
		}
		unset( $entries );
		ksort( $days );
		return $days;
	}

	/**
	 * Splits a page of the list by month, for its month headings.
	 *
	 * Sorted again, because an event in another time zone can start earlier
	 * than its neighbour and still be on a later day.
	 *
	 * @param object[] $rows  Occurrence rows, soonest first.
	 * @param string   $today Today, Y-m-d.
	 * @return array<string, object[]> Rows by month (Y-m).
	 */
	public static function months( array $rows, string $today ): array {
		$months = array();
		foreach ( $rows as $row ) {
			$months[ substr( self::listed_day( $row, $today ), 0, 7 ) ][] = $row;
		}
		ksort( $months );
		return $months;
	}

	/**
	 * The day an upcoming event is listed under: its first day, or today when
	 * it is already under way.
	 *
	 * @param object $row   Occurrence row.
	 * @param string $today Today, Y-m-d.
	 * @return string Y-m-d; never outside the event's own days.
	 */
	public static function listed_day( object $row, string $today ): string {
		$span = Details::span( $row );
		return max( $span['start_day'], min( $span['end_day'], $today ) );
	}

	/**
	 * The calendar's summary of one month.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $days  From group().
	 * @param string                                          $today Y-m-d.
	 * @param string                                          $none  Text when there are no events.
	 * @return string HTML, escaped.
	 */
	public static function html( array $days, string $today, string $none ): string {
		if ( ! $days ) {
			return '<div class="datelark-summary"><p class="datelark-month__empty">' . esc_html( $none ) . '</p></div>';
		}
		$out = '<div class="datelark-summary"><ul class="datelark-summary__days">';
		foreach ( $days as $day => $entries ) {
			$day     = (string) $day;
			$current = $day === $today ? ' aria-current="date"' : '';
			$out    .= '<li class="datelark-summary__day"' . $current . '>'
				. '<h3 class="datelark-summary__date">'
				. self::date_html( $day, MonthView::day_label( $day ) )
				. '</h3><ul class="datelark-summary__events">';
			foreach ( $entries as $entry ) {
				$out .= self::line( $entry );
			}
			$out .= '</ul></li>';
		}
		return $out . '</ul></div>';
	}

	/**
	 * A day as its week day over its number, read out in full.
	 *
	 * @param string $day   Y-m-d.
	 * @param string $label The day written out, plain text.
	 * @return string HTML, escaped.
	 */
	public static function date_html( string $day, string $label ): string {
		return '<span class="datelark-summary__weekday" aria-hidden="true">' . esc_html( Blocks::format_local( $day . ' 00:00:00', 'D' ) ) . '</span>'
			. '<span class="datelark-summary__number" aria-hidden="true">' . esc_html( (string) (int) substr( $day, 8, 2 ) ) . '</span>'
			. '<span class="datelark-sr">' . esc_html( $label ) . '</span>';
	}

	/**
	 * One event's line: when, title, labels.
	 *
	 * @param array<string, mixed> $entry Entry from group().
	 * @return string HTML, escaped.
	 */
	public static function line( array $entry ): string {
		$row       = $entry['row'];
		$event_id  = (int) $row->event_id;
		$cancelled = 'cancelled' === get_post_meta( $event_id, '_datelark_status', true );
		$featured  = Featured::is( $event_id );
		$classes   = array( 'datelark-summary__event' );
		if ( $cancelled ) {
			$classes[] = 'is-cancelled';
		}
		if ( $featured ) {
			$classes[] = 'is-featured';
		}
		$title = wp_strip_all_tags( get_the_title( $event_id ) );
		$title = '' !== $title ? html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : __( '(no title)', 'datelark' );

		$out    = '<li class="' . esc_attr( implode( ' ', $classes ) ) . '">'
			. '<span class="datelark-summary__when">' . esc_html( self::when( $entry ) ) . '</span> ';
		$status = Details::status_label( $event_id );
		if ( '' !== $status ) {
			$out .= '<span class="datelark-month__flag">' . esc_html( $status ) . '</span> ';
		}
		$out .= '<a class="datelark-summary__name" href="' . esc_url( Permalinks::occurrence_url( $event_id, $row->start_local ) ) . '">' . esc_html( $title ) . '</a>';
		if ( $featured ) {
			$out .= ' ' . Featured::label_html();
		}
		return $out . '</li>';
	}

	/**
	 * When, in few words: the start time, "All day", or the date range of
	 * an event over several days.
	 *
	 * @param array<string, mixed> $entry Entry from group().
	 */
	public static function when( array $entry ): string {
		if ( $entry['start_day'] !== $entry['end_day'] ) {
			return MonthView::when( $entry );
		}
		if ( (int) $entry['row']->all_day ) {
			return __( 'All day', 'datelark' );
		}
		return Details::with_zone( Blocks::format_local( $entry['row']->start_local ), (int) $entry['row']->event_id );
	}
}
