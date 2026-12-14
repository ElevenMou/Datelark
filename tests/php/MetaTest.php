<?php
/**
 * Registered meta tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Meta;
use Datelark\PostTypes;

/**
 * Checks the event, venue and organizer fields and their cleaning rules.
 */
class MetaTest extends \WP_UnitTestCase {

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	protected static int $editor_id;

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	protected static int $subscriber_id;

	/**
	 * Creates the users once for the whole class.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		self::$editor_id     = $factory->user->create( array( 'role' => 'editor' ) );
		self::$subscriber_id = $factory->user->create( array( 'role' => 'subscriber' ) );
	}

	public function test_every_event_field_is_registered_for_rest(): void {
		$registered = get_registered_meta_keys( 'post', PostTypes::EVENT );
		foreach ( array_keys( Meta::event_fields() ) as $key ) {
			$this->assertArrayHasKey( $key, $registered, "{$key} is not registered." );
			$this->assertNotEmpty( $registered[ $key ]['show_in_rest'], "{$key} is not in REST." );
			$this->assertTrue( $registered[ $key ]['single'], "{$key} is not single." );
		}
	}

	public function test_venue_and_organizer_fields_are_registered(): void {
		$venue     = get_registered_meta_keys( 'post', PostTypes::VENUE );
		$organizer = get_registered_meta_keys( 'post', PostTypes::ORGANIZER );
		foreach ( array_keys( Meta::venue_fields() ) as $key ) {
			$this->assertArrayHasKey( $key, $venue );
		}
		foreach ( array_keys( Meta::organizer_fields() ) as $key ) {
			$this->assertArrayHasKey( $key, $organizer );
		}
	}

	public function test_editor_can_write_meta_through_rest(): void {
		wp_set_current_user( self::$editor_id );
		$event_id = self::factory()->post->create( array( 'post_type' => PostTypes::EVENT ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $event_id );
		$request->set_body_params(
			array(
				'meta' => array(
					'_datelark_start'    => '2027-03-10T19:00',
					'_datelark_timezone' => 'Africa/Casablanca',
					'_datelark_cost'     => '<b>10 EUR</b>',
				),
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '2027-03-10 19:00:00', get_post_meta( $event_id, '_datelark_start', true ) );
		$this->assertSame( 'Africa/Casablanca', get_post_meta( $event_id, '_datelark_timezone', true ) );
		$this->assertSame( '10 EUR', get_post_meta( $event_id, '_datelark_cost', true ) );
	}

	public function test_subscriber_cannot_write_meta_through_rest(): void {
		$event_id = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_author' => self::$editor_id,
			)
		);
		wp_set_current_user( self::$subscriber_id );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $event_id );
		$request->set_body_params( array( 'meta' => array( '_datelark_cost' => 'free' ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertContains( $response->get_status(), array( 401, 403 ) );
		$this->assertSame( '', get_post_meta( $event_id, '_datelark_cost', true ) );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public function data_datetimes(): array {
		return array(
			'stored format'      => array( '2027-03-10 19:00:00', '2027-03-10 19:00:00' ),
			'no seconds'         => array( '2027-03-10 19:00', '2027-03-10 19:00:00' ),
			'html input format'  => array( '2027-03-10T19:00', '2027-03-10 19:00:00' ),
			'with T and seconds' => array( '2027-03-10T19:00:30', '2027-03-10 19:00:30' ),
			'impossible date'    => array( '2027-02-30 10:00:00', '' ),
			'garbage'            => array( 'next tuesday', '' ),
			'not a string'       => array( array( '2027-03-10' ), '' ),
			'empty'              => array( '', '' ),
		);
	}

	/**
	 * @dataProvider data_datetimes
	 *
	 * @param mixed  $input    Raw value.
	 * @param string $expected Cleaned value.
	 */
	public function test_sanitize_datetime( $input, string $expected ): void {
		$this->assertSame( $expected, Meta::sanitize_datetime( $input ) );
	}

	public function test_sanitize_timezone_keeps_only_iana_names(): void {
		$this->assertSame( 'Europe/London', Meta::sanitize_timezone( ' Europe/London ' ) );
		$this->assertSame( '', Meta::sanitize_timezone( 'UTC+2' ) );
		$this->assertSame( '', Meta::sanitize_timezone( 'Mars/Olympus' ) );
	}

	public function test_sanitize_rrule_strips_prefix_and_bad_characters(): void {
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU,TH', Meta::sanitize_rrule( 'RRULE:freq=weekly;byday=tu,th' ) );
		$this->assertSame( 'FREQ=DAILY;COUNT=5', Meta::sanitize_rrule( 'FREQ=DAILY; COUNT=5<>' ) );
	}

	public function test_event_timezone_falls_back_to_site_timezone(): void {
		update_option( 'timezone_string', 'America/New_York' );
		$event_id = self::factory()->post->create( array( 'post_type' => PostTypes::EVENT ) );
		$this->assertSame( 'America/New_York', Meta::event_timezone( $event_id )->getName() );

		update_post_meta( $event_id, '_datelark_timezone', 'Europe/London' );
		$this->assertSame( 'Europe/London', Meta::event_timezone( $event_id )->getName() );
	}
}
