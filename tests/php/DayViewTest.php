<?php
/**
 * The Event Calendar block's day view.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\DayView;
use Datelark\Featured;
use Datelark\Month;
use Datelark\PostTypes;

/**
 * Renders the day view and its links.
 */
class DayViewTest extends TestCase {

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
	 * Renders the block on a day.
	 *
	 * @param string               $day        Y-m-d, or '' for no day argument.
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function render_day( string $day, array $attributes = array() ): string {
		$_GET = array( 'datelark_view_cal' => 'day' );
		if ( '' !== $day ) {
			$_GET['datelark_day_cal'] = $day;
		}
		$attributes += array( 'calendarId' => 'cal' );
		return do_blocks( '<!-- wp:datelark/month-calendar ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	public function test_requested_day_reads_the_address_and_falls_back_to_today(): void {
		$this->assertSame( '2027-02-10', Month::requested_day( 'cal' ) );
		$_GET['datelark_day_cal'] = '2027-03-05';
		$this->assertSame( '2027-03-05', Month::requested_day( 'cal' ) );
		$_GET = array( 'datelark_day' => '2027-03-06' );
		$this->assertSame( '2027-03-06', Month::requested_day( 'cal' ), 'The shared argument works too.' );
		foreach ( array( '2027-02-30', '27-02-03', 'today', '1900-01-01' ) as $bad ) {
			$_GET = array( 'datelark_day_cal' => $bad );
			$this->assertSame( '2027-02-10', Month::requested_day( 'cal' ), $bad );
		}
	}

	public function test_days_are_bounded_by_the_months_with_events(): void {
		$this->assertSame( '2027-01-01', Month::clamp_day( '2026-05-01', '2027-01', '2027-03' ) );
		$this->assertSame( '2027-03-31', Month::clamp_day( '2029-05-01', '2027-01', '2027-03' ) );
		$this->assertSame( '2027-02-28', Month::day_bounds( '2027-01', '2027-02' )[1] );

		$this->event( 'Only event', '2027-02-12 10:00:00', '2027-02-12 11:00:00' );
		$html = $this->render_day( '2031-07-04' );
		$this->assertStringContainsString( 'Sunday, February 28, 2027', $html, 'A day after the last month with events is moved back.' );
		$this->assertMatchesRegularExpression( '#class="datelark-month__nav is-next"[^>]*aria-disabled="true"#', $html, 'Nothing after the last allowed day.' );
	}

	public function test_day_lists_all_day_first_then_by_time_with_labels(): void {
		$this->event( 'Evening talk', '2027-02-03 19:00:00', '2027-02-03 20:00:00' );
		$this->event( 'Morning run', '2027-02-03 08:00:00', '2027-02-03 09:00:00', array( Featured::META => true ) );
		$this->event( 'Fair', '2027-02-03 00:00:00', '2027-02-03 23:59:59', array( '_datelark_all_day' => true ) );
		$this->event( 'Gone', '2027-02-03 12:00:00', '2027-02-03 13:00:00', array( '_datelark_status' => 'cancelled' ) );
		$this->event( 'Other day', '2027-02-04 12:00:00', '2027-02-04 13:00:00' );

		$html = $this->render_day( '2027-02-03' );
		$this->assertStringContainsString( 'is-view-day', $html );
		$this->assertStringContainsString( '>Wednesday, February 3, 2027</h2>', $html );
		$this->assertMatchesRegularExpression( '#Fair.*Morning run.*Gone.*Evening talk#s', $html );
		$this->assertStringNotContainsString( 'Other day', $html );
		$this->assertStringContainsString( '<span class="datelark-day__when">All day</span>', $html );
		$this->assertMatchesRegularExpression( '#datelark-day__event is-featured.*Morning run</a> <span class="datelark-featured">Featured</span>#s', $html );
		$this->assertStringContainsString( '<span class="datelark-month__flag">Cancelled</span>', $html );
		$this->assertStringContainsString( 'href="' . home_url( '/events/evening-talk/' ) . '"', $html );
		$this->assertStringContainsString( '"announce":"Now showing Wednesday, February 3"', wp_json_encode( wp_interactivity_state( 'datelark/month' ) ) );
	}

	public function test_multi_day_event_shows_on_each_day_with_its_end(): void {
		$this->event( 'Festival', '2027-02-03 18:00:00', '2027-02-05 22:00:00' );
		$first = $this->render_day( '2027-02-03' );
		$this->assertStringContainsString( '6:00 pm, until Friday, February 5', $first );
		$middle = $this->render_day( '2027-02-04' );
		$this->assertStringContainsString( '<span class="datelark-day__when">until Friday, February 5</span>', $middle );
		$this->assertStringContainsString( 'Festival', $this->render_day( '2027-02-05' ) );
		$this->assertStringNotContainsString( 'Festival', $this->render_day( '2027-02-06' ) );
	}

	public function test_every_status_and_another_time_zone_are_named(): void {
		$words = array(
			'cancelled'    => 'Cancelled',
			'postponed'    => 'Postponed',
			'moved_online' => 'Moved online',
			'sold_out'     => 'Sold out',
		);
		$zone  = array( '_datelark_timezone' => 'America/New_York' );
		foreach ( array_keys( $words ) as $status ) {
			$this->event( 'Event ' . $status, '2027-02-10 10:00:00', '2027-02-10 11:00:00', array( '_datelark_status' => $status ) );
		}
		$this->event( 'Call', '2027-02-10 12:00:00', '2027-02-10 13:00:00', $zone );
		$this->event( 'Trip', '2027-02-10 18:00:00', '2027-02-12 09:00:00', $zone );
		$html = $this->render_day( '2027-02-10' );
		foreach ( $words as $word ) {
			$this->assertStringContainsString( '<span class="datelark-month__flag">' . $word . '</span>', $html );
		}
		$this->assertSame( 1, substr_count( $html, 'is-cancelled' ) );
		$this->assertStringContainsString( '1:00 pm (America/New York)<', $html );
		$this->assertStringContainsString( '6:00 pm (America/New York), until ', $html );
		$this->assertSame( 2, substr_count( $html, '(America/New York)' ) );
	}

	public function test_previous_and_next_days_and_their_labels(): void {
		$this->event( 'Talk', '2027-02-03 19:00:00', '2027-02-03 20:00:00' );
		$html = $this->render_day( '2027-02-03' );
		$this->assertStringContainsString( 'datelark_day_cal=2027-02-02', $html );
		$this->assertStringContainsString( 'datelark_day_cal=2027-02-04', $html );
		$this->assertStringContainsString( 'Previous day, Tuesday, February 2', $html );
		$this->assertStringContainsString( 'Next day, Thursday, February 4', $html );
		$this->assertStringNotContainsString( 'datelark_month_cal', $html, 'Month and List open on this month: no month argument.' );
		$this->event( 'March talk', '2027-03-03 19:00:00', '2027-03-03 20:00:00' );
		$this->assertStringContainsString( 'datelark_month_cal=2027-03', $this->render_day( '2027-03-03' ), 'Month and List open on the day\'s month.' );
		$this->assertMatchesRegularExpression( '#<a class="datelark-month__view-link" href="[^"]*datelark_view_cal=day[^"]*" rel="nofollow" aria-current="page"#', $html );
	}

	public function test_empty_day_points_to_the_next_day_with_events(): void {
		$this->event( 'Later talk', '2027-02-18 19:00:00', '2027-02-18 20:00:00' );
		$html = $this->render_day( '2027-02-11' );
		$this->assertStringContainsString( 'No events on this day.', $html );
		$this->assertMatchesRegularExpression( '#<p class="datelark-day__next"><a href="[^"]*datelark_day_cal=2027-02-18[^"]*"[^>]*>Next day with events: Thursday, February 18</a>#', $html );
		$this->assertStringNotContainsString( DayView::URL_TOKEN, $html );
	}

	public function test_today_has_a_short_address(): void {
		$this->event( 'Talk', '2027-02-10 19:00:00', '2027-02-10 20:00:00' );
		$html = $this->render_day( '' );
		$this->assertStringContainsString( 'Wednesday, February 10, 2027', $html );
		$this->assertStringContainsString( 'Talk', $html );
	}

	public function test_grid_day_numbers_link_to_the_day(): void {
		$this->event( 'One', '2027-02-02 10:00:00', '2027-02-02 11:00:00' );
		$this->event( 'Two', '2027-02-02 12:00:00', '2027-02-02 13:00:00' );
		$this->event( 'Three', '2027-02-02 14:00:00', '2027-02-02 15:00:00' );
		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' );
		$this->assertMatchesRegularExpression( '#<a class="datelark-month__date" href="[^"]*datelark_view_cal=day[^"]*datelark_day_cal=2027-02-02[^"]*" rel="nofollow" aria-label="Tuesday, February 2, 3 events" data-wp-on--click="actions.go">#', $html );
		$this->assertStringContainsString( 'aria-label="Wednesday, February 3, no events"', $html );
		$this->assertStringNotContainsString( DayView::URL_TOKEN, $html );
	}

	public function test_views_to_show_setting(): void {
		$this->event( 'Talk', '2027-02-03 19:00:00', '2027-02-03 20:00:00' );

		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal","views":["month","list"]} /-->' );
		$this->assertStringNotContainsString( '>Day</a>', $html );
		$this->assertStringNotContainsString( '<a class="datelark-month__date"', $html, 'No day links without the day view.' );

		$_GET = array( 'datelark_view_cal' => 'day' );
		$this->assertStringContainsString( 'is-view-month', do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal","views":["month","list"]} /-->' ), 'An unticked view is not served.' );

		$_GET = array();
		$only = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal","views":["day"],"defaultView":"month"} /-->' );
		$this->assertStringContainsString( 'is-view-day', $only, 'The first view shown becomes the default.' );
		$this->assertStringNotContainsString( 'datelark-month__views', $only, 'No switch with one view.' );

		$this->assertStringContainsString( 'is-view-day', do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal","defaultView":"day"} /-->' ) );
		$this->assertSame( array( 'month', 'list', 'day', 'summary' ), Month::enabled_views( null ) );
		$this->assertSame( array( 'list', 'day' ), Month::enabled_views( array( 'day', 'list', 'nope' ) ) );
		$this->assertSame( array( 'month', 'list', 'day', 'summary' ), Month::enabled_views( array() ) );
	}

	public function test_add_on_switches_get_the_day_view(): void {
		$views = Month::views(
			array(
				'month' => array(
					'label' => 'Month',
					'url'   => 'https://example.org/cal/',
				),
				'list'  => array(
					'label' => 'List',
					'url'   => 'https://example.org/cal/?datelark_view=list',
				),
			),
			array(
				'view_arg'   => 'datelark_view',
				'base_url'   => 'https://example.org/cal/',
				'attributes' => array(),
			)
		);
		$this->assertSame( array( 'month', 'list', 'day', 'summary' ), array_keys( $views ) );
		$this->assertSame( 'https://example.org/cal/?datelark_view=summary', $views['summary']['url'] );
		$this->assertSame( 'https://example.org/cal/?datelark_view=day', $views['day']['url'] );

		$views = Month::views( $views, array( 'attributes' => array( 'views' => array( 'list' ) ) ) );
		$this->assertSame( array( 'list' ), array_keys( $views ) );
	}

	public function test_day_markup_is_cached_and_day_addresses_not_indexed(): void {
		$this->event( 'Talk', '2027-02-03 19:00:00', '2027-02-03 20:00:00' );
		$this->render_day( '2027-02-03' );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->render_day( '2027-02-03' );
		$this->assertLessThan( 8, $wpdb->num_queries - $before, 'Second render comes from the cache.' );

		$_GET = array( 'datelark_day' => '2027-02-03' );
		$this->assertTrue( Month::robots( array( 'index' => true ) )['noindex'] );
	}

	public function test_a_day_shows_one_time_and_the_start_of_the_description(): void {
		$id = $this->event( 'Net', '2027-02-03 19:00:00', '2027-02-03 19:00:00' );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => '<!-- wp:paragraph --><p>Everyone is welcome.</p><!-- /wp:paragraph -->',
				'post_excerpt' => '',
			)
		);
		$html = $this->render_day( '2027-02-03' );
		$this->assertStringContainsString( '<span class="datelark-day__when">7:00 pm</span>', $html );
		$this->assertStringContainsString( '<p class="datelark-day__excerpt">Everyone is welcome.</p>', $html );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => 'Typed by hand.',
			)
		);
		$html = $this->render_day( '2027-02-03' );
		$this->assertStringContainsString( '<p class="datelark-day__excerpt">Typed by hand.</p>', $html );
		$this->assertStringNotContainsString( 'Everyone', $html );
	}

	/**
	 * Date formats, and the heading of 3 February 2027.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function data_date_formats(): array {
		return array(
			'month first'            => array( 'F j, Y', 'Wednesday, February 3, 2027' ),
			'month first, numbers'   => array( 'm/d/Y', 'Wednesday, February 3, 2027' ),
			'week day, month first'  => array( 'l, M jS, Y', 'Wednesday, February 3, 2027' ),
			'day first'              => array( 'j F Y', 'Wednesday 3 February 2027' ),
			'day first, numbers'     => array( 'd/m/Y', 'Wednesday 3 February 2027' ),
			'year first'             => array( 'Y-m-d', 'Wednesday 3 February 2027' ),
			'words before the day'   => array( '\\F\\o\\r j F Y', 'Wednesday 3 February 2027' ),
			'letters inside a month' => array( 'F \\d\\e j, Y', 'Wednesday, February 3, 2027' ),
			'no day'                 => array( 'F Y', 'Wednesday 3 February 2027' ),
			'empty'                  => array( '', 'Wednesday 3 February 2027' ),
		);
	}

	/**
	 * Headings follow the site's own order of month and day.
	 *
	 * @dataProvider data_date_formats
	 *
	 * @param string $format  Date format setting.
	 * @param string $heading Expected heading.
	 */
	public function test_headings_follow_the_date_format( string $format, string $heading ): void {
		$this->event( 'Fair', '2027-02-03 00:00:00', '2027-02-05 23:59:59', array( '_datelark_all_day' => true ) );
		update_option( 'date_format', $format );
		$this->assertStringContainsString( '>' . $heading . '</h2>', $this->render_day( '2027-02-03' ) );
		$short = str_contains( $heading, ',' ) ? array( 'Wednesday, February 3', 'February 3 to February 5' ) : array( 'Wednesday 3 February', '3 February to 5 February' );
		$_GET  = array( 'datelark_view_cal' => 'summary' );
		$html  = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' );
		$this->assertStringContainsString( '>' . $short[0] . '</span>', $html );
		$this->assertStringContainsString( $short[1], $html );
	}

	public function test_a_changed_date_format_shows_at_once(): void {
		$this->event( 'Talk', '2027-02-03 19:00:00', '2027-02-03 20:00:00' );
		$block = '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->';
		$this->assertStringContainsString( 'Wednesday, February 3', do_blocks( $block ) );
		update_option( 'date_format', 'j F Y' );
		$html = do_blocks( $block );
		$this->assertStringContainsString( 'Wednesday 3 February', $html );
		$this->assertStringNotContainsString( 'Wednesday, February 3', $html );
	}
}
