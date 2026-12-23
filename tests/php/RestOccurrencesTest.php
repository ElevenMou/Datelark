<?php
/**
 * Occurrences REST route tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\PostTypes;

/**
 * Checks GET /datelark/v1/occurrences.
 */
class RestOccurrencesTest extends TestCase {

	private const ROUTE = '/datelark/v1/occurrences';

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
	}

	/**
	 * Runs a GET request against the route.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 */
	private function get( array $params ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Creates a published one-off event.
	 *
	 * @param string $start    Local start, Y-m-d H:i:s.
	 * @param string $end      Local end, Y-m-d H:i:s.
	 * @param string $timezone IANA time zone.
	 * @param string $status   Post status.
	 */
	private function make_event( string $start, string $end, string $timezone, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => $status,
				'post_title'  => 'Event ' . $start,
				'meta_input'  => array(
					'_datelark_start'    => $start,
					'_datelark_end'      => $end,
					'_datelark_timezone' => $timezone,
				),
			)
		);
	}

	public function test_route_is_registered(): void {
		$this->assertArrayHasKey( self::ROUTE, rest_get_server()->get_routes() );
	}

	public function test_start_and_end_are_required(): void {
		$this->assertSame( 400, $this->get( array() )->get_status() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_bad_dates(): array {
		return array(
			'words'           => array( 'yesterday' ),
			'garbage'         => array( 'not-a-date' ),
			'impossible date' => array( '2027-02-30' ),
			'with time'       => array( '2027-03-01 10:00' ),
		);
	}

	/**
	 * @dataProvider data_bad_dates
	 *
	 * @param string $bad Bad start date.
	 */
	public function test_bad_date_is_rejected( string $bad ): void {
		$response = $this->get(
			array(
				'start' => $bad,
				'end'   => '2027-04-01',
			)
		);
		$this->assertSame( 400, $response->get_status() );
	}

	public function test_returns_published_event_in_range_with_utc_times(): void {
		$event_id = $this->make_event( '2027-03-10 19:00:00', '2027-03-10 21:00:00', 'America/New_York' );

		$response = $this->get(
			array(
				'start' => '2027-03-01',
				'end'   => '2027-04-01',
			)
		);
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( $event_id, $data[0]['event_id'] );
		$this->assertSame( '2027-03-10 19:00:00', $data[0]['start_local'] );
		// New York is UTC-5 on 10 March 2027, before the 14 March daylight-saving change.
		$this->assertSame( '2027-03-11 00:00:00', $data[0]['start_utc'] );
		$this->assertSame( 'America/New_York', $data[0]['timezone'] );
	}

	public function test_daylight_saving_keeps_local_time(): void {
		// Europe/London moves to UTC+1 on 28 March 2027.
		$this->make_event( '2027-04-07 19:00:00', '2027-04-07 20:00:00', 'Europe/London' );

		$data = $this->get(
			array(
				'start' => '2027-04-01',
				'end'   => '2027-05-01',
			)
		)->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( '2027-04-07 19:00:00', $data[0]['start_local'] );
		$this->assertSame( '2027-04-07 18:00:00', $data[0]['start_utc'] );
	}

	public function test_skips_drafts_and_events_outside_range(): void {
		$this->make_event( '2027-03-10 10:00:00', '2027-03-10 11:00:00', 'UTC', 'draft' );
		$this->make_event( '2027-06-10 10:00:00', '2027-06-10 11:00:00', 'UTC' );

		$data = $this->get(
			array(
				'start' => '2027-03-01',
				'end'   => '2027-04-01',
			)
		)->get_data();

		$this->assertSame( array(), $data );
	}

	public function test_long_ranges_are_refused(): void {
		$response = $this->get(
			array(
				'start' => '2027-01-01',
				'end'   => '2027-06-01',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'datelark_range_too_long', $response->get_data()['code'] );
	}

	public function test_end_before_start_is_refused(): void {
		$response = $this->get(
			array(
				'start' => '2027-03-10',
				'end'   => '2027-03-01',
			)
		);
		$this->assertSame( 400, $response->get_status() );
	}

	public function test_rows_carry_categories_status_and_totals(): void {
		$term = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'name'     => 'Music',
			)
		);
		update_term_meta( $term, \Datelark\MonthView::COLOR_META, '#1e73be' );
		$id = $this->make_event( '2027-03-10 19:00:00', '2027-03-12 21:00:00', 'UTC' );
		update_post_meta( $id, '_datelark_status', 'cancelled' );
		wp_set_object_terms( $id, array( $term ), PostTypes::CATEGORY );
		$this->make_event( '2027-03-15 19:00:00', '2027-03-15 21:00:00', 'UTC' );
		$this->make_event( '2027-03-16 19:00:00', '2027-03-16 21:00:00', 'UTC', 'draft' );
		$this->make_event( '2027-03-17 19:00:00', '2027-03-17 21:00:00', 'UTC', 'private' );
		\Datelark\Occurrences::flush_cache();

		$response = $this->get(
			array(
				'start'    => '2027-03-01',
				'end'      => '2027-04-01',
				'per_page' => 1,
			)
		);
		$data     = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( '2', $response->get_headers()['X-WP-Total'] );
		$this->assertSame( '2', $response->get_headers()['X-WP-TotalPages'] );
		$this->assertTrue( $data[0]['multi_day'] );
		$this->assertSame( 'cancelled', $data[0]['status'] );
		$this->assertSame( '#1e73be', $data[0]['categories'][0]['color'] );
		$this->assertNull( $data[0]['venue'] );
	}

	public function test_every_status_is_returned_and_in_the_schema(): void {
		$id = $this->make_event( '2027-03-10 19:00:00', '2027-03-10 20:00:00', 'UTC' );
		$this->assertSame( \Datelark\Meta::STATUSES, \Datelark\Rest::occurrence_schema()['properties']['status']['enum'] );
		foreach ( array( 'postponed', 'moved_online', 'sold_out', 'cancelled', 'scheduled' ) as $status ) {
			update_post_meta( $id, '_datelark_status', $status );
			$data = $this->get(
				array(
					'start' => '2027-03-01',
					'end'   => '2027-04-01',
				)
			)->get_data();
			$this->assertSame( $status, $data[0]['status'] );
		}
		delete_post_meta( $id, '_datelark_status' );
		$this->assertSame( 'scheduled', \Datelark\Rest::prepare_occurrence( \Datelark\Occurrences::between( '2027-03-01 00:00:00', '2027-04-01 00:00:00' )[0] )['status'] );
	}

	public function test_route_describes_itself(): void {
		$options = rest_get_server()->get_route_options( self::ROUTE );
		$this->assertIsCallable( $options['schema'] );
		$schema = call_user_func( $options['schema'] );
		$this->assertSame( 'datelark-occurrence', $schema['title'] );
		$this->assertArrayHasKey( 'categories', $schema['properties'] );
	}
}
