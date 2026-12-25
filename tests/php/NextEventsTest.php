<?php
/**
 * The calendar's List view with "List shows: the next events": which events,
 * pages, start days, search, headings and links.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Blocks;
use Datelark\Clock;
use Datelark\Month;
use Datelark\MonthView;
use Datelark\Occurrences;
use Datelark\PostTypes;
use Datelark\Search;
use Datelark\SummaryView;

/**
 * Renders calendars on 10 December 2027, 12:30.
 */
class NextEventsTest extends TestCase {

	/**
	 * REQUEST_URI before the test.
	 *
	 * @var string
	 */
	private string $uri = '';

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		update_option( 'date_format', 'j F Y' );
		$this->use_permalinks();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- put back as it was in tear_down().
		$this->uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		Clock::freeze( new \DateTimeImmutable( '2027-12-10 12:30:00', new \DateTimeZone( 'UTC' ) ) );
		$this->visit( array() );
	}

	public function tear_down(): void {
		$_GET                   = array();
		$_SERVER['REQUEST_URI'] = $this->uri;
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Sets the address of the page being rendered.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 */
	private function visit( array $args ): void {
		$_GET                   = $args;
		$_SERVER['REQUEST_URI'] = '/calendar/' . ( $args ? '?' . http_build_query( $args ) : '' );
	}

	/**
	 * Creates a published event.
	 *
	 * @param string $title Title.
	 * @param string $start Local start.
	 * @param string $end   Local end.
	 * @param string $zone  Time zone.
	 */
	private function event( string $title, string $start, string $end, string $zone = 'UTC' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array(
					'_datelark_start'    => $start,
					'_datelark_end'      => $end,
					'_datelark_timezone' => $zone,
				),
			)
		);
	}

	/**
	 * One event a day, named "Day 1" and so on.
	 *
	 * @param string $first First day, Y-m-d.
	 * @param int    $count Number of events.
	 */
	private function days( string $first, int $count ): void {
		for ( $i = 1; $i <= $count; $i++ ) {
			$this->event( "Day $i.", $first . ' 18:00:00', $first . ' 19:00:00' );
			$first = Month::next_day( $first );
		}
	}

	/**
	 * Renders the calendar in its List view.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function render( array $attributes = array() ): string {
		$attributes += array(
			'calendarId'    => 'cal',
			'defaultView'   => 'list',
			'listShows'     => 'upcoming',
			'showSearch'    => true,
			'showDateField' => true,
			'showSubscribe' => false,
		);
		return do_blocks( '<!-- wp:datelark/month-calendar ' . wp_json_encode( $attributes ) . ' /-->' );
	}

	/**
	 * What the list shows: day heading => event titles.
	 *
	 * @param string $html Calendar markup.
	 * @return array<string, string[]>
	 */
	private function listed( string $html ): array {
		preg_match_all( '#<h3 class="datelark-month__list-date"[^>]*>(.*?)</h3>(.*?)</ul>#s', $html, $days, PREG_SET_ORDER );
		$listed = array();
		foreach ( $days as $day ) {
			preg_match_all( '#<a class="datelark-month__name"[^>]*>(.*?)</a>#s', $day[2], $names );
			$listed[ $day[1] ] = $names[1];
		}
		return $listed;
	}

	/**
	 * The calendar's part of the script's state.
	 *
	 * @param string $id Calendar ID.
	 * @return array<string, mixed>
	 */
	private function state( string $id = 'cal' ): array {
		return wp_interactivity_state( 'datelark/month' )['calendars'][ $id ];
	}

	public function test_lists_what_is_ahead_across_months_and_years(): void {
		$this->event( 'Yesterday', '2027-12-09 10:00:00', '2027-12-09 11:00:00' );
		$this->event( 'This morning', '2027-12-10 08:00:00', '2027-12-10 09:00:00' );
		$this->event( 'Exhibition', '2027-12-01 09:00:00', '2027-12-20 17:00:00' );
		$this->event( 'Tonight', '2027-12-10 20:00:00', '2027-12-10 21:00:00' );
		$this->event( 'New year', '2028-01-01 10:00:00', '2028-01-01 11:00:00' );
		$html = $this->render();

		$this->assertSame(
			array(
				'Friday 10 December'      => array( 'Exhibition', 'Tonight' ),
				'Saturday 1 January 2028' => array( 'New year' ),
			),
			$this->listed( $html )
		);
		$this->assertStringContainsString( '1 December 9:00 am to 20 December 5:00 pm', $html );
		$this->assertStringContainsString( '<li class="datelark-month__list-day" aria-current="date">', $html );
		$state = $this->state();
		$this->assertSame( 'Upcoming events', $state['title'] );
		$this->assertNull( $state['prev'] );
		$this->assertNull( $state['next'] );
		$this->assertSame( 'Sooner events', $state['prevLabel'] );
		$this->assertSame( 'Later events', $state['nextLabel'] );
		$this->assertSame( '/calendar/', $state['listUrl'] );
	}

	public function test_pages(): void {
		$this->days( '2027-12-28', 7 );
		$this->render( array( 'listCount' => 3 ) );
		$this->assertSame( '/calendar/?datelark_listpage_cal=2', $this->state()['next'] );

		$this->visit( array( 'datelark_listpage_cal' => '2' ) );
		$listed = $this->listed( $this->render( array( 'listCount' => 3 ) ) );
		$this->assertSame( array( 'Day 4.', 'Day 5.', 'Day 6.' ), array_merge( ...array_values( $listed ) ) );
		$this->assertSame( 'Friday 31 December', array_key_first( $listed ) );
		$state = $this->state();
		$this->assertSame( 'Upcoming events, page 2', $state['title'] );
		$this->assertSame( '/calendar/', $state['prev'] );
		$this->assertSame( '/calendar/?datelark_listpage_cal=3', $state['next'] );
		// The other views open where the page is, and the List link leads back to now.
		$this->assertSame( '/calendar/?datelark_view_cal=month', $state['monthUrl'] );
		$this->assertSame( '/calendar/?datelark_view_cal=day&datelark_day_cal=2027-12-31', $state['dayUrl'] );
		$this->assertSame( '/calendar/', $state['listUrl'] );

		$this->visit( array( 'datelark_listpage_cal' => '3' ) );
		$this->render( array( 'listCount' => 3 ) );
		$this->assertNull( $this->state()['next'] );
		$this->assertStringContainsString( 'datelark_month_cal=2028-01', $this->state()['monthUrl'] );

		$this->visit( array( 'datelark_listpage_cal' => '4' ) );
		$this->assertStringContainsString( 'No more events.', $this->render( array( 'listCount' => 3 ) ) );
	}

	public function test_goes_no_further_than_the_last_page(): void {
		$this->days( '2027-12-11', 22 );
		$this->visit( array( 'datelark_listpage_cal' => '999' ) );
		$listed = $this->listed( $this->render( array( 'listCount' => 1 ) ) );
		$this->assertSame( array( array( 'Day 20.' ) ), array_values( $listed ) );
		$this->assertNull( $this->state()['next'] );
	}

	/**
	 * @return array<string, array{array<string, string>, string, string[]}>
	 */
	public function data_starts(): array {
		return array(
			'a day'                  => array( array( 'datelark_day_cal' => '2027-12-30' ), 'Events from Thursday 30 December', array( 'Day 3.', 'Day 4.', 'Day 5.' ) ),
			'a day next year'        => array( array( 'datelark_day_cal' => '2028-01-01' ), 'Events from Saturday 1 January 2028', array( 'Day 5.' ) ),
			'another month'          => array( array( 'datelark_month_cal' => '2028-01' ), 'Events from Saturday 1 January 2028', array( 'Day 5.' ) ),
			'this month'             => array( array( 'datelark_month_cal' => '2027-12' ), 'Upcoming events', array( 'Day 1.', 'Day 2.', 'Day 3.', 'Day 4.', 'Day 5.' ) ),
			'a day in the past'      => array( array( 'datelark_day_cal' => '2027-12-02' ), 'Events from Thursday 2 December', array( 'Old', 'Day 1.', 'Day 2.', 'Day 3.', 'Day 4.', 'Day 5.' ) ),
			'a day after the last'   => array( array( 'datelark_day_cal' => '2030-01-01' ), 'Events from Monday 31 January 2028', array() ),
			'a day that is not real' => array( array( 'datelark_day_cal' => '2027-02-31' ), 'Upcoming events', array( 'Day 1.', 'Day 2.', 'Day 3.', 'Day 4.', 'Day 5.' ) ),
		);
	}

	/**
	 * @dataProvider data_starts
	 *
	 * @param array<string, string> $args   Address arguments.
	 * @param string                $title  Heading.
	 * @param string[]              $titles Events.
	 */
	public function test_starts_on_the_day_asked_for( array $args, string $title, array $titles ): void {
		$this->event( 'Old', '2027-12-03 10:00:00', '2027-12-03 11:00:00' );
		$this->days( '2027-12-28', 5 );
		$this->visit( $args );
		$listed = $this->listed( $this->render() );
		$this->assertSame( $title, $this->state()['title'] );
		$this->assertSame( $titles, array_merge( array(), ...array_values( $listed ) ) );
	}

	public function test_a_start_day_stays_on_every_page(): void {
		$this->days( '2027-12-28', 5 );
		$this->visit(
			array(
				'datelark_day_cal'      => '2027-12-29',
				'datelark_listpage_cal' => '2',
			)
		);
		$this->render( array( 'listCount' => 1 ) );
		$this->assertSame( '/calendar/?datelark_day_cal=2027-12-29', $this->state()['prev'] );
		$this->assertSame( '/calendar/?datelark_day_cal=2027-12-29&datelark_listpage_cal=3', $this->state()['next'] );
		$this->assertSame( 'Events from Wednesday 29 December, page 2', $this->state()['title'] );
	}

	public function test_an_event_under_way_is_once_under_the_start_day(): void {
		$this->event( 'Fair', '2027-12-12 09:00:00', '2027-12-16 17:00:00' );
		$this->visit( array( 'datelark_day_cal' => '2027-12-14' ) );
		$this->assertSame( array( 'Tuesday 14 December' => array( 'Fair' ) ), $this->listed( $this->render() ) );
	}

	public function test_a_start_day_goes_by_the_events_own_days(): void {
		$this->event( 'Until midnight', '2027-12-13 20:00:00', '2027-12-14 00:00:00' );
		$this->event( 'At midnight', '2027-12-14 00:00:00', '2027-12-14 00:00:00' );
		// Over in UTC before the 14th begins there, and on the 13th there until late.
		$this->event( 'Tokyo breakfast', '2027-12-14 07:00:00', '2027-12-14 08:00:00', 'Asia/Tokyo' );
		$this->event( 'New York dinner', '2027-12-13 20:00:00', '2027-12-13 23:00:00', 'America/New_York' );
		$this->visit( array( 'datelark_day_cal' => '2027-12-14' ) );
		$listed = $this->listed( $this->render() );
		$this->assertSame( array( 'Tuesday 14 December' ), array_keys( $listed ) );
		$this->assertEqualsCanonicalizing( array( 'At midnight', 'Tokyo breakfast' ), $listed['Tuesday 14 December'] );
	}

	public function test_a_first_date_from_a_day_on(): void {
		$id = $this->event( 'Class', '2027-12-13 20:00:00', '2027-12-14 00:00:00' );
		update_post_meta( $id, '_datelark_rrule', 'FREQ=WEEKLY;COUNT=3' );
		Occurrences::rebuild( $id );
		$rows = Occurrences::between(
			'2027-12-01 00:00:00',
			'2028-02-01 00:00:00',
			array(
				'from_day' => '2027-12-14',
				'once'     => true,
			)
		);
		$this->assertSame( array( '2027-12-20 20:00:00' ), array_column( $rows, 'start_local' ) );
		$this->assertSame( 2, Occurrences::count_between( '2027-12-01 00:00:00', '2028-02-01 00:00:00', array( 'from_day' => '2027-12-14' ) ) );
		$this->assertSame( 3, Occurrences::count_between( '2027-12-01 00:00:00', '2028-02-01 00:00:00', array( 'from_day' => 'nonsense' ) ) );
	}

	public function test_the_calendars_own_start_date(): void {
		$this->event( 'Sooner', '2027-12-20 10:00:00', '2027-12-20 11:00:00' );
		$this->event( 'Season', '2028-03-05 10:00:00', '2028-03-05 11:00:00' );
		$html = $this->render( array( 'startDate' => '2028-03-01' ) );
		$this->assertSame( array( 'Sunday 5 March 2028' => array( 'Season' ) ), $this->listed( $html ) );
		$this->assertSame( 'Events from Wednesday 1 March 2028', $this->state()['title'] );
		$this->assertSame( '2028-03-01', $this->state()['goto']['home'] );
	}

	public function test_a_calendar_without_ended_events_never_starts_before_now(): void {
		$this->event( 'Old', '2027-12-03 10:00:00', '2027-12-03 11:00:00' );
		$this->event( 'Ahead', '2027-12-13 10:00:00', '2027-12-13 11:00:00' );
		foreach ( array( array( 'datelark_day_cal' => '2027-12-01' ), array() ) as $args ) {
			$this->visit( $args );
			$html = $this->render(
				array(
					'showPast'  => false,
					'startDate' => '2027-12-01',
				)
			);
			$this->assertSame( array( 'Monday 13 December' => array( 'Ahead' ) ), $this->listed( $html ) );
			$this->assertSame( 'Upcoming events', $this->state()['title'] );
		}
	}

	public function test_search_covers_every_month(): void {
		$this->days( '2027-12-28', 4 );
		$this->event( 'Kite gala', '2028-05-05 10:00:00', '2028-05-05 11:00:00' );
		$this->event( 'Kite night', '2027-12-12 10:00:00', '2027-12-12 11:00:00' );

		$this->visit( array( 'datelark_search' => 'kite' ) );
		$this->assertSame( array( 'Sunday 12 December', 'Friday 5 May 2028' ), array_keys( $this->listed( $this->render() ) ) );
		$this->assertSame( '2 upcoming events match “kite”.', $this->state()['announce'] );

		$this->visit( array( 'datelark_search' => 'zebra' ) );
		$this->assertStringContainsString( 'No upcoming events match “zebra”.', $this->render() );

		// Nothing from the day on: a link to the first match from today.
		$this->visit(
			array(
				'datelark_search'  => 'night',
				'datelark_day_cal' => '2027-12-28',
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'Events from Tuesday 28 December: no events match “night”.', $html );
		$this->assertStringContainsString( 'datelark_day_cal=2027-12-12', $html );
		$this->assertStringContainsString( 'Next match: Sunday 12 December', $html );
	}

	public function test_a_new_search_opens_page_one(): void {
		$this->visit(
			array(
				'datelark_listpage_cal' => '3',
				'datelark_listpage'     => '3',
				'datelark_day_cal'      => '2027-12-28',
			)
		);
		$this->assertSame( '/calendar/?datelark_day_cal=2027-12-28', Search::base_url() );
	}

	public function test_the_date_field_takes_a_day(): void {
		$this->days( '2027-12-28', 5 );
		$html = $this->render();
		$this->assertStringContainsString( 'name="datelark_day_cal"', $html );
		$this->assertSame(
			array(
				'base' => '/calendar/',
				'arg'  => 'datelark_day_cal',
				'home' => '2027-12-10',
				'now'  => '2027-12-10',
			),
			$this->state()['goto']
		);
		// On a later page every day, also the one the list starts on, is another page.
		$this->visit( array( 'datelark_listpage_cal' => '2' ) );
		$this->render( array( 'listCount' => 2 ) );
		$this->assertSame( '0000-00-00', $this->state()['goto']['now'] );
	}

	public function test_the_month_grid_leads_to_the_day_in_the_list(): void {
		foreach ( array( 'A', 'B', 'C' ) as $i => $title ) {
			$this->event( $title, "2027-12-10 0$i:00:00", "2027-12-10 0$i:30:00" );
		}
		$busy = array(
			'defaultView' => 'month',
			'maxPerDay'   => 1,
			'views'       => array( 'month', 'list' ),
		);
		$html = $this->render( $busy );
		$href = '/calendar/?datelark_view_cal=list&#038;datelark_day_cal=2027-12-10#datelark-cal-2027-12-10';
		$this->assertSame( 2, substr_count( $html, 'href="' . $href . '"' ), 'The day number and "+2 more".' );
		$this->assertStringNotContainsString( 'datelark.invalid', $html );

		// That address has the whole day, also what has ended.
		$this->visit(
			array(
				'datelark_view_cal' => 'list',
				'datelark_day_cal'  => '2027-12-10',
			)
		);
		$html = $this->render( $busy );
		$this->assertSame( array( 'Friday 10 December' => array( 'A', 'B', 'C' ) ), $this->listed( $html ) );
		$this->assertStringContainsString( 'id="datelark-cal-2027-12-10"', $html );

		// The same calendar with a list of one month is not served from the same cache.
		$this->visit( array() );
		$this->assertStringContainsString( 'href="/calendar/?datelark_view_cal=list#datelark-cal-2027-12-10"', $this->render( array( 'listShows' => 'month' ) + $busy ) );
	}

	public function test_the_other_views_lead_to_the_list(): void {
		$this->days( '2027-12-28', 40 );
		$cases = array(
			'/calendar/'                             => array( 'datelark_view_cal' => 'month' ),
			'/calendar/?datelark_day_cal=2028-01-01' => array(
				'datelark_view_cal'  => 'summary',
				'datelark_month_cal' => '2028-01',
			),
			'/calendar/?datelark_day_cal=2028-01-05' => array(
				'datelark_view_cal' => 'day',
				'datelark_day_cal'  => '2028-01-05',
			),
		);
		foreach ( $cases as $url => $args ) {
			$this->visit( $args );
			$this->render();
			$this->assertSame( $url, $this->state()['listUrl'] );
		}
	}

	public function test_two_calendars_turn_pages_on_their_own(): void {
		$this->days( '2027-12-28', 5 );
		$this->visit(
			array(
				'datelark_listpage_one' => '2',
				'datelark_day_two'      => '2027-12-30',
			)
		);
		foreach ( array( 'one', 'two' ) as $id ) {
			$this->render(
				array(
					'calendarId' => $id,
					'listCount'  => 2,
				)
			);
		}
		$this->assertSame( 'Upcoming events, page 2', $this->state( 'one' )['title'] );
		$this->assertSame( 'Events from Thursday 30 December', $this->state( 'two' )['title'] );
		$this->assertSame( '/calendar/?datelark_day_two=2027-12-30&datelark_listpage_one=3', $this->state( 'one' )['next'] );
	}

	public function test_repeating_events_are_listed_on_every_date(): void {
		$id = $this->event( 'Class', '2027-12-13 10:00:00', '2027-12-13 11:00:00' );
		update_post_meta( $id, '_datelark_rrule', 'FREQ=WEEKLY;COUNT=5' );
		Occurrences::rebuild( $id );
		$this->assertSame(
			array( 'Monday 13 December', 'Monday 20 December', 'Monday 27 December', 'Monday 3 January 2028', 'Monday 10 January 2028' ),
			array_keys( $this->listed( $this->render() ) )
		);
	}

	public function test_an_event_still_running_in_its_own_yesterday_is_listed(): void {
		// 00:30 UTC on the 11th is still the evening of the 10th in New York.
		Clock::freeze( new \DateTimeImmutable( '2027-12-11 00:30:00', new \DateTimeZone( 'UTC' ) ) );
		$this->event( 'Late show', '2027-12-10 19:00:00', '2027-12-10 21:00:00', 'America/New_York' );
		$this->assertSame( array( 'Friday 10 December' => array( 'Late show' ) ), $this->listed( $this->render() ) );
	}

	public function test_group_without_a_last_day_loses_no_event(): void {
		$row = (object) array(
			'id'          => 1,
			'event_id'    => 1,
			'start_local' => '2027-02-03 08:00:00',
			'end_local'   => '2027-02-04 09:00:00',
			'all_day'     => 0,
		);
		$this->assertSame( array( '2027-02-04' ), array_keys( SummaryView::group( array( $row ), '2027-02-05' ) ) );
		$this->assertSame( array(), SummaryView::group( array( $row ), '2027-02-05', '2027-03-01' ) );
	}

	public function test_pages_are_not_indexed(): void {
		$this->assertSame( array(), Month::robots( array() ) );
		$this->visit( array( 'datelark_listpage_cal' => '2' ) );
		$this->assertTrue( Month::robots( array() )['noindex'] );
	}

	public function test_existing_calendars_and_shortcodes_keep_one_month(): void {
		$this->event( 'New year', '2028-01-01 10:00:00', '2028-01-01 11:00:00' );
		$saved = '<!-- wp:datelark/month-calendar {"calendarId":"cal","defaultView":"list"} /-->';
		$this->assertStringContainsString( 'No events in December 2027.', do_blocks( $saved ) );
		$this->assertStringContainsString( 'No events in December 2027.', do_shortcode( '[datelark_calendar view="list"]' ) );
		$this->assertStringContainsString( 'New year', do_shortcode( '[datelark_calendar view="list" list="upcoming"]' ) );
	}

	public function test_the_shortcode_sets_the_number_of_events(): void {
		$this->days( '2027-12-28', 5 );
		$this->assertCount( 2, $this->listed( do_shortcode( '[datelark_calendar view="list" list="upcoming" list_count="2"]' ) ) );
	}

	public function test_new_blocks_list_the_next_events(): void {
		$variation = \WP_Block_Type_Registry::get_instance()->get_registered( 'datelark/month-calendar' )->variations[0];
		$this->assertTrue( $variation['isDefault'] );
		$this->assertSame( 'upcoming', $variation['attributes']['listShows'] );
		$this->assertSame( 'open', $variation['attributes']['layout'] );
	}

	/**
	 * An event with an image, a venue and an excerpt.
	 */
	private function detailed_event(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::VENUE,
				'post_title' => 'Town hall',
				'meta_input' => array(
					'_datelark_address' => '1 Main St',
					'_datelark_city'    => 'Springfield',
				),
			)
		);
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$event = $this->event( 'Concert', '2027-12-12 18:00:00', '2027-12-12 19:00:00' );
		update_post_meta( $event, '_datelark_venue_id', $venue );
		set_post_thumbnail( $event, $image );
		wp_update_post(
			array(
				'ID'           => $event,
				'post_excerpt' => 'Songs by candlelight.',
			)
		);
	}

	/**
	 * Both forms of the list.
	 *
	 * @return array<string, array{string}>
	 */
	public static function list_forms(): array {
		return array(
			'next events' => array( 'upcoming' ),
			'one month'   => array( 'month' ),
		);
	}

	/**
	 * @dataProvider list_forms
	 *
	 * @param string $shows What the list shows.
	 */
	public function test_details_show_photo_text_and_address( string $shows ): void {
		$this->detailed_event();
		$plain = $this->render( array( 'listShows' => $shows ) );
		$html  = $this->render(
			array(
				'listShows' => $shows,
				'layout'    => 'open',
			)
		);

		$this->assertStringContainsString( 'Concert', $plain );
		$this->assertStringNotContainsString( '<img', $plain );
		$this->assertStringNotContainsString( 'candlelight', $plain );
		$this->assertStringNotContainsString( 'has-details', $plain );

		$this->assertStringContainsString( 'datelark-month__list has-details', $html );
		$this->assertMatchesRegularExpression( '#<img[^>]+size-medium#', $html );
		$this->assertStringContainsString( 'Town hall, 1 Main St, Springfield', $html );
		$this->assertStringContainsString( 'Songs by candlelight.', $html );
		$this->assertStringContainsString( '6:00 pm', $html );
	}

	public function test_details_name_both_days_of_a_long_event(): void {
		$this->event( 'Exhibition', '2027-12-01 09:00:00', '2027-12-20 17:00:00' );
		$html = $this->render( array( 'layout' => 'open' ) );
		$this->assertStringContainsString( '1 December 9:00 am to 20 December 5:00 pm', $html );
		$this->assertStringNotContainsString( 'has-image', $html );
	}

	public function test_the_list_below_the_month_stays_plain(): void {
		$this->detailed_event();
		$html = $this->render(
			array(
				'defaultView' => 'month',
				'layout'      => 'open',
			)
		);
		$this->assertStringNotContainsString( 'has-details', $html );
		$this->assertStringNotContainsString( 'candlelight', $html );
	}

	public function test_the_open_list_has_month_headings_and_date_columns(): void {
		$this->event( 'Tonight', '2027-12-10 20:00:00', '2027-12-10 21:00:00' );
		$this->event( 'Tomorrow', '2027-12-11 20:00:00', '2027-12-11 21:00:00' );
		$this->event( 'New year', '2028-01-01 10:00:00', '2028-01-01 11:00:00' );
		$html = $this->render( array( 'layout' => 'open' ) );

		preg_match_all( '#<h3 class="datelark-month__list-month">(.*?)</h3>#', $html, $months );
		$this->assertSame( array( 'December 2027', 'January 2028' ), $months[1] );
		$this->assertSame( 3, substr_count( $html, '<h4 class="datelark-summary__date"' ) );
		$this->assertStringContainsString( '<span class="datelark-sr">Saturday 1 January 2028</span>', $html );
		$this->assertSame( substr_count( $html, '<ul' ), substr_count( $html, '</ul>' ) );

		// One month needs no heading: the calendar's title has it.
		$month = $this->render(
			array(
				'layout'    => 'open',
				'listShows' => 'month',
			)
		);
		$this->assertStringNotContainsString( 'datelark-month__list-month', $month );
		$this->assertSame( 2, substr_count( $month, '<h3 class="datelark-summary__date"' ) );
	}

	public function test_the_open_layout_has_a_bar_and_its_stylesheet(): void {
		$this->days( '2027-12-28', 7 );
		wp_dequeue_style( Blocks::OPEN_STYLE );
		$compact = $this->render();
		$this->assertStringNotContainsString( 'is-layout-open', $compact );
		$this->assertStringNotContainsString( 'datelark-month__bar', $compact );
		$this->assertStringNotContainsString( 'datelark-month__today', $compact );
		$this->assertFalse( wp_style_is( Blocks::OPEN_STYLE ) );

		$open = $this->render( array( 'layout' => 'open' ) );
		$this->assertStringContainsString( 'is-layout-open', $open );
		$this->assertMatchesRegularExpression( '#datelark-month__bar"><form class="datelark-search".*?</form><nav class="datelark-month__views"#s', $open );
		$this->assertTrue( wp_style_is( Blocks::OPEN_STYLE ) );

		$plain = $this->render(
			array(
				'layout'     => 'open',
				'showSearch' => false,
				'views'      => array( 'list' ),
			)
		);
		$this->assertStringNotContainsString( 'datelark-month__bar', $plain );
	}

	public function test_today_leads_back_in_every_view(): void {
		$this->days( '2027-12-28', 7 );
		$open = array( 'layout' => 'open' );
		$this->render( $open );
		$this->assertNull( $this->state()['today'] );
		$this->assertSame( 'true', $this->state()['todayOff'] );

		foreach (
			array(
				'/calendar/'                         => array( 'datelark_day_cal' => '2027-12-30' ),
				'/calendar/?datelark_view_cal=month' => array(
					'datelark_view_cal'  => 'month',
					'datelark_month_cal' => '2028-01',
				),
				'/calendar/?datelark_view_cal=day'   => array(
					'datelark_view_cal' => 'day',
					'datelark_day_cal'  => '2027-12-30',
				),
			) as $url => $args
		) {
			$this->visit( $args );
			$this->render( $open );
			$this->assertSame( $url, $this->state()['today'] );
			$this->assertNull( $this->state()['todayOff'] );
		}

		$this->visit( array() );
		$this->assertStringNotContainsString( 'datelark-month__today', $this->render( $open + array( 'startDate' => '2027-12-29' ) ) );
	}

	public function test_the_shortcode_turns_details_on(): void {
		$this->detailed_event();
		$this->assertStringNotContainsString( 'candlelight', do_shortcode( '[datelark_calendar view="list" list="upcoming"]' ) );
		$this->assertStringContainsString( 'candlelight', do_shortcode( '[datelark_calendar view="list" list="upcoming" layout="open"]' ) );
	}

	public function test_empty_list_says_so(): void {
		$this->assertStringContainsString( 'No upcoming events.', $this->render() );
		$this->assertSame( 'Friday 10 December', MonthView::day_with_year( '2027-12-10', '2027-12-10' ) );
	}
}
