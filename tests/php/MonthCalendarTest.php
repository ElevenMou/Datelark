<?php
/**
 * The month calendar: grid days, multi-day events, addresses, cache and markup.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Colors;
use Datelark\Month;
use Datelark\MonthView;
use Datelark\Occurrences;
use Datelark\PostTypes;

/**
 * Renders and checks the month calendar block.
 */
class MonthCalendarTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		update_option( 'start_of_week', 1 );
		$this->use_permalinks();
		$_GET = array();
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		$_GET = array();
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Creates a published event.
	 *
	 * @param string               $title Title.
	 * @param string               $start Local start.
	 * @param string               $end   Local end.
	 * @param array<string, mixed> $meta  More meta.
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
	 * Renders the block.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function render( array $attributes = array() ): string {
		$attributes += array( 'calendarId' => 'cal' );
		return do_blocks( '<!-- wp:datelark/month-calendar ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	/**
	 * @return array<string, array{int, string, string}>
	 */
	public function data_grids(): array {
		// February 2027 starts on a Monday and has 28 days.
		return array(
			'Monday start'   => array( 1, '2027-02-01', '2027-03-01' ),
			'Sunday start'   => array( 0, '2027-01-31', '2027-03-07' ),
			'Saturday start' => array( 6, '2027-01-30', '2027-03-06' ),
		);
	}

	/**
	 * @dataProvider data_grids
	 *
	 * @param int    $week_start First day of the week.
	 * @param string $first      First day shown.
	 * @param string $after      Day after the last day shown.
	 */
	public function test_grid_covers_whole_weeks( int $week_start, string $first, string $after ): void {
		$month = new \DateTimeImmutable( '2027-02-01', new \DateTimeZone( 'UTC' ) );
		$grid  = Month::grid( $month, $week_start );
		$this->assertSame( $first, $grid['start']->format( 'Y-m-d' ) );
		$this->assertSame( $after, $grid['end']->format( 'Y-m-d' ) );
		$this->assertSame( 0, (int) $grid['start']->diff( $grid['end'] )->days % 7 );
	}

	public function test_multi_day_event_is_on_every_day_it_covers(): void {
		$row  = (object) array(
			'id'          => 1,
			'event_id'    => 1,
			'start_local' => '2027-02-03 18:00:00',
			'end_local'   => '2027-02-05 11:00:00',
			'all_day'     => 0,
		);
		$one  = (object) array(
			'id'          => 2,
			'event_id'    => 2,
			'start_local' => '2027-02-04 08:00:00',
			'end_local'   => '2027-02-04 09:00:00',
			'all_day'     => 0,
		);
		$days = Month::place( array( $one, $row ), '2027-02-01', '2027-03-01' );

		$this->assertSame( array( '2027-02-03', '2027-02-04', '2027-02-05' ), array_keys( $days ) );
		$this->assertTrue( $days['2027-02-03'][0]['first'] );
		// Running on from the day before, the long event goes below that day's own event.
		$this->assertSame( 2, $days['2027-02-04'][0]['row']->id );
		$this->assertSame( 1, $days['2027-02-04'][1]['row']->id );
		$this->assertFalse( $days['2027-02-04'][1]['first'] );
		$this->assertTrue( $days['2027-02-05'][0]['last'] );
	}

	public function test_all_day_event_ends_on_its_last_day(): void {
		$row  = (object) array(
			'id'          => 1,
			'event_id'    => 1,
			'start_local' => '2027-02-05 00:00:00',
			'end_local'   => '2027-02-07 23:59:59',
			'all_day'     => 1,
		);
		$days = Month::place( array( $row ), '2027-02-01', '2027-03-01' );
		$this->assertSame( array( '2027-02-05', '2027-02-06', '2027-02-07' ), array_keys( $days ) );
	}

	public function test_event_from_the_month_before_is_cut_at_the_grid(): void {
		$row  = (object) array(
			'id'          => 1,
			'event_id'    => 1,
			'start_local' => '2027-01-29 10:00:00',
			'end_local'   => '2027-02-02 10:00:00',
			'all_day'     => 0,
		);
		$days = Month::place( array( $row ), '2027-02-01', '2027-03-01' );
		$this->assertSame( array( '2027-02-01', '2027-02-02' ), array_keys( $days ) );
		$this->assertFalse( $days['2027-02-01'][0]['first'] );
	}

	public function test_requested_month_and_view(): void {
		$_GET['datelark_month_cal'] = '2027-05';
		$_GET['datelark_view_cal']  = 'list';
		$this->assertSame( '2027-05', Month::requested_month( 'cal' )->format( 'Y-m' ) );
		$this->assertSame( 'list', Month::requested_view( 'cal', 'month' ) );

		// Another calendar's arguments do not move this one.
		$this->assertSame( '2027-02', Month::requested_month( 'other' )->format( 'Y-m' ) );

		// The shared argument from Part 2 moves every calendar.
		$_GET = array( 'datelark_month' => '2027-04' );
		$this->assertSame( '2027-04', Month::requested_month( 'other' )->format( 'Y-m' ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public function data_bad_months(): array {
		return array(
			'words'      => array( 'next' ),
			'bad month'  => array( '2027-13' ),
			'array'      => array( array( '2027-03' ) ),
			'far future' => array( '9999-01' ),
		);
	}

	/**
	 * @dataProvider data_bad_months
	 *
	 * @param mixed $bad Bad value.
	 */
	public function test_bad_month_falls_back_to_this_month( $bad ): void {
		$_GET['datelark_month_cal'] = $bad;
		$this->assertSame( '2027-02', Month::requested_month( 'cal' )->format( 'Y-m' ) );
	}

	public function test_renders_grid_with_accessible_names(): void {
		$this->event( 'Choir', '2027-02-16 19:00:00', '2027-02-16 21:00:00' );
		$html = $this->render();

		$this->assertStringContainsString( 'data-wp-interactive="datelark/month"', $html );
		$this->assertMatchesRegularExpression( '~data-wp-interactive="datelark/month"\s+data-wp-router-region="datelark/month-cal"~', $html, 'WordPress 6.9 needs both on one element.' );
		$this->assertStringContainsString( '<span class="datelark-sr">Monday</span>', $html );
		$this->assertStringContainsString( 'Tuesday, February 16', $html );
		$this->assertStringContainsString( 'Choir', $html );
		$this->assertStringContainsString( '7:00 pm', $html );
		$this->assertStringContainsString( 'aria-current="date"', $html );
		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringContainsString( 'Next month, March 2027', $html );
	}

	public function test_every_status_is_labelled_and_only_cancelled_is_crossed_out(): void {
		$words = array(
			'cancelled'    => 'Cancelled',
			'postponed'    => 'Postponed',
			'moved_online' => 'Moved online',
			'sold_out'     => 'Sold out',
		);
		$day   = 10;
		foreach ( array_keys( $words ) as $status ) {
			$date = '2027-02-' . $day;
			++$day;
			$this->event( 'Event ' . $status, $date . ' 10:00:00', $date . ' 11:00:00', array( '_datelark_status' => $status ) );
		}
		// The month view prints a grid and, for narrow screens, a list.
		$html = $this->render();
		foreach ( $words as $word ) {
			$this->assertSame( 2, substr_count( $html, '<span class="datelark-month__flag">' . $word . '</span>' ), $word );
		}
		$this->assertSame( 8, substr_count( $html, 'datelark-month__flag' ) );
		$this->assertSame( 2, substr_count( $html, 'is-cancelled' ) );
	}

	public function test_another_time_zone_is_named_after_the_time_once(): void {
		$zone = array( '_datelark_timezone' => 'America/New_York' );
		$this->event( 'Call', '2027-02-10 10:00:00', '2027-02-10 11:00:00', $zone );
		$html = $this->render();
		$this->assertStringContainsString( '10:00 am (America/New York)</time>', $html );
		$this->assertStringContainsString( '10:00 am – 11:00 am (America/New York)</span>', $html );
		$this->assertSame( 2, substr_count( $html, 'New York' ) );
	}

	public function test_a_long_event_names_its_time_zone_once_a_day(): void {
		$this->event( 'Trip', '2027-02-09 10:00:00', '2027-02-11 11:00:00', array( '_datelark_timezone' => 'America/New_York' ) );
		$html = $this->render();
		preg_match_all( '#<li class="datelark-month__event[^>]*>.*?</li>#s', $html, $entries );
		$this->assertCount( 3, $entries[0] );
		foreach ( $entries[0] as $entry ) {
			$this->assertSame( 1, substr_count( $entry, '(America/New York)' ), $entry );
		}
	}

	public function test_all_day_events_and_the_sites_own_zone_name_no_zone(): void {
		$this->event(
			'Fair',
			'2027-02-10 00:00:00',
			'2027-02-11 23:59:59',
			array(
				'_datelark_all_day'  => '1',
				'_datelark_timezone' => 'America/New_York',
			)
		);
		$this->event( 'Home', '2027-02-12 10:00:00', '2027-02-12 11:00:00' );
		$html = $this->render();
		$this->assertStringNotContainsString( 'New York', $html );
		$this->assertStringNotContainsString( '(UTC)', $html );
	}

	public function test_previous_and_next_stop_at_months_with_events(): void {
		$this->event( 'Later', '2027-04-02 10:00:00', '2027-04-02 11:00:00' );
		$html = $this->render();
		// Nothing before February (this month): previous is disabled.
		$this->assertMatchesRegularExpression( '/class="datelark-month__nav is-prev"[^>]*aria-disabled="true"/', $html );
		$this->assertStringContainsString( 'datelark_month_cal=2027-03', $html );

		$_GET['datelark_month_cal'] = '2027-04';
		$html                       = $this->render();
		$this->assertMatchesRegularExpression( '/class="datelark-month__nav is-next"[^>]*aria-disabled="true"/', $html );
	}

	public function test_busy_day_links_to_the_list(): void {
		for ( $i = 0; $i < 4; $i++ ) {
			$this->event( 'Talk ' . $i, '2027-02-20 1' . $i . ':00:00', '2027-02-20 1' . $i . ':30:00' );
		}
		$html = $this->render( array( 'maxPerDay' => 2 ) );
		$this->assertStringContainsString( '+2 more', $html );
		$this->assertStringContainsString( '2 more events on Saturday, February 20', $html );
		$this->assertStringContainsString( 'datelark_view_cal=list#datelark-cal-2027-02-20', $html );
		$this->assertStringContainsString( 'id="datelark-cal-2027-02-20"', $html );
	}

	public function test_list_view_shows_only_days_with_events(): void {
		$this->event( 'Choir', '2027-02-16 19:00:00', '2027-02-16 21:00:00' );
		$_GET['datelark_view_cal'] = 'list';
		$html                      = $this->render();
		$this->assertStringNotContainsString( 'datelark-month__grid', $html );
		$this->assertSame( 1, substr_count( $html, 'class="datelark-month__list-date"' ) );
		$this->assertStringContainsString( '7:00 pm – 9:00 pm', $html );
	}

	public function test_empty_month_says_so(): void {
		$html = $this->render();
		$this->assertStringContainsString( 'No events in February 2027.', $html );
	}

	public function test_hiding_ended_events(): void {
		$this->event( 'Gone', '2027-02-02 10:00:00', '2027-02-02 11:00:00' );
		$this->event( 'Soon', '2027-02-20 10:00:00', '2027-02-20 11:00:00' );
		$html = $this->render( array( 'showPast' => false ) );
		$this->assertStringNotContainsString( 'Gone', $html );
		$this->assertStringContainsString( 'Soon', $html );
	}

	public function test_category_color_and_cache_clearing(): void {
		$term = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'name'     => 'Music',
			)
		);
		update_term_meta( $term, MonthView::COLOR_META, '#1e73be' );
		$id = $this->event( 'Choir', '2027-02-16 19:00:00', '2027-02-16 21:00:00' );
		wp_set_object_terms( $id, array( $term ), PostTypes::CATEGORY );
		Occurrences::flush_cache();

		$html = $this->render();
		$this->assertStringContainsString( '--datelark-cat:#1e73be', $html );
		$this->assertStringNotContainsString( '--datelark-cat', $this->render( array( 'showColors' => false ) ) );

		// Editing the category clears the cached month.
		update_term_meta( $term, MonthView::COLOR_META, '#aa0000' );
		wp_update_term( $term, PostTypes::CATEGORY, array( 'name' => 'Music!' ) );
		$this->assertStringContainsString( '--datelark-cat:#aa0000', $this->render() );
	}

	public function test_rendered_month_is_cached_until_an_event_changes(): void {
		$id = $this->event( 'Choir', '2027-02-16 19:00:00', '2027-02-16 21:00:00' );
		$this->render();

		global $wpdb;
		$before = $wpdb->num_queries;
		$this->render();
		$this->assertLessThan( 10, $wpdb->num_queries - $before, 'A cached month needs only a few queries.' );

		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Orchestra',
			)
		);
		$this->assertStringContainsString( 'Orchestra', $this->render() );
	}

	public function test_month_addresses_are_not_indexed(): void {
		$this->assertArrayNotHasKey( 'noindex', Month::robots( array() ) );
		$_GET['datelark_month_cal'] = '2027-03';
		$robots                     = Month::robots( array( 'max-image-preview' => 'large' ) );
		$this->assertTrue( $robots['noindex'] );
		$this->assertTrue( $robots['follow'] );
	}

	public function test_contrast_warning(): void {
		$this->assertSame( '', Colors::warning( '#1e73be' ) );
		$this->assertStringContainsString( 'light backgrounds', Colors::warning( '#ffcc00' ) );
		$this->assertStringContainsString( 'dark backgrounds', Colors::warning( '#000080' ) );
		$this->assertEqualsWithDelta( 21.0, Colors::contrast( '#000000', '#ffffff' ), 0.001 );
		$this->assertSame( '', Colors::sanitize( 'red' ) );
		$this->assertSame( '#abcdef', Colors::sanitize( '#ABCDEF' ) );
	}

	public function test_a_day_starts_with_what_is_new_and_ends_with_what_runs_on(): void {
		$this->event( 'Two-week sale', '2027-02-01 00:00:00', '2027-02-14 23:59:59', array( '_datelark_all_day' => true ) );
		$this->event( 'Morning class', '2027-02-08 09:00:00', '2027-02-08 10:00:00' );
		$this->event( 'New retreat', '2027-02-08 12:00:00', '2027-02-10 12:00:00' );
		$html = $this->render( array( 'maxPerDay' => 2 ) );
		preg_match( '#<td[^>]*data-wp-context=\'{"day":"2027-02-08"}\'.*?</td>#s', $html, $cell );
		$this->assertMatchesRegularExpression( '#New retreat.*Morning class.*\+1 more#s', $cell[0] );
		$this->assertStringNotContainsString( 'Two-week sale', $cell[0] );
	}

	/**
	 * The chosen days in the markup: grid cells first, then days of the list.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private function picked( string $html ): array {
		$days = array();
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'class_name' => 'is-picked' ) ) ) {
			$days[] = $tags->get_tag() . ' ' . json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true )['day'];
		}
		return $days;
	}

	public function test_phone_view_opens_on_today_or_the_next_day_with_events(): void {
		$this->event( 'Early', '2027-02-02 10:00:00', '2027-02-02 11:00:00' );
		$this->event( 'Later', '2027-02-20 10:00:00', '2027-02-20 11:00:00' );
		$this->event( 'March', '2027-03-05 10:00:00', '2027-03-05 11:00:00' );
		$this->event( 'January', '2027-01-12 10:00:00', '2027-01-12 11:00:00' );
		// Today, 10 February, has no events.
		$this->assertSame( array( 'TD 2027-02-20', 'LI 2027-02-20' ), $this->picked( $this->render() ) );

		$this->event( 'Today', '2027-02-10 18:00:00', '2027-02-10 19:00:00' );
		$this->assertSame( array( 'TD 2027-02-10', 'LI 2027-02-10' ), $this->picked( $this->render() ) );

		// Another month opens on its first day with events, ahead or past.
		$_GET['datelark_month_cal'] = '2027-03';
		$this->assertSame( array( 'TD 2027-03-05', 'LI 2027-03-05' ), $this->picked( $this->render() ) );
		$_GET['datelark_month_cal'] = '2027-01';
		$this->assertSame( array( 'TD 2027-01-12', 'LI 2027-01-12' ), $this->picked( $this->render() ) );
	}

	public function test_phone_view_with_nothing_ahead_opens_on_the_first_day_with_events(): void {
		$this->event( 'Early', '2027-02-02 10:00:00', '2027-02-02 11:00:00' );
		$this->event( 'Also early', '2027-02-04 10:00:00', '2027-02-04 11:00:00' );
		$this->assertSame( array( 'TD 2027-02-02', 'LI 2027-02-02' ), $this->picked( $this->render() ) );
	}

	public function test_month_list_holds_the_faded_days_but_the_list_view_does_not(): void {
		update_option( 'start_of_week', 0 ); // The grid runs to 6 March.
		$this->event( 'In March', '2027-03-03 10:00:00', '2027-03-03 11:00:00' );
		$html = $this->render();
		$this->assertStringContainsString( 'id="datelark-cal-2027-03-03"', $html );
		$this->assertSame( array(), $this->picked( $html ), 'An empty month opens on no day.' );
		$this->assertSame( 1, substr_count( $html, 'No events in February 2027.' ) );

		$_GET['datelark_view_cal'] = 'list';
		$html                      = $this->render();
		$this->assertStringNotContainsString( 'In March', $html );
		$this->assertStringContainsString( 'No events in February 2027.', $html );
	}

	public function test_day_numbers_lead_to_the_list_when_the_day_view_is_off(): void {
		$this->event( 'Talk', '2027-02-12 10:00:00', '2027-02-12 11:00:00' );
		$html = $this->render( array( 'views' => array( 'month', 'list' ) ) );
		$this->assertSame( 1, preg_match_all( '#<a class="datelark-month__date" href="([^"]+)"[^>]*aria-label="([^"]+)"#', $html, $links ) );
		$this->assertStringEndsWith( 'datelark_view_cal=list#datelark-cal-2027-02-12', html_entity_decode( $links[1][0] ) );
		$this->assertStringContainsString( '1 event', $links[2][0] );

		// A faded day leads to its own month, where the list holds it.
		update_option( 'start_of_week', 0 );
		$this->event( 'In March', '2027-03-03 10:00:00', '2027-03-03 11:00:00' );
		$html = html_entity_decode( $this->render( array( 'views' => array( 'month', 'list' ) ) ) );
		$this->assertMatchesRegularExpression( '~datelark_month_cal=2027-03&datelark_view_cal=list#datelark-cal-2027-03-03~', $html );
	}
}
