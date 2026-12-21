<?php
/**
 * Featured events: the setting, labels, filters and the admin list.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\AdminList;
use Datelark\Clock;
use Datelark\Details;
use Datelark\Featured;
use Datelark\PostTypes;

/**
 * Checks the featured mark.
 */
class FeaturedTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
		$_GET = array();
	}

	public function tear_down(): void {
		$_GET = array();
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * A published event in February 2027.
	 *
	 * @param string $title    Title.
	 * @param string $day      Y-m-d.
	 * @param bool   $featured Featured.
	 */
	private function event( string $title, string $day, bool $featured = false ): int {
		$meta = array(
			'_datelark_start'    => $day . ' 18:00:00',
			'_datelark_end'      => $day . ' 19:00:00',
			'_datelark_timezone' => 'UTC',
		);
		if ( $featured ) {
			$meta[ Featured::META ] = true;
		}
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta,
			)
		);
	}

	public function test_meta_is_a_boolean_in_rest_and_revisions(): void {
		$keys = get_registered_meta_keys( 'post', PostTypes::EVENT );
		$this->assertArrayHasKey( Featured::META, $keys );
		$this->assertSame( 'boolean', $keys[ Featured::META ]['type'] );
		$this->assertFalse( $keys[ Featured::META ]['default'] );
		$this->assertTrue( (bool) $keys[ Featured::META ]['show_in_rest'] );
		$this->assertTrue( $keys[ Featured::META ]['revisions_enabled'] );
	}

	public function test_saving_through_rest_marks_the_event(): void {
		$id = $this->event( 'Gala', '2027-02-20' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( Featured::is( $id ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $id );
		$request->set_body_params( array( 'meta' => array( Featured::META => true ) ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( Featured::is( $id ) );
		$this->assertTrue( $response->get_data()['meta'][ Featured::META ] );

		$request->set_body_params( array( 'meta' => array( Featured::META => false ) ) );
		rest_get_server()->dispatch( $request );
		$this->assertFalse( Featured::is( $id ) );
	}

	public function test_upcoming_list_labels_and_filters_featured_events(): void {
		$this->event( 'Plain talk', '2027-02-15' );
		$this->event( 'Big gala', '2027-02-20', true );

		$all = do_blocks( '<!-- wp:datelark/upcoming-list {"listId":"f"} /-->' );
		$this->assertStringContainsString( 'Plain talk', $all );
		$this->assertSame( 1, substr_count( $all, '<span class="datelark-featured">Featured</span>' ) );
		$this->assertSame( 1, substr_count( $all, 'is-featured' ) );

		$only = do_blocks( '<!-- wp:datelark/upcoming-list {"listId":"g","onlyFeatured":true} /-->' );
		$this->assertStringContainsString( 'Big gala', $only );
		$this->assertStringNotContainsString( 'Plain talk', $only );
	}

	public function test_month_grid_shows_a_star_and_the_list_a_label(): void {
		$this->event( 'Big gala', '2027-02-20', true );
		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"f"} /-->' );
		$this->assertMatchesRegularExpression( '#datelark-month__event[^"]*is-featured#', $html );
		$this->assertStringContainsString( '<span class="datelark-featured is-icon"><span aria-hidden="true">★</span><span class="screen-reader-text">Featured</span></span>', $html );

		$list = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"f","defaultView":"list"} /-->' );
		$this->assertStringContainsString( '<span class="datelark-featured">Featured</span>', $list );
	}

	public function test_event_page_details_show_the_label(): void {
		$id = $this->event( 'Big gala', '2027-02-20', true );
		$this->assertStringStartsWith( '<p class="datelark-details__featured"><span class="datelark-featured">Featured</span></p>', Details::html( $id ) );
		$this->assertStringNotContainsString( 'datelark-featured', Details::html( $this->event( 'Plain', '2027-02-21' ) ) );
	}

	public function test_rest_route_filters_and_reports_featured(): void {
		$this->event( 'Plain talk', '2027-02-15' );
		$gala    = $this->event( 'Big gala', '2027-02-20', true );
		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_query_params(
			array(
				'start'    => '2027-02-01',
				'end'      => '2027-03-01',
				'featured' => '1',
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( $gala, $data[0]['event_id'] );
		$this->assertTrue( $data[0]['featured'] );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );

		$request->set_query_params(
			array(
				'start' => '2027-02-01',
				'end'   => '2027-03-01',
			)
		);
		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertCount( 2, $data );
		$this->assertFalse( $data[0]['featured'] );
	}

	public function test_admin_list_shows_the_state_and_a_tab(): void {
		$this->assertArrayNotHasKey( 'datelark_featured', AdminList::views( array() ), 'No tab while nothing is featured.' );

		$gala  = $this->event( 'Big gala', '2027-02-20', true );
		$plain = $this->event( 'Plain talk', '2027-02-15' );
		$this->assertSame( array( 'datelark_featured' => 'Featured' ), Featured::post_states( array(), get_post( $gala ) ) );
		$this->assertSame( array(), Featured::post_states( array(), get_post( $plain ) ) );

		$views = AdminList::views( array() );
		$this->assertStringContainsString( 'Featured <span class="count">(1)</span>', $views['datelark_featured'] );

		$query = new \WP_Query(
			array(
				'post_type'         => PostTypes::EVENT,
				'post_status'       => 'publish',
				'posts_per_page'    => -1,
				AdminList::VIEW_VAR => 'featured',
			)
		);
		$this->assertSame( array( 'Big gala' ), wp_list_pluck( $query->posts, 'post_title' ) );
	}
}
