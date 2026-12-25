<?php
/**
 * Occurrence queries by day of the week, time of day and all-day.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Occurrences;
use Datelark\PostTypes;

/**
 * Checks the weekdays, times and all_day arguments.
 */
class DateFiltersTest extends TestCase {

	private const MORNING = array( '06:00', '12:00' );
	private const NIGHT   = array( '21:00', '06:00' );

	/**
	 * A published event.
	 *
	 * @param string               $title Title.
	 * @param string               $start Local start.
	 * @param string               $end   Local end.
	 * @param array<string, mixed> $meta  Other meta.
	 */
	private function event( string $title, string $start, string $end, array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta + array(
					'_datelark_start'    => $start,
					'_datelark_end'      => $end,
					'_datelark_timezone' => 'UTC',
				),
			)
		);
	}

	/**
	 * "Title day hour" of each date in March 2027, in order.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return string[]
	 */
	private function march( array $args ): array {
		$rows = Occurrences::between( '2027-03-01 00:00:00', '2027-04-01 00:00:00', $args );
		$this->assertSame( count( $rows ), Occurrences::count_between( '2027-03-01 00:00:00', '2027-04-01 00:00:00', $args ), 'The count agrees.' );
		return array_map( static fn( object $row ): string => $row->post_title . ' ' . substr( $row->start_local, 8, 5 ), $rows );
	}

	public function test_days_of_the_week(): void {
		$this->event( 'Sunday', '2027-03-07 10:00:00', '2027-03-07 11:00:00' );
		$this->event( 'Monday', '2027-03-08 10:00:00', '2027-03-08 11:00:00' );
		$this->event( 'Saturday', '2027-03-13 10:00:00', '2027-03-13 11:00:00' );
		$this->event( 'Long', '2027-03-12 10:00:00', '2027-03-14 11:00:00' );

		$this->assertSame( array( 'Sunday 07 10' ), $this->march( array( 'weekdays' => array( 0 ) ) ), 'Long counts on Friday, its first day.' );
		$this->assertSame( array( 'Long 12 10' ), $this->march( array( 'weekdays' => array( 5 ) ) ) );
		$this->assertSame( array( 'Monday 08 10', 'Saturday 13 10' ), $this->march( array( 'weekdays' => array( '6', 1, 1 ) ) ) );
		$this->assertCount( 4, $this->march( array( 'weekdays' => array( 7, -1, 'x', null ) ) ), 'What is not a day is left out.' );
		$this->assertCount( 4, $this->march( array( 'weekdays' => 'monday' ) ) );
	}

	public function test_times_of_day(): void {
		$this->event( 'Early', '2027-03-02 05:59:00', '2027-03-02 07:00:00' );
		$this->event( 'Six', '2027-03-02 06:00:00', '2027-03-02 07:00:00' );
		$this->event( 'Noon', '2027-03-02 12:00:00', '2027-03-02 13:00:00' );
		$this->event( 'Late', '2027-03-02 21:00:00', '2027-03-03 02:00:00' );
		$this->event( 'Midnight', '2027-03-03 00:00:00', '2027-03-03 01:00:00' );
		$this->event( 'Fair', '2027-03-04 00:00:00', '2027-03-04 23:59:59', array( '_datelark_all_day' => true ) );

		$this->assertSame( array( 'Six 02 06' ), $this->march( array( 'times' => array( self::MORNING ) ) ) );
		$this->assertSame( array( 'Early 02 05', 'Late 02 21', 'Midnight 03 00' ), $this->march( array( 'times' => array( self::NIGHT ) ) ), 'Past midnight, and never an all-day event.' );
		$this->assertCount( 4, $this->march( array( 'times' => array( self::MORNING, self::NIGHT ) ) ) );
		$this->assertSame( array( 'Fair 04 00' ), $this->march( array( 'all_day' => true ) ) );
		$this->assertCount( 5, $this->march( array( 'all_day' => false ) ) );
		foreach ( array( 'x', array( '06:00' ), array( array( '6:00', '12:00' ) ), array( array( '25:00', '26:00' ) ), array( array( '06:00', '06:00' ) ), array( array( "06:00\n", '12:00' ) ) ) as $bad ) {
			$this->assertCount( 6, $this->march( array( 'times' => $bad ) ), (string) wp_json_encode( $bad ) );
		}
	}

	public function test_the_events_own_time_zone_counts(): void {
		// Monday evening in New York is Tuesday in UTC.
		$this->event( 'York', '2027-03-08 20:00:00', '2027-03-08 21:00:00', array( '_datelark_timezone' => 'America/New_York' ) );
		$this->assertSame( array( 'York 08 20' ), $this->march( array( 'weekdays' => array( 1 ), 'times' => array( array( '17:00', '21:00' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array(), $this->march( array( 'weekdays' => array( 2 ) ) ) );
	}

	public function test_an_event_listed_once_shows_its_first_date_that_matches(): void {
		$this->event( 'Daily', '2027-03-01 10:00:00', '2027-03-01 11:00:00', array( '_datelark_rrule' => 'FREQ=DAILY;COUNT=20' ) );
		$this->event(
			'Twice',
			'2027-03-02 10:00:00',
			'2027-03-02 11:00:00',
			array( '_datelark_rdates' => array( '2027-03-02 19:00:00', '2027-03-09 19:00:00' ) )
		);
		$once = array( 'once' => true );
		$this->assertSame( array( 'Daily 01 10', 'Twice 02 10' ), $this->march( $once ) );
		$this->assertSame( array( 'Daily 04 10' ), $this->march( $once + array( 'weekdays' => array( 4 ) ) ) );
		$this->assertSame( array( 'Twice 02 19' ), $this->march( $once + array( 'times' => array( array( '17:00', '21:00' ) ) ) ) );
		$this->assertSame( array(), $this->march( $once + array( 'all_day' => true ) ) );
		$this->assertCount( 2, $this->march( array( 'times' => array( array( '17:00', '21:00' ) ) ) ), 'Each date on its own.' );
	}

	public function test_add_ons_can_tell_that_the_filters_exist(): void {
		$this->assertSame( array( 'weekdays', 'times', 'all_day' ), Occurrences::DATE_FILTERS );
	}
}
