<?php
/**
 * The summary view of the Event Calendar block and the summary layout of the
 * Upcoming Events block.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Featured;
use Datelark\PostTypes;
use Datelark\SummaryView;

/**
 * Renders the summary.
 */
class SummaryViewTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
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
	 * A fake occurrence row.
	 *
	 * @param int    $id    Row ID.
	 * @param string $start Local start.
	 * @param string $end   Local end.
	 * @param int    $all   All day.
	 */
	private function row( int $id, string $start, string $end, int $all = 0 ): object {
		return (object) array(
			'id'          => $id,
			'event_id'    => 0,
			'start_local' => $start,
			'end_local'   => $end,
			'start_utc'   => $start,
			'end_utc'     => $end,
			'all_day'     => $all,
		);
	}

	public function test_groups_by_first_day_and_lists_multi_day_events_once(): void {
		$days = SummaryView::group(
			array(
				$this->row( 1, '2027-02-03 19:00:00', '2027-02-03 20:00:00' ),
				$this->row( 2, '2027-02-03 08:00:00', '2027-02-05 12:00:00' ),
				$this->row( 3, '2027-02-03 00:00:00', '2027-02-03 23:59:59', 1 ),
				$this->row( 4, '2027-01-30 10:00:00', '2027-02-02 10:00:00' ),
				$this->row( 5, '2027-03-01 10:00:00', '2027-03-01 11:00:00' ),
				$this->row( 6, '2027-01-20 10:00:00', '2027-01-20 11:00:00' ),
			),
			'2027-02-01',
			'2027-03-01'
		);
		$this->assertSame( array( '2027-02-01', '2027-02-03' ), array_keys( $days ), 'Once each; an event from January is listed on the first day of February.' );
		$this->assertSame( array( 3, 2, 1 ), array_map( static fn( $e ) => (int) $e['row']->id, $days['2027-02-03'] ), 'All-day and multi-day first, then by time.' );
		$this->assertSame( 4, (int) $days['2027-02-01'][0]['row']->id );
		$this->assertFalse( $days['2027-02-01'][0]['first'] );

		$all = SummaryView::group( array( $this->row( 2, '2027-02-03 08:00:00', '2027-02-05 12:00:00' ) ) );
		$this->assertSame( array( '2027-02-03' ), array_keys( $all ), 'Without limits, on its own first day.' );
	}

	public function test_calendar_summary_view(): void {
		$this->event( 'Talk', '2027-02-03 19:00:00', '2027-02-03 20:00:00', array( Featured::META => true ) );
		$this->event( 'Festival', '2027-02-03 18:00:00', '2027-02-05 22:00:00' );
		$this->event( 'Fair', '2027-02-10 00:00:00', '2027-02-10 23:59:59', array( '_datelark_all_day' => true ) );
		$this->event( 'Gone', '2027-02-12 10:00:00', '2027-02-12 11:00:00', array( '_datelark_status' => 'cancelled' ) );

		$_GET = array( 'datelark_view_cal' => 'summary' );
		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' );
		$this->assertStringContainsString( 'is-view-summary', $html );
		$this->assertSame( 1, substr_count( $html, '>Festival</a>' ), 'A multi-day event is listed once.' );
		$this->assertStringContainsString( 'February 3 6:00 pm to February 5 10:00 pm', $html );
		$this->assertStringContainsString( '<span class="datelark-summary__when">7:00 pm</span> <a class="datelark-summary__name" href="' . home_url( '/events/talk/' ) . '">Talk</a> <span class="datelark-featured">Featured</span>', $html );
		$this->assertStringContainsString( '<li class="datelark-summary__day" aria-current="date">', $html, 'Today is marked.' );
		$this->assertStringContainsString( '<span class="datelark-summary__when">All day</span>', $html );
		$this->assertStringContainsString( '<span class="datelark-month__flag">Cancelled</span>', $html );
		$this->assertStringContainsString( '<span class="datelark-sr">Wednesday, February 3</span>', $html );
		$this->assertStringNotContainsString( 'datelark-month__venue', $html, 'No venue, image or excerpt.' );
		$this->assertMatchesRegularExpression( '#<a class="datelark-month__view-link" href="[^"]*datelark_view_cal=summary[^"]*" rel="nofollow" aria-current="page"#', $html );
		$this->assertStringContainsString( '"announce":"Now showing February 2027 as a summary"', wp_json_encode( wp_interactivity_state( 'datelark/month' ) ) );

		$_GET = array(
			'datelark_view_cal'  => 'summary',
			'datelark_month_cal' => '2027-03',
		);
		$this->event( 'March', '2027-03-20 10:00:00', '2027-03-20 11:00:00' );
		$march = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' );
		$this->assertStringContainsString( 'March</a>', $march );
		$this->assertMatchesRegularExpression( '#class="datelark-month__nav is-prev"[^>]* href="[^"]*\?datelark_view_cal=summary"#', $march, 'Previous month (this month: no month argument) keeps the summary.' );
	}

	public function test_every_status_and_another_time_zone_are_named(): void {
		$words = array(
			'cancelled'    => 'Cancelled',
			'postponed'    => 'Postponed',
			'moved_online' => 'Moved online',
			'sold_out'     => 'Sold out',
		);
		$zone  = array( '_datelark_timezone' => 'America/New_York' );
		foreach ( $words as $status => $word ) {
			$id  = $this->event( 'Event', '2027-02-10 10:00:00', '2027-02-10 11:00:00', array( '_datelark_status' => $status ) + $zone );
			$row = $this->row( $id, '2027-02-10 10:00:00', '2027-02-10 11:00:00' );

			$row->event_id = $id;

			$rows = SummaryView::group( array( $row ) );
			$line = SummaryView::line( $rows['2027-02-10'][0] );
			$this->assertStringContainsString( '<span class="datelark-month__flag">' . $word . '</span>', $line );
			$this->assertSame( 'cancelled' === $status, str_contains( $line, 'is-cancelled' ) );
			$this->assertStringContainsString( '10:00 am (America/New York)<', $line );
		}
	}

	public function test_empty_month_says_so(): void {
		$this->event( 'Later', '2027-04-03 19:00:00', '2027-04-03 20:00:00' );
		$_GET = array( 'datelark_view_cal' => 'summary' );
		$this->assertStringContainsString( 'No events in February 2027.', do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' ) );
	}

	public function test_upcoming_list_summary_layout(): void {
		$this->event( 'Talk', '2027-02-13 19:00:00', '2027-02-13 20:00:00' );
		$this->event( 'Walk', '2027-02-13 09:00:00', '2027-02-13 10:00:00' );
		$this->event( 'Festival', '2027-02-14 18:00:00', '2027-02-16 22:00:00' );
		$this->event( 'Twentieth', '2027-02-20 10:00:00', '2027-02-20 11:00:00' );

		$html = do_blocks( '<!-- wp:datelark/upcoming-list {"listId":"s","layout":"summary","count":3} /-->' );
		$this->assertStringContainsString( 'is-layout-summary', $html );
		$this->assertMatchesRegularExpression( '#<h3 class="datelark-list__day">February 13, 2027</h3>\s*<ul class="datelark-list__summary">.*Walk.*Talk.*</ul>\s*<h3 class="datelark-list__day">February 14, 2027</h3>#s', $html );
		$this->assertStringNotContainsString( 'Twentieth', $html );
		$this->assertStringContainsString( 'datelark_list_s=2', $html, 'Pages still work.' );
		$this->assertStringNotContainsString( 'datelark-list__venue', $html );

		// An event already under way goes under today, not its first day.
		$today = wp_date( 'Y-m-d' );
		$this->event( 'Under way', gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
		$now = do_blocks( '<!-- wp:datelark/upcoming-list {"listId":"t","layout":"summary","count":1} /-->' );
		$this->assertStringContainsString( 'Under way', $now );
		$this->assertStringContainsString( '<h3 class="datelark-list__day">' . esc_html( wp_date( (string) get_option( 'date_format' ) ) ) . '</h3>', $now, $today );
	}
}
