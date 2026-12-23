<?php
/**
 * The reason for a change of status: storage, the event page, and who sees it.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Details;
use Datelark\PostTypes;

/**
 * Checks the reason next to the status.
 */
class StatusReasonTest extends TestCase {

	private const REASON = '_datelark_status_reason';

	/**
	 * A published event.
	 *
	 * @param string               $status Event status.
	 * @param string               $reason Reason.
	 * @param array<string, mixed> $post   Post fields.
	 */
	private function event( string $status, string $reason, array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'meta_input'  => array(
					'_datelark_start'  => '2027-02-15 18:00:00',
					'_datelark_end'    => '2027-02-15 20:00:00',
					'_datelark_status' => $status,
					self::REASON       => $reason,
				),
			)
		);
	}

	/**
	 * The event in core's REST route.
	 *
	 * @param int    $id      Event.
	 * @param string $context view or edit.
	 */
	private function rest( int $id, string $context ): string {
		$request = new \WP_REST_Request( 'GET', '/wp/v2/' . PostTypes::EVENT . '/' . $id );
		$request->set_query_params( array( 'context' => $context ) );
		return (string) wp_json_encode( rest_get_server()->dispatch( $request )->get_data() );
	}

	public function test_meta_is_cleaned_text_kept_in_revisions(): void {
		$keys = get_registered_meta_keys( 'post', PostTypes::EVENT );
		$this->assertSame( 'string', $keys[ self::REASON ]['type'] );
		$this->assertTrue( $keys[ self::REASON ]['revisions_enabled'] );
		$id = $this->event( 'cancelled', " <b>Storm</b>\n warning " );
		$this->assertSame( 'Storm warning', get_post_meta( $id, self::REASON, true ) );
	}

	public function test_details_print_the_reason_after_the_status(): void {
		$notice = '<p class="datelark-details__status is-cancelled"><strong>Cancelled</strong>: the teacher is ill</p>';
		$this->assertStringStartsWith( $notice, Details::html( $this->event( 'cancelled', 'the teacher is ill' ) ) );
		$this->assertStringStartsWith( '<p class="datelark-details__status is-postponed"><strong>Postponed</strong></p>', Details::html( $this->event( 'postponed', '' ) ) );
	}

	public function test_details_escape_the_reason(): void {
		global $wpdb;
		$id = $this->event( 'cancelled', 'x' );
		// Written past the sanitize callback, as an import or another plugin could.
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => '<script>alert(1)</script> 100% "off" & %s' ), array( 'post_id' => $id, 'meta_key' => self::REASON ) ); // phpcs:ignore WordPress.DB, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		wp_cache_flush();
		$this->assertStringContainsString( '<strong>Cancelled</strong>: &lt;script&gt;alert(1)&lt;/script&gt; 100% &quot;off&quot; &amp; %s</p>', Details::html( $id ) );
	}

	public function test_a_scheduled_event_keeps_the_reason_but_shows_it_to_no_visitor(): void {
		$id = $this->event( 'scheduled', 'the teacher is ill' );
		$this->assertSame( 'the teacher is ill', get_post_meta( $id, self::REASON, true ) );
		$this->assertStringNotContainsString( 'teacher', Details::html( $id ) );
		$this->assertStringNotContainsString( 'teacher', $this->rest( $id, 'view' ) );
	}

	public function test_a_password_protected_event_does_not_reveal_it(): void {
		$id = $this->event( 'cancelled', 'the teacher is ill', array( 'post_password' => 'secret' ) );
		$this->assertSame( '', Details::html( $id ) );
		$this->assertStringNotContainsString( 'teacher', $this->rest( $id, 'view' ) );
		$this->assertStringNotContainsString( 'teacher', $this->rest( $id, 'edit' ), 'A visitor cannot use the edit context.' );
	}

	public function test_editors_read_and_write_it_over_rest(): void {
		$id = $this->event( 'cancelled', '' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . PostTypes::EVENT . '/' . $id );
		$request->set_body_params( array( 'meta' => array( self::REASON => 'Snow' ) ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Snow', $response->get_data()['meta'][ self::REASON ] );
		$this->assertStringContainsString( 'Snow', $this->rest( $id, 'edit' ) );
	}
}
