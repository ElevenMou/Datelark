<?php
/**
 * The subscribe feed and the subscribe links.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Feed;
use Datelark\Privacy;
use Datelark\PostTypes;
use Datelark\Subscribe;

/**
 * Checks the feed file, its addresses and the links to it.
 */
class FeedTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		update_option( 'blogname', 'Town Hall' );
		$this->use_permalinks();
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * A published event.
	 *
	 * @param string               $title Title.
	 * @param string               $start Local start.
	 * @param array<string, mixed> $meta  More meta.
	 */
	private function event( string $title, string $start, array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta + array(
					'_datelark_start'    => $start,
					'_datelark_end'      => gmdate( 'Y-m-d H:i:s', (int) strtotime( $start . ' UTC +1 hour' ) ),
					'_datelark_timezone' => 'UTC',
				),
			)
		);
	}

	public function test_feed_describes_the_calendar(): void {
		$feed = Feed::build();
		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $feed );
		$this->assertStringContainsString( "NAME:Town Hall events\r\n", $feed );
		$this->assertStringContainsString( "X-WR-CALNAME:Town Hall events\r\n", $feed );
		$this->assertStringContainsString( "REFRESH-INTERVAL;VALUE=DURATION:PT6H\r\n", $feed );
		$this->assertStringContainsString( "X-PUBLISHED-TTL:PT6H\r\n", $feed );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $feed );
	}

	public function test_each_date_of_a_series_is_its_own_event(): void {
		$id   = $this->event( 'Yoga', '2027-02-11 08:00:00', array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) );
		$feed = Feed::build();
		$this->assertSame( 3, substr_count( $feed, 'BEGIN:VEVENT' ) );
		preg_match_all( '/^UID:(.+)\r$/m', $feed, $uids );
		$this->assertCount( 3, array_unique( $uids[1] ) );
		$this->assertStringContainsString( 'UID:datelark-' . $id . '-20270218@', $feed );
		$this->assertStringContainsString( 'DTSTART:20270225T080000Z', $feed );
	}

	public function test_feed_covers_thirty_days_back_and_a_year_ahead(): void {
		$this->event( 'Too old', '2027-01-05 10:00:00' );
		$this->event( 'Recent', '2027-01-20 10:00:00' );
		$this->event( 'Next year', '2028-01-20 10:00:00' );
		$this->event( 'Too far', '2028-03-01 10:00:00' );
		$feed = Feed::build();
		$this->assertStringContainsString( 'SUMMARY:Recent', $feed );
		$this->assertStringContainsString( 'SUMMARY:Next year', $feed );
		$this->assertStringNotContainsString( 'Too old', $feed );
		$this->assertStringNotContainsString( 'Too far', $feed );
	}

	public function test_category_feed_lists_its_category_only(): void {
		$term  = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'name'     => 'Music',
			)
		);
		$music = $this->event( 'Concert', '2027-02-20 19:00:00' );
		wp_set_object_terms( $music, array( $term ), PostTypes::CATEGORY );
		$this->event( 'Bake sale', '2027-02-21 10:00:00' );

		$feed = Feed::build( $term );
		$this->assertStringContainsString( 'SUMMARY:Concert', $feed );
		$this->assertStringNotContainsString( 'Bake sale', $feed );
		$this->assertStringContainsString( 'NAME:Town Hall: Music', $feed );
	}

	public function test_saving_an_event_refreshes_the_cached_feed(): void {
		$id = $this->event( 'First name', '2027-02-20 19:00:00' );
		$this->assertStringContainsString( 'First name', Feed::build() );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'New name',
			)
		);
		$this->assertStringContainsString( 'New name', Feed::build() );
	}

	public function test_a_new_status_alone_refreshes_the_cached_feed(): void {
		$id = $this->event( 'Fair', '2027-03-10 19:00:00' );
		$this->assertStringContainsString( 'SUMMARY:Fair', Feed::build() );
		// Without saving the event, as WP-CLI and other plugins do.
		update_post_meta( $id, '_datelark_status', 'postponed' );
		$feed = Feed::build();
		$this->assertStringContainsString( 'SUMMARY:Postponed: Fair', $feed );
		$this->assertStringContainsString( 'STATUS:TENTATIVE', $feed );
	}

	public function test_feed_addresses_are_routed_to_the_feed(): void {
		$this->assertSame( home_url( '/events/feed/datelark-ics/' ), Feed::url() );
		$this->go_to( Feed::url() );
		$this->assertTrue( is_feed() );
		$this->assertTrue( is_post_type_archive( PostTypes::EVENT ) );
		$this->assertSame( Feed::NAME, get_query_var( 'feed' ) );

		$term = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => 'music',
			)
		);
		$this->assertSame( home_url( '/event-category/music/feed/datelark-ics/' ), Feed::url( $term ) );
		$this->go_to( Feed::url( $term ) );
		$this->assertTrue( is_feed() );
		$this->assertTrue( is_tax( PostTypes::CATEGORY, 'music' ) );
	}

	public function test_core_conditional_get_is_left_to_the_feed(): void {
		$wp                                = new \WP();
		$wp->query_vars                    = array( 'feed' => Feed::NAME );
		$_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'Wed, 01 Jan 2099 00:00:00 GMT';
		Feed::skip_core_conditional_get( $wp );
		$this->assertArrayNotHasKey( 'HTTP_IF_MODIFIED_SINCE', $_SERVER );

		$headers = Feed::headers(
			array(
				'Last-Modified' => 'x',
				'ETag'          => 'y',
				'Content-Type'  => 'z',
			),
			$wp
		);
		$this->assertSame( array( 'Content-Type' => 'z' ), $headers );

		$wp->query_vars = array( 'feed' => 'rss2' );
		$this->assertCount(
			2,
			Feed::headers(
				array(
					'Last-Modified' => 'x',
					'ETag'          => 'y',
				),
				$wp
			)
		);
	}

	public function test_etag_matches_weak_and_listed_tags(): void {
		$cases = array(
			'"abc"'        => true,
			'W/"abc"'      => true,
			'"abc-gzip"'   => true,
			'"zzz", "abc"' => true,
			'"abd"'        => false,
			''             => false,
		);
		foreach ( $cases as $header => $expected ) {
			$_SERVER['HTTP_IF_NONE_MATCH'] = $header;
			$this->assertSame( $expected, Feed::etag_matches( '"abc"' ), $header );
		}
		unset( $_SERVER['HTTP_IF_NONE_MATCH'] );
	}

	public function test_feed_content_type_is_text_calendar(): void {
		$this->assertSame( 'text/calendar', feed_content_type( Feed::NAME ) );
	}

	public function test_subscribe_links_point_at_the_feed(): void {
		$links  = Feed::subscribe_links( 'https://example.com/events/feed/datelark-ics/', 'Town Hall events' );
		$webcal = 'webcal://example.com/events/feed/datelark-ics/';
		$this->assertSame( $webcal, $links['apple'] );
		$this->assertSame( 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $webcal ), $links['google'] );
		$this->assertSame( 'https://outlook.live.com/calendar/0/addfromweb?url=' . rawurlencode( 'https://example.com/events/feed/datelark-ics/' ) . '&name=Town%20Hall%20events', $links['outlook'] );
		$this->assertSame( 'https://outlook.office.com/calendar/0/addfromweb?url=' . rawurlencode( 'https://example.com/events/feed/datelark-ics/' ) . '&name=Town%20Hall%20events', $links['outlook_365'] );
		$this->assertSame( array( 'google', 'apple', 'outlook_365', 'outlook' ), array_keys( $links ) );
	}

	public function test_blocks_show_subscribe_links_by_default(): void {
		$html = do_blocks( '<!-- wp:datelark/upcoming-list /-->' );
		$this->assertStringContainsString( 'class="datelark-subscribe"', $html );
		$this->assertStringContainsString( 'href="webcal://', $html );
		$this->assertStringContainsString( 'calendar.google.com/calendar/r?cid=webcal', $html );
		$this->assertStringContainsString( 'outlook.live.com/calendar/0/addfromweb', $html );
		$this->assertStringContainsString( 'outlook.office.com/calendar/0/addfromweb', $html );
		$this->assertStringContainsString( 'Outlook (Microsoft 365)', $html );
		$this->assertStringContainsString( 'value="' . esc_attr( Feed::url() ) . '" readonly', $html );
		$this->assertStringNotContainsString( 'cdn', $html, 'No outside scripts.' );

		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"sub"} /-->' );
		$this->assertStringContainsString( 'class="datelark-subscribe"', $html );

		$off = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"off","showSubscribe":false} /-->' );
		$this->assertStringNotContainsString( 'datelark-subscribe', $off );
	}

	public function test_a_block_with_one_category_offers_that_categorys_feed(): void {
		$one = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => 'talks',
			)
		);
		$two = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY ) );
		$this->assertSame( $one, Subscribe::feed_term( array( $one ) ) );
		$this->assertSame( 0, Subscribe::feed_term( array( $one, $two ) ) );
		$this->assertSame( 0, Subscribe::feed_term( array( 999999 ) ) );
		$this->assertStringContainsString( '/event-category/talks/feed/datelark-ics/', Subscribe::html( array( $one ) ) );
	}

	public function test_privacy_text_and_plugin_row_links(): void {
		$text = Privacy::policy_text();
		$this->assertStringContainsString( 'class="privacy-policy-tutorial"', $text );
		$this->assertStringContainsString( 'Google Calendar', $text );

		$meta = Privacy::row_meta( array(), plugin_basename( DATELARK_FILE ) );
		$this->assertCount( 2, $meta );
		$this->assertStringContainsString( 'href="https://datelark.moussasaidi.dev/docs/"', $meta[0] );
		$this->assertStringContainsString( '>Documentation<', $meta[0] );
		$this->assertStringContainsString( 'href="https://ko-fi.com/moussasaidi"', $meta[1] );
		$this->assertSame( array(), Privacy::row_meta( array(), 'other/other.php' ) );
	}

	public function test_the_readme_links_to_the_same_documentation(): void {
		$readme = (string) file_get_contents( DATELARK_DIR . 'readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 2, substr_count( $readme, '(' . Privacy::DOCS_URL . ')' ), 'Once in the description, once in the FAQ.' );
	}

	public function test_security_contact_is_the_same_everywhere(): void {
		$readme   = (string) file_get_contents( DATELARK_DIR . 'readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$security = (string) file_get_contents( DATELARK_DIR . 'SECURITY.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		preg_match( '/[\w.+-]+@[\w-]+\.[\w.]+\w/', $security, $address );
		$this->assertNotEmpty( $address );
		$this->assertStringContainsString( $address[0], $readme );
		$this->assertStringContainsString( 'Donate link: ' . Privacy::DONATE_URL, $readme );
	}
}
