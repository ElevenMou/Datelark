<?php
/**
 * Links to the events before and after an event.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\EventNavigation;
use Datelark\Hidden;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Templates;

/**
 * Checks which events the links lead to, and where they are printed.
 */
class EventNavigationTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		update_option( 'date_format', 'j F Y' );
		Clock::freeze( new \DateTimeImmutable( '2027-03-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
	}

	public function tear_down(): void {
		Permalinks::set_current( null );
		Clock::freeze( null );
		remove_all_filters( 'datelark_event_navigation' );
		remove_all_filters( 'datelark_inject_details' );
		parent::tear_down();
	}

	/**
	 * An event of one hour.
	 *
	 * @param string               $title Title.
	 * @param string               $start Local start.
	 * @param array<string, mixed> $meta  More meta.
	 * @param array<string, mixed> $post  More post fields.
	 */
	private function event( string $title, string $start, array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta + array(
					'_datelark_start'    => $start,
					'_datelark_end'      => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC +1 hour' ) ),
					'_datelark_timezone' => 'UTC',
				),
			)
		);
	}

	/**
	 * Event IDs and local starts of both neighbours of an event's shown date.
	 *
	 * @param int $event_id Event post ID.
	 * @return array{0: string, 1: string} "ID start" or ''.
	 */
	private function around( int $event_id ): array {
		$date = Permalinks::occurrence_for( $event_id );
		$near = Occurrences::neighbours( $event_id, $date->start_utc );
		$say  = static function ( ?object $row ): string {
			return $row ? $row->event_id . ' ' . substr( $row->start_local, 0, 10 ) : '';
		};
		return array( $say( $near['previous'] ), $say( $near['next'] ) );
	}

	public function test_links_follow_the_dates_not_the_order_of_writing(): void {
		$last   = $this->event( 'Last', '2027-03-20 10:00:00' );
		$first  = $this->event( 'First', '2027-02-10 10:00:00' );
		$middle = $this->event( 'Middle', '2027-03-10 10:00:00' );

		$this->assertSame( array( '', "$middle 2027-03-10" ), $this->around( $first ) );
		$this->assertSame( array( "$first 2027-02-10", "$last 2027-03-20" ), $this->around( $middle ) );
		$this->assertSame( array( "$middle 2027-03-10", '' ), $this->around( $last ) );
	}

	public function test_events_that_start_together_are_neither_skipped_nor_repeated(): void {
		$before = $this->event( 'Before', '2027-03-09 10:00:00' );
		$a      = $this->event( 'A', '2027-03-10 10:00:00' );
		$b      = $this->event( 'B', '2027-03-10 10:00:00' );
		$c      = $this->event( 'C', '2027-03-10 10:00:00' );
		$after  = $this->event( 'After', '2027-03-11 10:00:00' );

		$forward = array( $before );
		$id      = $before;
		while ( $id ) {
			$id = (int) $this->around( $id )[1];
			if ( $id ) {
				$forward[] = $id;
			}
		}
		$this->assertSame( array( $before, $a, $b, $c, $after ), $forward );

		$back = array( $after );
		$id   = $after;
		while ( $id ) {
			$id = (int) $this->around( $id )[0];
			if ( $id ) {
				$back[] = $id;
			}
		}
		$this->assertSame( array_reverse( $forward ), $back );
	}

	public function test_a_date_page_uses_its_date_and_links_to_another_events_date(): void {
		$yoga  = $this->event( 'Yoga', '2027-03-02 19:00:00', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=4' ) );
		$choir = $this->event( 'Choir', '2027-03-04 19:00:00', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=4' ) );

		// The main address shows the next date, 2 March: nothing before it.
		$this->go_to( get_permalink( $yoga ) );
		$html = EventNavigation::html( $yoga );
		$this->assertStringNotContainsString( 'is-previous', $html );
		$this->assertStringContainsString( home_url( '/events/choir/2027-03-04/' ), $html );

		// 16 March: the choir's 11 and 18 March, never yoga's own 9 and 23 March.
		$this->go_to( Permalinks::occurrence_url( $yoga, '2027-03-16 19:00:00' ) );
		$html = EventNavigation::html( $yoga );
		$this->assertStringContainsString( home_url( '/events/choir/2027-03-11/' ), $html );
		$this->assertStringContainsString( home_url( '/events/choir/2027-03-18/' ), $html );
		$this->assertStringContainsString( '18 March 2027', $html );
		$this->assertStringNotContainsString( '/yoga/', $html );
		$this->assertSame( $choir, (int) $this->around( $yoga )[1] );
	}

	public function test_a_series_alone_links_nowhere(): void {
		$yoga = $this->event( 'Yoga', '2027-03-02 19:00:00', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=4' ) );
		$this->assertSame( array( '', '' ), $this->around( $yoga ) );
		$this->assertSame( '', EventNavigation::html( $yoga ) );
	}

	public function test_order_is_by_moment_and_the_date_is_the_events_own(): void {
		// 10 March 08:00 in Tokyo is 9 March 23:00 UTC; 9 March 20:00 in New York is two hours later.
		$tokyo = $this->event( 'Tokyo', '2027-03-10 08:00:00', array( '_datelark_timezone' => 'Asia/Tokyo' ) );
		$york  = $this->event( 'New York', '2027-03-09 20:00:00', array( '_datelark_timezone' => 'America/New_York' ) );

		$this->assertSame( array( '', "$york 2027-03-09" ), $this->around( $tokyo ) );
		$this->assertStringContainsString( '10 March 2027', EventNavigation::html( $york ) );
	}

	public function test_drafts_protected_and_hidden_events_are_left_out(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$this->event( 'Draft', '2027-03-11 10:00:00', array(), array( 'post_status' => 'draft' ) );
		$this->event( 'Secret', '2027-03-10 10:00:00', array(), array( 'post_password' => 'letmein' ) );
		$this->event( 'Hidden', '2027-03-12 10:00:00', array( Hidden::META => true ) );
		$this->event( 'Private', '2027-03-09 10:00:00', array(), array( 'post_status' => 'private' ) );
		$this->assertSame( array( '', '' ), $this->around( $here ) );

		$open = $this->event( 'Open', '2027-03-13 10:00:00' );
		$this->assertSame( array( '', "$open 2027-03-13" ), $this->around( $here ) );
	}

	/**
	 * Events in no public list.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public function data_events_in_no_list(): array {
		return array(
			'hidden'    => array( array( Hidden::META => true ), array() ),
			'protected' => array( array(), array( 'post_password' => 'letmein' ) ),
			'draft'     => array( array(), array( 'post_status' => 'draft' ) ),
		);
	}

	/**
	 * @dataProvider data_events_in_no_list
	 *
	 * @param array<string, mixed> $meta Meta.
	 * @param array<string, mixed> $post Post fields.
	 */
	public function test_the_page_of_an_event_in_no_list_has_no_links( array $meta, array $post ): void {
		$this->event( 'Open', '2027-03-13 10:00:00' );
		$this->assertSame( '', EventNavigation::html( $this->event( 'Here', '2027-03-10 10:00:00', $meta, $post ) ) );
	}

	public function test_a_cancelled_event_stays_with_its_label(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$this->event( 'Off', '2027-03-11 10:00:00', array( '_datelark_status' => 'cancelled' ) );
		$this->assertMatchesRegularExpression( '#Off</span>.*<strong[^>]*>Cancelled</strong></a>#', EventNavigation::html( $here ) );
	}

	public function test_markup_is_named_and_escaped(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$this->event( 'Fish &amp; <em>chips</em> "today"', '2027-03-11 10:00:00' );
		$this->event( '', '2027-03-09 10:00:00', array(), array( 'post_content' => 'No title' ) );
		$html = EventNavigation::html( $here );
		$this->assertStringStartsWith( '<nav class="datelark-nav" aria-label="Event navigation">', $html );
		$this->assertStringContainsString( 'Fish &amp; chips', $html );
		$this->assertStringNotContainsString( '<em>', $html );
		$this->assertStringContainsString( '(no title)', $html );
		$this->assertStringContainsString( 'Previous event</span> <span', $html, 'Parts are read as separate words.' );
		$this->assertStringContainsString( 'aria-label="Event navigation (2)"', EventNavigation::html( $here ) );
	}

	public function test_answers_follow_changes_and_leave_no_transients(): void {
		global $wpdb;
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$next = $this->event( 'Next', '2027-03-11 10:00:00' );
		$this->assertSame( $next, (int) $this->around( $here )[1] );

		$count = $wpdb->num_queries;
		$row   = Permalinks::occurrence_for( $here );
		Occurrences::neighbours( $here, $row->start_utc );
		$this->assertSame( $count, $wpdb->num_queries, 'The second answer comes from the cache.' );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%near\\_%'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test.

		update_post_meta( $next, Hidden::META, true );
		$this->assertSame( '', $this->around( $here )[1] );
		update_post_meta( $next, Hidden::META, false );
		$this->assertSame( $next, (int) $this->around( $here )[1] );
		wp_trash_post( $next );
		$this->assertSame( '', $this->around( $here )[1] );
	}

	public function test_the_filter_changes_or_removes_the_links(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$this->event( 'Next', '2027-03-11 10:00:00' );
		$seen = array();
		add_filter(
			'datelark_event_navigation',
			static function ( array $links, int $event_id, object $date ) use ( &$seen ): array {
				$seen                   = array( $event_id, $date->start_local, $links['previous'] );
				$links['next']['title'] = 'Changed <b>';
				$links['previous']      = array(
					'title' => 'Bad',
					'url'   => 'javascript:alert(1)',
				);
				return $links;
			},
			10,
			3
		);
		$html = EventNavigation::html( $here );
		$this->assertSame( array( $here, '2027-03-10 10:00:00', null ), $seen );
		$this->assertStringContainsString( 'Changed &lt;b&gt;', $html );
		$this->assertStringNotContainsString( 'Bad', $html );

		foreach ( array( false, null, 'x', array( 'next' => 'x' ), array( 'next' => array( 'title' => array() ) ) ) as $bad ) {
			remove_all_filters( 'datelark_event_navigation' );
			add_filter(
				'datelark_event_navigation',
				static function () use ( $bad ) {
					return $bad;
				}
			);
			$this->assertSame( '', EventNavigation::html( $here ) );
		}
	}

	public function test_the_block_prints_links_for_events_only(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( '', trim( $this->block( $here ) ) );
		$this->event( 'Next', '2027-03-11 10:00:00' );
		$html = $this->block( $here );
		$this->assertStringContainsString( 'wp-block-datelark-event-navigation', $html );
		$this->assertStringContainsString( 'aria-label="Event navigation"', $html );
		$this->assertStringContainsString( '/events/next/', $html );
		$this->assertSame( '', trim( $this->block( $page ) ) );
	}

	/**
	 * The block, rendered for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	private function block( int $post_id ): string {
		$block = new \WP_Block(
			array(
				'blockName' => EventNavigation::BLOCK,
				'attrs'     => array(),
			),
			array(
				'postId'   => $post_id,
				'postType' => get_post_type( $post_id ),
			)
		);
		return $block->render();
	}

	public function test_the_single_event_pattern_has_the_block_before_the_comments(): void {
		$content = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'datelark/single-event' )['content'];
		$this->assertMatchesRegularExpression( '/wp:post-terms.*wp:datelark\/event-navigation \/.*wp:comments /s', $content );
	}

	/**
	 * An event's content as a classic theme prints it, twice.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $theme    Theme.
	 * @return string[]
	 */
	private function contents( int $event_id, string $theme = 'twentytwentyone' ): array {
		switch_theme( $theme );
		$this->go_to( get_permalink( $event_id ) );
		$out = array();
		while ( have_posts() ) {
			the_post();
			$out[] = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
			$out[] = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		}
		return $out;
	}

	public function test_classic_themes_get_the_links_once_below_the_content(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00', array(), array( 'post_content' => '<p>Body</p>' ) );
		$this->event( 'Next', '2027-03-11 10:00:00' );
		$this->assertStringNotContainsString( 'datelark-nav', Templates::add_details_to_content( 'Outside the loop' ) );
		list( $first, $second ) = $this->contents( $here );
		$this->assertMatchesRegularExpression( '/datelark-details.*Body.*<nav class="datelark-nav"/s', $first );
		$this->assertSame( 1, substr_count( $first, '<nav' ) );
		$this->assertStringNotContainsString( 'datelark-nav', $second );
	}

	public function test_classic_themes_do_not_repeat_a_block_the_owner_placed(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00', array(), array( 'post_content' => '<!-- wp:datelark/event-navigation /-->' ) );
		$this->event( 'Next', '2027-03-11 10:00:00' );
		$this->assertSame( 1, substr_count( $this->contents( $here )[0], '<nav' ) );
	}

	public function test_nothing_is_added_in_block_themes_or_when_details_are_placed_by_hand(): void {
		$here = $this->event( 'Here', '2027-03-10 10:00:00' );
		$this->event( 'Next', '2027-03-11 10:00:00' );
		$this->assertStringNotContainsString( 'datelark-nav', implode( '', $this->contents( $here, 'twentytwentyfive' ) ) );
		add_filter( 'datelark_inject_details', '__return_false' );
		$this->assertStringNotContainsString( 'datelark-nav', implode( '', $this->contents( $here ) ) );
	}
}
