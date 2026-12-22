<?php
/**
 * Tests for finding the repeat rule behind an old series.
 *
 * The rule texts and settings are built in the shapes the old plugin's paid
 * version saves; no real copy of that version was available.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Recurrence;
use Datelark\TecMapper;
use Datelark\TecRepeat;

/**
 * Checks TecRepeat on lists of dates, without a database.
 */
class TecRepeatTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Converts a series given as local starts, the way TecMapper does.
	 *
	 * @param string[] $starts     Local starts, Y-m-d H:i or Y-m-d.
	 * @param string   $rule_set   Rule set.
	 * @param string   $tz         Time zone.
	 * @param string   $recurrence Older settings.
	 * @return array<string, mixed>
	 */
	private function convert( array $starts, string $rule_set, string $tz = 'UTC', string $recurrence = '' ): array {
		$all_day = 10 === strlen( $starts[0] );
		$dates   = array();
		foreach ( $starts as $start ) {
			$start   = $all_day ? $start . ' 00:00:00' : $start . ':00';
			$dates[] = array(
				'start'     => $start,
				'end'       => $all_day ? substr( $start, 0, 10 ) . ' 23:59:59' : ( new \DateTimeImmutable( $start ) )->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
				'start_utc' => ( new \DateTimeImmutable( $start, new \DateTimeZone( $tz ) ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			);
		}
		$copy = TecMapper::series( $dates, $all_day, Clock::now()->format( 'Y-m-d H:i:s' ) );
		return TecRepeat::convert( $copy['stored'], $copy, $all_day, new \DateTimeZone( $tz ), $rule_set, $recurrence );
	}

	/**
	 * Starts at a fixed step.
	 *
	 * @param string $first First start.
	 * @param string $step  Such as "+1 week".
	 * @param int    $count How many.
	 * @return string[]
	 */
	private function every( string $first, string $step, int $count ): array {
		$dates  = array();
		$date   = new \DateTimeImmutable( $first, new \DateTimeZone( 'UTC' ) );
		$format = 10 === strlen( $first ) ? 'Y-m-d' : 'Y-m-d H:i';
		for ( $i = 0; $i < $count; $i++ ) {
			$dates[] = $date->format( $format );
			$date    = $date->modify( $step );
		}
		return $dates;
	}

	/**
	 * Every kind of rule, with its dates written out by hand or by PHP's own calendar.
	 *
	 * @dataProvider rules
	 *
	 * @param string   $rule     Saved rule.
	 * @param string[] $dates    Stored days; all at 18:00.
	 * @param string   $expected Rule on the copy.
	 */
	public function test_rules_of_every_kind_are_kept( string $rule, array $dates, string $expected ): void {
		$starts = array_map( static fn( $day ) => $day . ' 18:00', $dates );
		$first  = str_replace( '-', '', $dates[0] );
		$found  = $this->convert( $starts, "DTSTART;TZID=Europe/Paris:{$first}T180000\r\nRRULE:{$rule}", 'Europe/Paris' );
		$this->assertSame( 'kept', $found['code'] );
		$this->assertTrue( $found['kept'] );
		$this->assertSame( $expected, $found['rrule'] );
		$this->assertSame( array(), $found['rdates'] );
		$this->assertSame( array(), $found['exdates'] );
	}

	public static function rules(): array {
		$weekly   = array( '2027-03-01', '2027-03-08', '2027-03-15', '2027-03-22', '2027-03-29', '2027-04-05' );
		$last_fri = array();
		$third_tu = array();
		foreach ( array( 'March', 'April', 'May', 'June', 'July' ) as $month ) {
			$last_fri[] = gmdate( 'Y-m-d', strtotime( "last friday of {$month} 2027 UTC" ) );
			$third_tu[] = gmdate( 'Y-m-d', strtotime( "third tuesday of {$month} 2027 UTC" ) );
		}
		return array(
			'weekly, no end'        => array( 'FREQ=WEEKLY', $weekly, 'FREQ=WEEKLY' ),
			'weekly, a count'       => array( 'FREQ=WEEKLY;COUNT=6', $weekly, 'FREQ=WEEKLY;COUNT=6' ),
			'weekly, an end'        => array( 'FREQ=WEEKLY;UNTIL=20270405T215959Z', $weekly, 'FREQ=WEEKLY;UNTIL=20270405' ),
			'every two weeks'       => array( 'FREQ=WEEKLY;INTERVAL=2;BYDAY=MO', array( '2027-03-01', '2027-03-15', '2027-03-29', '2027-04-12' ), 'FREQ=WEEKLY;INTERVAL=2;BYDAY=MO' ),
			'several week days'     => array( 'FREQ=WEEKLY;BYDAY=MO,WE,FR', array( '2027-03-01', '2027-03-03', '2027-03-05', '2027-03-08', '2027-03-10' ), 'FREQ=WEEKLY;BYDAY=MO,WE,FR' ),
			'daily'                 => array( 'FREQ=DAILY', array( '2027-03-26', '2027-03-27', '2027-03-28', '2027-03-29' ), 'FREQ=DAILY' ),
			'monthly by date'       => array( 'FREQ=MONTHLY;BYMONTHDAY=31', array( '2027-01-31', '2027-03-31', '2027-05-31', '2027-07-31' ), 'FREQ=MONTHLY;BYMONTHDAY=31' ),
			'last day of the month' => array( 'FREQ=MONTHLY;BYMONTHDAY=-1', array( '2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30' ), 'FREQ=MONTHLY;BYMONTHDAY=-1' ),
			'monthly by week day'   => array( 'FREQ=MONTHLY;BYDAY=3TU', $third_tu, 'FREQ=MONTHLY;BYDAY=3TU' ),
			'last Friday'           => array( 'FREQ=MONTHLY;BYDAY=-1FR', $last_fri, 'FREQ=MONTHLY;BYDAY=-1FR' ),
			'yearly'                => array( 'FREQ=YEARLY', array( '2025-07-14', '2026-07-14', '2027-07-14', '2028-07-14' ), 'FREQ=YEARLY' ),
		);
	}

	public function test_wall_clock_time_holds_over_a_clock_change(): void {
		// Paris clocks go forward on 28 March 2027. 01:00 UTC is an hour that skips.
		$found = $this->convert( $this->every( '2027-03-14 18:00', '+1 week', 8 ), "DTSTART;TZID=Europe/Paris:20270314T180000\nRRULE:FREQ=WEEKLY", 'Europe/Paris' );
		$this->assertTrue( $found['kept'] );
	}

	public function test_open_rule_goes_on_past_the_last_stored_date(): void {
		$found = $this->convert( $this->every( '2027-03-01 18:00', '+1 week', 20 ), "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY" );
		$rows  = Recurrence::expand_fields(
			array(
				'start'    => '2027-03-01 18:00:00',
				'end'      => '2027-03-01 19:00:00',
				'all_day'  => false,
				'timezone' => new \DateTimeZone( 'UTC' ),
				'detached' => array(),
			) + $found
		)['rows'];
		$this->assertGreaterThan( 90, count( $rows ) );
	}

	public function test_dates_stored_past_the_two_year_window_are_checked_too(): void {
		$dates = $this->every( '2027-03-01 18:00', '+1 week', 260 ); // Five years.
		$this->assertTrue( $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY" )['kept'] );

		// In the last year every date moves by a day.
		foreach ( range( 200, 259 ) as $index ) {
			$dates[ $index ] = ( new \DateTimeImmutable( $dates[ $index ] ) )->modify( '+1 day' )->format( 'Y-m-d H:i' );
		}
		$this->assertSame( 'mismatch', $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY" )['code'] );
	}

	/**
	 * UNTIL is in UTC; the day it names depends on the event's time zone.
	 *
	 * @dataProvider ends
	 *
	 * @param string $until    Saved UNTIL.
	 * @param string $tz       Time zone.
	 * @param string $time     Time of day.
	 * @param string $expected UNTIL on the copy.
	 */
	public function test_until_is_read_in_the_events_time_zone( string $until, string $tz, string $time, string $expected ): void {
		$found = $this->convert( $this->every( "2027-03-02 {$time}", '+1 week', 5 ), "DTSTART;TZID={$tz}:20270302T" . str_replace( ':', '', $time ) . "00\nRRULE:FREQ=WEEKLY;UNTIL={$until}", $tz );
		$this->assertSame( 'kept', $found['code'] );
		$this->assertSame( "FREQ=WEEKLY;UNTIL={$expected}", $found['rrule'] );
		$this->assertSame( array(), $found['exdates'] );
	}

	public static function ends(): array {
		return array(
			'evening in New York is the next day in UTC' => array( '20270331T000000Z', 'America/New_York', '20:00', '20270330' ),
			'morning in Tokyo is the day before in UTC'  => array( '20270329T230000Z', 'Asia/Tokyo', '08:00', '20270330' ),
			'local time with no Z'                       => array( '20270330T235959', 'America/New_York', '20:00', '20270330' ),
			'local time marked as UTC'                   => array( '20270330T200000Z', 'America/New_York', '20:00', '20270330' ),
			'a day'                                      => array( '20270330', 'America/New_York', '20:00', '20270330' ),
			'just before the last date begins'           => array( '20270406T190000Z', 'America/New_York', '20:00', '20270405' ),
		);
	}

	public function test_listed_skips_and_extras_are_kept(): void {
		$dates = $this->every( '2027-03-01 18:00', '+1 week', 20 );
		unset( $dates[3], $dates[5], $dates[7] );
		$dates[] = '2027-04-01 20:00';
		sort( $dates );
		$found = $this->convert(
			$dates,
			"DTSTART;TZID=Europe/Paris:20270301T180000\nRRULE:FREQ=WEEKLY;COUNT=20\nEXDATE;TZID=Europe/Paris:20270322T180000,20270405T180000\nEXDATE:20270419T160000Z\nRDATE;VALUE=PERIOD;TZID=Europe/Paris:20270401T200000/PT1H",
			'Europe/Paris'
		);
		$this->assertSame( 'kept', $found['code'] );
		$this->assertSame( array( '2027-03-22', '2027-04-05', '2027-04-19' ), $found['exdates'] );
		$this->assertSame( array( '2027-04-01 20:00:00' ), $found['rdates'] );
	}

	public function test_listed_dates_after_the_last_stored_one_are_carried_over(): void {
		$found = $this->convert(
			$this->every( '2027-03-01 18:00', '+1 week', 10 ),
			"DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY\nEXDATE:20271227T180000\nRDATE:20271224T180000"
		);
		$this->assertSame( array( '2027-12-27' ), $found['exdates'] );
		$this->assertSame( array( '2027-12-24 18:00:00' ), $found['rdates'] );
	}

	public function test_folded_lines_are_joined(): void {
		$found = $this->convert( array( '2027-03-01 18:00', '2027-03-03 18:00', '2027-03-08 18:00' ), "DTSTART:20270301T180000\r\nRRULE:FREQ=WEEKLY;BY\r\n DAY=MO,WE\r\n" );
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=MO,WE', $found['rrule'] );
	}

	/**
	 * The limit for dates the old plugin gives no reason for: 1 in 10, and none under 4 dates.
	 *
	 * @dataProvider guesses
	 *
	 * @param int  $made    Dates the rule makes.
	 * @param int  $removed How many of them are missing.
	 * @param bool $kept    Whether the rule is kept.
	 */
	public function test_unexplained_missing_dates_have_a_limit( int $made, int $removed, bool $kept ): void {
		$dates = $this->every( '2027-02-01 18:00', '+1 week', $made );
		for ( $i = 1; $i <= $removed; $i++ ) {
			unset( $dates[ 2 * $i ] );
		}
		$found = $this->convert( array_values( $dates ), "DTSTART:20270201T180000\nRRULE:FREQ=WEEKLY;COUNT={$made}" );
		$this->assertSame( $kept, $found['kept'] );
		$this->assertCount( $kept ? $removed : 0, $found['exdates'] );
	}

	public static function guesses(): array {
		return array(
			'1 missing, 3 left'  => array( 4, 1, false ),
			'1 missing, 4 left'  => array( 5, 1, true ),
			'2 missing, 18 left' => array( 20, 2, false ),
			'2 missing, 20 left' => array( 22, 2, true ),
			'5 missing, 45 left' => array( 50, 5, false ),
			'4 missing, 46 left' => array( 50, 4, true ),
		);
	}

	public function test_a_moved_date_is_one_skip_and_one_extra(): void {
		$dates    = $this->every( '2027-03-01 18:00', '+1 week', 10 );
		$dates[4] = '2027-03-30 18:00';
		$found    = $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY" );
		$this->assertTrue( $found['kept'] );
		$this->assertSame( array( '2027-03-29' ), $found['exdates'] );
		$this->assertSame( array( '2027-03-30 18:00:00' ), $found['rdates'] );
	}

	public function test_listed_exceptions_have_a_limit_too(): void {
		$list = static fn( $days ) => "\nEXDATE:" . implode( ',', array_map( static fn( $date ) => str_replace( array( '-', ' ', ':' ), array( '', 'T', '' ), $date ) . '00', $days ) );
		$all  = $this->every( '2027-02-01 18:00', '+1 week', 20 );
		$five = array_slice( $all, 5, 5 );
		$six  = array_slice( $all, 5, 6 );
		$rule = "DTSTART:20270201T180000\nRRULE:FREQ=WEEKLY;COUNT=20";
		$this->assertSame( 'kept', $this->convert( array_values( array_diff( $all, $five ) ), $rule . $list( $five ) )['code'] ); // 5 of 15 is 1 in 3.
		$this->assertSame( 'mismatch', $this->convert( array_values( array_diff( $all, $six ) ), $rule . $list( $six ) )['code'] ); // 6 of 14 is more.
	}

	public function test_a_wrong_week_day_never_passes(): void {
		// The stored dates have six days a week; the rule says all seven, or five.
		$dates = array_values( array_filter( $this->every( '2027-03-01 18:00', '+1 day', 350 ), static fn( $date ) => 'Sun' !== gmdate( 'D', strtotime( $date ) ) ) );
		$this->assertSame( 'mismatch', $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=DAILY" )['code'] );
		$this->assertSame( 'mismatch', $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR" )['code'] );
		$this->assertTrue( $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR,SA" )['kept'] );
	}

	public function test_dates_removed_from_the_end_do_not_come_back(): void {
		$dates = $this->every( '2027-02-01 18:00', '+1 week', 20 );
		$rule  = "DTSTART:20270201T180000\nRRULE:FREQ=WEEKLY;COUNT=20";
		$this->assertSame( 'mismatch', $this->convert( array_slice( $dates, 0, 12 ), $rule )['code'] );
		$this->assertSame( array( '2027-06-14' ), $this->convert( array_slice( $dates, 0, 19 ), $rule )['exdates'] );
	}

	public function test_an_end_the_old_plugin_had_not_reached_yet_is_kept(): void {
		// 200 weeks, stored two years ahead.
		$found = $this->convert( $this->every( '2027-02-01 18:00', '+1 week', 100 ), "DTSTART:20270201T180000\nRRULE:FREQ=WEEKLY;COUNT=200" );
		$this->assertSame( 'FREQ=WEEKLY;COUNT=200', $found['rrule'] );
		$this->assertSame( array(), $found['exdates'] );
	}

	/**
	 * The old plugin deletes old past dates, so the first stored one is not the rule's first.
	 *
	 * @dataProvider lost_starts
	 *
	 * @param string   $start    Old first date.
	 * @param string   $rule     Saved rule.
	 * @param string[] $dates    Dates left.
	 * @param string   $expected Rule on the copy.
	 */
	public function test_past_dates_the_old_plugin_dropped_are_not_made_up( string $start, string $rule, array $dates, string $expected ): void {
		$found = $this->convert( $dates, "DTSTART:{$start}\nRRULE:{$rule}" );
		$this->assertSame( 'kept', $found['code'] );
		$this->assertSame( $expected, $found['rrule'] );
		$this->assertSame( array(), $found['rdates'] );
	}

	public static function lost_starts(): array {
		return array(
			'weekly names its day'          => array( '20260105T180000', 'FREQ=WEEKLY', array( '2027-03-01 18:00', '2027-03-08 18:00', '2027-03-15 18:00' ), 'FREQ=WEEKLY;BYDAY=MO' ),
			'monthly names its day'         => array( '20260131T180000', 'FREQ=MONTHLY', array( '2027-01-31 18:00', '2027-03-31 18:00', '2027-05-31 18:00' ), 'FREQ=MONTHLY;BYMONTHDAY=31' ),
			'yearly names its day'          => array( '20200714T180000', 'FREQ=YEARLY', array( '2026-07-14 18:00', '2027-07-14 18:00' ), 'FREQ=YEARLY;BYMONTH=7;BYMONTHDAY=14' ),
			'a count becomes its last day'  => array( '20270104T180000', 'FREQ=WEEKLY;COUNT=10', array( '2027-02-22 18:00', '2027-03-01 18:00', '2027-03-08 18:00' ), 'FREQ=WEEKLY;BYDAY=MO;UNTIL=20270308' ),
			'every two weeks stays in step' => array( '20270104T180000', 'FREQ=WEEKLY;INTERVAL=2', array( '2027-02-01 18:00', '2027-02-15 18:00', '2027-03-01 18:00' ), 'FREQ=WEEKLY;INTERVAL=2;BYDAY=MO' ),
		);
	}

	public function test_a_first_date_outside_the_rule(): void {
		// Opening night on a Saturday, then every Monday.
		$dates = array_merge( array( '2027-02-27 18:00' ), $this->every( '2027-03-01 18:00', '+1 week', 9 ) );
		$open  = $this->convert( $dates, "DTSTART:20270227T180000\nRRULE:FREQ=WEEKLY;BYDAY=MO" );
		$this->assertTrue( $open['kept'] );
		$this->assertSame( array(), $open['rdates'] );
		$this->assertTrue( $this->convert( $dates, "DTSTART:20270227T180000\nRRULE:FREQ=WEEKLY;BYDAY=MO;COUNT=10" )['kept'] );
	}

	public function test_all_day_series(): void {
		$dates = $this->every( '2027-03-01', '+1 week', 6 );
		$found = $this->convert( $dates, "DTSTART;VALUE=DATE:20270301\nRRULE:FREQ=WEEKLY;UNTIL=20270405\nEXDATE;VALUE=DATE:20270412", 'America/New_York' );
		$this->assertSame( 'FREQ=WEEKLY;UNTIL=20270405', $found['rrule'] );
		unset( $dates[2] );
		$found = $this->convert( array_values( $dates ), "DTSTART;TZID=America/New_York:20270301T000000\nRRULE:FREQ=WEEKLY;COUNT=6\nEXDATE;TZID=America/New_York:20270315T000000", 'America/New_York' );
		$this->assertSame( array( '2027-03-15' ), $found['exdates'] );
	}

	/**
	 * Series that keep only their dates, each with its reason.
	 *
	 * @dataProvider refusals
	 *
	 * @param string   $code     Expected reason.
	 * @param string   $rule_set Saved rule set.
	 * @param string[] $dates    Stored starts.
	 */
	public function test_anything_unclear_keeps_only_the_dates( string $code, string $rule_set, array $dates ): void {
		$found = $this->convert( $dates, $rule_set );
		$this->assertSame( $code, $found['code'] );
		$this->assertFalse( $found['kept'] );
		$this->assertSame( '', $found['rrule'] );
	}

	public static function refusals(): array {
		$weekly = array( '2027-03-01 18:00', '2027-03-08 18:00', '2027-03-15 18:00', '2027-03-22 18:00', '2027-03-29 18:00' );
		$moved  = $weekly;
		$later  = $weekly;

		$later[2] = '2027-03-15 20:00';
		$moved[1] = '2027-03-09 18:00';
		$moved[3] = '2027-03-23 18:00';
		return array(
			'no rule'                   => array( 'no_rule', '', $weekly ),
			'only a start'              => array( 'no_rule', 'DTSTART:20270301T180000', $weekly ),
			'a rule to leave out days'  => array( 'unsupported', "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY\nEXRULE:FREQ=MONTHLY", $weekly ),
			'an hourly rule'            => array( 'unsupported', "DTSTART:20270301T180000\nRRULE:FREQ=HOURLY", $weekly ),
			'a count and an end'        => array( 'unsupported', "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY;COUNT=5;UNTIL=20270329", $weekly ),
			'a skip that is not a date' => array( 'unsupported', "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY\nEXDATE:soon", $weekly ),
			'another day'               => array( 'mismatch', "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY;BYDAY=TU", $weekly ),
			'another time'              => array( 'mismatch', "DTSTART:20270301T170000\nRRULE:FREQ=WEEKLY", array( '2027-03-01 18:00', '2027-03-08 17:00', '2027-03-15 17:00' ) ),
			'two dates moved in five'   => array( 'mismatch', "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY", $moved ),
			'two open rules'            => array( 'several', "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY\nRRULE:FREQ=MONTHLY", $weekly ),
		);
	}

	public function test_a_date_moved_to_another_time_of_the_same_day_keeps_only_dates(): void {
		$dates    = $this->every( '2027-03-01 18:00', '+1 week', 10 );
		$dates[4] = '2027-03-29 20:00';
		$this->assertSame( 'same_day', $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY" )['code'] );
	}

	public function test_a_second_rule_that_has_ended_becomes_extra_dates(): void {
		$dates = array_merge( $this->every( '2027-03-01 18:00', '+1 week', 20 ), array( '2027-03-04 18:00' ) );
		sort( $dates );
		$found = $this->convert( $dates, "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY\nRRULE:FREQ=WEEKLY;BYDAY=TH;UNTIL=20270305" );
		$this->assertSame( 'kept', $found['code'] );
		$this->assertSame( 'FREQ=WEEKLY', $found['rrule'] );
		$this->assertSame( array( '2027-03-04 18:00:00' ), $found['rdates'] );
	}

	public function test_a_rule_that_would_push_out_past_dates_is_not_kept(): void {
		// 900 past days and two years to come make more than 1,000.
		$dates = $this->every( '2024-07-15 18:00', '+1 day', 960 );
		$this->assertSame( 'too_many', $this->convert( $dates, "DTSTART:20240715T180000\nRRULE:FREQ=DAILY" )['code'] );
		// With fewer past days it fits.
		$this->assertTrue( $this->convert( $this->every( '2026-06-01 18:00', '+1 day', 400 ), "DTSTART:20260601T180000\nRRULE:FREQ=DAILY" )['kept'] );
	}

	public function test_more_stored_dates_than_one_step_compares(): void {
		// A daily series that ended long ago: 1,000 dates, each one checked.
		$dates = $this->every( '2020-01-01 18:00', '+1 day', 1000 );
		$found = $this->convert( $dates, "DTSTART:20200101T180000\nRRULE:FREQ=DAILY;COUNT=1000" );
		$this->assertSame( 'kept', $found['code'] );
		$this->assertSame( array(), $found['exdates'] );
	}

	/**
	 * One rule in the older shape.
	 *
	 * @param array<string, mixed> $rule       Rule settings.
	 * @param array<int, mixed>    $exclusions Exclusions.
	 */
	private function older( array $rule, array $exclusions = array() ): string {
		return serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the old plugin's own format.
			array(
				'rules'       => array(
					$rule + array(
						'type'           => 'Custom',
						'end-type'       => 'Never',
						'EventStartDate' => '2027-03-01 18:00:00',
						'EventEndDate'   => '2027-03-01 19:00:00',
					),
				),
				'exclusions'  => $exclusions,
				'description' => null,
			)
		);
	}

	/**
	 * The settings older versions saved, before rule sets.
	 *
	 * @dataProvider older_rules
	 *
	 * @param array<string, mixed> $rule     Rule settings.
	 * @param string[]             $dates    Stored starts.
	 * @param string               $expected Rule on the copy.
	 */
	public function test_older_settings_are_read( array $rule, array $dates, string $expected ): void {
		$found = $this->convert( $dates, '', 'UTC', $this->older( $rule ) );
		$this->assertSame( 'kept', $found['code'] );
		$this->assertSame( $expected, $found['rrule'] );
	}

	public static function older_rules(): array {
		$weekly = array( '2027-03-01 18:00', '2027-03-08 18:00', '2027-03-15 18:00', '2027-03-22 18:00' );
		$custom = static fn( $type, $more ) => array( 'custom' => array( 'type' => $type, 'interval' => '1', 'same-time' => 'yes' ) + $more ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		return array(
			'weekly on one day'     => array( $custom( 'Weekly', array( 'week' => array( 'day' => array( '1' ) ) ) ), $weekly, 'FREQ=WEEKLY;BYDAY=MO' ),
			'two days, every other' => array(
				$custom(
					'Weekly',
					array(
						'interval' => '2',
						'week'     => array( 'day' => '1,3' ),
					)
				),
				array( '2027-03-01 18:00', '2027-03-03 18:00', '2027-03-08 18:00' ),
				'FREQ=WEEKLY;BYDAY=MO,WE',
			),
			'a preset with a count' => array(
				array(
					'type'      => 'Every Week',
					'end-type'  => 'After',
					'end-count' => 4,
				),
				$weekly,
				'FREQ=WEEKLY;COUNT=4',
			),
			'an end date'           => array(
				array(
					'end-type' => 'On',
					'end'      => '2027-03-22',
				) + $custom( 'Weekly', array() ),
				$weekly,
				'FREQ=WEEKLY;UNTIL=20270322',
			),
			'daily'                 => array( $custom( 'Daily', array() ), array( '2027-03-01 18:00', '2027-03-02 18:00', '2027-03-03 18:00' ), 'FREQ=DAILY' ),
			'first Monday'          => array( $custom( 'Monthly', array( 'month' => array( 'number' => 'First', 'day' => '1' ) ) ), array( '2027-03-01 18:00', '2027-04-05 18:00', '2027-05-03 18:00' ), 'FREQ=MONTHLY;BYDAY=1MO' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'first of the month'    => array( $custom( 'Monthly', array( 'month' => array( 'number' => '1', 'day' => '8' ) ) ), array( '2027-03-01 18:00', '2027-04-01 18:00', '2027-05-01 18:00' ), 'FREQ=MONTHLY;BYMONTHDAY=1' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'same day each month'   => array( $custom( 'Monthly', array( 'month' => array( 'same-day' => 'yes' ) ) ), array( '2027-03-01 18:00', '2027-04-01 18:00', '2027-05-01 18:00' ), 'FREQ=MONTHLY' ),
			'last Monday in May'    => array(
				$custom(
					'Yearly',
					array(
						'year' => array(
							'month'        => array( '5' ),
							'month-number' => 'Last',
							'month-day'    => '1',
						),
					)
				) + array( 'EventStartDate' => '2027-05-31 18:00:00' ),
				array( '2027-05-31 18:00', '2028-05-29 18:00', '2029-05-28 18:00' ),
				'FREQ=YEARLY;BYMONTH=5;BYDAY=-1MO',
			),
		);
	}

	public function test_older_exclusions_and_single_dates(): void {
		$date  = static fn( $day ) => array( 'type' => 'Custom', 'custom' => array( 'type' => 'Date', 'date' => array( 'date' => $day ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$dates = $this->every( '2027-03-01 18:00', '+1 week', 8 );
		unset( $dates[2], $dates[4] );
		$rule = array( 'custom' => array( 'type' => 'Weekly', 'interval' => 1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$text = $this->older( $rule, array( $date( '2027-03-15' ), $date( '2027-03-29' ) ) );
		$this->assertSame( array( '2027-03-15', '2027-03-29' ), $this->convert( array_values( $dates ), '', 'UTC', $text )['exdates'] );

		// Only single dates: nothing to keep a rule from.
		$this->assertSame( 'no_rule', $this->convert( array( '2027-03-01 18:00', '2027-03-04 18:00' ), '', 'UTC', $this->older( $date( '2027-03-04' ) ) )['code'] );
	}

	public function test_older_settings_that_are_not_understood(): void {
		$dates = $this->every( '2027-03-01 18:00', '+1 week', 4 );
		$rule  = array( 'custom' => array( 'type' => 'Weekly' ) );
		$this->assertSame( 'unsupported', $this->convert( $dates, '', 'UTC', $this->older( array( 'end-type' => 'Someday' ) + $rule ) )['code'] );
		$this->assertSame( 'unsupported', $this->convert( $dates, '', 'UTC', $this->older( array( 'custom' => array( 'type' => 'Moon' ) ) ) )['code'] );
		$this->assertSame( 'unsupported', $this->convert( $dates, '', 'UTC', $this->older( $rule, array( $rule + array( 'type' => 'Custom' ) ) ) )['code'] );
		$this->assertSame( 'no_rule', $this->convert( $dates, '', 'UTC', 'O:8:"stdClass":0:{}' )['code'] );
		$this->assertSame( 'no_rule', $this->convert( $dates, '', 'UTC', 'a:3:{s:5:"rules";a:0:{}s:10:"exclusions";a:0:{}s:11:"description";N;}' )['code'] );
	}
}
