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
class MetaTest extends TestCase {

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

	public function test_status_and_online_link_are_registered(): void {
		$registered = get_registered_meta_keys( 'post', PostTypes::EVENT );
		$this->assertSame( 'scheduled', $registered['_datelark_status']['default'] );
		$this->assertSame( Meta::STATUSES, $registered['_datelark_status']['show_in_rest']['schema']['enum'] );
		$this->assertArrayHasKey( '_datelark_online_url', $registered );
	}

	public function test_sanitize_status_falls_back_to_scheduled(): void {
		$this->assertSame( 'cancelled', Meta::sanitize_status( 'cancelled' ) );
		$this->assertSame( 'moved_online', Meta::sanitize_status( 'MOVED_ONLINE' ) );
		$this->assertSame( 'scheduled', Meta::sanitize_status( 'party' ) );
		$this->assertSame( 'scheduled', Meta::sanitize_status( array() ) );
	}

	public function test_venue_and_organizer_ids_must_point_to_the_right_post_type(): void {
		$venue     = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE ) );
		$organizer = self::factory()->post->create( array( 'post_type' => PostTypes::ORGANIZER ) );
		$post      = self::factory()->post->create();

		$this->assertSame( $venue, Meta::sanitize_venue_id( (string) $venue ) );
		$this->assertSame( 0, Meta::sanitize_venue_id( $post ) );
		$this->assertSame( 0, Meta::sanitize_venue_id( 999999 ) );
		$this->assertSame( array( $organizer ), Meta::sanitize_organizer_ids( array( $organizer, $post, $organizer, 0 ) ) );
	}

	/**
	 * @return array<string, array{string, string, bool, bool}>
	 */
	public function data_ranges(): array {
		return array(
			'end after start'     => array( '2027-03-10 19:00:00', '2027-03-10 21:00:00', false, true ),
			'end equals start'    => array( '2027-03-10 19:00:00', '2027-03-10 19:00:00', false, true ),
			'end before start'    => array( '2027-03-10 19:00:00', '2027-03-10 18:00:00', false, false ),
			'all day, same day'   => array( '2027-03-10 10:00:00', '2027-03-10 08:00:00', true, true ),
			'all day, day before' => array( '2027-03-10 00:00:00', '2027-03-09 23:59:59', true, false ),
			'no end'              => array( '2027-03-10 19:00:00', '', false, true ),
			'no start'            => array( '', '2027-03-10 19:00:00', false, true ),
		);
	}

	/**
	 * @dataProvider data_ranges
	 *
	 * @param string $start    Start.
	 * @param string $end      End.
	 * @param bool   $all_day  All day.
	 * @param bool   $expected Valid.
	 */
	public function test_is_valid_range( string $start, string $end, bool $all_day, bool $expected ): void {
		$this->assertSame( $expected, Meta::is_valid_range( $start, $end, $all_day ) );
	}

	public function test_rest_refuses_an_end_before_the_start(): void {
		wp_set_current_user( self::$editor_id );
		$event_id = self::factory()->post->create( array( 'post_type' => PostTypes::EVENT ) );
		update_post_meta( $event_id, '_datelark_start', '2027-03-10 19:00:00' );

		// Only the end is sent: the saved start is used for the check.
		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $event_id );
		$request->set_body_params( array( 'meta' => array( '_datelark_end' => '2027-03-10 18:00' ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'datelark_end_before_start', $response->get_data()['code'] );
		$this->assertSame( '', get_post_meta( $event_id, '_datelark_end', true ) );
	}

	public function test_rest_refuses_an_unknown_status(): void {
		wp_set_current_user( self::$editor_id );
		$event_id = self::factory()->post->create( array( 'post_type' => PostTypes::EVENT ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $event_id );
		$request->set_body_params( array( 'meta' => array( '_datelark_status' => 'party' ) ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_rest_saves_every_new_field(): void {
		wp_set_current_user( self::$editor_id );
		$event_id  = self::factory()->post->create( array( 'post_type' => PostTypes::EVENT ) );
		$venue     = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE ) );
		$organizer = self::factory()->post->create( array( 'post_type' => PostTypes::ORGANIZER ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $event_id );
		$request->set_body_params(
			array(
				'meta' => array(
					'_datelark_start'         => '2027-03-10T19:00:00',
					'_datelark_end'           => '2027-03-10T21:00:00',
					'_datelark_venue_id'      => $venue,
					'_datelark_organizer_ids' => array( $organizer ),
					'_datelark_status'        => 'postponed',
					'_datelark_online_url'    => 'https://example.com/meet',
				),
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$meta = $response->get_data()['meta'];
		$this->assertSame( $venue, $meta['_datelark_venue_id'] );
		$this->assertSame( array( $organizer ), $meta['_datelark_organizer_ids'] );
		$this->assertSame( 'postponed', $meta['_datelark_status'] );
		$this->assertSame( 'https://example.com/meet', $meta['_datelark_online_url'] );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public function data_bad_contact_values(): array {
		return array(
			'venue website, no scheme'     => array( PostTypes::VENUE, '_datelark_website', 'example.com' ),
			'venue website, no slashes'    => array( PostTypes::VENUE, '_datelark_website', 'https:example.com' ),
			'venue website, no host'       => array( PostTypes::VENUE, '_datelark_website', 'https://' ),
			'venue website, space in host' => array( PostTypes::VENUE, '_datelark_website', 'https://exa mple.com' ),
			'venue website, script'        => array( PostTypes::VENUE, '_datelark_website', 'javascript:alert(1)' ),
			'organizer website, ftp'       => array( PostTypes::ORGANIZER, '_datelark_website', 'ftp://example.com' ),
			'organizer email, no domain'   => array( PostTypes::ORGANIZER, '_datelark_email', 'name' ),
			'organizer email, no dot'      => array( PostTypes::ORGANIZER, '_datelark_email', 'name@example' ),
			'organizer email, space'       => array( PostTypes::ORGANIZER, '_datelark_email', 'na me@example.com' ),
		);
	}

	/**
	 * @dataProvider data_bad_contact_values
	 *
	 * @param string $post_type Post type.
	 * @param string $key       Meta key.
	 * @param string $value     Bad value.
	 */
	public function test_rest_refuses_a_bad_website_or_email( string $post_type, string $key, string $value ): void {
		wp_set_current_user( self::$editor_id );
		$id = self::factory()->post->create( array( 'post_type' => $post_type ) );

		// Both an update and a create are refused.
		foreach ( array( '/' . $id, '' ) as $path ) {
			$request = new \WP_REST_Request( 'POST', '/wp/v2/' . $post_type . $path );
			$request->set_body_params(
				array(
					'title' => 'Bad contact',
					'meta'  => array( $key => $value ),
				)
			);
			$response = rest_get_server()->dispatch( $request );

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( '_datelark_email' === $key ? 'datelark_invalid_email' : 'datelark_invalid_website', $response->get_data()['code'] );
		}
		$this->assertSame( '', get_post_meta( $id, $key, true ) );
	}

	public function test_rest_saves_and_clears_contact_fields(): void {
		wp_set_current_user( self::$editor_id );
		$id = self::factory()->post->create( array( 'post_type' => PostTypes::ORGANIZER ) );

		foreach ( array( array( 'https://example.com/a', 'name@example.com' ), array( '', '' ) ) as list( $website, $email ) ) {
			$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::ORGANIZER . '/' . $id );
			$request->set_body_params(
				array(
					'meta' => array(
						'_datelark_website' => $website,
						'_datelark_email'   => $email,
					),
				)
			);
			$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
			$this->assertSame( $website, get_post_meta( $id, '_datelark_website', true ) );
			$this->assertSame( $email, get_post_meta( $id, '_datelark_email', true ) );
		}
	}

	/**
	 * Saves venue meta over the REST API.
	 *
	 * @param int                  $id   Venue; 0 for a new one.
	 * @param array<string, mixed> $meta Meta without the _datelark_ prefix.
	 */
	private function save_venue( int $id, array $meta ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::VENUE . ( $id ? '/' . $id : '' ) );
		$sent    = array();
		foreach ( $meta as $key => $value ) {
			$sent[ '_datelark_' . $key ] = $value;
		}
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'title' => 'City Hall',
					'meta'  => $sent,
				)
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	public function test_rest_saves_and_clears_a_map_position_as_a_pair(): void {
		wp_set_current_user( self::$editor_id );
		$id     = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE ) );
		$stored = static fn(): array => array( get_post_meta( $id, '_datelark_lat', true ), get_post_meta( $id, '_datelark_lng', true ) );

		foreach ( array(
			// Clearing what was never saved, in every way a client may say it.
			array( array( 'lat' => null, 'lng' => null, 'city' => 'Fes' ), 200, array( '', '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( array( 'lat' => 0, 'lng' => 0 ), 200, array( '', '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( array( 'lat' => 33.5931 ), 400, array( '', '' ) ),
			array( array( 'lat' => 33.5931, 'lng' => -7.6203 ), 200, array( '33.5931', '-7.6203' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( array( 'city' => 'Casablanca' ), 200, array( '33.5931', '-7.6203' ) ),
			// Half a position, or one off the globe, changes nothing.
			array( array( 'lng' => null ), 400, array( '33.5931', '-7.6203' ) ),
			array( array( 'lat' => 90.1, 'lng' => 5 ), 400, array( '33.5931', '-7.6203' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( array( 'lat' => 5, 'lng' => -180.1 ), 400, array( '33.5931', '-7.6203' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( array( 'lat' => 'north', 'lng' => 5 ), 400, array( '33.5931', '-7.6203' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			// One new number goes with the saved one.
			array( array( 'lat' => 0 ), 200, array( '0', '-7.6203' ) ),
			array( array( 'lat' => null, 'lng' => null ), 200, array( '', '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		) as $step => list( $meta, $status, $expected ) ) {
			$response = $this->save_venue( $id, $meta );
			$this->assertSame( $status, $response->get_status(), "Step {$step}: " . wp_json_encode( $response->get_data() ) );
			$this->assertSame( $expected, $stored(), "Step {$step}" );
		}
		$this->assertSame( 'Casablanca', get_post_meta( $id, '_datelark_city', true ) );
		$this->assertFalse( metadata_exists( 'post', $id, '_datelark_lat' ) );
	}

	public function test_rest_saves_other_fields_of_a_venue_with_a_broken_position(): void {
		wp_set_current_user( self::$editor_id );
		foreach ( array( array( '95', '10' ), array( '33.5', null ), array( null, null ) ) as list( $lat, $lng ) ) {
			$id = self::factory()->post->create( array( 'post_type' => PostTypes::VENUE ) );
			if ( null !== $lat ) {
				update_post_meta( $id, '_datelark_lat', $lat );
			}
			if ( null !== $lng ) {
				update_post_meta( $id, '_datelark_lng', $lng );
			}
			$get = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wp/v2/' . PostTypes::VENUE . '/' . $id ) )->get_data()['meta'];

			// The editor sends back all it was given.
			$response = $this->save_venue(
				$id,
				array(
					'lat'  => $get['_datelark_lat'],
					'lng'  => $get['_datelark_lng'],
					'city' => 'Fes',
				)
			);
			$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
			$this->assertSame( 'Fes', get_post_meta( $id, '_datelark_city', true ) );
			$this->assertSame( (string) $lat, get_post_meta( $id, '_datelark_lat', true ) );
			$this->assertSame( (string) $lng, get_post_meta( $id, '_datelark_lng', true ) );
		}
	}

	public function test_event_fields_are_kept_in_revisions(): void {
		$keys = wp_post_revision_meta_keys( PostTypes::EVENT );
		foreach ( array_keys( Meta::event_fields() ) as $key ) {
			$this->assertContains( $key, $keys, "{$key} is not revisioned." );
		}
	}

	public function test_restoring_a_revision_brings_back_the_dates(): void {
		$event_id    = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::EVENT,
				'meta_input' => array( '_datelark_start' => '2027-03-10 19:00:00' ),
			)
		);
		$revision_id = wp_save_post_revision( $event_id );
		$this->assertIsInt( $revision_id );

		update_post_meta( $event_id, '_datelark_start', '2027-04-01 10:00:00' );
		wp_restore_post_revision( $revision_id );

		$this->assertSame( '2027-03-10 19:00:00', get_post_meta( $event_id, '_datelark_start', true ) );
	}
}
