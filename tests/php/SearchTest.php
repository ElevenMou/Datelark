<?php
/**
 * The search box: matching, the form, and what is never stored.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Month;
use Datelark\Occurrences;
use Datelark\PostTypes;
use Datelark\Search;

/**
 * Searches events and renders both blocks with a search.
 */
class SearchTest extends TestCase {

	/**
	 * REQUEST_URI before the test.
	 *
	 * @var string
	 */
	private string $uri = '';

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		update_option( 'start_of_week', 1 );
		$this->use_permalinks();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- put back as it was in tear_down().
		$this->uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->visit( array() );
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		$_GET                   = array();
		$_SERVER['REQUEST_URI'] = $this->uri;
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Sets the address of the page being rendered.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @param string               $path Path.
	 */
	private function visit( array $args, string $path = '/calendar/' ): void {
		$_GET                   = $args;
		$_SERVER['REQUEST_URI'] = $path . ( $args ? '?' . http_build_query( $args ) : '' );
	}

	/**
	 * Creates a published event on a day, from 19:00 to 21:00.
	 *
	 * @param string               $title Title.
	 * @param string               $day   Y-m-d.
	 * @param array<string, mixed> $post  More post fields.
	 * @param array<string, mixed> $meta  More meta.
	 */
	private function event( string $title, string $day, array $post = array(), array $meta = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'    => PostTypes::EVENT,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => 'Doors open early.',
				'meta_input'   => $meta + array(
					'_datelark_start'    => $day . ' 19:00:00',
					'_datelark_end'      => $day . ' 21:00:00',
					'_datelark_timezone' => 'UTC',
				),
			)
		);
	}

	/**
	 * Creates a venue.
	 *
	 * @param string $name   Name.
	 * @param string $city   City.
	 * @param string $status Post status.
	 */
	private function venue( string $name, string $city = '', string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => $status,
				'post_title'  => $name,
				'meta_input'  => '' === $city ? array() : array( '_datelark_city' => $city ),
			)
		);
	}

	/**
	 * Event IDs found in February 2027, after checking that the count agrees.
	 *
	 * @param string $term Words.
	 * @return int[]
	 */
	private function find( string $term ): array {
		$args = array( 'search' => $term );
		$rows = Occurrences::between( '2027-02-01 00:00:00', '2027-03-01 00:00:00', $args );
		$this->assertSame( count( $rows ), Occurrences::count_between( '2027-02-01 00:00:00', '2027-03-01 00:00:00', $args ), 'count_between() agrees with between().' );
		return array_map( static fn( $row ) => (int) $row->event_id, $rows );
	}

	/**
	 * Renders the calendar.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function calendar( array $attributes = array() ): string {
		$attributes += array(
			'calendarId'    => 'cal',
			'showSearch'    => true,
			'showSubscribe' => false,
		);
		return do_blocks( '<!-- wp:datelark/month-calendar ' . wp_json_encode( $attributes ) . ' /-->' );
	}

	/**
	 * Renders the list. It reads the real clock, so its events are relative to today.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function upcoming( array $attributes = array() ): string {
		$attributes += array(
			'showSearch'    => true,
			'showSubscribe' => false,
		);
		return do_blocks( '<!-- wp:datelark/upcoming-list ' . wp_json_encode( $attributes ) . ' /-->' );
	}

	/**
	 * A day from today, as Y-m-d.
	 *
	 * @param int $days Days ahead.
	 */
	private function ahead( int $days ): string {
		return gmdate( 'Y-m-d', Clock::now()->getTimestamp() + $days * DAY_IN_SECONDS );
	}

	public function test_matches_venue_name_and_city_once(): void {
		$hall  = $this->venue( 'Harbour Hall', 'Lisbon' );
		$here  = $this->event( 'Jazz night', '2027-02-12', array(), array( '_datelark_venue_id' => $hall ) );
		$other = $this->event( 'Harbour walk', '2027-02-13', array(), array( '_datelark_venue_id' => $hall ) );
		$this->event( 'Chess', '2027-02-14', array(), array( '_datelark_venue_id' => $this->venue( 'Library' ) ) );
		$this->event( 'Reading', '2027-02-15' );

		$this->assertSame( array( $here, $other ), $this->find( 'harbour' ), 'Title and venue match together give one row.' );
		$this->assertSame( array( $here, $other ), $this->find( 'LISBON' ) );
		$this->assertSame( array( $here ), $this->find( 'jazz' ) );
		$this->assertSame( array(), $this->find( 'lis_on' ), 'Wildcards are literal in venue fields too.' );
	}

	public function test_unpublished_venues_are_not_searched(): void {
		$this->event( 'Jazz night', '2027-02-12', array(), array( '_datelark_venue_id' => $this->venue( 'Secret cellar', 'Porto', 'draft' ) ) );
		$this->assertSame( array(), $this->find( 'secret' ) );
		$this->assertSame( array(), $this->find( 'porto' ) );
	}

	public function test_password_protected_events_stay_hidden(): void {
		$hall = $this->venue( 'Harbour Hall', 'Lisbon' );
		$this->event( 'Private jazz', '2027-02-12', array( 'post_password' => 'x' ), array( '_datelark_venue_id' => $hall ) );
		$this->assertSame( array(), $this->find( 'jazz' ) );
		$this->assertSame( array(), $this->find( 'lisbon' ) );
	}

	public function test_a_new_venue_city_is_found_at_once(): void {
		$hall  = $this->venue( 'Harbour Hall', 'Lisbon' );
		$event = $this->event( 'Jazz night', '2027-02-12', array(), array( '_datelark_venue_id' => $hall ) );
		$this->assertSame( array(), $this->find( 'porto' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/datelark_venue/' . $hall );
		$request->set_param( 'meta', array( '_datelark_city' => 'Porto' ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( array( $event ), $this->find( 'porto' ) );
	}

	public function test_searches_are_not_stored_in_the_options_table(): void {
		global $wpdb;
		$this->event( 'Jazz night', '2027-02-12' );
		$this->visit( array( Search::ARG => 'jazz' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count  = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_datelark\\_%'" );
		$this->calendar( array( 'showSearch' => false ) );
		$before = $count();
		$this->assertGreaterThan( 0, $before, 'A month without a search is stored.' );

		$this->find( 'jazz' );
		$this->assertStringContainsString( 'Jazz night', $this->calendar() );
		$this->assertSame( $before, $count() );
	}

	public function test_searched_months_ignore_stored_copies(): void {
		$parts  = array( 'search' => 'jazz' );
		$builds = 0;
		$build  = static function () use ( &$builds ): string {
			return 'built ' . ( ++$builds );
		};
		$this->assertSame( 'built 1', Month::cached( $parts, $build ) );
		$this->assertSame( 'built 2', Month::cached( $parts, $build ) );
	}

	/**
	 * Raw argument => cleaned term.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public function terms(): array {
		return array(
			'plain'     => array( 'jazz', 'jazz' ),
			'spaces'    => array( '  jazz  night ', 'jazz night' ),
			'tags'      => array( '<b>jazz</b><script>x</script>', 'jazz' ),
			'slashes'   => array( "O\\'Neill", "O'Neill" ),
			'array'     => array( array( 'jazz' ), '' ),
			'too long'  => array( str_repeat( 'é', 120 ), str_repeat( 'é', 100 ) ),
			'zero'      => array( '0', '0' ),
			'only tags' => array( '<i></i>', '' ),
		);
	}

	/**
	 * @dataProvider terms
	 *
	 * @param mixed  $raw  Argument.
	 * @param string $term Expected.
	 */
	public function test_term_is_cleaned( $raw, string $term ): void {
		$_GET[ Search::ARG ] = $raw;
		$this->assertSame( $term, Search::term() );
	}

	public function test_no_term_in_the_admin_or_feeds(): void {
		$_GET[ Search::ARG ] = 'jazz';
		set_current_screen( 'edit-post' );
		$this->assertSame( '', Search::term() );
		set_current_screen( 'front' );
		$this->assertSame( 'jazz', Search::term() );

		$this->go_to( '/?feed=rss2&' . Search::ARG . '=jazz' );
		$_GET[ Search::ARG ] = 'jazz';
		$this->assertTrue( is_feed() );
		$this->assertSame( '', Search::term() );
	}

	public function test_existing_blocks_do_not_change(): void {
		$this->event( 'Jazz night', '2027-02-12' );
		$this->event( 'Chess', '2027-02-13' );
		$this->event( 'Chess soon', $this->ahead( 5 ) );
		$this->visit( array( Search::ARG => 'jazz' ) );

		$calendar = $this->calendar( array( 'showSearch' => false ) );
		$this->assertStringContainsString( 'Chess', $calendar );
		$this->assertStringNotContainsString( 'role="search"', $calendar );

		$list = $this->upcoming( array( 'showSearch' => false ) );
		$this->assertStringContainsString( 'Chess soon', $list );
		foreach ( array( 'role="search"', 'data-wp-', 'role="status"' ) as $new ) {
			$this->assertStringNotContainsString( $new, $list );
		}
	}

	public function test_new_blocks_and_the_pattern_have_the_box(): void {
		foreach ( array( 'datelark/month-calendar', 'datelark/upcoming-list' ) as $name ) {
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
			$this->assertFalse( $type->attributes['showSearch']['default'] );
			$this->assertTrue( $type->variations[0]['isDefault'] );
			$this->assertTrue( $type->variations[0]['attributes']['showSearch'] );
			$this->assertSame( $type->title, $type->variations[0]['title'] );
		}
		ob_start();
		require DATELARK_DIR . 'patterns/events-page.php';
		$this->assertStringContainsString( '"showSearch":true', (string) ob_get_clean() );
	}

	/**
	 * Each view.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function views(): array {
		return array(
			'month'   => array( 'month' ),
			'list'    => array( 'list' ),
			'summary' => array( 'summary' ),
			'day'     => array( 'day' ),
		);
	}

	/**
	 * @dataProvider views
	 *
	 * @param string $view View.
	 */
	public function test_every_view_follows_the_search( string $view ): void {
		$this->event( 'Jazz night', '2027-02-12' );
		$this->event( 'Chess', '2027-02-12' );
		$args = array(
			'datelark_view_cal' => $view,
			'datelark_day_cal'  => '2027-02-12',
			Search::ARG         => 'jazz',
		);
		if ( 'day' !== $view ) {
			unset( $args['datelark_day_cal'] );
		}
		$this->visit( $args );
		$html = $this->calendar();
		$this->assertStringContainsString( 'Jazz night', $html );
		$this->assertStringNotContainsString( 'Chess', $html );
		$this->assertStringContainsString( 'value="jazz"', $html );
		$state = wp_interactivity_state( 'datelark/month' );
		$this->assertStringContainsString( '1 event matches “jazz”.', $state['calendars']['cal']['announce'] );
	}

	/**
	 * @dataProvider views
	 *
	 * @param string $view View.
	 */
	public function test_no_match_says_so_and_links_to_the_next( string $view ): void {
		$this->event( 'Chess', '2027-02-10' );
		$this->event( 'Jazz night', '2027-04-12' );
		$this->visit(
			array(
				'datelark_view_cal' => $view,
				Search::ARG         => 'jazz',
			)
		);
		$html = $this->calendar();
		$this->assertStringContainsString( 'no events match “jazz”.', $html );
		$this->assertMatchesRegularExpression( '~Next match: ' . ( 'day' === $view ? '[^<]*12' : 'April 2027' ) . '~', $html );
		$this->assertMatchesRegularExpression( '~<a href="[^"]*' . Search::ARG . '=jazz[^"]*"[^>]*>Next match~', $html, 'The search goes along.' );
		$this->assertStringNotContainsString( 'No events in', $html );
		$this->assertMatchesRegularExpression( '~<a href="[^"]*"[^>]*(?<!hidden)>Clear search</a>~', $html );

		$this->visit( array( Search::ARG => 'nothing like it' ) );
		$this->assertStringNotContainsString( 'Next match', $this->calendar() );
	}

	public function test_neighbour_month_matches_are_not_counted(): void {
		// March's grid runs to Sunday 4 April.
		$this->event( 'Jazz night', '2027-04-01' );
		$this->visit(
			array(
				'datelark_month_cal' => '2027-03',
				Search::ARG          => 'jazz',
			)
		);
		$html = $this->calendar();
		$this->assertStringContainsString( 'Jazz night', $html, 'Shown in the grid, on a day of April.' );
		$this->assertStringContainsString( 'March 2027: no events match “jazz”.', $html );
		$this->assertStringContainsString( 'Next match: April 2027', $html );
	}

	public function test_list_follows_the_search_and_counts(): void {
		foreach ( array( 3, 4, 5 ) as $day ) {
			$this->event( 'Jazz ' . $day, $this->ahead( $day ) );
		}
		$this->event( 'Chess', $this->ahead( 2 ) );
		$this->visit( array( Search::ARG => 'jazz' ) );
		$html = $this->upcoming( array( 'count' => 2 ) );
		$this->assertStringContainsString( '3 upcoming events match “jazz”.', $html );
		$this->assertStringContainsString( 'Jazz 3', $html );
		$this->assertStringNotContainsString( 'Jazz 5', $html );
		$this->assertStringNotContainsString( 'Chess', $html );
		$this->assertMatchesRegularExpression( '~datelark-list__next[^>]*' . Search::ARG . '=jazz~', $html );
		$this->assertStringContainsString( 'data-wp-interactive="datelark/search" data-wp-router-region="datelark/list-main"', $html, 'WordPress 6.9 needs both on one element.' );

		$this->visit( array( Search::ARG => 'opera' ) );
		$html = $this->upcoming();
		$this->assertStringContainsString( 'No upcoming events match “opera”.', $html );
		$this->assertStringNotContainsString( 'No upcoming events.', $html );
	}

	public function test_form_keeps_other_arguments_and_resets_pages(): void {
		$this->visit(
			array(
				'lang'               => 'fr',
				'tags'               => array( 'a b', 'c' ),
				'datelark_month_cal' => '2027-03',
				'datelark_list'      => '3',
				'datelark_list_x'    => '2',
				'datelark_photos_x'  => '2',
				Search::ARG          => 'jazz',
			)
		);
		$form = Search::form( 'jazz', 'Search the calendar' );
		$this->assertStringContainsString( '<input type="hidden" name="lang" value="fr">', $form );
		$this->assertStringContainsString( '<input type="hidden" name="tags[0]" value="a b">', $form );
		$this->assertStringContainsString( 'name="datelark_month_cal" value="2027-03"', $form );
		$this->assertStringNotContainsString( 'datelark_list', $form );
		$this->assertStringNotContainsString( 'datelark_photos', $form );
		$this->assertSame( 1, substr_count( $form, 'name="' . Search::ARG . '"' ) );
		$this->assertStringContainsString( 'role="search"', $form );
		$this->assertStringContainsString( 'action="/calendar/"', $form );
		$this->assertMatchesRegularExpression( '~<label for="([^"]+)">Search events</label><input type="search" id="\1"~', $form );
	}

	public function test_form_is_escaped_and_stays_on_this_site(): void {
		$this->visit( array( 'x"><u' => '"><script>alert(1)</script>' ) );
		$form = Search::form( '"><script>alert(1)</script>', 'Search' );
		$this->assertStringNotContainsString( '<script', $form );
		$this->assertStringNotContainsString( '"><u', $form );

		foreach ( array( '//evil.example/', '/\\evil.example/', '///evil.example/' ) as $path ) {
			$this->visit( array(), $path );
			$this->assertSame( '/evil.example/', Search::base_url() );
		}
	}

	public function test_addon_can_replace_the_box(): void {
		$this->event( 'Jazz night', '2027-02-12' );
		$this->event( 'Chess', '2027-02-13' );
		$this->visit( array( Search::ARG => 'jazz' ) );
		$seen = array();
		add_filter(
			'datelark_show_search',
			static function ( $show, $block, $attributes ) use ( &$seen ) {
				$seen[] = array( $show, $block, $attributes['calendarId'] ?? '' );
				return false;
			},
			10,
			3
		);
		$html = $this->calendar();
		$this->assertStringNotContainsString( 'role="search"', $html );
		$this->assertStringNotContainsString( 'Chess', $html, 'The block still follows the search.' );
		$this->assertSame( array( array( true, 'datelark/month-calendar', 'cal' ) ), $seen );

		$this->upcoming( array( 'showSearch' => false ) );
		$this->assertCount( 1, $seen, 'Not asked for blocks without the setting.' );
	}

	public function test_searched_addresses_are_noindex(): void {
		$this->assertArrayNotHasKey( 'noindex', Month::robots( array() ) );
		$_GET[ Search::ARG ] = 'jazz';
		$this->assertTrue( Month::robots( array() )['noindex'] );
	}
}
