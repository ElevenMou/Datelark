<?php
/**
 * Events list screen tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\AdminList;
use Datelark\PostTypes;

/**
 * Checks the columns, the tabs and the date sort on the events list.
 */
class AdminListTest extends TestCase {

	/**
	 * Creates a published event that starts a number of days from now.
	 *
	 * @param string               $title Title.
	 * @param int                  $days  Days from now; negative for the past.
	 * @param array<string, mixed> $meta  Extra meta.
	 */
	private function event( string $title, int $days, array $meta = array() ): int {
		$start = gmdate( 'Y-m-d 10:00:00', time() + $days * DAY_IN_SECONDS );
		$end   = gmdate( 'Y-m-d 12:00:00', time() + $days * DAY_IN_SECONDS );
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array_merge(
					array(
						'_datelark_start'    => $start,
						'_datelark_end'      => $end,
						'_datelark_timezone' => 'UTC',
					),
					$meta
				),
			)
		);
	}

	/**
	 * Titles of events returned for a tab and order.
	 *
	 * @param array<string, mixed> $args Extra query args.
	 * @return string[]
	 */
	private function titles( array $args ): array {
		$query = new \WP_Query(
			array_merge(
				array(
					'post_type'      => PostTypes::EVENT,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
				),
				$args
			)
		);
		return wp_list_pluck( $query->posts, 'post_title' );
	}

	public function test_columns_are_added_after_the_title(): void {
		$columns = AdminList::columns(
			array(
				'cb'    => '',
				'title' => 'Title',
				'date'  => 'Date',
			)
		);
		$this->assertSame( array( 'cb', 'title', 'datelark_when', 'datelark_venue', 'datelark_status', 'date' ), array_keys( $columns ) );
		$this->assertSame( 'Published', $columns['date'] );
	}

	public function test_tabs_filter_upcoming_past_and_recurring(): void {
		$this->event( 'Future', 5 );
		$this->event( 'Past', -5 );
		$this->event( 'Weekly', 2, array( '_datelark_rrule' => 'FREQ=WEEKLY' ) );
		self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'No date',
			)
		);

		$upcoming = $this->titles( array( AdminList::VIEW_VAR => 'upcoming' ) );
		sort( $upcoming );
		$this->assertSame( array( 'Future', 'Weekly' ), $upcoming );
		$this->assertSame( array( 'Past' ), $this->titles( array( AdminList::VIEW_VAR => 'past' ) ) );
		$this->assertSame( array( 'Weekly' ), $this->titles( array( AdminList::VIEW_VAR => 'recurring' ) ) );
		$this->assertSame( 2, AdminList::count( 'upcoming' ) );
	}

	public function test_sorts_by_next_date_with_dateless_events_last(): void {
		$this->event( 'In ten days', 10 );
		$this->event( 'Tomorrow', 1 );
		$this->event( 'Last week', -7 );
		self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'No date',
			)
		);

		$this->assertSame(
			array( 'Last week', 'Tomorrow', 'In ten days', 'No date' ),
			$this->titles(
				array(
					'orderby' => AdminList::ORDER_DATE,
					'order'   => 'ASC',
				)
			)
		);
		$this->assertSame(
			array( 'Tomorrow', 'In ten days' ),
			$this->titles(
				array(
					AdminList::VIEW_VAR => 'upcoming',
					'orderby'           => AdminList::ORDER_DATE,
					'order'             => 'ASC',
				)
			)
		);
	}

	public function test_sorts_by_venue_name(): void {
		$zebra = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::VENUE,
				'post_title' => 'Zebra Hall',
			)
		);
		$apple = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::VENUE,
				'post_title' => 'Apple Room',
			)
		);
		$this->event( 'At Zebra', 1, array( '_datelark_venue_id' => $zebra ) );
		$this->event( 'At Apple', 2, array( '_datelark_venue_id' => $apple ) );
		$this->event( 'Nowhere', 3 );

		$this->assertSame(
			array( 'At Apple', 'At Zebra', 'Nowhere' ),
			$this->titles(
				array(
					'orderby' => AdminList::ORDER_VENUE,
					'order'   => 'ASC',
				)
			)
		);
	}

	public function test_cells_show_date_venue_and_status(): void {
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$venue = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::VENUE,
				'post_title' => 'Town Hall',
			)
		);
		$id    = $this->event(
			'Concert',
			3,
			array(
				'_datelark_venue_id'   => $venue,
				'_datelark_online_url' => 'https://example.com/live',
				'_datelark_status'     => 'cancelled',
			)
		);

		$this->assertStringContainsString( gmdate( 'Y-m-d', time() + 3 * DAY_IN_SECONDS ) . ' 10:00', AdminList::when_cell( $id ) );
		$this->assertStringContainsString( 'Town Hall', AdminList::venue_cell( $id ) );
		$this->assertStringContainsString( 'Online', AdminList::venue_cell( $id ) );

		ob_start();
		AdminList::render_column( 'datelark_status', $id );
		$this->assertSame( 'Cancelled', ob_get_clean() );

		$past = $this->event( 'Old', -3, array( '_datelark_rrule' => 'FREQ=DAILY;COUNT=1' ) );
		$this->assertStringContainsString( 'Ended', AdminList::when_cell( $past ) );
		$this->assertStringContainsString( 'Repeats', AdminList::when_cell( $past ) );
	}
}
