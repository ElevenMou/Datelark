<?php
/**
 * The "datelark/event" block bindings source and its editor endpoint.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Bindings;
use Datelark\Clock;
use Datelark\Fields;
use Datelark\Permalinks;
use Datelark\PostTypes;

/**
 * Checks bound paragraphs and buttons.
 */
class BindingsTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-03-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
		Fields::reset();
		Bindings::register();
	}

	public function tear_down(): void {
		Permalinks::set_current( null );
		Clock::freeze( null );
		Fields::reset();
		parent::tear_down();
	}

	/**
	 * A published event.
	 *
	 * @param array<string, mixed> $meta Meta.
	 * @param array<string, mixed> $post Post fields.
	 */
	private function event( array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => PostTypes::EVENT,
					'post_status' => 'publish',
					'post_title'  => 'Yoga',
					'post_name'   => 'yoga',
					'meta_input'  => array_merge(
						array(
							'_datelark_start'    => '2027-03-10 19:00:00',
							'_datelark_end'      => '2027-03-10 20:00:00',
							'_datelark_timezone' => 'UTC',
						),
						$meta
					),
				),
				$post
			)
		);
	}

	/**
	 * Renders block markup with an event in its context, as a template or a Query Loop does.
	 *
	 * @param string $markup   Block markup.
	 * @param int    $event_id Event post ID.
	 */
	private function render( string $markup, int $event_id ): string {
		$block = new \WP_Block(
			parse_blocks( $markup )[0],
			array(
				'postId'   => $event_id,
				'postType' => get_post_type( $event_id ),
			)
		);
		return trim( $block->render() );
	}

	/**
	 * The text of rendered markup.
	 *
	 * @param string $html Markup.
	 */
	private function text( string $html ): string {
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * A paragraph bound to a field.
	 *
	 * @param string $field Field key.
	 */
	private function paragraph( string $field ): string {
		return '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"datelark/event","args":{"field":"' . $field . '"}}}}} --><p>Fallback</p><!-- /wp:paragraph -->';
	}

	/**
	 * Calendar buttons bound to the Google and .ics links.
	 */
	private function calendar_buttons(): string {
		return '<!-- wp:buttons --><div class="wp-block-buttons">'
			. '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"google"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Google Calendar</a></div><!-- /wp:button -->'
			. '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"ics"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Download .ics</a></div><!-- /wp:button -->'
			. '</div><!-- /wp:buttons -->';
	}

	public function test_source_is_registered(): void {
		$this->assertNotNull( get_block_bindings_source( Bindings::SOURCE ) );
	}

	public function test_bound_paragraphs_show_event_fields(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Town Hall',
				'meta_input'  => array( '_datelark_city' => 'Rabat' ),
			)
		);
		$id    = $this->event(
			array(
				'_datelark_venue_id' => $venue,
				'_datelark_cost'     => '10 MAD',
			)
		);

		$this->assertSame( 'March 10, 2027', $this->text( $this->render( $this->paragraph( 'date' ), $id ) ) );
		$this->assertSame( '7:00 pm – 8:00 pm', $this->text( $this->render( $this->paragraph( 'time' ), $id ) ) );
		$this->assertSame( 'March 10, 2027, 7:00 pm – 8:00 pm', $this->text( $this->render( $this->paragraph( 'datetime' ), $id ) ) );
		$this->assertSame( 'Town Hall', $this->text( $this->render( $this->paragraph( 'venue' ), $id ) ) );
		$this->assertSame( 'Rabat', $this->text( $this->render( $this->paragraph( 'venue_address' ), $id ) ) );
		$this->assertSame( '10 MAD', $this->text( $this->render( $this->paragraph( 'cost' ), $id ) ) );
	}

	public function test_all_day_and_multi_day_dates(): void {
		$id = $this->event(
			array(
				'_datelark_start'   => '2027-03-10 00:00:00',
				'_datelark_end'     => '2027-03-12 00:00:00',
				'_datelark_all_day' => true,
			)
		);
		$this->assertSame( 'March 10, 2027 to March 12, 2027', $this->text( $this->render( $this->paragraph( 'date' ), $id ) ) );
		$this->assertSame( 'All day', $this->text( $this->render( $this->paragraph( 'time' ), $id ) ) );
	}

	public function test_other_time_zone_is_named(): void {
		$id = $this->event( array( '_datelark_timezone' => 'Europe/Paris' ) );
		$this->assertSame( '7:00 pm – 8:00 pm (Europe/Paris)', $this->text( $this->render( $this->paragraph( 'time' ), $id ) ) );
	}

	public function test_date_pages_show_the_date_being_viewed(): void {
		$id = $this->event( array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) );
		$this->go_to( Permalinks::occurrence_url( $id, '2027-03-17 19:00:00' ) );
		$this->assertSame( 'March 17, 2027', $this->text( $this->render( $this->paragraph( 'date' ), $id ) ) );
		$this->assertSame( 'Every Wednesday, 3 times', $this->text( $this->render( $this->paragraph( 'repeat' ), $id ) ) );
	}

	public function test_empty_fields_remove_the_block(): void {
		$id = $this->event();
		$this->assertSame( '', $this->render( $this->paragraph( 'venue' ), $id ) );
		$this->assertSame( '', $this->render( $this->paragraph( 'cost' ), $id ) );
		$this->assertSame( '', $this->render( $this->paragraph( 'status' ), $id ) );
	}

	public function test_unknown_fields_keep_the_block_text(): void {
		$id = $this->event();
		$this->assertSame( 'Fallback', $this->text( $this->render( $this->paragraph( 'nope' ), $id ) ) );
	}

	public function test_values_are_escaped(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Tom & Jerry <script>alert(1)</script>',
			)
		);
		$id    = $this->event( array( '_datelark_venue_id' => $venue ) );
		$html  = $this->render( $this->paragraph( 'venue' ), $id );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( 'Tom &amp; Jerry', $html );
	}

	public function test_hidden_events_show_nothing(): void {
		$locked = $this->event( array( '_datelark_cost' => '5' ), array( 'post_password' => 'secret' ) );
		$this->assertSame( '', $this->render( $this->paragraph( 'cost' ), $locked ) );

		$private = $this->event( array( '_datelark_cost' => '5' ), array( 'post_status' => 'private' ) );
		$this->assertSame( '', $this->render( $this->paragraph( 'cost' ), $private ), 'Visitors.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Fields::reset();
		$this->assertSame( '5', $this->text( $this->render( $this->paragraph( 'cost' ), $private ) ), 'Editors can read it.' );
	}

	public function test_non_events_show_nothing(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( '', $this->render( $this->paragraph( 'date' ), $page ) );
	}

	public function test_calendar_buttons_get_links_and_go_away_when_the_date_has_passed(): void {
		$id   = $this->event();
		$html = $this->render( $this->calendar_buttons(), $id );
		$this->assertStringContainsString( 'href="https://calendar.google.com/calendar/render?action=TEMPLATE', $html );
		$this->assertStringContainsString( 'datelark_ics=1', $html );

		Clock::freeze( new \DateTimeImmutable( '2027-04-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		Fields::reset();
		$this->assertSame( '', $this->render( $this->calendar_buttons(), $id ), 'No empty buttons row is left.' );
	}

	public function test_a_buttons_row_keeps_its_other_buttons(): void {
		$id     = $this->event();
		$markup = '<!-- wp:buttons --><div class="wp-block-buttons">'
			. '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"website"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Website</a></div><!-- /wp:button -->'
			. '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"google"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Google Calendar</a></div><!-- /wp:button -->'
			. '</div><!-- /wp:buttons -->';
		$html   = $this->render( $markup, $id );
		$this->assertStringNotContainsString( 'Website', $html, 'No website: that button goes.' );
		$this->assertStringContainsString( 'Google Calendar', $html );
		$this->assertStringContainsString( 'wp-block-buttons', $html );

		$plain = '<!-- wp:buttons --><div class="wp-block-buttons"></div><!-- /wp:buttons -->';
		$this->assertStringContainsString( 'wp-block-buttons', $this->render( $plain, $id ), 'Rows without our buttons are left alone.' );
	}

	public function test_links_only_take_link_fields(): void {
		$id     = $this->event( array( '_datelark_cost' => '10' ) );
		$markup = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"cost"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Pay</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$this->assertSame( '', $this->render( $markup, $id ) );
	}

	public function test_details_preview_shows_the_newest_event_only_in_templates(): void {
		$this->event( array( '_datelark_cost' => '7' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new \WP_REST_Request( 'GET', '/wp/v2/block-renderer/datelark/event-details' );
		$request->set_param( 'context', 'edit' );

		$this->assertStringNotContainsString( 'datelark-details__list', (string) ( rest_do_request( $request )->get_data()['rendered'] ?? '' ), 'Pages show nothing.' );

		$_GET['datelark_preview'] = '1';
		$rendered                 = (string) ( rest_do_request( $request )->get_data()['rendered'] ?? '' );
		unset( $_GET['datelark_preview'] );
		$this->assertStringContainsString( 'datelark-details__list', $rendered );
	}

	public function test_fields_endpoint_is_for_editors(): void {
		$id      = $this->event( array( '_datelark_cost' => '10' ) );
		$request = new \WP_REST_Request( 'GET', '/datelark/v1/fields' );
		$request->set_param( 'event', $id );

		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( $id, $data['event'] );
		$this->assertSame( 'March 10, 2027', $data['values']['date'] );
		$this->assertSame( '10', $data['values']['cost'] );
	}

	public function test_fields_endpoint_shows_the_newest_event_for_templates(): void {
		$this->event( array(), array( 'post_date' => '2026-01-01 00:00:00' ) );
		$newest = $this->event(
			array(),
			array(
				'post_name' => 'newest',
				'post_date' => '2026-06-01 00:00:00',
			)
		);
		$this->event( array(), array( 'post_status' => 'draft' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$data = rest_do_request( new \WP_REST_Request( 'GET', '/datelark/v1/fields' ) )->get_data();
		$this->assertSame( $newest, $data['event'] );
	}

	public function test_registry_and_values_list_the_same_fields(): void {
		$id = $this->event();
		$this->assertSame( array_keys( Fields::all() ), array_keys( Fields::values( $id ) ) );
	}
}
