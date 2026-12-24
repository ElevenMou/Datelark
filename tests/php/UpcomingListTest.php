<?php
/**
 * The upcoming events list block: pages, options and links.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Blocks;
use Datelark\PostTypes;
use Datelark\SummaryView;

/**
 * Renders the list block.
 */
class UpcomingListTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		$_GET = array();
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Five published events, one a day from next week.
	 *
	 * @return int[] IDs, soonest first.
	 */
	private function events(): array {
		$ids  = array();
		$base = strtotime( gmdate( 'Y-m-d 10:00:00', time() + WEEK_IN_SECONDS ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$start = gmdate( 'Y-m-d H:i:s', $base + $i * DAY_IN_SECONDS );
			$ids[] = self::factory()->post->create(
				array(
					'post_type'   => PostTypes::EVENT,
					'post_status' => 'publish',
					'post_title'  => 'Event ' . ( $i + 1 ),
					'meta_input'  => array(
						'_datelark_start'    => $start,
						'_datelark_end'      => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC +1 hour' ) ),
						'_datelark_timezone' => 'UTC',
					),
				)
			);
		}
		return $ids;
	}

	/**
	 * Renders the block.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function render( array $attributes ): string {
		return do_blocks( '<!-- wp:datelark/upcoming-list ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	public function test_lists_page_through_events(): void {
		$this->events();
		$attributes = array(
			'count'  => 2,
			'listId' => 'abc',
		);

		$first = $this->render( $attributes );
		$this->assertSame( 2, substr_count( $first, '<li class="datelark-list__item' ) );
		$this->assertStringContainsString( 'Event 1', $first );
		$this->assertStringContainsString( 'datelark_list_abc=2', $first );
		$this->assertStringNotContainsString( 'datelark-list__prev', $first );

		$_GET['datelark_list_abc'] = '3';
		$last                      = $this->render( $attributes );
		$this->assertStringContainsString( 'Event 5', $last );
		$this->assertStringNotContainsString( 'Event 4', $last );
		$this->assertStringContainsString( 'datelark_list_abc=2', $last, 'Back to page 2.' );
		$this->assertStringNotContainsString( 'datelark-list__next', $last );
	}

	public function test_each_list_reads_its_own_page(): void {
		$this->events();
		$_GET['datelark_list_other'] = '2';
		$html                        = $this->render(
			array(
				'count'  => 2,
				'listId' => 'abc',
			)
		);
		$this->assertStringContainsString( 'Event 1', $html );
	}

	public function test_page_numbers_are_capped(): void {
		$_GET['datelark_list'] = '999999';
		$this->assertSame( Blocks::MAX_LIST_PAGES, Blocks::list_page( 'datelark_list' ) );
		$_GET['datelark_list'] = '-3';
		$this->assertSame( 1, Blocks::list_page( 'datelark_list' ) );
		$this->assertSame( 'datelark_list_abc', Blocks::list_page_var( 'A b"c' ) );
	}

	public function test_options_show_images_venues_and_the_all_events_link(): void {
		$ids   = $this->events();
		$venue = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Town Hall',
			)
		);
		update_post_meta( $ids[0], '_datelark_venue_id', $venue );
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.png', $ids[0] );
		set_post_thumbnail( $ids[0], $image );

		$plain = $this->render( array( 'count' => 1 ) );
		$this->assertStringContainsString( 'Town Hall', $plain );
		$this->assertStringNotContainsString( '<img', $plain );
		$this->assertStringNotContainsString( 'datelark-list__all', $plain );

		$full = $this->render(
			array(
				'count'       => 1,
				'showImage'   => true,
				'showVenue'   => false,
				'showAllLink' => true,
			)
		);
		$this->assertStringContainsString( '<img', $full );
		$this->assertStringContainsString( 'alt=""', $full );
		$this->assertStringNotContainsString( 'Town Hall', $full );
		$this->assertStringContainsString( 'href="' . home_url( '/events/' ) . '"', $full );
	}

	public function test_cancelled_events_are_marked_in_every_layout(): void {
		$ids = $this->events();
		update_post_meta( $ids[1], '_datelark_status', 'cancelled' );
		update_post_meta( $ids[2], '_datelark_status', 'postponed' );

		foreach ( array( 'list', 'compact', 'summary' ) as $layout ) {
			$html = $this->render( array( 'layout' => $layout ) );
			$this->assertSame( 1, substr_count( $html, 'is-cancelled' ), $layout );
			$this->assertMatchesRegularExpression( '#<li class="[^"]*is-cancelled[^"]*">(?:(?!</li>).)*<span class="datelark-month__flag">Cancelled</span>(?:(?!</li>).)*Event 2#s', $html, $layout );
		}
	}

	public function test_every_status_is_labelled_and_only_cancelled_is_crossed_out(): void {
		$ids   = $this->events();
		$words = array(
			'cancelled'    => 'Cancelled',
			'postponed'    => 'Postponed',
			'moved_online' => 'Moved online',
			'sold_out'     => 'Sold out',
		);
		foreach ( array_keys( $words ) as $i => $status ) {
			update_post_meta( $ids[ $i ], '_datelark_status', $status );
		}
		foreach ( array( 'list', 'compact', 'summary' ) as $layout ) {
			$html = $this->render( array( 'layout' => $layout ) );
			foreach ( $words as $word ) {
				$this->assertStringContainsString( '<span class="datelark-month__flag">' . $word . '</span>', $html, $layout );
			}
			$this->assertSame( 4, substr_count( $html, 'datelark-month__flag' ), $layout );
			$this->assertSame( 1, substr_count( $html, 'is-cancelled' ), $layout );
		}
	}

	/**
	 * Gives an event new dates.
	 *
	 * @param int                  $id    Event ID.
	 * @param string               $start Local start.
	 * @param string               $end   Local end.
	 * @param array<string, mixed> $meta  More meta.
	 */
	private function move( int $id, string $start, string $end, array $meta = array() ): void {
		wp_update_post(
			array(
				'ID'         => $id,
				'meta_input' => $meta + array(
					'_datelark_start' => $start,
					'_datelark_end'   => $end,
				),
			)
		);
	}

	/**
	 * The text of the first event's date and time.
	 *
	 * @param string $layout Layout.
	 */
	private function when( string $layout ): string {
		$html = $this->render( array( 'layout' => $layout ) );
		$this->assertSame( 1, preg_match( '#<(time|span|div) class="datelark-list__when"[^>]*>(.*?)</\1>\s*<a class="datelark-list__title"#s', $html, $match ) );
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[2] ) ) );
	}

	public function test_events_over_several_days_show_the_first_and_last_day(): void {
		update_option( 'date_format', 'j F Y' );
		update_option( 'time_format', 'H:i' );
		$id   = $this->events()[0];
		$year = (int) gmdate( 'Y' ) + 1;
		foreach ( $this->others( $id ) as $other ) {
			wp_delete_post( $other, true );
		}
		foreach ( array( 'list', 'compact' ) as $layout ) {
			$this->move( $id, "$year-06-05 18:00:00", "$year-06-07 12:00:00" );
			$this->assertSame( "5 June $year, 18:00 to 7 June $year, 12:00", $this->when( $layout ) );

			$this->move( $id, "$year-06-05 18:00:00", "$year-06-07 12:00:00", array( '_datelark_timezone' => 'America/New_York' ) );
			$this->assertSame( "5 June $year, 18:00 to 7 June $year, 12:00 (America/New York)", $this->when( $layout ) );

			$this->move( $id, "$year-06-05 00:00:00", "$year-06-07 23:59:59", array( '_datelark_all_day' => '1' ) );
			$this->assertSame( "5 June $year to 7 June $year All day", $this->when( $layout ) );

			// One day, also when it ends at midnight, looks as it did.
			$this->move(
				$id,
				"$year-06-05 20:00:00",
				"$year-06-06 00:00:00",
				array(
					'_datelark_all_day'  => '',
					'_datelark_timezone' => 'UTC',
				)
			);
			$this->assertSame( "5 June $year 20:00 – 00:00", $this->when( $layout ) );
			$this->assertStringContainsString( '<time class="datelark-list__when" datetime="' . $year . '-06-05T20:00:00">', $this->render( array( 'layout' => $layout ) ) );
		}
	}

	/**
	 * Every event but one.
	 *
	 * @param int $id Event to leave out.
	 * @return int[]
	 */
	private function others( int $id ): array {
		return get_posts(
			array(
				'post_type'   => PostTypes::EVENT,
				'fields'      => 'ids',
				'numberposts' => -1,
				'exclude'     => array( $id ),
			)
		);
	}

	public function test_another_time_zone_is_named_after_the_time(): void {
		$ids = $this->events();
		update_post_meta( $ids[0], '_datelark_timezone', 'America/New_York' );
		wp_update_post( array( 'ID' => $ids[0] ) );
		foreach ( array( 'list', 'compact', 'summary' ) as $layout ) {
			$this->assertSame( 1, substr_count( $this->render( array( 'layout' => $layout ) ), '(America/New York)' ), $layout );
		}
		update_post_meta( $ids[0], '_datelark_all_day', '1' );
		wp_update_post( array( 'ID' => $ids[0] ) );
		foreach ( array( 'list', 'compact', 'summary' ) as $layout ) {
			$this->assertStringNotContainsString( 'New York', $this->render( array( 'layout' => $layout ) ), $layout );
		}
	}

	public function test_protected_events_are_left_out(): void {
		$ids = $this->events();
		wp_update_post(
			array(
				'ID'            => $ids[0],
				'post_password' => 'secret',
			)
		);
		$html = $this->render( array( 'count' => 5 ) );
		$this->assertStringNotContainsString( 'Event 1', $html );
		$this->assertStringContainsString( 'Event 2', $html );
	}

	public function test_more_events_do_not_mean_more_queries(): void {
		$ids   = $this->events();
		$venue = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Hall',
			)
		);
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_datelark_venue_id', $venue );
		}
		$count = function ( int $events ): int {
			global $wpdb;
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->render( array( 'count' => $events ) );
			return $wpdb->num_queries - $before;
		};
		$this->assertLessThanOrEqual( $count( 1 ) + 2, $count( 5 ) );
	}

	public function test_empty_list_says_so(): void {
		$this->assertStringContainsString( 'No upcoming events.', $this->render( array() ) );
	}

	public function test_an_event_without_an_end_shows_one_time(): void {
		$id  = $this->events()[0];
		$day = gmdate( 'Y-m-d', time() + WEEK_IN_SECONDS );
		foreach ( $this->others( $id ) as $other ) {
			wp_delete_post( $other, true );
		}
		update_option( 'time_format', 'H:i' );
		foreach ( array( 'list', 'compact' ) as $layout ) {
			$this->move( $id, "$day 19:00:00", "$day 19:00:00", array( '_datelark_timezone' => 'UTC' ) );
			$html = $this->render( array( 'layout' => $layout ) );
			$this->assertStringContainsString( '19:00', $html );
			$this->assertStringNotContainsString( '–', $html );

			$this->move( $id, "$day 19:00:00", "$day 19:00:00", array( '_datelark_timezone' => 'America/New_York' ) );
			$this->assertStringContainsString( '19:00 (America/New York)', $this->render( array( 'layout' => $layout ) ) );
		}
	}

	/**
	 * Rewrites an event's text.
	 *
	 * @param int    $id      Event.
	 * @param string $content Description.
	 * @param string $excerpt Excerpt.
	 */
	private function write( int $id, string $content, string $excerpt = '' ): void {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => $content,
					'post_excerpt' => $excerpt,
				)
			)
		);
	}

	public function test_the_list_shows_the_start_of_the_description(): void {
		$id    = $this->events()[0];
		$one   = array( 'count' => 1 );
		$words = 'w' . implode( ' w', range( 1, 40 ) );

		$this->write( $id, '' );
		$this->assertStringNotContainsString( 'datelark-list__excerpt', $this->render( $one ), 'Nothing to show.' );

		$this->write( $id, '<!-- wp:paragraph --><p>Bring a &amp; <b>friend</b>.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>' . $words . '</p><!-- /wp:paragraph -->' );
		$html = $this->render( $one );
		$this->assertStringContainsString( '<div class="datelark-list__excerpt"><p>Bring a &amp; friend. w1 ', $html );
		$this->assertStringContainsString( ' w26…</p>', $html, 'Thirty words.' );

		$this->write( $id, "<p>One</p><p>Two</p>Three<br>Four\nFive &lt;script&gt;x&lt;/script&gt;" );
		$html = $this->render( $one );
		$this->assertStringContainsString( '<p>One Two Three Four Five ', $html );
		$this->assertStringNotContainsString( '<script>x', $html );

		$this->write( $id, 'Long description.', 'Typed by hand.' );
		$html = $this->render( $one );
		$this->assertStringContainsString( 'Typed by hand.', $html );
		$this->assertStringNotContainsString( 'Long description.', $html );

		$this->write( $id, 'Long description.' );
		$this->assertStringNotContainsString( 'Long description.', $this->render( $one + array( 'showExcerpt' => false ) ) );
		$this->assertStringNotContainsString( 'Long description.', $this->render( $one + array( 'layout' => 'compact' ) ) );
		$this->assertStringNotContainsString( 'Long description.', do_shortcode( '[datelark_events number="1" excerpt="no"]' ) );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'letmein',
			)
		);
		$this->assertStringNotContainsString( 'Long description.', $this->render( $one ) );
	}

	public function test_a_list_inside_a_description_does_not_run(): void {
		$id = $this->events()[0];
		$this->write( $id, 'Hello [datelark_events] <!-- wp:datelark/upcoming-list /--> there.' );
		$html = $this->render( array( 'count' => 1 ) );
		$this->assertStringContainsString( '<p>Hello there.</p>', $html );
		$this->assertSame( 1, substr_count( $html, 'wp-block-datelark-upcoming-list' ) );
	}

	/**
	 * A published event.
	 *
	 * @param string $title Title.
	 * @param int    $start Start, as a UTC timestamp.
	 * @param int    $end   End, as a UTC timestamp.
	 */
	private function event( string $title, int $start, int $end ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array(
					'_datelark_start'    => gmdate( 'Y-m-d H:i:s', $start ),
					'_datelark_end'      => gmdate( 'Y-m-d H:i:s', $end ),
					'_datelark_timezone' => 'UTC',
				),
			)
		);
	}

	public function test_day_numbers_come_with_a_heading_for_each_month(): void {
		$first  = strtotime( gmdate( 'Y-m-01 10:00:00', strtotime( gmdate( 'Y-m-01' ) . ' +2 months' ) ) );
		$second = strtotime( gmdate( 'Y-m-05 10:00:00', $first + 32 * DAY_IN_SECONDS ) );
		$this->event( 'One', $first, $first + HOUR_IN_SECONDS );
		$this->event( 'Two', $first + DAY_IN_SECONDS, $first + DAY_IN_SECONDS );
		$this->event( 'Three', $second, $second + HOUR_IN_SECONDS );

		$plain = $this->render( array() );
		$this->assertStringNotContainsString( 'datelark-list__marker', $plain, 'Off by default.' );
		$this->assertStringNotContainsString( 'datelark-list__day', $plain );
		$this->assertSame( 1, substr_count( $plain, '<ul class="datelark-list__items">' ) );

		$html = $this->render( array( 'showDayNumbers' => true ) );
		preg_match_all( '#<h2 class="datelark-list__day">([^<]+)</h2>#', $html, $headings );
		$this->assertSame( array( gmdate( 'F Y', $first ), gmdate( 'F Y', $second ) ), $headings[1] );
		$this->assertSame( 2, substr_count( $html, '<ul class="datelark-list__items">' ) );
		$this->assertSame( 3, substr_count( $html, '<li class="datelark-list__item has-marker' ) );
		$this->assertStringContainsString( '<span class="datelark-list__marker" aria-hidden="true">' . gmdate( 'D', $first ) . '<b>1</b></span>', $html );
		$this->assertStringContainsString( gmdate( 'D', $second ) . '<b>5</b></span>', $html );
		$this->assertStringContainsString( gmdate( 'F j, Y', $second ), $html, 'The full date stays.' );

		foreach ( array( 'compact', 'summary' ) as $layout ) {
			$other = $this->render(
				array(
					'layout'         => $layout,
					'showDayNumbers' => true,
				)
			);
			$this->assertStringNotContainsString( 'datelark-list__marker', $other );
		}
		$this->assertStringContainsString( 'datelark-list__marker', do_shortcode( '[datelark_events day_numbers="yes"]' ) );
	}

	public function test_an_event_under_way_goes_under_this_month(): void {
		$this->event( 'Exhibition', time() - 40 * DAY_IN_SECONDS, time() + 40 * DAY_IN_SECONDS );
		$html = $this->render( array( 'showDayNumbers' => true ) );
		$this->assertStringContainsString( '<h2 class="datelark-list__day">' . wp_date( 'F Y' ) . '</h2>', $html );
		$this->assertStringContainsString( wp_date( 'D' ) . '<b>' . wp_date( 'j' ) . '</b>', $html );
	}

	public function test_a_list_without_events_has_no_month_heading(): void {
		$html = $this->render( array( 'showDayNumbers' => true ) );
		$this->assertStringContainsString( 'No upcoming events.', $html );
		$this->assertStringNotContainsString( 'datelark-list__day', $html );
	}

	public function test_months_stay_in_order_across_time_zones(): void {
		$row = static fn( string $start, string $end ): object => (object) array(
			'all_day'     => 0,
			'start_local' => $start,
			'end_local'   => $end,
		);
		// The first one starts earlier in UTC, but on a later day where it is.
		$auckland = $row( '2027-02-01 08:00:00', '2027-02-01 09:00:00' );
		$new_york = $row( '2027-01-31 20:00:00', '2027-01-31 21:00:00' );
		$this->assertSame(
			array(
				'2027-01' => array( $new_york ),
				'2027-02' => array( $auckland ),
			),
			SummaryView::months( array( $auckland, $new_york ), '2027-01-20' )
		);

		$fair = $row( '2027-01-30 10:00:00', '2027-02-02 12:00:00' );
		$this->assertSame( '2027-01-30', SummaryView::listed_day( $fair, '2027-01-20' ) );
		$this->assertSame( '2027-02-01', SummaryView::listed_day( $fair, '2027-02-01' ) );
		$this->assertSame( '2027-01-31', SummaryView::listed_day( $new_york, '2027-02-01' ), 'Today here can already be over there.' );
	}
}
