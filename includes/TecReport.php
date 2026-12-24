<?php
/**
 * The shape of a site's data in The Events Calendar, with nothing personal in it.
 *
 * A site owner runs `wp datelark tec-report` and can share the output: it holds
 * counts, versions, time zone names and repeat-rule shapes, never titles,
 * slugs, IDs, content, people or dates.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the report. Read-only.
 */
final class TecReport {

	/**
	 * Post type of a series in The Events Calendar Pro 6 and later.
	 */
	public const PRO_SERIES = 'tribe_event_series';

	/**
	 * Series read per query, to keep memory flat on big sites.
	 */
	private const CHUNK = 200;

	/**
	 * The whole report.
	 *
	 * @return array<string, array<string, int|string>> Section => label => value.
	 */
	public static function build(): array {
		global $wpdb;

		$counts = TecSource::counts();
		$report = array(
			'site'    => array(
				'WordPress'            => get_bloginfo( 'version' ),
				'PHP'                  => PHP_VERSION,
				'The Events Calendar'  => self::version( 'Tribe__Events__Main' ),
				'Events Calendar Pro'  => self::version( 'Tribe__Events__Pro__Main' ),
				'Site time zone'       => wp_timezone_string(),
				'Single event address' => TecSource::slugs()['single'],
				'Event list address'   => TecSource::slugs()['events'],
			),
			'counts'  => array(
				'Events'            => $counts['events'],
				'Upcoming'          => $counts['upcoming'],
				'Past'              => $counts['past'],
				'Series'            => $counts['series'],
				'Pro series pages'  => TecSource::count_posts( self::PRO_SERIES ),
				'Venues'            => $counts['venues'],
				'Several venues'    => $counts['two_venues'],
				'Organizers'        => $counts['organizers'],
				'Categories'        => $counts['categories'],
				'Tickets and RSVPs' => $counts['tickets'],
			),
			'storage' => array(
				'Occurrences table'          => null !== TecSource::occurrences_table() ? 'yes' : 'no',
				'Series relationships table' => null !== TecSource::table( 'tec_series_relationships' ) ? 'yes' : 'no',
				'Rule sets stored'           => self::count_rule_sets(),
				'Series as child events'     => self::count_child_series(),
			),
		);

		// Time zones events were saved in (zone names only).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- report run by an admin.
		$zones                      = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_value AS zone, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY meta_value ORDER BY n DESC LIMIT 20", '_EventTimezone' ) );
		$report['event time zones'] = array();
		foreach ( $zones as $row ) {
			$zone = (string) $row->zone;
			// Only real zone names or UTC offsets: a free-text value could hold anything.
			$label                                = in_array( $zone, timezone_identifiers_list(), true ) || preg_match( '/^UTC[+-]?\d{0,2}(?:\.\d+)?$/', $zone ) ? $zone : 'other';
			$report['event time zones'][ $label ] = (int) ( $report['event time zones'][ $label ] ?? 0 ) + (int) $row->n;
		}

		$report += self::series_shapes();
		return $report;
	}

	/**
	 * Repeat-rule shapes, series sizes and odd dates, over every series.
	 *
	 * @return array<string, array<string, int>>
	 */
	private static function series_shapes(): array {
		$rules   = array();
		$sizes   = array(
			'2-10 dates'     => 0,
			'11-100 dates'   => 0,
			'101-500 dates'  => 0,
			'over 500 dates' => 0,
		);
		$details = array(
			'All-day series'                      => 0,
			'Series with a date at another time'  => 0,
			'Series with dates over several days' => 0,
			'Series longer than Datelark keeps'   => 0,
			'Most dates in one series'            => 0,
		);

		foreach ( array_chunk( TecSource::series_ids(), self::CHUNK ) as $ids ) {
			$meta  = TecSource::meta( $ids );
			$dates = TecSource::series_dates( $ids );
			foreach ( $ids as $id ) {
				foreach ( self::rule_shapes( TecSource::rule_set( $id ), (string) ( $meta[ $id ]['_EventRecurrence'][0] ?? '' ) ) as $shape ) {
					$rules[ $shape ] = ( $rules[ $shape ] ?? 0 ) + 1;
				}

				$list = $dates[ $id ] ?? array();
				$n    = count( $list );
				if ( $n <= 10 ) {
					++$sizes['2-10 dates'];
				} elseif ( $n <= 100 ) {
					++$sizes['11-100 dates'];
				} elseif ( $n <= 500 ) {
					++$sizes['101-500 dates'];
				} else {
					++$sizes['over 500 dates'];
				}
				$details['Most dates in one series'] = max( $details['Most dates in one series'], $n );
				if ( $n > Recurrence::MAX_ROWS ) {
					++$details['Series longer than Datelark keeps'];
				}
				if ( 'yes' === ( $meta[ $id ]['_EventAllDay'][0] ?? '' ) ) {
					++$details['All-day series'];
				}
				$times = array();
				$long  = false;
				foreach ( $list as $date ) {
					$times[ substr( $date['start'], 11 ) ] = true;
					$long                                  = $long || substr( $date['start'], 0, 10 ) !== substr( $date['end'], 0, 10 );
				}
				if ( count( $times ) > 1 ) {
					++$details['Series with a date at another time'];
				}
				if ( $long ) {
					++$details['Series with dates over several days'];
				}
			}
		}

		arsort( $rules );
		return array(
			'repeat rules'   => array_slice( $rules, 0, 40, true ),
			'series sizes'   => $sizes,
			'series details' => $details,
		);
	}

