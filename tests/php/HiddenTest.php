<?php
/**
 * Events hidden from lists: absent from every list, with a page that works.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Calendar;
use Datelark\Clock;
use Datelark\Feed;
use Datelark\Hidden;
use Datelark\Month;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Schema;
use Datelark\Series;

/**
 * Checks the "hide from lists" mark.
 */
class HiddenTest extends TestCase {

	/**
	 * Category of both events.
	 *
	 * @var int
	 */
	private int $cat = 0;

	/**
	 * A listed event.
	 *
	 * @var int
	 */
	private int $shown = 0;

	/**
	 * An event hidden from lists.
	 *
	 * @var int
	 */
	private int $hidden = 0;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		$_GET = array();
		wp_set_current_user( 0 );
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->cat    = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => 'music',
			)
		);
		$this->shown  = $this->event( 'Open concert', '2027-02-15' );
		$this->hidden = $this->event( 'Secret concert', '2027-02-15', array( Hidden::META => true ) );
	}

	public function tear_down(): void {
		$_GET = array();
		Clock::freeze( null );
		Permalinks::set_current( null );
		parent::tear_down();
	}

	/**
	 * A published event in the category.
	 *
	 * @param string               $title Title.
	 * @param string               $day   Y-m-d.
	 * @param array<string, mixed> $meta  More meta.
	 */
	private function event( string $title, string $day, array $meta = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta + array(
					'_datelark_start'    => $day . ' 18:00:00',
					'_datelark_end'      => $day . ' 20:00:00',
					'_datelark_timezone' => 'UTC',
				),
			)
		);
		wp_set_object_terms( $id, array( $this->cat ), PostTypes::CATEGORY );
		return $id;
	}

	/**
	 * Event IDs of the main query at an address.
	 *
	 * @param string $path Path.
	 * @return int[]
	 */
	private function listed( string $path ): array {
		$this->go_to( home_url( $path ) );
		return wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
	}

	/**
	 * Event IDs in February 2027.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int[]
	 */
	private function between( array $args = array() ): array {
		return array_map( 'intval', wp_list_pluck( Occurrences::between( '2027-02-01 00:00:00', '2027-03-01 00:00:00', $args ), 'event_id' ) );
	}

	public function test_meta_is_a_boolean_in_rest_and_revisions(): void {
		$keys = get_registered_meta_keys( 'post', PostTypes::EVENT );
		$this->assertSame( 'boolean', $keys[ Hidden::META ]['type'] );
		$this->assertFalse( $keys[ Hidden::META ]['default'] );
		$this->assertTrue( (bool) $keys[ Hidden::META ]['show_in_rest'] );
		$this->assertTrue( $keys[ Hidden::META ]['revisions_enabled'] );
		$this->assertFalse( Hidden::is( $this->shown ) );
		$this->assertTrue( Hidden::is( $this->hidden ) );
	}

	public function test_occurrence_queries_leave_it_out(): void {
		$this->assertSame( array( $this->shown ), $this->between() );
		$this->assertSame( 1, Occurrences::count_between( '2027-02-01 00:00:00', '2027-03-01 00:00:00' ) );
		foreach ( array(
			array( 'search' => 'concert' ),
			array( 'keyword' => 'concert' ),
			array( 'categories' => array( $this->cat ) ),
		) as $args ) {
			$this->assertSame( array( $this->shown ), $this->between( $args ) );
		}
		$this->assertSame( array(), $this->between( array( 'search' => 'secret' ) ) );
	}

	public function test_a_mark_saved_as_off_stays_listed(): void {
		update_post_meta( $this->hidden, Hidden::META, false );
		$this->assertTrue( metadata_exists( 'post', $this->hidden, Hidden::META ), 'A row with an empty value, as the editor saves it.' );
		$this->assertContains( $this->hidden, $this->between() );
		$this->assertContains( $this->hidden, Occurrences::list_event_ids( false ) );
		$this->assertContains( $this->hidden, $this->listed( '/?post_type=' . PostTypes::EVENT . '&feed=rss2' ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_blocks(): array {
		return array(
			'month'              => array( '<!-- wp:datelark/month-calendar {"calendarId":"h"} /-->' ),
			'list view'          => array( '<!-- wp:datelark/month-calendar {"calendarId":"h","defaultView":"list"} /-->' ),
			'day view'           => array( '<!-- wp:datelark/month-calendar {"calendarId":"h","defaultView":"day"} /-->', array( 'datelark_day_h' => '2027-02-15' ) ),
			'summary view'       => array( '<!-- wp:datelark/month-calendar {"calendarId":"h","defaultView":"summary"} /-->' ),
			'upcoming list'      => array( '<!-- wp:datelark/upcoming-list {"listId":"h"} /-->' ),
			'calendar shortcode' => array( '[datelark_calendar]' ),
			'events shortcode'   => array( '[datelark_events]' ),
		);
	}

	/**
	 * @dataProvider data_blocks
	 *
	 * @param string                $content Block or shortcode.
	 * @param array<string, string> $get     Query arguments.
	 */
	public function test_blocks_and_shortcodes_leave_it_out( string $content, array $get = array() ): void {
		$_GET = $get;
		$html = do_shortcode( do_blocks( $content ) );
		$this->assertStringContainsString( 'Open concert', $html );
		$this->assertStringNotContainsString( 'Secret concert', $html );
	}

	public function test_calendar_navigation_does_not_reach_its_month(): void {
		$this->event( 'Far away', '2029-06-01', array( Hidden::META => true ) );
		$this->assertSame( array( '2027-02', '2027-02' ), Month::range() );
	}

	public function test_archives_leave_it_out(): void {
		$old        = $this->event( 'Old', '2027-02-01' );
		$old_hidden = $this->event( 'Old secret', '2027-02-02', array( Hidden::META => true ) );
		$this->assertSame( array( $this->shown ), $this->listed( '/events/' ) );
		$this->assertSame( array( $old ), $this->listed( '/events/past/' ) );
		$this->assertSame( array( $this->shown ), $this->listed( '/event-category/music/' ) );
		$this->assertSame( array( $old ), $this->listed( '/event-category/music/past/' ) );

		// With past events kept in the list, WordPress makes the list itself.
		add_filter( 'datelark_hide_past_events', '__return_false' );
		foreach ( array( '/events/', '/event-category/music/' ) as $path ) {
			$ids = $this->listed( $path );
			$this->assertEqualSets( array( $this->shown, $old ), $ids, $path );
			$this->assertNotContains( $old_hidden, $ids );
		}
	}

	public function test_feeds_leave_it_out(): void {
		foreach ( array( Feed::build(), Feed::build( $this->cat ) ) as $feed ) {
			$this->assertStringContainsString( 'SUMMARY:Open concert', $feed );
			$this->assertStringNotContainsString( 'Secret concert', $feed );
		}
		foreach ( array( '/?post_type=' . PostTypes::EVENT . '&feed=rss2', '/event-category/music/feed/' ) as $path ) {
			$this->assertSame( array( $this->shown ), $this->listed( $path ), $path );
			$this->assertTrue( is_feed() );
		}
	}

	public function test_leaving_out_keeps_a_meta_query_already_there(): void {
		$star  = $this->event( 'Star', '2027-02-16', array( '_datelark_cost' => 'Free' ) );
		$query = new \WP_Query();
		$query->set( 'post_type', PostTypes::EVENT );
		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a test.
			array(
				array(
					'key'   => '_datelark_cost',
					'value' => 'Free',
				),
			)
		);
		Hidden::leave_out( $query );
		$this->assertSame( array( $star ), wp_list_pluck( $query->query( $query->query_vars ), 'ID' ) );
	}

	public function test_rest_route_leaves_it_out(): void {
		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_query_params(
			array(
				'start' => '2027-02-01',
				'end'   => '2027-03-01',
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( array( $this->shown ), wp_list_pluck( $response->get_data(), 'event_id' ) );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );
	}

	public function test_its_own_page_ics_and_event_data_still_work(): void {
		$this->go_to( get_permalink( $this->hidden ) );
		$this->assertTrue( is_singular( PostTypes::EVENT ) );
		$this->assertFalse( is_404() );
		$current = Schema::current();
		$this->assertNotNull( $current );
		$this->assertSame( 'Secret concert', Schema::event( $current[0], $current[1] )['name'] );

		$row = Occurrences::next_or_last( $this->hidden );
		$this->assertTrue( Calendar::offers( $this->hidden, $row ) );
		$this->assertContains( 'SUMMARY:Secret concert', Calendar::vevent( $this->hidden, $row ) );

		$series = $this->event(
			'Secret class',
			'2027-02-16',
			array(
				Hidden::META      => true,
				'_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3',
			)
		);
		$this->go_to( Permalinks::occurrence_url( $series, '2027-02-23 18:00:00' ) );
		$this->assertFalse( is_404() );
		$this->assertSame( '2027-02-23 18:00:00', Permalinks::current_occurrence()->start_local );
	}

	public function test_changing_the_mark_clears_the_caches(): void {
		$this->assertSame( array( $this->shown ), $this->between() );
		$this->assertSame( array( $this->shown ), Occurrences::list_event_ids( false ) );
		$month = '<!-- wp:datelark/month-calendar {"calendarId":"h"} /-->';
		$this->assertStringNotContainsString( 'Secret concert', do_blocks( $month ) );
		$this->assertStringNotContainsString( 'Secret concert', Feed::build() );

		delete_post_meta( $this->hidden, Hidden::META );
		$this->assertCount( 2, $this->between() );
		$this->assertCount( 2, Occurrences::list_event_ids( false ) );
		$this->assertStringContainsString( 'Secret concert', do_blocks( $month ) );
		$this->assertStringContainsString( 'Secret concert', Feed::build() );

		update_post_meta( $this->hidden, Hidden::META, true );
		$this->assertCount( 1, $this->between() );
		update_post_meta( $this->hidden, Hidden::META, false );
		$this->assertCount( 2, $this->between() );
	}

	public function test_saving_through_rest_hides_and_shows(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		foreach ( array( true, false ) as $hide ) {
			$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $this->shown );
			$request->set_body_params( array( 'meta' => array( Hidden::META => $hide ) ) );
			$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
			$this->assertSame( $hide ? array() : array( $this->shown ), $this->between() );
		}
	}

	public function test_restoring_a_revision_clears_the_caches(): void {
		$revision = wp_save_post_revision( $this->hidden );
		$this->assertIsInt( $revision );
		wp_update_post(
			array(
				'ID'           => $this->hidden,
				'post_content' => 'Now for everyone.',
				'meta_input'   => array( Hidden::META => false ),
			)
		);
		$this->assertCount( 2, $this->between() );
		wp_restore_post_revision( $revision );
		$this->assertTrue( Hidden::is( $this->hidden ) );
		$this->assertSame( array( $this->shown ), $this->between() );
	}

	public function test_copies_keep_the_mark_and_the_reason(): void {
		$series = $this->event(
			'Secret class',
			'2027-02-16',
			array(
				Hidden::META              => true,
				'_datelark_status'        => 'cancelled',
				'_datelark_status_reason' => 'Teacher\'s "ill"',
				'_datelark_rrule'         => 'FREQ=WEEKLY;COUNT=3',
			)
		);
		foreach ( array( Series::copy( $series, array(), 1 ), Series::detach( $series, '2027-02-23' ) ) as $copy ) {
			$this->assertIsInt( $copy );
			$this->assertTrue( Hidden::is( $copy ) );
			$this->assertSame( 'Teacher\'s "ill"', get_post_meta( $copy, '_datelark_status_reason', true ) );
		}
	}

	public function test_admin_list_shows_the_state(): void {
		$this->assertSame( array( 'datelark_hidden' => 'Hidden from lists' ), Hidden::post_states( array(), get_post( $this->hidden ) ) );
		$this->assertSame( array(), Hidden::post_states( array(), get_post( $this->shown ) ) );
	}
}
