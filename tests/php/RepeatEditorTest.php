<?php
/**
 * Repeat editor tests: the rule list shared with JavaScript, the dates
 * preview, skipped dates, one-date edits and Duplicate.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Duplicate;
use Datelark\Installer;
use Datelark\Meta;
use Datelark\PostTypes;
use Datelark\RuleParser;
use Datelark\Series;

/**
 * Checks the server side of the Repeat section.
 */
class RepeatEditorTest extends TestCase {

	/**
	 * Editor user.
	 *
	 * @var int
	 */
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->editor );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * A published weekly series: Tuesdays at 19:00 from 5 January 2027, 10 times.
	 *
	 * @param array<string, mixed> $meta Extra meta.
	 */
	private function series( array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'Yoga',
				'post_author' => $this->editor,
				'meta_input'  => array_merge(
					array(
						'_datelark_start'    => '2027-01-05 19:00:00',
						'_datelark_end'      => '2027-01-05 20:00:00',
						'_datelark_timezone' => 'Europe/London',
						'_datelark_rrule'    => 'FREQ=WEEKLY;BYDAY=TU;COUNT=10',
					),
					$meta
				),
			)
		);
	}

	/**
	 * Local starts of an event's stored rows.
	 *
	 * @param int $event_id Event post ID.
	 * @return string[]
	 */
	private function starts( int $event_id ): array {
		global $wpdb;
		$table = Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col( $wpdb->prepare( "SELECT start_local FROM {$table} WHERE event_id = %d ORDER BY start_local", $event_id ) );
	}

	/**
	 * Sends a REST request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function rest( string $method, string $route, array $body = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * The rules in tests/fixtures/rules.json, also read by tests/js/rrule.test.js.
	 *
	 * @return array<string, mixed>
	 */
	private static function shared_rules(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test fixture.
		return json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/rules.json' ), true );
	}

	public function test_php_accepts_and_refuses_the_same_rules_as_javascript(): void {
		$rules = self::shared_rules();
		foreach ( $rules['accepted'] as $pair ) {
			$this->assertSame( $pair[1], RuleParser::normalize( $pair[0] ), $pair[0] );
		}
		foreach ( $rules['refused'] as $rule ) {
			$this->assertSame( '', RuleParser::normalize( $rule ), $rule );
		}
	}

	public function test_skipped_dates_are_cleaned(): void {
		$this->assertSame(
			array( '2027-01-12', '2027-02-02' ),
			Meta::sanitize_exdates( array( '2027-02-02', 'junk', '2027-01-12 19:00:00', '2027-01-12', '2027-02-30', 7 ) )
		);
	}

	public function test_preview_matches_a_save_and_writes_nothing(): void {
		$id    = $this->series();
		$saved = $this->starts( $id );

		$response = $this->rest(
			'POST',
			'/datelark/v1/preview',
			array(
				'post_id'  => $id,
				'start'    => '2027-01-05 19:00:00',
				'end'      => '2027-01-05 20:00:00',
				'timezone' => 'Europe/London',
				'rrule'    => 'FREQ=WEEKLY;BYDAY=TU;COUNT=10',
				'exdates'  => array( '2027-01-12' ),
				'limit'    => 50,
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$dates = wp_list_pluck( $response->get_data()['dates'], 'start_local' );
		$this->assertSame( array_values( array_diff( $saved, array( '2027-01-12 19:00:00' ) ) ), $dates );
		$this->assertFalse( $response->get_data()['has_more'] );
		$this->assertSame( $saved, $this->starts( $id ), 'The preview must not write rows.' );
		$this->assertEmpty( get_post_meta( $id, '_datelark_exdates', true ) );
	}

	public function test_preview_pages_and_marks_extra_dates(): void {
		$response = $this->rest(
			'POST',
			'/datelark/v1/preview',
			array(
				'start'  => '2027-01-05 19:00:00',
				'end'    => '2027-01-05 20:00:00',
				'rrule'  => 'FREQ=WEEKLY;BYDAY=TU;COUNT=10',
				'rdates' => array( '2027-01-07 19:00:00' ),
				'limit'  => 3,
			)
		);
		$data     = $response->get_data();
		$this->assertCount( 3, $data['dates'] );
		$this->assertTrue( $data['has_more'] );
		$this->assertTrue( $data['dates'][1]['extra'] );
		$this->assertSame( '2027-01-07 19:00:00', $data['dates'][1]['start_local'] );
	}

	public function test_preview_refuses_bad_rules_and_subscribers(): void {
		$bad = $this->rest(
			'POST',
			'/datelark/v1/preview',
			array(
				'start' => '2027-01-05 19:00:00',
				'rrule' => 'FREQ=HOURLY',
			)
		);
		$this->assertSame( 400, $bad->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$denied = $this->rest( 'POST', '/datelark/v1/preview', array( 'start' => '2027-01-05 19:00:00' ) );
		$this->assertSame( 403, $denied->get_status() );
	}

	public function test_detach_creates_a_draft_copy_and_the_series_keeps_the_date(): void {
		$id = $this->series();
		wp_set_object_terms( $id, array( 'Classes' ), PostTypes::CATEGORY );

		$response = $this->rest( 'POST', "/datelark/v1/events/{$id}/detach", array( 'date' => '2027-01-12' ) );
		$this->assertSame( 200, $response->get_status() );
		$edit = (int) $response->get_data()['id'];

		$this->assertSame( 'draft', get_post_status( $edit ) );
		$this->assertSame( 'Yoga', get_the_title( $edit ) );
		$this->assertSame( '2027-01-12 19:00:00', get_post_meta( $edit, '_datelark_start', true ) );
		$this->assertSame( '2027-01-12 20:00:00', get_post_meta( $edit, '_datelark_end', true ) );
		$this->assertSame( '', get_post_meta( $edit, '_datelark_rrule', true ) );
		$this->assertSame( $id, Series::series_of( $edit ) );
		$this->assertSame( array( 'Classes' ), wp_get_object_terms( $edit, PostTypes::CATEGORY, array( 'fields' => 'names' ) ) );
		$this->assertContains( '2027-01-12 19:00:00', $this->starts( $id ), 'A draft edit does not take the date yet.' );
	}

	public function test_publishing_the_edit_takes_the_date_and_trash_gives_it_back(): void {
		global $wpdb;
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );
		$this->assertIsInt( $edit );

		wp_update_post(
			array(
				'ID'          => $edit,
				'post_status' => 'publish',
				'post_title'  => 'Yoga in the park',
			)
		);
		$this->assertCount( 9, $this->starts( $id ) );
		$this->assertNotContains( '2027-01-12 19:00:00', $this->starts( $id ) );
		$this->assertSame( array( '2027-01-12 19:00:00' ), $this->starts( $edit ) );

		$table = Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT is_override, override_post_id FROM {$table} WHERE event_id = %d", $edit ) );
		$this->assertSame( '1', $row->is_override );
		$this->assertSame( (string) $id, $row->override_post_id );

		wp_trash_post( $edit );
		$this->assertCount( 10, $this->starts( $id ), 'Trashing the edit gives the date back.' );

		wp_untrash_post( $edit );
		wp_publish_post( $edit );
		$this->assertCount( 9, $this->starts( $id ) );

		wp_delete_post( $edit, true );
		$this->assertCount( 10, $this->starts( $id ), 'Deleting the edit gives the date back.' );
	}

	public function test_a_stale_series_save_cannot_bring_a_date_back(): void {
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );
		wp_publish_post( $edit );

		// The editor sends every registered meta key back on save.
		$response = $this->rest( 'POST', "/wp/v2/datelark_event/{$id}", array( 'meta' => array( '_datelark_exdates' => array() ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNotContains( '2027-01-12 19:00:00', $this->starts( $id ) );
	}

	public function test_detach_twice_returns_the_same_edit(): void {
		$id = $this->series();
		$this->assertSame( Series::detach( $id, '2027-01-12' ), Series::detach( $id, '2027-01-12' ) );
	}

	public function test_detach_refuses_a_day_that_is_not_a_date(): void {
		$id       = $this->series();
		$response = $this->rest( 'POST', "/datelark/v1/events/{$id}/detach", array( 'date' => '2027-01-13' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), Series::edits( $id, array( 'draft', 'publish' ) ) );
	}

	public function test_detach_needs_the_right_to_edit_the_series(): void {
		$id = $this->series();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$response = $this->rest( 'POST', "/datelark/v1/events/{$id}/detach", array( 'date' => '2027-01-12' ) );
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_an_edited_date_cannot_repeat(): void {
		$id       = $this->series();
		$edit     = Series::detach( $id, '2027-01-12' );
		$response = $this->rest( 'POST', "/wp/v2/datelark_event/{$edit}", array( 'meta' => array( '_datelark_rrule' => 'FREQ=DAILY' ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'datelark_edit_has_rule', $response->get_data()['code'] );
	}

	public function test_trashing_the_series_takes_its_edits_along_and_back(): void {
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );
		wp_publish_post( $edit );

		wp_trash_post( $id );
		$this->assertSame( 'trash', get_post_status( $edit ) );

		wp_untrash_post( $id );
		$this->assertSame( 'publish', get_post_status( $edit ), 'Restoring the series keeps its edits published.' );
	}

	public function test_a_scheduled_edit_leaves_the_day_on_the_series_until_published(): void {
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );
		wp_update_post(
			array(
				'ID'            => $edit,
				'post_status'   => 'future',
				'post_date'     => '2030-01-01 00:00:00',
				'post_date_gmt' => '2030-01-01 00:00:00',
				'edit_date'     => true,
			)
		);
		$this->assertSame( 'future', get_post_status( $edit ) );
		$this->assertContains( '2027-01-12 19:00:00', $this->starts( $id ) );
	}

	public function test_detaching_a_day_again_brings_back_its_trashed_edit(): void {
		$id    = $this->series();
		$first = Series::detach( $id, '2027-01-12' );
		wp_trash_post( $first );

		$again = Series::detach( $id, '2027-01-12' );
		$this->assertSame( $first, $again );
		$this->assertNotSame( 'trash', get_post_status( $again ) );
	}

	public function test_deleting_a_series_for_good_frees_its_edits(): void {
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );
		wp_publish_post( $edit );

		wp_delete_post( $id, true );
		$this->assertSame( 0, Series::series_of( $edit ) );
		$response = $this->rest( 'POST', "/wp/v2/datelark_event/{$edit}", array( 'meta' => array( '_datelark_rrule' => 'FREQ=DAILY;COUNT=2' ) ) );
		$this->assertSame( 200, $response->get_status(), 'A freed edit may repeat like any event.' );
	}

	public function test_series_field_is_hidden_from_users_who_cannot_edit(): void {
		$id = $this->series();
		Series::detach( $id, '2027-01-12' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertNull(
			Series::rest_value( array( 'id' => $id ), 'datelark_series', new \WP_REST_Request( 'GET', '/', array() ) ) ?? null
		);
		$request = new \WP_REST_Request( 'GET', "/wp/v2/datelark_event/{$id}" );
		$request->set_param( 'context', 'edit' );
		$this->assertNull( Series::rest_value( array( 'id' => $id ), 'datelark_series', $request ) );
	}

	public function test_rest_field_links_series_and_edits(): void {
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );

		$request = new \WP_REST_Request( 'GET', "/wp/v2/datelark_event/{$edit}" );
		$request->set_query_params( array( 'context' => 'edit' ) );
		$field = rest_get_server()->dispatch( $request )->get_data()['datelark_series'];
		$this->assertSame( $id, $field['series']['id'] );
		$this->assertSame( '2027-01-12', $field['date'] );

		$request = new \WP_REST_Request( 'GET', "/wp/v2/datelark_event/{$id}" );
		$request->set_query_params( array( 'context' => 'edit' ) );
		$field = rest_get_server()->dispatch( $request )->get_data()['datelark_series'];
		$this->assertNull( $field['series'] );
		$this->assertSame( $edit, $field['edits'][0]['id'] );
	}

	public function test_duplicate_copies_every_detail_into_a_draft(): void {
		$id = $this->series( array( '_datelark_exdates' => array( '2027-01-19' ) ) );
		set_post_thumbnail( $id, self::factory()->attachment->create_object( 'yoga.jpg', $id, array( 'post_mime_type' => 'image/jpeg' ) ) );

		$copy = Series::copy( $id, array(), $this->editor );
		$this->assertIsInt( $copy );
		$this->assertSame( 'draft', get_post_status( $copy ) );
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU;COUNT=10', get_post_meta( $copy, '_datelark_rrule', true ) );
		$this->assertSame( array( '2027-01-19' ), get_post_meta( $copy, '_datelark_exdates', true ) );
		$this->assertSame( 'Europe/London', get_post_meta( $copy, '_datelark_timezone', true ) );
		$this->assertSame( get_post_thumbnail_id( $id ), get_post_thumbnail_id( $copy ) );
		$this->assertSame( 0, Series::series_of( $copy ) );
	}

	public function test_every_kind_of_copy_tells_add_ons_once_it_is_complete(): void {
		$id = $this->series();
		wp_set_object_terms( $id, array( 'Classes' ), PostTypes::CATEGORY );
		add_post_meta( $id, '_other_plugin', 'Mats provided' );

		$seen = array();
		$copy = static function ( $new_id, $source_id ) use ( &$seen ): void {
			$seen[] = array( $new_id, $source_id, wp_get_object_terms( $new_id, PostTypes::CATEGORY, array( 'fields' => 'names' ) ) );
			update_post_meta( $new_id, '_other_plugin', get_post_meta( $source_id, '_other_plugin', true ) );
		};
		add_action( 'datelark_copied_event', $copy, 10, 2 );
		$made = array(
			Series::copy( $id, array(), $this->editor ),
			Series::detach( $id, '2027-01-12' ),
			\Datelark\Continuation::start_part( $id, '2027-02-02' ),
		);
		remove_action( 'datelark_copied_event', $copy );

		$this->assertCount( 3, $seen );
		foreach ( $made as $at => $new_id ) {
			$this->assertSame( array( $new_id, $id, array( 'Classes' ) ), $seen[ $at ] );
			$this->assertSame( 'Mats provided', get_post_meta( $new_id, '_other_plugin', true ) );
		}
	}

	public function test_duplicate_of_an_edited_date_is_a_normal_event(): void {
		$id   = $this->series();
		$edit = Series::detach( $id, '2027-01-12' );
		$copy = Series::copy( $edit, array(), $this->editor );
		$this->assertSame( 0, Series::series_of( $copy ) );
	}

	public function test_duplicate_checks_the_nonce_and_rights(): void {
		$id = $this->series();
		$this->assertTrue( Duplicate::can( $id ) );
		$this->assertArrayHasKey( Duplicate::ACTION, Duplicate::row_action( array(), get_post( $id ) ) );

		$_GET['post']         = $id;
		$_REQUEST['_wpnonce'] = 'bad';
		try {
			Duplicate::handle();
			$this->fail( 'A bad nonce must stop the copy.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame(
				array(),
				get_posts(
					array(
						'post_type'   => PostTypes::EVENT,
						'post_status' => 'draft',
						'fields'      => 'ids',
					)
				)
			);
		} finally {
			unset( $_GET['post'], $_REQUEST['_wpnonce'] );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( Duplicate::can( $id ), 'An author may not copy someone else’s event.' );
		$this->assertSame( array(), Duplicate::row_action( array(), get_post( $id ) ) );
	}
}