	/**
	 * Shapes of one series' rules: the rule parts with dates and counts left out.
	 *
	 * @param string $rule_set   Version 6 rule set (RRULE, EXRULE, RDATE, EXDATE lines), or ''.
	 * @param string $recurrence Older serialized repeat settings, or ''.
	 * @return string[]
	 */
	public static function rule_shapes( string $rule_set, string $recurrence ): array {
		$shapes = array();
		if ( '' !== $rule_set ) {
			$lines = preg_split( '/\r\n|\r|\n/', $rule_set );
			$extra = array(
				'RDATE'  => 0,
				'EXDATE' => 0,
			);
			foreach ( (array) $lines as $line ) {
				if ( ! preg_match( '/^(RRULE|EXRULE|RDATE|EXDATE)[;:](.*)$/i', trim( (string) $line ), $m ) ) {
					continue;
				}
				$kind = strtoupper( $m[1] );
				if ( isset( $extra[ $kind ] ) ) {
					$extra[ $kind ] += substr_count( $m[2], ',' ) + 1;
					continue;
				}
				$shapes[] = $kind . ' ' . self::rule_parts( $m[2] );
			}
			if ( $extra['RDATE'] ) {
				$shapes[] = 'extra dates';
			}
			if ( $extra['EXDATE'] ) {
				$shapes[] = 'skipped dates';
			}
			return $shapes;
		}

		if ( '' !== $recurrence && is_serialized( $recurrence ) ) {
			$data = @unserialize( $recurrence, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- read-only, objects refused.
			if ( is_array( $data ) ) {
				foreach ( array(
					'rules'      => 'old rule',
					'exclusions' => 'old exclusion',
				) as $key => $label ) {
					foreach ( (array) ( $data[ $key ] ?? array() ) as $rule ) {
						if ( ! is_array( $rule ) ) {
							continue;
						}
						$custom   = is_array( $rule['custom'] ?? null ) ? $rule['custom'] : array();
						$shapes[] = sprintf(
							'%s type=%s end=%s%s',
							$label,
							self::word( $rule['type'] ?? '' ),
							self::word( $rule['end-type'] ?? '' ),
							isset( $custom['type'] ) ? ' every=' . self::word( $custom['type'] ) . ( isset( $custom['interval'] ) ? '/' . (int) $custom['interval'] : '' ) : ''
						);
					}
				}
			}
		}
		return $shapes;
	}

	/**
	 * One rule's parts, keeping how it repeats and dropping when.
	 *
	 * @param string $rule Text after "RRULE:".
	 */
	private static function rule_parts( string $rule ): string {
		$rule  = (string) preg_replace( '/^[^:]*:/', '', $rule ); // Drop parameters such as ;TZID=...:.
		$parts = array();
		foreach ( explode( ';', strtoupper( $rule ) ) as $pair ) {
			if ( ! str_contains( $pair, '=' ) ) {
				continue;
			}
			list( $key, $value ) = explode( '=', $pair, 2 );
			$key                 = preg_replace( '/[^A-Z]/', '', $key );
			if ( 'UNTIL' === $key ) {
				$parts[] = 'UNTIL';
			} elseif ( 'COUNT' === $key ) {
				$parts[] = 'COUNT';
			} elseif ( in_array( $key, array( 'FREQ', 'INTERVAL', 'BYDAY', 'BYMONTHDAY', 'BYMONTH', 'BYSETPOS', 'WKST' ), true ) ) {
				$parts[] = $key . '=' . preg_replace( '/[^A-Z0-9,+-]/', '', $value );
			} else {
				$parts[] = (string) $key;
			}
		}
		if ( ! in_array( 'UNTIL', $parts, true ) && ! in_array( 'COUNT', $parts, true ) ) {
			$parts[] = 'no end';
		}
		return implode( ';', $parts );
	}

	/**
	 * A setting word from the old plugin, cut to safe characters.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function word( $value ): string {
		$word = strtolower( (string) preg_replace( '/[^A-Za-z -]/', '', is_scalar( $value ) ? (string) $value : '' ) );
		return '' !== $word ? substr( $word, 0, 20 ) : 'none';
	}

	/**
	 * A plugin's version from its main class, or "not active".
	 *
	 * @param string $class_name Main class.
	 */
	private static function version( string $class_name ): string {
		return class_exists( $class_name ) && defined( $class_name . '::VERSION' ) ? (string) constant( $class_name . '::VERSION' ) : 'not active';
	}


	/**
	 * Events with a version 6 rule set.
	 */
	private static function count_rule_sets(): int {
		global $wpdb;
		$table = TecSource::table( 'tec_events' );
		if ( null === $table ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$columns = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		if ( ! in_array( 'rset', $columns, true ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE rset IS NOT NULL AND rset <> ''", $table ) );
	}

	/**
	 * Series kept the old way, as child events under a first event.
	 */
	private static function count_child_series(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_parent) FROM {$wpdb->posts} WHERE post_type = %s AND post_parent > 0 AND post_status <> 'trash'", TecSource::EVENT ) );
	}
}
