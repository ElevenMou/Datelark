<?php
/**
 * The upcoming events list block: pages, options and links.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Blocks;
use Datelark\PostTypes;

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
}
