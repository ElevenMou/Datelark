<?php
/**
 * A repeating event listed once: the query, the list block, the shortcode and
 * the events pages.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Continuation;
use Datelark\Featured;
use Datelark\Hidden;
use Datelark\Occurrences;
use Datelark\PostTypes;
use Datelark\Repeats;
use Datelark\Series;

/**
 * Tests "once" and the text that says how an event repeats.
 */
class RepeatsOnceTest extends TestCase {

	private const FROM = '2027-01-01 00:00:00';
	private const TO   = '2028-01-01 00:00:00';

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->freeze( '2027-01-01 08:00:00' );
		$_GET = array();
	}

	public function tear_down(): void {
		Clock::freeze( null );
		$_GET = array();
		parent::tear_down();
	}

	private function freeze( string $utc ): void {
		Clock::freeze( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * A published event of one hour.
	 *
	 * @param string               $title Title.
	 * @param string               $start Local start.
	 * @param string               $rule  Repeat rule.
	 * @param array<string, mixed> $meta  More meta.
	 * @param array<string, mixed> $post  More post fields.
	 */
	private function event( string $title, string $start, string $rule = '', array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta + array(
					'_datelark_start'    => $start,
					'_datelark_end'      => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC +1 hour' ) ),
					'_datelark_timezone' => 'UTC',
					'_datelark_rrule'    => $rule,
				),
			)
		);
	}

	/**
	 * Rows as "title start".
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param string               $from Range start.
	 * @param string               $to   Range end.
	 * @return string[]
	 */
	private function dates( array $args = array(), string $from = self::FROM, string $to = self::TO ): array {
		return array_map( static fn( $row ) => $row->post_title . ' ' . substr( $row->start_utc, 0, 16 ), Occurrences::between( $from, $to, $args ) );
	}

	private function render( array $attributes ): string {
		return do_blocks( '<!-- wp:datelark/upcoming-list ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	/**
	 * Local time some days from the real today; the list block reads the real clock.
	 *
	 * @param int    $days Days.
	 * @param string $time Time.
	 */
	private function in( int $days, string $time = '10:00:00' ): string {
		return gmdate( 'Y-m-d ', time() + $days * DAY_IN_SECONDS ) . $time;
	}

	public function test_each_event_has_its_first_date_only(): void {
		$this->event( 'Yoga', '2027-01-05 10:00:00', 'FREQ=WEEKLY;BYDAY=TU;COUNT=6' );
		$this->event( 'Talk', '2027-01-06 10:00:00' );
		$this->event( 'Choir', '2027-01-04 10:00:00', 'FREQ=DAILY;COUNT=4' );
		$this->event( 'Fair', '2027-01-20 10:00:00', '', array( '_datelark_rdates' => array( '2027-02-20 10:00:00', '2027-03-20 10:00:00' ) ) );

		$this->assertSame(
			array( 'Choir 2027-01-04 10:00', 'Yoga 2027-01-05 10:00', 'Talk 2027-01-06 10:00', 'Fair 2027-01-20 10:00' ),
			$this->dates( array( 'once' => true ) )
		);
		$this->assertSame( 4, Occurrences::count_between( self::FROM, self::TO, array( 'once' => true ) ) );
		$this->assertCount( 14, $this->dates() );
		$this->assertSame( 14, Occurrences::count_between( self::FROM, self::TO ) );
	}

	public function test_pages_hold_every_event_once(): void {
		$expected = array();
		for ( $i = 0; $i < 7; $i++ ) {
			// All at one moment, so the order falls back to the ID.
			$this->event( "E$i", '2027-01-05 10:00:00', $i % 2 ? 'FREQ=DAILY;COUNT=5' : '' );
			$expected[] = "E$i 2027-01-05 10:00";
		}
		$seen = array();
		for ( $page = 0; $page < 4; $page++ ) {
			$seen[] = $this->dates(
				array(
					'once'   => true,
					'limit'  => 2,
					'offset' => 2 * $page,
				)
			);
		}
		$this->assertSame( array( 2, 2, 2, 1 ), array_map( 'count', $seen ) );
		$this->assertSame( $expected, array_merge( ...$seen ) );
	}

	/**
	 * With every filter, "once" is the full answer with later dates of an event left out.
	 */
	public function test_it_agrees_with_the_full_answer_under_every_filter(): void {
		$music = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY ) );
		$art   = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY ) );
		$hall  = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Old Hall',
			)
		);
		for ( $i = 0; $i < 12; $i++ ) {
			$meta = $i % 3 ? array() : array( '_datelark_venue_id' => $hall );
			if ( 0 === $i % 4 ) {
				$meta[ Featured::META ] = '1';
			}
			$id = $this->event( ( $i % 2 ? 'Jazz ' : 'Clay ' ) . $i, gmdate( 'Y-m-d H:i:s', strtotime( '2027-01-02 09:00:00 UTC' ) + $i * 29 * HOUR_IN_SECONDS ), $i % 5 ? 'FREQ=DAILY;INTERVAL=' . ( 1 + $i % 4 ) . ';COUNT=' . ( 3 + $i ) : '', $meta );
			// Some are in both categories: still once.
			wp_set_object_terms( $id, $i % 3 ? array( $music ) : array( $music, $art ), PostTypes::CATEGORY );
		}
		$filters = array(
			'none'     => array(),
			'category' => array( 'categories' => array( $art ) ),
			'both'     => array( 'categories' => array( $music, $art ) ),
			'venue'    => array( 'venue' => $hall ),
			'search'   => array( 'search' => 'jazz' ),
			'keyword'  => array(
				'keyword' => 'old hall',
				'search'  => 'clay',
			),
			'featured' => array( 'meta' => Featured::query_meta() ),
			'from'     => array( 'from_utc' => '2027-01-09 12:30:00' ),
			'window'   => array(
				'from_utc'   => '2027-01-08 09:30:00',
				'to_utc'     => '2027-01-11 00:00:00',
				'categories' => array( $music ),
			),
			'outside'  => array( 'from_utc' => '2020-01-01 00:00:00' ),
			'nothing'  => array( 'search' => 'opera' ),
		);
		foreach ( $filters as $name => $args ) {
			$first = array();
			foreach ( Occurrences::between( self::FROM, self::TO, $args ) as $row ) {
				$first[ $row->event_id ] ??= $row->id;
			}
			$once = Occurrences::between( self::FROM, self::TO, $args + array( 'once' => true ) );
			$this->assertSame( array_values( $first ), array_column( $once, 'id' ), $name );
			$this->assertSame( count( $first ), Occurrences::count_between( self::FROM, self::TO, $args + array( 'once' => true ) ), $name );
			$this->assertSame( 'nothing' === $name, ! $once, $name );
		}
	}

	public function test_a_date_under_way_counts_until_it_ends(): void {
		$this->event( 'Yoga', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=3', array( '_datelark_end' => '2027-01-05 13:00:00' ) );
		$once = array( 'once' => true );
		$this->assertSame( array( 'Yoga 2027-01-05 10:00' ), $this->dates( $once, '2027-01-05 11:00:00' ) );
		$this->assertSame( array( 'Yoga 2027-01-05 10:00' ), $this->dates( $once, '2027-01-05 13:00:00' ), 'As in the full list.' );
		$this->assertSame( array( 'Yoga 2027-01-06 10:00' ), $this->dates( $once, '2027-01-05 14:00:00' ) );
		$this->assertSame( array(), $this->dates( $once, '2027-01-07 14:00:00' ) );
	}

	public function test_an_edited_date_and_the_parts_of_a_split_series_stay_separate(): void {
		$yoga = $this->event( 'Yoga', '2027-01-05 10:00:00', 'FREQ=WEEKLY;BYDAY=TU;COUNT=10' );
		$edit = Series::detach( $yoga, '2027-01-12' );
		wp_update_post(
			array(
				'ID'          => $edit,
				'post_title'  => 'Yoga outside',
				'post_status' => 'publish',
			)
		);
		$part = Continuation::start_part( $yoga, '2027-02-02' );
		wp_update_post(
			array(
				'ID'          => $part,
				'post_title'  => 'Yoga later',
				'post_status' => 'publish',
			)
		);
		$this->assertSame(
			array( 'Yoga 2027-01-05 10:00', 'Yoga outside 2027-01-12 10:00', 'Yoga later 2027-02-02 10:00' ),
			$this->dates( array( 'once' => true ) )
		);
		$this->assertSame( 'Every Tuesday until January 26, 2027', Repeats::text( $yoga ) );
		$this->assertSame( '', Repeats::text( $edit ), 'One date of its own.' );
		$this->assertStringStartsWith( 'Every Tuesday', Repeats::text( $part ) );
	}

	public function test_the_first_date_is_the_soonest_moment_in_any_time_zone(): void {
		$this->event( 'Tokyo', '2027-01-06 08:00:00', 'FREQ=DAILY;COUNT=2', array( '_datelark_timezone' => 'Asia/Tokyo' ) );
		$this->event( 'New York', '2027-01-05 17:30:00', 'FREQ=DAILY;COUNT=2', array( '_datelark_timezone' => 'America/New_York' ) );
		$this->assertSame( array( 'New York 2027-01-05 22:30', 'Tokyo 2027-01-05 23:00' ), $this->dates( array( 'once' => true ) ) );
	}

	public function test_two_local_times_at_one_moment_are_one_entry(): void {
		// On 28 March 2027 London's clocks jump from 1:00 to 2:00, so 1:30 is the moment of 2:30.
		$this->event(
			'Night',
			'2027-03-28 01:30:00',
			'',
			array(
				'_datelark_rdates'   => array( '2027-03-28 02:30:00' ),
				'_datelark_timezone' => 'Europe/London',
			)
		);
		$this->assertCount( 1, $this->dates( array( 'once' => true ) ) );
		$this->assertSame( 1, Occurrences::count_between( self::FROM, self::TO, array( 'once' => true ) ) );
	}

	public function test_hidden_protected_and_draft_events_stay_out(): void {
		$this->event( 'Open', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=3' );
		$this->event( 'Hidden', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=3', array( Hidden::META => '1' ) );
		$this->event( 'Secret', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=3', array(), array( 'post_password' => 'x' ) );
		$this->event( 'Draft', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=3', array(), array( 'post_status' => 'draft' ) );
		$this->assertSame( array( 'Open 2027-01-05 10:00' ), $this->dates( array( 'once' => true ) ) );
		$this->assertSame( 1, Occurrences::count_between( self::FROM, self::TO, array( 'once' => true ) ) );
	}

	public function test_an_add_on_can_ask_for_it_and_both_answers_are_kept_apart(): void {
		$this->event( 'Yoga', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=3' );
		$this->assertCount( 3, $this->dates() );
		$ask = static fn( $args ) => array( 'once' => '1' ) + $args;
		add_filter( 'datelark_occurrence_query_args', $ask );
		$this->assertCount( 1, $this->dates() );
		$this->assertSame( 1, Occurrences::count_between( self::FROM, self::TO ) );
		remove_filter( 'datelark_occurrence_query_args', $ask );
		$this->assertCount( 3, $this->dates() );
		$this->assertSame( 3, Occurrences::count_between( self::FROM, self::TO ) );
	}

	public function test_the_text(): void {
		$dates = array( '2027-02-20 10:00:00', '2027-03-20 10:00:00' );
		$this->assertSame( '', Repeats::text( $this->event( 'Single', '2027-01-05 10:00:00' ) ) );
		$this->assertSame( 'Every Tuesday', Repeats::text( $this->event( 'Rule', '2027-01-05 10:00:00', 'FREQ=WEEKLY;BYDAY=TU' ) ) );
		$this->assertSame( 'Custom repeat', Repeats::text( $this->event( 'Custom', '2027-01-05 10:00:00', 'FREQ=MONTHLY;BYDAY=MO,TU;BYSETPOS=1' ) ) );
		$this->assertSame( '', Repeats::text( $this->event( 'Once', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=1' ) ) );
		$this->assertSame( 'More dates', Repeats::text( $this->event( 'Once and more', '2027-01-05 10:00:00', 'FREQ=DAILY;COUNT=1', array( '_datelark_rdates' => $dates ) ) ) );

		$extra = $this->event( 'Extra', '2027-01-20 10:00:00', '', array( '_datelark_rdates' => $dates ) );
		$this->assertSame( 'More dates', Repeats::text( $extra ) );
		$this->freeze( '2027-02-20 10:30:00' );
		$this->assertSame( 'More dates', Repeats::text( $extra ), 'One under way and one to come.' );
		$this->freeze( '2027-02-20 11:30:00' );
		$this->assertSame( '', Repeats::text( $extra ), 'Only the last date is left.' );
	}

	public function test_a_series_with_one_date_left_before_a_split_does_not_say_it_repeats(): void {
		$yoga = $this->event( 'Yoga', '2027-01-05 10:00:00', 'FREQ=WEEKLY;BYDAY=TU;COUNT=10' );
		wp_publish_post( Continuation::start_part( $yoga, '2027-01-12' ) );
		$this->assertSame( '', Repeats::text( $yoga ) );
	}

	public function test_the_block(): void {
		Clock::freeze( null );
		$this->event( 'Yoga', $this->in( 3 ), 'FREQ=DAILY;COUNT=9' );
		$this->event( 'Talk', $this->in( 5 ) );
		$this->event( 'Fair', $this->in( 6 ), '', array( '_datelark_rdates' => array( $this->in( 8 ) ) ) );
		$count = static fn( string $html ) => substr_count( $html, '<li ' );

		$plain = $this->render(
			array(
				'count'         => 50,
				'showSubscribe' => false,
			)
		);
		$this->assertSame( 12, $count( $plain ) );
		$this->assertStringNotContainsString( 'datelark-list__repeat', $plain );
		$this->assertSame(
			$plain,
			$this->render(
				array(
					'count'         => 50,
					'showSubscribe' => false,
					'repeatsOnce'   => false,
				)
			)
		);

		foreach ( array( 'list', 'compact' ) as $layout ) {
			$html = $this->render(
				array(
					'repeatsOnce' => true,
					'layout'      => $layout,
				)
			);
			$this->assertSame( 3, $count( $html ), $layout );
			$this->assertSame( 2, substr_count( $html, 'datelark-list__repeat' ), $layout );
			$this->assertStringContainsString( '<span class="datelark-list__repeat">Every day', $html );
			$this->assertStringContainsString( '<span class="datelark-list__repeat">More dates</span>', $html );
			$this->assertStringNotContainsString( 'datelark-list__pages', $html );
		}
		$summary = $this->render(
			array(
				'repeatsOnce' => true,
				'layout'      => 'summary',
			)
		);
		$this->assertSame( 3, $count( $summary ) );
		$this->assertStringNotContainsString( 'Every day', $summary );

		$paged = array(
			'repeatsOnce' => true,
			'count'       => 2,
			'listId'      => 'abc',
		);
		$this->assertStringContainsString( 'datelark_list_abc=2', $this->render( $paged ) );
		$_GET['datelark_list_abc'] = '2';
		$second                    = $this->render( $paged );
		$this->assertSame( 1, $count( $second ) );
		$this->assertStringContainsString( 'Fair', $second );
		$this->assertStringNotContainsString( 'datelark-list__next', $second );

		$_GET = array( 'datelark_search' => 'yoga' );
		$this->assertStringContainsString(
			'1 upcoming event matches',
			$this->render(
				array(
					'repeatsOnce' => true,
					'showSearch'  => true,
				)
			)
		);
		$this->assertStringContainsString( '9 upcoming events match', $this->render( array( 'showSearch' => true ) ) );
	}

	public function test_the_shortcode(): void {
		Clock::freeze( null );
		$this->event( 'Yoga', $this->in( 3 ), 'FREQ=DAILY;COUNT=4' );
		foreach ( array(
			''                 => 4,
			'repeats="all"'    => 4,
			'repeats="often"'  => 4,
			'repeats="once"'   => 1,
			'repeats=" Once "' => 1,
		) as $atts => $entries ) {
			$this->assertSame( $entries, substr_count( do_shortcode( "[datelark_events {$atts}]" ), '<li class="datelark-list__item' ), $atts );
		}
	}

	public function test_more_events_do_not_mean_more_queries(): void {
		Clock::freeze( null );
		for ( $i = 0; $i < 4; $i++ ) {
			$this->event( "Extra $i", $this->in( 3 ), '', array( '_datelark_rdates' => array( $this->in( 9 ) ) ) );
			$split = $this->event( "Split $i", $this->in( 4 ), 'FREQ=DAILY;COUNT=9' );
			wp_publish_post( Continuation::start_part( $split, substr( $this->in( 8 ), 0, 10 ) ) );
		}
		$count = function ( int $events ): int {
			global $wpdb;
			wp_cache_flush();
			Occurrences::flush_cache();
			$before = $wpdb->num_queries;
			$html   = $this->render(
				array(
					'count'       => $events,
					'repeatsOnce' => true,
				)
			);
			$this->assertSame( $events, substr_count( $html, 'datelark-list__repeat' ) );
			return $wpdb->num_queries - $before;
		};
		$this->assertLessThanOrEqual( $count( 1 ) + 2, $count( 12 ) );
	}

	public function test_the_events_pages_say_it_and_other_compact_details_do_not(): void {
		$cat = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => 'classes',
			)
		);
		foreach ( array( 'Yoga', 'Choir' ) as $title ) {
			wp_set_object_terms( $this->event( $title, '2027-01-05 10:00:00', 'FREQ=WEEKLY;BYDAY=TU' ), array( $cat ), PostTypes::CATEGORY );
		}
		$fair = $this->event( 'Fair', '2027-01-20 10:00:00', '', array( '_datelark_rdates' => array( '2027-02-20 10:00:00' ) ) );
		wp_set_object_terms( $fair, array( $cat ), PostTypes::CATEGORY );
		wp_set_object_terms( $this->event( 'Talk', '2027-01-06 10:00:00' ), array( $cat ), PostTypes::CATEGORY );
		Occurrences::flush_cache();

		foreach ( array(
			'archive-datelark_event'      => '/events/',
			'taxonomy-datelark_event_cat' => '/event-category/classes/',
		) as $template => $path ) {
			$this->go_to( home_url( $path ) );
			$this->assertCount( 4, $GLOBALS['wp_query']->posts, $path );
			$markup = (string) file_get_contents( DATELARK_DIR . "templates/{$template}.html" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
			$this->assertSame( 1, preg_match( '#<!-- wp:query .*<!-- /wp:query -->#s', $markup, $query ) );
			$html = do_blocks( $query[0] );
			$this->assertSame( 2, substr_count( $html, '<dt>Repeats</dt><dd>Every Tuesday</dd>' ), $path );
			$this->assertSame( 1, substr_count( $html, '<dt>Repeats</dt><dd>More dates</dd>' ), $path );
			$this->assertStringNotContainsString( 'Repeats', do_blocks( str_replace( ',"showRepeat":true', '', $query[0] ) ), 'A compact block placed before.' );
		}

		ob_start();
		datelark_event_details( $fair, true );
		$this->assertStringNotContainsString( 'Repeats', (string) ob_get_clean() );
	}

	public function test_a_classic_theme_says_it_above_each_excerpt(): void {
		switch_theme( 'twentytwentyone' );
		$this->event( 'Yoga', '2027-01-05 10:00:00', 'FREQ=WEEKLY;BYDAY=TU' );
		$this->go_to( home_url( '/events/' ) );
		$html = '';
		while ( have_posts() ) {
			the_post();
			$html .= apply_filters( 'the_excerpt', 'Text' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		}
		$this->assertStringContainsString( '<dt>Repeats</dt><dd>Every Tuesday</dd>', $html );
	}
}
