<?php
/**
 * Draft, private, scheduled and password-protected events never reach
 * public data: the feed, the occurrences endpoint, the month calendar and
 * the Google event data.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Feed;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Schema;
use Datelark\Visibility;

/**
 * Checks every public way out for hidden events.
 */
class VisibilityTest extends TestCase {

	/**
	 * Event IDs by kind.
	 *
	 * @var array<string, int>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		$_GET = array();
		wp_set_current_user( 0 );
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );

		$kinds = array(
			'public'    => array( 'post_status' => 'publish' ),
			'draft'     => array( 'post_status' => 'draft' ),
			'private'   => array( 'post_status' => 'private' ),
			'future'    => array(
				'post_status' => 'future',
				'post_date'   => '2099-01-01 00:00:00',
			),
			'protected' => array(
				'post_status'   => 'publish',
				'post_password' => 'secret',
			),
		);
		foreach ( $kinds as $kind => $fields ) {
			$this->ids[ $kind ] = self::factory()->post->create(
				$fields + array(
					'post_type'  => PostTypes::EVENT,
					'post_title' => 'Event ' . $kind,
					'meta_input' => array(
						'_datelark_start'    => '2027-02-15 18:00:00',
						'_datelark_end'      => '2027-02-15 20:00:00',
						'_datelark_timezone' => 'UTC',
					),
				)
			);
		}
	}

	public function tear_down(): void {
		$_GET = array();
		Clock::freeze( null );
		Permalinks::set_current( null );
		Schema::reset();
		parent::tear_down();
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_hidden(): array {
		return array(
			'draft'     => array( 'draft' ),
			'private'   => array( 'private' ),
			'scheduled' => array( 'future' ),
			'protected' => array( 'protected' ),
		);
	}

	public function test_only_the_published_event_is_public(): void {
		$this->assertSame( 'future', get_post_status( $this->ids['future'] ) );
		$this->assertTrue( Visibility::is_public( $this->ids['public'] ) );
		foreach ( array( 'draft', 'private', 'future', 'protected' ) as $kind ) {
			$this->assertFalse( Visibility::is_public( $this->ids[ $kind ] ), $kind );
		}
	}

	/**
	 * @dataProvider data_hidden
	 *
	 * @param string $kind Kind of hidden event.
	 */
	public function test_hidden_events_stay_out_of_the_feed( string $kind ): void {
		$feed = Feed::build();
		$this->assertStringContainsString( 'SUMMARY:Event public', $feed );
		$this->assertStringNotContainsString( 'Event ' . $kind, $feed );
		$this->assertStringNotContainsString( 'datelark-' . $this->ids[ $kind ] . '@', $feed );
	}

	/**
	 * @dataProvider data_hidden
	 *
	 * @param string $kind Kind of hidden event.
	 */
	public function test_hidden_events_stay_out_of_the_occurrences_endpoint( string $kind ): void {
		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_param( 'start', '2027-02-01' );
		$request->set_param( 'end', '2027-03-01' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$ids = wp_list_pluck( $response->get_data(), 'event_id' );
		$this->assertContains( $this->ids['public'], $ids );
		$this->assertNotContains( $this->ids[ $kind ], $ids );
		$this->assertSame( '1', (string) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * @dataProvider data_hidden
	 *
	 * @param string $kind Kind of hidden event.
	 */
	public function test_hidden_events_stay_out_of_the_month_calendar( string $kind ): void {
		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"vis","showSubscribe":false} /-->' );
		$this->assertStringContainsString( 'Event public', $html );
		$this->assertStringNotContainsString( 'Event ' . $kind, $html );
	}

	/**
	 * @dataProvider data_hidden
	 *
	 * @param string $kind Kind of hidden event.
	 */
	public function test_hidden_events_stay_out_of_the_upcoming_list( string $kind ): void {
		$html = do_blocks( '<!-- wp:datelark/upcoming-list {"count":10,"showSubscribe":false} /-->' );
		$this->assertStringContainsString( 'Event public', $html );
		$this->assertStringNotContainsString( 'Event ' . $kind, $html );
	}

	/**
	 * @dataProvider data_hidden
	 *
	 * @param string $kind Kind of hidden event.
	 */
	public function test_hidden_events_get_no_event_data( string $kind ): void {
		$row = (object) array(
			'start_utc'   => '2027-02-15 18:00:00',
			'end_utc'     => '2027-02-15 20:00:00',
			'start_local' => '2027-02-15 18:00:00',
			'end_local'   => '2027-02-15 20:00:00',
			'all_day'     => 0,
		);
		$this->assertNotNull( Schema::event( $this->ids['public'], $row ) );
		$this->assertNull( Schema::event( $this->ids[ $kind ], $row ) );
	}

	public function test_protected_event_page_prints_no_event_data_even_with_the_password(): void {
		$this->go_to( get_permalink( $this->ids['protected'] ) );
		$this->assertNull( Schema::current() );
		$this->assertSame( '', get_echo( array( Schema::class, 'print' ) ) );
	}

	public function test_public_event_page_prints_event_data(): void {
		$this->go_to( get_permalink( $this->ids['public'] ) );
		$out = get_echo( array( Schema::class, 'print' ) );
		$this->assertStringContainsString( 'type="application/ld+json"', $out );
		$this->assertStringContainsString( '"name":"Event public"', $out );
	}
}
