<?php
/**
 * Two or more times on one day of a repeating event: each has an address,
 * a page, a calendar file and an identifier of its own.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Calendar;
use Datelark\Clock;
use Datelark\Continuation;
use Datelark\Details;
use Datelark\EventNavigation;
use Datelark\Feed;
use Datelark\Importer;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Redirects;
use Datelark\Schema;
use Datelark\Series;
use Datelark\TecSource;
use Datelark\Tests\Support\TecData;

/**
 * Checks days with several times.
 */
class SeveralTimesTest extends TestCase {

	/**
	 * Redirects captured instead of sent, as "status address".
	 *
	 * @var string[]
	 */
	private array $redirects = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		update_option( 'time_format', 'H:i' );
		Clock::freeze( new \DateTimeImmutable( '2027-04-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
		$this->redirects = array();
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		Permalinks::set_current( null );
		Clock::freeze( null );
		$_GET = array();
		unset( $_SERVER['PATH_INFO'] );
		parent::tear_down();
	}

	/**
	 * Records a redirect and stops it.
	 *
	 * @param string $location Address.
	 * @param int    $status   Redirect status.
	 */
	public function capture_redirect( $location, $status ) {
		$this->redirects[] = $status . ' ' . $location;
		return false;
	}

	/**
	 * Guided tours: 10 April 2027 at 10:00, 13:30 and 16:00, and 17 April at 10:00.
	 *
	 * @param array<string, mixed> $meta Other meta.
	 */
	private function tours( array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'Tour',
				'post_name'   => 'tour',
				'meta_input'  => $meta + array(
					'_datelark_start'    => '2027-04-10 10:00:00',
					'_datelark_end'      => '2027-04-10 11:00:00',
					'_datelark_timezone' => 'UTC',
					'_datelark_rdates'   => array( '2027-04-10 13:30:00', '2027-04-10 16:00:00', '2027-04-17 10:00:00' ),
				),
			)
		);
	}

	/**
	 * Changes an event's extra dates, as a save does.
	 *
	 * @param int      $id     Event.
	 * @param string   $start  First start.
	 * @param string[] $rdates Extra dates.
	 */
	private function set_dates( int $id, string $start, array $rdates ): void {
		update_post_meta( $id, '_datelark_start', $start );
		update_post_meta( $id, '_datelark_end', gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC +1 hour' ) ) );
		update_post_meta( $id, '_datelark_rdates', $rdates );
		Occurrences::rebuild( $id );
	}

	public function test_the_first_time_keeps_its_address_and_later_ones_add_theirs(): void {
		$id = $this->tours();
		$this->assertSame( home_url( '/events/tour/2027-04-10/' ), Permalinks::occurrence_url( $id, '2027-04-10 10:00:00' ) );
		$this->assertSame( home_url( '/events/tour/2027-04-10/' ), Permalinks::occurrence_url( $id, '2027-04-10' ) );
		$this->assertSame( home_url( '/events/tour/2027-04-10/13-30/' ), Permalinks::occurrence_url( $id, '2027-04-10 13:30:00' ) );
		$this->assertSame( home_url( '/events/tour/2027-04-10/16-00/' ), Permalinks::occurrence_url( $id, '2027-04-10 16:00:00' ) );
		$this->assertSame( home_url( '/events/tour/2027-04-17/' ), Permalinks::occurrence_url( $id, '2027-04-17 10:00:00' ) );
	}

	/**
	 * Permalink structures.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_structures(): array {
		return array(
			'pretty'                => array( '/%postname%/' ),
			'no slash at the end'   => array( '/%postname%' ),
			'index.php in the path' => array( '/index.php/%postname%/' ),
			'plain'                 => array( '' ),
		);
	}

	/**
	 * Every time opens its own page, in every permalink style.
	 *
	 * @dataProvider data_structures
	 *
	 * @param string $structure Permalink structure.
	 */
	public function test_every_time_opens_its_own_page( string $structure ): void {
		$this->use_permalinks( $structure );
		if ( str_starts_with( $structure, '/index.php' ) ) {
			// What the web server passes on for such an address.
			add_filter(
				'do_parse_request',
				static function ( $parse ) {
					$_SERVER['PATH_INFO'] = substr( (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH ), strlen( '/index.php' ) );
					return $parse;
				}
			);
		}
		$id   = $this->tours();
		$urls = array();
		foreach ( array( '10:00', '13:30', '16:00' ) as $time ) {
			$url    = Permalinks::occurrence_url( $id, "2027-04-10 {$time}:00" );
			$urls[] = $url;
			$this->go_to( $url );
			$this->assertFalse( is_404(), $url );
			$this->assertSame( $id, get_queried_object_id(), $url );
			$this->assertSame( "2027-04-10 {$time}:00", Permalinks::current_occurrence()->start_local, $url );
			$this->assertSame( $url, wp_get_canonical_url( $id ) );
			$this->assertSame( $url, Permalinks::seo_url( home_url( '/events/tour/' ) ) );
		}
		$this->assertCount( 3, array_unique( $urls ) );
		$this->assertSame( array(), $this->redirects );
	}

	public function test_titles_tell_the_times_apart(): void {
		$this->tours();
		$this->go_to( home_url( '/events/tour/2027-04-10/13-30/' ) );
		$this->assertStringContainsString( 'Tour – April 10, 2027, 13:30', wp_get_document_title() );
		$this->assertSame( 'Tour – April 10, 2027, 13:30 - Site', Permalinks::seo_title( 'Tour - Site' ) );
		$this->go_to( home_url( '/events/tour/2027-04-17/' ) );
		$this->assertStringNotContainsString( '10:00', wp_get_document_title() );
	}

	public function test_an_address_with_a_time_outlives_the_first_time(): void {
		$id = $this->tours();
		$this->set_dates( $id, '2027-04-10 13:30:00', array( '2027-04-17 10:00:00' ) );

		// The time is the day's only one now, and has the day's own address.
		$this->assertSame( home_url( '/events/tour/2027-04-10/' ), Permalinks::occurrence_url( $id, '2027-04-10 13:30:00' ) );
		$this->go_to( home_url( '/events/tour/2027-04-10/13-30/' ) );
		$this->assertFalse( is_404() );
		$this->assertSame( '2027-04-10 13:30:00', Permalinks::current_occurrence()->start_local );
		$this->assertSame( home_url( '/events/tour/2027-04-10/' ), wp_get_canonical_url( $id ) );
		$this->assertSame( array(), $this->redirects );
	}

	/**
	 * Times that are not one of the day's.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_wrong_times(): array {
		return array(
			'not a time of the day' => array( '2027-04-10/14-00' ),
			'impossible time'       => array( '2027-04-10/25-00' ),
			'on a day without one'  => array( '2027-04-11/13-30' ),
		);
	}

	/**
	 * A wrong time is not found, as a wrong date is.
	 *
	 * @dataProvider data_wrong_times
	 *
	 * @param string $path Day and time.
	 */
	public function test_a_wrong_time_is_not_found( string $path ): void {
		$this->tours();
		$this->go_to( home_url( "/events/tour/{$path}/" ) );
		$this->assertTrue( is_404() );
		$this->assertNull( Permalinks::current_occurrence() );
		$this->assertSame( array(), $this->redirects );
	}

	public function test_a_time_follows_its_day_to_another_event(): void {
		$id   = $this->tours(
			array(
				'_datelark_rrule'  => 'FREQ=WEEKLY;COUNT=6',
				'_datelark_rdates' => array( '2027-04-24 13:30:00', '2027-05-08 13:30:00' ),
			)
		);
		$edit = Series::detach( $id, '2027-04-24' );
		wp_update_post(
			array(
				'ID'          => $edit,
				'post_status' => 'publish',
				'post_name'   => 'tour-edit',
			)
		);
		$part = Continuation::start_part( $id, '2027-05-01' );
		wp_update_post(
			array(
				'ID'          => $part,
				'post_status' => 'publish',
				'post_name'   => 'tour-later',
			)
		);
		update_post_meta( $part, '_datelark_rdates', array( '2027-05-08 13:30:00' ) );
		Occurrences::rebuild( $part );

		$this->go_to( home_url( '/events/tour/2027-04-24/13-30/' ) );
		$this->go_to( home_url( '/events/tour/2027-05-08/13-30/' ) );
		$this->go_to( home_url( '/events/tour/2027-05-08/12-00/' ) ); // The later event does not have this time: its day.
		$this->assertSame(
			array(
				'302 ' . get_permalink( $edit ),
				'302 ' . home_url( '/events/tour-later/2027-05-08/13-30/' ),
				'302 ' . home_url( '/events/tour-later/2027-05-08/' ),
			),
			$this->redirects
		);
	}

	public function test_the_time_survives_a_new_slug_and_a_comment(): void {
		$id = $this->tours();
		$this->go_to( home_url( '/events/tour/2027-04-10/13-30/' ) );
		$this->assertSame( home_url( '/events/walk/2027-04-10/13-30/' ), Permalinks::keep_date( home_url( '/events/walk/' ) ) );

		$form = get_echo( array( Permalinks::class, 'comment_form_field' ) );
		preg_match_all( '/name="([^"]+)" value="([^"]+)"/', $form, $found );
		$comment = get_comment( self::factory()->comment->create( array( 'comment_post_ID' => $id ) ) );
		$_POST   = array_combine( $found[1], $found[2] );
		$back    = Permalinks::comment_redirect( get_permalink( $id ) . '#comment-1', $comment );
		$_POST   = array();
		$this->assertSame( home_url( '/events/tour/2027-04-10/13-30/#comment-1' ), $back );
	}

	public function test_the_page_links_to_the_other_times_and_names_times_in_next_dates(): void {
		$id = $this->tours( array( '_datelark_rdates' => array( '2027-04-10 13:30:00', '2027-04-17 10:00:00', '2027-04-17 15:00:00', '2027-04-24 10:00:00' ) ) );
		$this->go_to( home_url( '/events/tour/2027-04-10/13-30/' ) );
		$html = Details::html( $id );
		$this->assertStringContainsString( '<dt>Other times that day</dt><dd><ul class="datelark-details__dates"><li><a href="' . home_url( '/events/tour/2027-04-10/' ) . '">10:00</a></li></ul></dd>', $html );
		$this->assertStringContainsString( '<li><a href="' . home_url( '/events/tour/2027-04-17/' ) . '">April 17, 2027, 10:00</a></li>', $html );
		$this->assertStringContainsString( '<li><a href="' . home_url( '/events/tour/2027-04-17/15-00/' ) . '">April 17, 2027, 15:00</a></li>', $html );
		$this->assertStringContainsString( '<li><a href="' . home_url( '/events/tour/2027-04-24/' ) . '">April 24, 2027</a></li>', $html );
		// Listed above already.
		$this->assertStringNotContainsString( 'April 10, 2027, 10:00', $html );

		$this->go_to( home_url( '/events/tour/2027-04-24/' ) );
		$this->assertStringNotContainsString( 'Other times that day', Details::html( $id ) );
	}

	public function test_other_places_link_to_the_time(): void {
		$id  = $this->tours();
		$row = Occurrences::at( $id, '2027-04-10', '13-30' );
		$url = home_url( '/events/tour/2027-04-10/13-30/' );
		$this->assertSame( $url, Schema::event( $id, $row )['url'] );
		$this->assertSame( $url . '#event', Schema::event( $id, $row )['@id'] );
		$this->assertSame( $url . '?datelark_ics=1', Calendar::ics_url( $id, $row ) );
		$this->assertStringContainsString( 'URL:' . $url, str_replace( "\r\n ", '', Calendar::ics( $id, $row ) ) );
		$this->assertSame( 'tour-2027-04-10-13-30.ics', Calendar::file_name( $id, $row ) );
		$this->assertSame( 'tour-2027-04-10.ics', Calendar::file_name( $id, Occurrences::on_day( $id, '2027-04-10' ) ) );

		// An event at noon: the tour before it is the one at 10:00, the one after it at 13:30.
		$lunch = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'meta_input'  => array(
					'_datelark_start'    => '2027-04-10 12:00:00',
					'_datelark_end'      => '2027-04-10 13:00:00',
					'_datelark_timezone' => 'UTC',
				),
			)
		);
		$html  = EventNavigation::links_html( $lunch );
		$this->assertStringContainsString( 'href="' . home_url( '/events/tour/2027-04-10/' ) . '"', $html );
		$this->assertStringContainsString( 'href="' . $url . '"', $html );
	}

	public function test_each_time_has_its_own_identifier_in_calendar_files(): void {
		$id   = $this->tours();
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		preg_match_all( '/^UID:(.+)\r$/m', str_replace( "\r\n ", '', Feed::build() ), $found );
		$this->assertSame(
			array(
				"datelark-{$id}-20270410@{$host}",
				"datelark-{$id}-20270410T1330@{$host}",
				"datelark-{$id}-20270410T1600@{$host}",
				"datelark-{$id}-20270417@{$host}",
			),
			$found[1]
		);
	}

	public function test_lists_of_ordinary_events_need_no_extra_queries(): void {
		global $wpdb;
		$id = $this->tours(
			array(
				'_datelark_rrule'  => 'FREQ=WEEKLY;COUNT=6',
				'_datelark_rdates' => array(),
			)
		);
		get_permalink( $id );
		$before = $wpdb->num_queries;
		Permalinks::occurrence_url( $id, '2027-04-17 10:00:00' );
		$this->assertSame( $before, $wpdb->num_queries );

		$many = $this->tours();
		get_permalink( $many );
		get_post_meta( $many );
		$before = $wpdb->num_queries;
		Permalinks::occurrence_url( $many, '2027-04-10 13:30:00' );
		Permalinks::occurrence_url( $many, '2027-04-10 16:00:00' );
		Permalinks::occurrence_url( $many, '2027-04-17 10:00:00' );
		$this->assertLessThanOrEqual( $before + 1, $wpdb->num_queries );
	}

	public function test_old_addresses_with_a_number_reach_that_time(): void {
		TecData::create_tables();
		TecSource::reset();
		$old = TecData::add_event( array( 'post_name' => 'garden-tour' ) );
		TecData::add_occurrences(
			$old,
			array(
				array( '2027-04-10 10:00:00', '2027-04-10 11:00:00' ),
				array( '2027-04-10 13:30:00', '2027-04-10 14:30:00' ),
				array( '2027-04-10 16:00:00', '2027-04-10 17:00:00' ),
				array( '2027-04-17 10:00:00', '2027-04-17 11:00:00' ),
			)
		);
		$state = Importer::batch( true );
		while ( 'running' === $state['status'] ) {
			$state = Importer::batch();
		}
		$day      = home_url( '/events/garden-tour/2027-04-10/' );
		$expected = array(
			'2027-04-10/'   => $day,
			'2027-04-10/1/' => $day,
			'2027-04-10/2/' => $day . '13-30/',
			'2027-04-10/3/' => $day . '16-00/',
			'2027-04-10/9/' => $day, // The day has no such time: where it went before.
			'2027-04-17/1/' => home_url( '/events/garden-tour/2027-04-17/' ),
		);
		$found    = array();
		$files    = array();
		foreach ( $expected as $path => $url ) {
			$found[ $path ] = Redirects::target( '/event/garden-tour/' . $path );
			$files[ $path ] = Redirects::feed_target( '/event/garden-tour/' . $path, array( 'ical' => '1' ) );
		}
		$plain = Redirects::feed_target(
			'/',
			array(
				'tribe_events'  => 'garden-tour',
				'eventDate'     => '2027-04-10',
				'eventSequence' => '2',
			)
		);
		TecData::drop_tables();
		$this->assertSame( $expected, $found );
		$this->assertSame( array_map( static fn( $url ) => $url . '?datelark_ics=1', $expected ), $files );
		$this->assertSame( $day . '13-30/?datelark_ics=1', $plain );
	}

	/**
	 * The editor is told when an event has a day with several times.
	 */
	public function test_the_preview_says_when_a_day_has_several_times(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ask = static function ( array $rdates, array $exdates = array() ): bool {
			$request = new \WP_REST_Request( 'POST', '/datelark/v1/preview' );
			$request->set_body_params(
				array(
					'start'   => '2027-04-10 10:00:00',
					'end'     => '2027-04-10 11:00:00',
					'rrule'   => 'FREQ=WEEKLY;COUNT=6',
					'rdates'  => $rdates,
					'exdates' => $exdates,
				)
			);
			return rest_get_server()->dispatch( $request )->get_data()['several_times'];
		};
		$this->assertFalse( $ask( array() ) );
		$this->assertFalse( $ask( array( '2027-04-11 13:30:00' ) ) );
		$this->assertTrue( $ask( array( '2027-04-17 13:30:00' ) ) );
		// A skipped day hides the extra time too.
		$this->assertTrue( $ask( array( '2027-04-17 13:30:00' ), array( '2027-04-17' ) ) );
	}
}
