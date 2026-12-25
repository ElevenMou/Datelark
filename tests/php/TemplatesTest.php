<?php
/**
 * Event pages: templates, details in classic themes, upcoming and past lists.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Details;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Templates;

/**
 * Checks how event pages and lists are put together.
 */
class TemplatesTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-03-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
	}

	public function tear_down(): void {
		Permalinks::set_current( null );
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * A published event.
	 *
	 * @param string $title Title.
	 * @param string $start Local start.
	 * @param string $rule  Repeat rule.
	 * @param int[]  $cats  Category IDs.
	 */
	private function event( string $title, string $start, string $rule = '', array $cats = array() ): int {
		$end = gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC +1 hour' ) );
		$id  = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array(
					'_datelark_start'    => $start,
					'_datelark_end'      => $end,
					'_datelark_timezone' => 'UTC',
					'_datelark_rrule'    => $rule,
				),
			)
		);
		if ( $cats ) {
			wp_set_object_terms( $id, $cats, PostTypes::CATEGORY );
			wp_update_post( array( 'ID' => $id ) );
		}
		return $id;
	}

	/**
	 * IDs listed by the main query of a page.
	 *
	 * @param string $path Address path.
	 * @return int[]
	 */
	private function listed( string $path ): array {
		$this->go_to( home_url( $path ) );
		return array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_archive_lists_upcoming_events_soonest_first(): void {
		$past   = $this->event( 'Old', '2027-02-01 10:00:00' );
		$later  = $this->event( 'Later', '2027-05-01 10:00:00' );
		$soon   = $this->event( 'Soon', '2027-03-10 10:00:00' );
		$series = $this->event( 'Series', '2027-02-01 18:00:00', 'FREQ=MONTHLY;COUNT=3' ); // Last date 1 April.

		// The series' next date is 1 March at 18:00, before "Soon" on 10 March.
		$this->assertSame( array( $series, $soon, $later ), $this->listed( '/events/' ) );
		$this->assertSame( array( $past ), $this->listed( '/events/past/' ) );
	}

	public function test_past_list_is_newest_first_and_pages(): void {
		update_option( 'posts_per_page', 2 );
		$a = $this->event( 'A', '2027-01-01 10:00:00' );
		$b = $this->event( 'B', '2027-02-01 10:00:00' );
		$c = $this->event( 'C', '2027-02-15 10:00:00' );

		$this->assertSame( array( $c, $b ), $this->listed( '/events/past/' ) );
		$this->assertSame( 2, (int) $GLOBALS['wp_query']->max_num_pages );
		$this->assertSame( array( $a ), $this->listed( '/events/past/page/2/' ) );
	}

	public function test_an_empty_list_shows_nothing_rather_than_everything(): void {
		$this->event( 'Old', '2027-02-01 10:00:00' );
		$this->assertSame( array(), $this->listed( '/events/' ) );
	}

	public function test_category_lists_follow_the_same_rule(): void {
		$cat   = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => 'music',
			)
		);
		$old   = $this->event( 'Old gig', '2027-02-01 20:00:00', '', array( $cat ) );
		$gig   = $this->event( 'Gig', '2027-04-01 20:00:00', '', array( $cat ) );
		$other = $this->event( 'Talk', '2027-03-05 20:00:00' );

		$this->assertSame( array( $gig ), $this->listed( '/event-category/music/' ) );
		$this->assertSame( array( $old ), $this->listed( '/event-category/music/past/' ) );
		$this->assertNotContains( $other, $this->listed( '/event-category/music/' ) );
	}

	public function test_protected_events_are_in_no_list_but_keep_their_pages(): void {
		$open   = $this->event( 'Open', '2027-03-10 19:00:00', '', array( 'Music' ) );
		$secret = $this->event( 'Secret', '2027-03-11 19:00:00', 'FREQ=WEEKLY;COUNT=3', array( 'Music' ) );
		$old    = $this->event( 'Old secret', '2027-01-05 19:00:00', '', array( 'Music' ) );
		foreach ( array( $secret, $old ) as $id ) {
			wp_update_post(
				array(
					'ID'            => $id,
					'post_password' => 'letmein',
				)
			);
		}
		$category = (string) wp_parse_url( get_term_link( get_the_terms( $open, PostTypes::CATEGORY )[0] ), PHP_URL_PATH );
		$this->assertSame( array( $open ), $this->listed( '/events/' ) );
		$this->assertSame( array(), $this->listed( '/events/past/' ) );
		$this->assertSame( array( $open ), $this->listed( $category ) );
		$this->assertSame( array( $open ), $this->listed( '/events/feed/' ) );
		$this->assertSame( array( $open ), $this->listed( $category . 'feed/' ) );

		add_filter( 'datelark_hide_past_events', '__return_false' );
		$all = array( $this->listed( '/events/' ), $this->listed( $category ) );
		remove_filter( 'datelark_hide_past_events', '__return_false' );
		$this->assertSame( array( array( $open ), array( $open ) ), $all );

		$this->go_to( get_permalink( $secret ) );
		$this->assertSame( $secret, get_queried_object_id() );
		$this->go_to( Permalinks::occurrence_url( $secret, '2027-03-18 19:00:00' ) );
		$this->assertSame( $secret, get_queried_object_id() );
		$this->assertFalse( is_404() );
	}

	public function test_feeds_are_not_filtered(): void {
		$old = $this->event( 'Old', '2027-02-01 10:00:00' );
		$this->assertContains( $old, $this->listed( '/?post_type=' . PostTypes::EVENT . '&feed=rss2' ) );
		$this->assertTrue( is_feed() );
	}

	public function test_list_switch_links_both_ways(): void {
		$this->event( 'Soon', '2027-03-10 10:00:00' );
		$this->go_to( home_url( '/events/' ) );
		$this->assertStringContainsString( home_url( '/events/past/' ), Templates::list_switch_html() );
		$this->go_to( home_url( '/events/past/' ) );
		$this->assertStringContainsString( '"' . home_url( '/events/' ) . '"', Templates::list_switch_html() );
		$this->assertSame( 'Past events', post_type_archive_title( '', false ) );
	}

	public function test_block_templates_are_registered_for_block_themes_only(): void {
		switch_theme( 'twentytwentyfive' );
		Templates::register_templates();
		$template = get_block_template( 'datelark//single-datelark_event' );
		$this->assertNotNull( $template );
		// The template shows the "Single event" pattern, so the two never drift apart.
		$this->assertStringContainsString( '<!-- wp:pattern {"slug":"datelark/single-event"} /-->', $template->content );
		$this->assertStringContainsString( 'wp:datelark/event-details', \WP_Block_Patterns_Registry::get_instance()->get_registered( 'datelark/single-event' )['content'] );
		unregister_block_template( 'datelark//single-datelark_event' );
		unregister_block_template( 'datelark//archive-datelark_event' );
		unregister_block_template( 'datelark//taxonomy-datelark_event_cat' );
		foreach ( array( 'venue', 'organizer' ) as $contact ) {
			$template = get_block_template( "datelark//single-datelark_$contact" );
			$this->assertStringContainsString( 'wp:datelark/upcoming-list', $template->content );
			unregister_block_template( "datelark//single-datelark_$contact" );
		}

		switch_theme( 'twentytwentyone' );
		Templates::register_templates();
		$this->assertFalse( \WP_Block_Templates_Registry::get_instance()->is_registered( 'datelark//single-datelark_event' ) );
	}

	public function test_classic_themes_get_the_details_once_and_only_for_the_event(): void {
		switch_theme( 'twentytwentyone' );
		$id = $this->event( 'Yoga', '2027-03-02 19:00:00', 'FREQ=WEEKLY;COUNT=3' );
		$this->go_to( home_url( '/' . get_post_type_object( PostTypes::EVENT )->rewrite['slug'] . '/yoga/2027-03-09/' ) );

		$this->assertSame( 'Outside the loop', Templates::add_details_to_content( 'Outside the loop' ) );
		while ( have_posts() ) {
			the_post();
			$first  = apply_filters( 'the_content', 'Body' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
			$second = apply_filters( 'the_content', 'Body' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		}
		$this->assertSame( 1, substr_count( $first, 'datelark-details__list' ) );
		$this->assertStringContainsString( '2027-03-09T19:00', $first );
		$this->assertStringNotContainsString( 'datelark-details', $second );
		$this->assertSame( $id, get_queried_object_id() );
	}

	public function test_details_use_the_requested_date_only_for_the_viewed_event(): void {
		$yoga  = $this->event( 'Yoga', '2027-03-02 19:00:00', 'FREQ=WEEKLY;COUNT=3' );
		$other = $this->event( 'Choir', '2027-03-04 19:00:00', 'FREQ=WEEKLY;COUNT=3' );
		$this->go_to( Permalinks::occurrence_url( $yoga, '2027-03-16 19:00:00' ) );

		$this->assertStringContainsString( 'datetime="2027-03-16T19:00"', Details::html( $yoga ) );
		// Another event in a loop on the same page shows its own next date.
		$this->assertStringContainsString( 'datetime="2027-03-04T19:00"', Details::html( $other ) );
	}

	public function test_details_of_a_series_list_its_next_dates_and_summary(): void {
		$id   = $this->event( 'Yoga', '2027-03-02 19:00:00', 'FREQ=WEEKLY;BYDAY=TU;COUNT=3' );
		$html = Details::html( $id );
		$this->assertStringContainsString( 'Every Tuesday, 3 times', $html );
		$this->assertStringContainsString( home_url( '/events/yoga/2027-03-09/' ), $html );
		$this->assertStringNotContainsString( '>Repeats', Details::html( $id, true ) );
	}

	public function test_details_stay_behind_an_event_password(): void {
		$id = $this->event( 'Secret stream', '2027-03-02 19:00:00', '' );
		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'letmein',
			)
		);
		$this->assertSame( '', Details::html( $id ) );
	}

	public function test_all_day_events_show_the_last_day_they_cover(): void {
		$one = $this->event( 'Fair', '2027-03-10 00:00:00' );
		update_post_meta( $one, '_datelark_all_day', true );
		update_post_meta( $one, '_datelark_end', '2027-03-10 00:00:00' );
		wp_update_post( array( 'ID' => $one ) );
		// Without the calendar row, whose label has " to " in it.
		$html = Details::html( $one, false, false );
		$this->assertStringContainsString( 'datetime="2027-03-10"', $html );
		$this->assertStringContainsString( 'All day', $html );
		$this->assertStringNotContainsString( ' to ', $html );

		$three = $this->event( 'Festival', '2027-03-10 00:00:00' );
		update_post_meta( $three, '_datelark_all_day', true );
		update_post_meta( $three, '_datelark_end', '2027-03-12 00:00:00' );
		wp_update_post( array( 'ID' => $three ) );
		$html = Details::html( $three );
		$this->assertStringContainsString( 'datetime="2027-03-12"', $html );
		$this->assertStringNotContainsString( 'datetime="2027-03-13"', $html );
	}

	public function test_time_zone_name_shows_only_when_it_differs_from_the_site(): void {
		$id = $this->event( 'Call', '2027-03-10 19:00:00' );
		$this->assertStringNotContainsString( '(UTC)', Details::html( $id ) );
		update_post_meta( $id, '_datelark_timezone', 'Europe/Paris' );
		wp_update_post( array( 'ID' => $id ) );
		$this->assertStringContainsString( '(Europe/Paris)', Details::html( $id ) );
	}

	public function test_timed_events_over_several_days_pair_dates_with_times(): void {
		$late = $this->event( 'Late show', '2027-03-10 22:00:00' );
		update_post_meta( $late, '_datelark_end', '2027-03-11 00:00:00' );
		wp_update_post( array( 'ID' => $late ) );
		$html = Details::html( $late, false, false );
		$this->assertStringNotContainsString( ' to ', $html, 'Ending at midnight stays one day.' );

		$camp = $this->event( 'Camp', '2027-03-10 09:00:00' );
		update_post_meta( $camp, '_datelark_end', '2027-03-12 17:00:00' );
		wp_update_post( array( 'ID' => $camp ) );
		$html = Details::html( $camp );
		$this->assertStringContainsString( 'datetime="2027-03-10T09:00"', $html );
		$this->assertStringContainsString( 'datetime="2027-03-12T17:00"', $html );
		$this->assertStringNotContainsString( '>Time<', $html );
	}

	public function test_an_event_without_an_end_shows_one_time(): void {
		$id = $this->event( 'Net', '2027-03-10 19:00:00' );
		update_post_meta( $id, '_datelark_end', '2027-03-10 19:00:00' );
		wp_update_post( array( 'ID' => $id ) );
		$html = Details::html( $id, false, false );
		$this->assertStringContainsString( '7:00 pm', $html );
		$this->assertStringNotContainsString( '–', $html );
		$this->assertSame( '7:00 pm', \Datelark\Fields::value( $id, 'time' ) );

		update_post_meta( $id, '_datelark_timezone', 'Europe/Paris' );
		wp_update_post( array( 'ID' => $id ) );
		$this->assertStringContainsString( '7:00 pm (Europe/Paris)', Details::html( $id, false, false ) );

		// A whole day from midnight to midnight is not one moment.
		update_post_meta( $id, '_datelark_start', '2027-03-10 00:00:00' );
		update_post_meta( $id, '_datelark_end', '2027-03-11 00:00:00' );
		wp_update_post( array( 'ID' => $id ) );
		$this->assertStringContainsString( '12:00 am – 12:00 am', Details::html( $id, false, false ) );
	}

	public function test_categories_show_in_classic_themes_and_in_the_block_when_asked(): void {
		$cats = self::factory()->term->create_many( 2, array( 'taxonomy' => PostTypes::CATEGORY ) );
		wp_update_term( $cats[0], PostTypes::CATEGORY, array( 'name' => 'Nets & talks' ) );
		wp_update_term( $cats[1], PostTypes::CATEGORY, array( 'name' => 'Meetings' ) );
		$none  = $this->event( 'None', '2027-03-10 19:00:00' );
		$one   = $this->event( 'One', '2027-03-11 19:00:00', '', array( $cats[0] ) );
		$two   = $this->event( 'Two', '2027-03-12 19:00:00', '', $cats );
		$block = static function ( int $id, string $attributes ): string {
			return ( new \WP_Block( parse_blocks( '<!-- wp:datelark/event-details ' . $attributes . ' /-->' )[0], array( 'postId' => $id ) ) )->render();
		};

		$link = static fn( int $term, string $name ): string => '<a href="' . esc_url( get_term_link( $term, PostTypes::CATEGORY ) ) . '" rel="tag">' . $name . '</a>';
		$html = $block( $one, '{"showCategories":true}' );
		$this->assertStringContainsString( '>Category<', $html );
		$this->assertStringContainsString( $link( $cats[0], 'Nets &amp; talks' ), $html );
		$html = $block( $two, '{"showCategories":true}' );
		$this->assertStringContainsString( '>Categories<', $html );
		$this->assertStringContainsString( $link( $cats[1], 'Meetings' ) . ', ' . $link( $cats[0], 'Nets &amp; talks' ), $html );

		$this->assertStringNotContainsString( 'Categor', $block( $none, '{"showCategories":true}' ) );
		$this->assertStringNotContainsString( 'Categor', $block( $two, '{}' ), 'Off by default: the template shows them already.' );
		$this->assertStringNotContainsString( 'Categor', $block( $two, '{"layout":"compact","showCategories":true}' ) );

		switch_theme( 'twentytwentyone' );
		$this->go_to( get_permalink( $two ) );
		the_post();
		$html = apply_filters( 'the_content', 'Text' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$this->assertSame( 1, substr_count( $html, '>Categories<' ) );
	}
}
