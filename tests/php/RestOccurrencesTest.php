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
class RestOccurrencesTest extends \WP_UnitTestCase {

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
}
