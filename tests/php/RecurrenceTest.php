<?php
/**
 * Recurrence engine tests: repeat rules, clock changes, multi-day events and the daily top-up.
 *
 * Every expected UTC time is written out by hand. The clock is frozen, so the
 * rolling two-year window never depends on the day the tests run.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Installer;
use Datelark\Occurrences;
use Datelark\Plugin;
use Datelark\PostTypes;
use Datelark\Recurrence;
use Datelark\RuleParser;

/**
 * Checks Recurrence, RuleParser and the occurrence writes.
 */
class RecurrenceTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->freeze( '2027-01-01 00:00:00' );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		wp_clear_scheduled_hook( Occurrences::CRON_MORE_HOOK );
		parent::tear_down();
	}

	/**
	 * Freezes the clock at a UTC time.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 */
	private function freeze( string $utc ): void {
		Clock::freeze( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * Creates a published event and returns its ID. Saving it builds its rows.
	 *
	 * @param string               $start    Local start, Y-m-d H:i:s.
	 * @param string               $end      Local end, Y-m-d H:i:s.
	 * @param string               $timezone IANA time zone.
	 * @param array<string, mixed> $meta     Extra meta.
	 */
	private function event( string $start, string $end, string $timezone, array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'meta_input'  => array_merge(
					array(
						'_datelark_start'    => $start,
						'_datelark_end'      => $end,
						'_datelark_timezone' => $timezone,
					),
					$meta
				),
			)
		);
	}

	/**
	 * Stored rows for one event, oldest first.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<int, array<string, string>>
	 */
	private function rows( int $event_id ): array {
		global $wpdb;
		$table = Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT start_local, end_local, start_utc, end_utc, all_day FROM {$table} WHERE event_id = %d ORDER BY start_utc ASC", $event_id ), ARRAY_A );
	}

	/**
	 * Rows keyed by local start, holding the UTC start.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<string, string>
	 */
	private function utc_by_local( int $event_id ): array {
		return array_column( $this->rows( $event_id ), 'start_utc', 'start_local' );
	}

	public function test_weekly_across_us_spring_change(): void {
		$id   = $this->event( '2027-03-02 19:00:00', '2027-03-02 21:00:00', 'America/New_York', array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270318' ) );
		$utc  = $this->utc_by_local( $id );
		$rows = $this->rows( $id );

		$this->assertSame( '2027-03-10 00:00:00', $utc['2027-03-09 19:00:00'] );
		$this->assertSame( '2027-03-16 23:00:00', $utc['2027-03-16 19:00:00'] );
		// Tue 2, Thu 4, Tue 9, Thu 11, Tue 16 and Thu 18 March: the UNTIL day is kept.
		$this->assertCount( 6, $rows );
		foreach ( $rows as $row ) {
			$this->assertSame( '19:00:00', substr( $row['start_local'], 11 ) );
			$this->assertSame( '21:00:00', substr( $row['end_local'], 11 ) );
		}
	}

	public function test_weekly_across_us_autumn_change(): void {
		$id  = $this->event( '2027-10-26 19:00:00', '2027-10-26 20:00:00', 'America/New_York', array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20271110' ) );
		$utc = $this->utc_by_local( $id );

		$this->assertSame( '2027-11-02 23:00:00', $utc['2027-11-02 19:00:00'] );
		$this->assertSame( '2027-11-10 00:00:00', $utc['2027-11-09 19:00:00'] );
	}

	public function test_last_friday_across_uk_changes(): void {
		$id  = $this->event( '2027-03-26 19:00:00', '2027-03-26 21:00:00', 'Europe/London', array( '_datelark_rrule' => 'FREQ=MONTHLY;BYDAY=-1FR;COUNT=10' ) );
		$utc = $this->utc_by_local( $id );

		$this->assertCount( 10, $utc );
		$this->assertSame( '2027-03-26 19:00:00', $utc['2027-03-26 19:00:00'] );
		$this->assertSame( '2027-04-30 18:00:00', $utc['2027-04-30 19:00:00'] );
		$this->assertSame( '2027-10-29 18:00:00', $utc['2027-10-29 19:00:00'] );
		$this->assertSame( '2027-11-26 19:00:00', $utc['2027-11-26 19:00:00'] );
	}

	/**
	 * Morocco set its clocks back for Ramadan 2026 (15 February to 22 March).
	 * Since 20 September 2026 it stays on GMT all year, so 2026 is the test year.
	 */
	public function test_weekly_through_ramadan_in_casablanca(): void {
		$this->freeze( '2026-01-01 00:00:00' );
		$id  = $this->event( '2026-02-06 19:00:00', '2026-02-06 21:00:00', 'Africa/Casablanca', array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=FR;COUNT=9' ) );
		$utc = $this->utc_by_local( $id );

		$this->assertCount( 9, $utc );
		$this->assertSame( '2026-02-06 18:00:00', $utc['2026-02-06 19:00:00'] );
		$this->assertSame( '2026-03-06 19:00:00', $utc['2026-03-06 19:00:00'] );
		$this->assertSame( '2026-04-03 18:00:00', $utc['2026-04-03 19:00:00'] );
	}

	public function test_monthly_on_the_31st_skips_short_months(): void {
		$id     = $this->event( '2027-01-31 10:00:00', '2027-01-31 11:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=MONTHLY;BYMONTHDAY=31;COUNT=7' ) );
		$months = array_map(
			static fn( $row ) => substr( $row['start_local'], 5, 2 ),
			$this->rows( $id )
		);

		$this->assertSame( array( '01', '03', '05', '07', '08', '10', '12' ), $months );
	}

	public function test_last_day_of_the_month(): void {
		$id    = $this->event( '2027-01-31 10:00:00', '2027-01-31 11:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=MONTHLY;BYMONTHDAY=-1;COUNT=14' ) );
		$dates = array_map( static fn( $row ) => substr( $row['start_local'], 0, 10 ), $this->rows( $id ) );

		$this->assertContains( '2027-02-28', $dates );
		$this->assertContains( '2028-02-29', $dates );
	}

	public function test_yearly_on_29_february_only_in_leap_years(): void {
		$this->freeze( '2031-06-01 00:00:00' );
		$id    = $this->event( '2028-02-29 10:00:00', '2028-02-29 11:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=YEARLY' ) );
		$dates = array_map( static fn( $row ) => substr( $row['start_local'], 0, 10 ), $this->rows( $id ) );

		$this->assertSame( array( '2028-02-29', '2032-02-29' ), $dates );
	}

	public function test_every_two_weeks_ten_times(): void {
		$id   = $this->event( '2027-01-05 18:00:00', '2027-01-05 19:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=WEEKLY;INTERVAL=2;COUNT=10' ) );
		$rows = $this->rows( $id );

		$this->assertCount( 10, $rows );
		for ( $i = 1; $i < 10; $i++ ) {
			$gap = ( strtotime( $rows[ $i ]['start_local'] ) - strtotime( $rows[ $i - 1 ]['start_local'] ) ) / DAY_IN_SECONDS;
			$this->assertSame( 14, (int) $gap );
		}
	}

	public function test_end_date_is_kept_and_utc_end_is_converted(): void {
		$by_date = $this->event( '2027-06-02 19:00:00', '2027-06-02 20:00:00', 'America/New_York', array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=WE;UNTIL=20270630' ) );
		$rows    = $this->rows( $by_date );
		$this->assertSame( '2027-06-30 19:00:00', end( $rows )['start_local'] );

		// 22:59:59 UTC is 18:59:59 in New York, one second before the 7 pm start.
		$by_utc = $this->event( '2027-06-02 19:00:00', '2027-06-02 20:00:00', 'America/New_York', array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=WE;UNTIL=20270630T225959Z' ) );
		$rows   = $this->rows( $by_utc );
		$this->assertSame( '2027-06-23 19:00:00', end( $rows )['start_local'] );
	}

	public function test_start_in_the_skipped_hour_moves_forward(): void {
		$id   = $this->event( '2027-03-13 02:30:00', '2027-03-13 03:00:00', 'America/New_York', array( '_datelark_rrule' => 'FREQ=DAILY;COUNT=3' ) );
		$rows = $this->rows( $id );

		$this->assertCount( 3, $rows );
		$this->assertSame( '2027-03-14 03:30:00', $rows[1]['start_local'] );
		$this->assertSame( '2027-03-14 07:30:00', $rows[1]['start_utc'] );
		$this->assertSame( '2027-03-15 02:30:00', $rows[2]['start_local'] );
	}

	public function test_all_day_friday_to_sunday_covers_three_days(): void {
		$id   = $this->event( '2027-03-05 00:00:00', '2027-03-07 00:00:00', 'Europe/London', array( '_datelark_all_day' => true ) );
		$rows = $this->rows( $id );

		$this->assertCount( 1, $rows );
		$this->assertSame( '2027-03-05 00:00:00', $rows[0]['start_local'] );
		$this->assertSame( '2027-03-07 23:59:59', $rows[0]['end_local'] );
		$this->assertSame( '1', (string) $rows[0]['all_day'] );

		$days = ( new \DateTimeImmutable( substr( $rows[0]['start_local'], 0, 10 ) ) )->diff( new \DateTimeImmutable( substr( $rows[0]['end_local'], 0, 10 ) ) )->days + 1;
		$this->assertSame( 3, $days );
	}

	public function test_multi_day_event_keeps_its_length_across_a_clock_change(): void {
		$id   = $this->event( '2027-03-26 18:00:00', '2027-03-28 14:00:00', 'Europe/London', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=2' ) );
		$rows = $this->rows( $id );

		$this->assertSame( '2027-03-28 14:00:00', $rows[0]['end_local'] );
		$this->assertSame( '2027-03-28 13:00:00', $rows[0]['end_utc'] );
		$this->assertSame( '2027-04-04 14:00:00', $rows[1]['end_local'] );
	}

	public function test_extra_and_skipped_dates(): void {
		$id    = $this->event(
			'2027-01-04 19:00:00',
			'2027-01-04 20:00:00',
			'UTC',
			array(
				'_datelark_rrule'   => 'FREQ=WEEKLY;BYDAY=MO;COUNT=4',
				'_datelark_rdates'  => array( '2027-01-13 19:00:00', '2027-01-04 19:00:00' ),
				'_datelark_exdates' => array( '2027-01-11', '2027-01-18' ),
			)
		);
		$dates = array_column( $this->rows( $id ), 'start_local' );

		$this->assertSame( array( '2027-01-04 19:00:00', '2027-01-13 19:00:00', '2027-01-25 19:00:00' ), $dates );
	}

	public function test_open_ended_rule_stops_at_the_window_and_records_it(): void {
		$id   = $this->event( '2027-01-01 10:00:00', '2027-01-01 11:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=DAILY' ) );
		$rows = $this->rows( $id );

		$this->assertCount( 731, $rows );
		$this->assertSame( '2028-12-31 10:00:00', end( $rows )['start_local'] );
		$this->assertSame( '2029-01-01 00:00:00', get_post_meta( $id, Occurrences::FILLED_UNTIL_META, true ) );
	}

	public function test_finite_rule_inside_the_window_needs_no_top_up(): void {
		$id = $this->event( '2027-01-01 10:00:00', '2027-01-01 11:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=DAILY;COUNT=5' ) );

		$this->assertSame( '', get_post_meta( $id, Occurrences::FILLED_UNTIL_META, true ) );
	}

	public function test_cap_keeps_the_future_and_drops_old_dates(): void {
		$id   = $this->event( '2020-01-01 10:00:00', '2020-01-01 11:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=DAILY' ) );
		$rows = $this->rows( $id );

		$this->assertCount( Recurrence::MAX_ROWS, $rows );
		$this->assertSame( '2028-12-31 10:00:00', end( $rows )['start_local'] );
	}

	/**
	 * Rules the engine refuses.
	 *
	 * @return array<string, array{string}>
	 */
	public function refused_rules(): array {
		return array(
			'hourly'             => array( 'FREQ=HOURLY' ),
			'count and until'    => array( 'FREQ=DAILY;COUNT=3;UNTIL=20270630' ),
			'unknown part'       => array( 'FREQ=DAILY;BYHOUR=9' ),
			'repeated part'      => array( 'FREQ=DAILY;FREQ=WEEKLY' ),
			'position on weekly' => array( 'FREQ=WEEKLY;BYDAY=-1FR' ),
			'monthday on weekly' => array( 'FREQ=WEEKLY;BYMONTHDAY=3' ),
			'count too big'      => array( 'FREQ=DAILY;COUNT=1001' ),
			'local until'        => array( 'FREQ=DAILY;UNTIL=20270630T100000' ),
			'impossible until'   => array( 'FREQ=DAILY;UNTIL=20270231' ),
			'setpos alone'       => array( 'FREQ=MONTHLY;BYSETPOS=-1' ),
			'junk'               => array( 'hello' ),
			'no frequency'       => array( 'BYDAY=MO' ),
			'interval of zero'   => array( 'FREQ=DAILY;INTERVAL=0' ),
		);
	}

	/**
	 * @dataProvider refused_rules
	 *
	 * @param string $rule Rule.
	 */
	public function test_refused_rule_leaves_a_one_off( string $rule ): void {
		$this->assertNull( RuleParser::parse( $rule ) );

		$id = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => $rule ) );
		$this->assertSame( '', get_post_meta( $id, '_datelark_rrule', true ) );
		$this->assertCount( 1, $this->rows( $id ) );
	}

	public function test_accepted_rule_is_tidied(): void {
		$this->assertSame( 'FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1;COUNT=3', RuleParser::normalize( 'rrule:count=3;bysetpos=-1;byday=MO,TU,WE,TH,FR;freq=monthly' ) );
	}

	public function test_rest_refuses_unsupported_or_impossible_rules(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		foreach ( array( 'FREQ=HOURLY', 'FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=31' ) as $rule ) {
			$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT );
			$request->set_body_params(
				array(
					'title'  => 'Bad rule',
					'status' => 'publish',
					'meta'   => array(
						'_datelark_start' => '2027-01-04 19:00:00',
						'_datelark_end'   => '2027-01-04 20:00:00',
						'_datelark_rrule' => $rule,
					),
				)
			);
			$response = rest_get_server()->dispatch( $request );
			$this->assertSame( 400, $response->get_status(), $rule );
			$this->assertSame( 'datelark_invalid_rrule', $response->get_data()['code'], $rule );
		}
	}

	public function test_daily_job_tops_up_only_series_running_low(): void {
		$open   = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=WEEKLY' ) );
		$finite = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) );
		$before = $this->rows( $open );

		// Nothing is running low yet.
		$this->assertSame( 0, Occurrences::extend_open_series() );

		$this->freeze( '2027-03-01 00:00:00' );
		$this->assertSame( 1, Occurrences::extend_open_series() );

		$after = $this->rows( $open );
		$this->assertGreaterThan( end( $before )['start_local'], end( $after )['start_local'] );
		$this->assertSame( '2029-03-01 00:00:00', get_post_meta( $open, Occurrences::FILLED_UNTIL_META, true ) );
		$this->assertCount( 3, $this->rows( $finite ) );
	}

	public function test_daily_job_works_in_batches(): void {
		for ( $i = 0; $i < Occurrences::BATCH + 10; $i++ ) {
			$this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=MONTHLY' ) );
		}
		$this->freeze( '2027-03-01 00:00:00' );

		$this->assertSame( Occurrences::BATCH, Occurrences::extend_open_series() );
		$this->assertNotFalse( wp_next_scheduled( Occurrences::CRON_MORE_HOOK ) );

		$this->assertSame( 10, Occurrences::extend_open_series() );
	}

	public function test_rebuilding_twice_never_duplicates_dates(): void {
		global $wpdb;
		$id = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=5' ) );

		Occurrences::rebuild( $id );
		Occurrences::rebuild( $id );
		$this->assertCount( 5, $this->rows( $id ) );

		// The unique key refuses a second copy of a date.
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			Installer::occurrences_table(),
			array(
				'event_id'    => $id,
				'start_utc'   => '2027-01-04 19:00:00',
				'end_utc'     => '2027-01-04 20:00:00',
				'start_local' => '2027-01-04 19:00:00',
				'end_local'   => '2027-01-04 20:00:00',
			)
		);
		$wpdb->suppress_errors( $suppress );
		$this->assertFalse( $inserted );
	}

	public function test_count_includes_a_first_start_the_rule_does_not_match(): void {
		// Monday 4 January, then Tuesdays: the standard counts the first start as one of the 3.
		$id    = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU;COUNT=3' ) );
		$dates = array_column( $this->rows( $id ), 'start_local' );

		$this->assertSame( array( '2027-01-04 19:00:00', '2027-01-05 19:00:00', '2027-01-12 19:00:00' ), $dates );
	}

	public function test_daily_series_from_long_ago_keeps_the_newest_dates(): void {
		$id   = $this->event( '1990-01-01 10:00:00', '1990-01-01 11:00:00', 'America/New_York', array( '_datelark_rrule' => 'FREQ=DAILY' ) );
		$rows = $this->rows( $id );

		$this->assertCount( Recurrence::MAX_ROWS, $rows );
		$this->assertSame( '2028-12-31 10:00:00', end( $rows )['start_local'] );
		$this->assertSame( '10:00:00', substr( $rows[1]['start_local'], 11 ) );
	}

	public function test_rule_with_a_big_interval_is_not_called_impossible(): void {
		$start = new \DateTimeImmutable( '2027-03-01 10:00:00', new \DateTimeZone( 'UTC' ) );

		$this->assertTrue( Recurrence::rule_has_dates( 'FREQ=YEARLY;INTERVAL=10;BYMONTH=1', $start ) );
		$this->assertFalse( Recurrence::rule_has_dates( 'FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=30', $start ) );
	}

	public function test_extra_dates_are_cleaned(): void {
		$id = $this->event(
			'2027-01-04 19:00:00',
			'2027-01-04 20:00:00',
			'UTC',
			array( '_datelark_rdates' => array( '2027-02-01', 'junk', '2027-01-20 18:30:00', '2027-01-20 18:30:00' ) )
		);

		$this->assertSame( array( '2027-01-20 18:30:00', '2027-02-01 00:00:00' ), get_post_meta( $id, '_datelark_rdates', true ) );
		$this->assertCount( 3, $this->rows( $id ) );
	}

	public function test_full_rebuild_after_an_upgrade_goes_through_the_daily_job(): void {
		$id = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=4' ) );
		Occurrences::delete_for_event( $id );

		Occurrences::queue_full_rebuild();
		$this->assertSame( Occurrences::REBUILD_PENDING, get_post_meta( $id, Occurrences::FILLED_UNTIL_META, true ) );
		$this->assertNotFalse( wp_next_scheduled( Occurrences::CRON_MORE_HOOK ) );

		Occurrences::extend_open_series();
		$this->assertCount( 4, $this->rows( $id ) );
		$this->assertSame( '', get_post_meta( $id, Occurrences::FILLED_UNTIL_META, true ) );
	}

	public function test_rest_update_with_only_a_rule_uses_the_saved_start(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$id = $this->event( '2027-01-04 19:00:00', '2027-01-04 20:00:00', 'UTC' );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $id );
		$request->set_body_params( array( 'meta' => array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 3, $this->rows( $id ) );
	}

	public function test_library_is_loaded_under_our_own_namespace(): void {
		$this->assertTrue( Recurrence::library_available() );
		$this->assertTrue( class_exists( 'Datelark\Vendor\RRule\RRule' ) );
		$this->assertFalse( class_exists( 'RRule\RRule', false ) );
	}

	public function test_missing_library_notice_is_for_admins_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		ob_start();
		Plugin::missing_library_notice();
		$this->assertSame( '', ob_get_clean() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Plugin::missing_library_notice();
		$this->assertStringContainsString( 'missing its bundled files', (string) ob_get_clean() );
	}
}
