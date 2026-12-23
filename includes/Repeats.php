<?php
/**
 * Says in lists that an event repeats: "Every Tuesday until 30 June 2027".
 *
 * Used where a list shows an event once: the upcoming list with "Show repeating
 * events once", the events page and the category pages.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * The repeat of an event, as one short text.
 */
final class Repeats {

	/**
	 * Dates that have not ended, per event, read on this request.
	 *
	 * @var array<string, array<int, int>> Site, clock and cache version => (event ID => dates).
	 */
	private static array $left = array();

	/**
	 * How an event repeats, or '' for an event with one date.
	 *
	 * The rule in words, as on the event's page. An event without a rule that
	 * can be put into words, such as one with extra dates only, says "More
	 * dates" while it has more than one date to come.
	 *
	 * @param int   $event_id Event post ID.
	 * @param int[] $listed   Every event in the same list, so its dates are counted in one query.
	 * @return string Plain text.
	 */
	public static function text( int $event_id, array $listed = array() ): string {
		if ( ! Permalinks::is_series( $event_id ) ) {
			return '';
		}
		$rule  = Continuation::shown_rule( $event_id );
		$parts = '' !== $rule ? RuleParser::parse( $rule ) : null;
		// A rule for a single date repeats nothing.
		if ( null !== $parts && '1' !== ( $parts['COUNT'] ?? '' ) ) {
			return Summary::describe( $rule, (string) get_post_meta( $event_id, '_datelark_start', true ) );
		}
		return self::dates_left( $event_id, $listed ) > 1 ? __( 'More dates', 'datelark' ) : '';
	}

	/**
	 * How many dates of an event have not ended.
	 *
	 * @param int   $event_id Event post ID.
	 * @param int[] $listed   Events to read in the same query.
	 */
	private static function dates_left( int $event_id, array $listed ): int {
		global $wpdb;
		$now = Clock::now()->format( Meta::DATETIME_FORMAT );
		$key = get_current_blog_id() . '|' . $now . '|' . Occurrences::cache_version();
		if ( ! isset( self::$left[ $key ][ $event_id ] ) ) {
			// Only repeating events are ever asked about.
			$ids   = array_filter( array_map( 'intval', $listed ), array( Permalinks::class, 'is_series' ) );
			$ids   = array_values( array_unique( array_merge( array( $event_id ), $ids ) ) );
			$slots = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- one indexed query per list, kept for the request; the answer moves with the clock. Only placeholders are interpolated.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT event_id, COUNT(*) AS dates FROM %i WHERE event_id IN ( {$slots} ) AND end_utc >= %s GROUP BY event_id", array_merge( array( Installer::occurrences_table() ), $ids, array( $now ) ) ) );

			self::$left[ $key ] = array_map( 'intval', array_column( $rows, 'dates', 'event_id' ) ) + array_fill_keys( $ids, 0 ) + ( self::$left[ $key ] ?? array() );
		}
		return self::$left[ $key ][ $event_id ];
	}
}
