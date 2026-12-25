<?php
/**
 * Event series tests: groups of different events, their pages, lists, feeds
 * and links.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Details;
use Datelark\Feed;
use Datelark\Fields;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Series;
use Datelark\Subscribe;
use Datelark\Templates;

/**
 * Checks the datelark_event_series taxonomy everywhere it shows.
 */
class EventSeriesTest extends TestCase {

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
	 * An event series.
	 *
	 * @param string $name        Name.
	 * @param string $slug        Slug.
	 * @param string $description Description.
	 */
	private function group( string $name, string $slug, string $description = '' ): int {
		return self::factory()->term->create(
			array(
				'taxonomy'    => PostTypes::EVENT_SERIES,
				'name'        => $name,
				'slug'        => $slug,
				'description' => $description,
			)
		);
	}

	/**
	 * A published event of one hour.
	 *
	 * @param string $title  Title.
	 * @param string $start  Local start.
	 * @param int[]  $groups Event series.
	 * @param string $rule   Repeat rule.
	 */
	private function event( string $title, string $start, array $groups = array(), string $rule = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array(
					'_datelark_start'    => $start,
					'_datelark_end'      => gmdate( 'Y-m-d H:i:s', (int) strtotime( $start . ' UTC +1 hour' ) ),
					'_datelark_timezone' => 'UTC',
					'_datelark_rrule'    => $rule,
				),
			)
		);
		if ( $groups ) {
			wp_set_object_terms( $id, $groups, PostTypes::EVENT_SERIES );
		}
		return $id;
	}

	/**
	 * Renders the Upcoming Events block.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function upcoming( array $attributes ): string {
		return do_blocks( '<!-- wp:datelark/upcoming-list ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	/**
	 * Whether each text comes after the one before it.
	 *
	 * @param string[] $texts Texts in the expected order.
	 * @param string   $html  HTML.
	 */
	private function assert_in_order( array $texts, string $html ): void {
		$at = -1;
		foreach ( $texts as $text ) {
			$next = strpos( $html, $text, $at + 1 );
			$this->assertNotFalse( $next, $text );
			$at = $next;
		}
	}

	public function test_the_taxonomy_is_public_in_rest_and_flat(): void {
		$tax = get_taxonomy( PostTypes::EVENT_SERIES );
		$this->assertTrue( is_object_in_taxonomy( PostTypes::EVENT, PostTypes::EVENT_SERIES ) );
		$this->assertTrue( $tax->public );
		$this->assertTrue( $tax->show_in_rest );
		$this->assertTrue( $tax->show_admin_column );
		$this->assertFalse( $tax->hierarchical );
		$this->assertLessThanOrEqual( 32, strlen( PostTypes::EVENT_SERIES ) );
	}

	/**
	 * Permalink structures a site can have.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_structures(): array {
		return array(
			'plain'         => array( '' ),
			'post name'     => array( '/%postname%/' ),
			'day and name'  => array( '/%year%/%monthnum%/%day%/%postname%/' ),
			'with a front'  => array( '/blog/%postname%/' ),
			'category base' => array( '/%category%/%postname%/' ),
		);
	}

	/**
	 * @dataProvider data_structures
	 * @param string $structure Permalink structure.
	 */
	public function test_series_addresses_open_with_every_permalink_style( string $structure ): void {
		$this->use_permalinks( $structure );
		$group = $this->group( 'Jazz week', 'jazz-week' );
		$next  = $this->event( 'Late set', '2027-03-01 20:00:00', array( $group ) );
		$old   = $this->event( 'First set', '2027-01-05 20:00:00', array( $group ) );
		$this->event( 'Bake sale', '2027-03-02 10:00:00' );

		$link = get_term_link( $group );
		$this->assertIsString( $link );
		if ( '' !== $structure ) {
			$this->assertStringEndsWith( '/event-series/jazz-week/', $link );
			$this->assertStringNotContainsString( '/blog/', $link );
		}
		foreach ( array(
			array( $link, $next, false ),
			array( Permalinks::past_url( $group ), $old, true ),
		) as list( $url, $id, $past ) ) {
			$this->go_to( $url );
			$this->assertTrue( is_tax( PostTypes::EVENT_SERIES, $group ), $url );
			$this->assertFalse( is_404(), $url );
			$this->assertSame( $past, Templates::is_past_list(), $url );
			$this->assertSame( array( $id ), array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ), $url );
		}
		$this->assertStringNotContainsString( '&amp;', Feed::url( $group ) );
		$this->go_to( Feed::url( $group ) );
		$this->assertTrue( is_feed( Feed::NAME ) );
		$this->assertTrue( is_tax( PostTypes::EVENT_SERIES, $group ) );
	}

	public function test_the_series_page_lists_every_date_of_the_series_only(): void {
		$group = $this->group( 'Winter course', 'winter-course' );
		$this->event( 'Weekly class', '2027-02-11 18:00:00', array( $group ), 'FREQ=WEEKLY;COUNT=3' );
		$this->event( 'Closing party', '2027-02-20 18:00:00', array( $group ) );
		$this->event( 'Bake sale', '2027-02-12 18:00:00' );

		$this->go_to( get_term_link( $group ) );
		$html = $this->upcoming( array( 'followSeriesPage' => true ) );
		$this->assertSame( 3, substr_count( $html, 'Weekly class' ) );
		$this->assert_in_order( array( 'Weekly class', 'Weekly class', 'Closing party', 'Weekly class' ), $html );
		$this->assertStringNotContainsString( 'Bake sale', $html );
		$this->assertStringContainsString( '/event-series/winter-course/feed/', $html );
	}

	public function test_the_series_page_pages_with_its_own_argument(): void {
		$group = $this->group( 'Course', 'course' );
		$this->event( 'Lesson', '2027-02-11 18:00:00', array( $group ), 'FREQ=DAILY;COUNT=5' );
		$block = array(
			'followSeriesPage' => true,
			'count'            => 2,
			'listId'           => 'series',
		);
		$this->go_to( get_term_link( $group ) );
		$html = $this->upcoming( $block );
		$this->assertSame( 2, preg_match_all( '/>\s*Lesson\s*</', $html ) );
		$this->assertStringContainsString( 'datelark_list_series=2', $html );

		$_GET['datelark_list_series'] = '3';
		$html                         = $this->upcoming( $block );
		$this->assertSame( 1, preg_match_all( '/>\s*Lesson\s*</', $html ) );
		$this->assertStringContainsString( '2027-02-15', $html );
	}

	public function test_the_past_page_lists_past_dates_latest_first(): void {
		$group = $this->group( 'Course', 'course' );
		$this->event( 'Lesson', '2027-01-20 18:00:00', array( $group ), 'FREQ=WEEKLY;COUNT=6' );
		$this->go_to( Permalinks::past_url( $group ) );
		foreach ( array( array(), array( 'showDayNumbers' => true ), array( 'layout' => 'summary' ) ) as $look ) {
			$html = $this->upcoming( array( 'followSeriesPage' => true ) + $look );
			$this->assert_in_order( array( '2027-02-03', '2027-01-27', '2027-01-20' ), $html );
			$this->assertStringNotContainsString( '2027-02-10', $html );
			$this->assertStringNotContainsString( '2027-02-17', $html );
		}

		$html = $this->upcoming(
			array(
				'followSeriesPage' => true,
				'count'            => 1,
			)
		);
		$this->assertStringContainsString( 'Earlier events', $html );
	}

	public function test_an_empty_series_has_a_page_that_says_so(): void {
		$group = $this->group( 'Next season', 'next-season' );
		$this->go_to( get_term_link( $group ) );
		$this->assertFalse( is_404() );
		$this->assertStringContainsString( 'No upcoming events.', $this->upcoming( array( 'followSeriesPage' => true ) ) );
		$this->go_to( Permalinks::past_url( $group ) );
		$this->assertFalse( is_404() );
		$this->assertStringContainsString( 'No past events.', $this->upcoming( array( 'followSeriesPage' => true ) ) );
	}

	public function test_following_the_page_changes_nothing_anywhere_else(): void {
		$group = $this->group( 'Course', 'course' );
		$this->event( 'Lesson', '2027-02-11 18:00:00', array( $group ) );
		$this->event( 'Bake sale', '2027-02-12 18:00:00' );
		$this->go_to( home_url( '/events/past/' ) );
		$html = $this->upcoming( array( 'followSeriesPage' => true ) );
		$this->assert_in_order( array( 'Lesson', 'Bake sale' ), $html );
		// And a list that does not follow the page stays as it is on a series page.
		$this->go_to( Permalinks::past_url( $group ) );
		$this->assert_in_order( array( 'Lesson', 'Bake sale' ), $this->upcoming( array() ) );
	}

	public function test_a_list_can_show_chosen_series(): void {
		$one = $this->group( 'One', 'one' );
		$two = $this->group( 'Two', 'two' );
		$this->event( 'In both', '2027-02-11 18:00:00', array( $one, $two ) );
		$this->event( 'In two', '2027-02-12 18:00:00', array( $two ) );
		$this->event( 'In none', '2027-02-13 18:00:00' );

		$rows = Occurrences::between( '2027-02-01 00:00:00', '2027-03-01 00:00:00', array( 'event_series' => array( $one, $two ) ) );
		$this->assertCount( 2, $rows );

		$html = $this->upcoming( array( 'eventSeries' => array( $one, $two ) ) );
		$this->assertStringContainsString( 'In both', $html );
		$this->assertStringContainsString( 'In two', $html );
		$this->assertStringNotContainsString( 'In none', $html );

		$html = do_shortcode( '[datelark_events series="one"]' );
		$this->assertStringContainsString( 'In both', $html );
		$this->assertStringNotContainsString( 'In two', $html );
		$this->assertStringContainsString( 'In two', do_shortcode( '[datelark_events series="' . $two . '"]' ) );
		$html = do_shortcode( '[datelark_events series="no-such"]' );
		$this->assertStringContainsString( 'No upcoming events.', $html );
		$this->assertStringNotContainsString( 'feed/' . Feed::NAME, $html );
	}

	public function test_a_list_of_one_series_offers_its_feed(): void {
		$one = $this->group( 'One', 'one' );
		$two = $this->group( 'Two', 'two' );
		$cat = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY ) );
		$this->assertSame( $one, Subscribe::feed_term( array(), array( $one ) ) );
		$this->assertSame( $cat, Subscribe::feed_term( array( $cat ), array() ) );
		$this->assertSame( 0, Subscribe::feed_term( array(), array( $one, $two ) ) );
		$this->assertSame( 0, Subscribe::feed_term( array( $cat ), array( $one ) ) );
		$this->assertSame( 0, Subscribe::feed_term( array(), array( 999999 ) ) );
	}

	public function test_a_series_feed_has_its_events_and_name(): void {
		update_option( 'blogname', 'Town Hall' );
		$group = $this->group( 'Jazz week', 'jazz-week' );
		$this->event( 'Late set', '2027-02-20 19:00:00', array( $group ) );
		$this->event( 'Bake sale', '2027-02-21 10:00:00' );
		$feed = Feed::build( $group );
		$this->assertStringContainsString( 'SUMMARY:Late set', $feed );
		$this->assertStringNotContainsString( 'Bake sale', $feed );
		$this->assertStringContainsString( 'NAME:Town Hall: Jazz week', $feed );
	}

	public function test_renaming_a_series_refreshes_cached_answers(): void {
		$group = $this->group( 'Old name', 'group' );
		$this->event( 'Late set', '2027-02-20 19:00:00', array( $group ) );
		$before = (string) get_option( 'datelark_cache_version' );
		wp_update_term( $group, PostTypes::EVENT_SERIES, array( 'name' => 'New name' ) );
		$this->assertNotSame( $before, (string) get_option( 'datelark_cache_version' ) );
	}

	public function test_an_event_names_its_series_with_links(): void {
		$beta  = $this->group( 'Beta', 'beta' );
		$alpha = $this->group( 'Alpha & Co', 'alpha' );
		$id    = $this->event( 'Late set', '2027-02-20 19:00:00', array( $beta, $alpha ) );
		$html  = Details::html( $id );
		$this->assert_in_order( array( 'Part of', '/event-series/alpha/', 'Alpha &amp; Co</a>, <a', '/event-series/beta/' ), $html );
		$this->assertStringNotContainsString( 'Part of', Details::html( $this->event( 'Alone', '2027-02-20 19:00:00' ) ) );

		$values = Fields::values( $id );
		$this->assertSame( 'Alpha & Co, Beta', $values['event_series'] );
		$this->assertSame( get_term_link( $alpha ), $values['series_page'] );
	}

	public function test_a_copy_of_an_event_stays_in_the_series(): void {
		$group = $this->group( 'Course', 'course' );
		$id    = $this->event( 'Lesson', '2027-02-11 18:00:00', array( $group ), 'FREQ=WEEKLY;COUNT=3' );
		$copy  = Series::copy( $id, array(), 1 );
		$this->assertIsInt( $copy );
		$this->assertTrue( has_term( $group, PostTypes::EVENT_SERIES, $copy ) );
	}

	public function test_a_page_at_the_same_address_keeps_it(): void {
		$parent = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'event-series',
			)
		);
		$page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'jazz-week',
				'post_parent' => $parent,
			)
		);
		$group  = $this->group( 'Jazz week', 'jazz-week' );
		$this->event( 'Late set', '2027-01-20 19:00:00', array( $group ) );
		$this->go_to( home_url( '/event-series/jazz-week/' ) );
		$this->assertTrue( is_page( $page ) );
		$this->go_to( home_url( '/event-series/' ) );
		$this->assertTrue( is_page( $parent ) );
		// Its past events and feed have no page in the way.
		$this->go_to( home_url( '/event-series/jazz-week/past/' ) );
		$this->assertTrue( is_tax( PostTypes::EVENT_SERIES, $group ) );
		// A draft takes no address.
		wp_update_post(
			array(
				'ID'          => $page,
				'post_status' => 'draft',
			)
		);
		$this->go_to( home_url( '/event-series/jazz-week/' ) );
		$this->assertTrue( is_tax( PostTypes::EVENT_SERIES, $group ) );
	}

	public function test_rest_filters_by_series_and_names_them(): void {
		$group = $this->group( 'Jazz &amp; blues', 'jazz-blues' );
		$this->event( 'Late set', '2027-02-20 19:00:00', array( $group ) );
		$this->event( 'Bake sale', '2027-02-21 10:00:00' );
		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_param( 'start', '2027-02-01' );
		$request->set_param( 'end', '2027-03-01' );
		$request->set_param( 'series', array( $group ) );
		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame(
			array(
				array(
					'id'   => $group,
					'name' => 'Jazz & blues',
					'slug' => 'jazz-blues',
				),
			),
			$data[0]['series']
		);
		$request->set_param( 'series', array() );
		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertCount( 2, $data );
		$this->assertSame( array(), $data[1]['series'] );
	}

	public function test_only_dates_that_are_over_come_latest_first_and_once(): void {
		$id   = $this->event( 'Lesson', '2027-01-20 18:00:00', array(), 'FREQ=WEEKLY;COUNT=6' );
		$args = array(
			'ended_by' => '2027-02-10 12:00:00',
			'limit'    => 10,
		);
		$days = static fn( array $rows ): array => array_map( static fn( $row ): string => substr( $row->start_local, 0, 10 ), $rows );
		$this->assertSame( array( '2027-02-03', '2027-01-27', '2027-01-20' ), $days( Occurrences::between( '2027-01-01 00:00:00', '2027-12-31 00:00:00', $args ) ) );
		$this->assertSame( array( '2027-02-03' ), $days( Occurrences::between( '2027-01-01 00:00:00', '2027-12-31 00:00:00', $args + array( 'once' => true ) ) ) );
		$this->assertGreaterThan( 0, $id );
	}

	public function test_the_block_template_shows_the_series(): void {
		$file = DATELARK_DIR . 'templates/taxonomy-datelark_event_series.html';
		$this->assertFileExists( $file );
		$html = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		foreach ( array( 'wp:query-title', 'wp:term-description', 'wp:datelark/list-switch', '"followSeriesPage":true' ) as $part ) {
			$this->assertStringContainsString( $part, $html );
		}
	}
}
