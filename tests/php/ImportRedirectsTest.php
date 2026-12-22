<?php
/**
 * Old address tests: each row of the plan's redirect table, plus the REST
 * routes' permission checks.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Importer;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Redirects;
use Datelark\Series;
use Datelark\TecSource;
use Datelark\Tests\Support\TecData;

/**
 * Checks Redirects and ImportRest.
 */
class ImportRedirectsTest extends TestCase {

	/**
	 * Old event IDs.
	 *
	 * @var array<string, int>
	 */
	private array $old = array();

	public static function wpSetUpBeforeClass(): void {
		TecData::create_tables();
	}

	public static function wpTearDownAfterClass(): void {
		TecData::drop_tables();
	}

	public function set_up(): void {
		parent::set_up();
		TecSource::reset();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();

		$this->old['fair'] = TecData::add_event( array( 'post_name' => 'summer-fair' ) );
		$this->old['yoga'] = TecData::add_event( array( 'post_name' => 'yoga-class' ) );
		TecData::add_occurrences(
			$this->old['yoga'],
			array(
				array( '2027-03-07 18:00:00', '2027-03-07 19:00:00' ),
				array( '2027-03-14 18:00:00', '2027-03-14 19:00:00' ),
			)
		);
		TecData::add_event( array( 'post_name' => 'secret-plan', 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$music = TecData::add_category( 'Music' );
		TecData::link_term( $this->old['fair'], 'tribe_events_cat', 'music' );
		TecData::link_term( $this->old['fair'], 'post_tag', 'free' );
		unset( $music );

		$state = Importer::batch( true );
		while ( 'running' === $state['status'] ) {
			$state = Importer::batch();
		}
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * The copy of an old event.
	 *
	 * @param string $key Key in $this->old.
	 */
	private function copy( string $key ): int {
		return Importer::post_copy( 'tec:event:' . $this->old[ $key ] );
	}

	public function test_single_event(): void {
		$this->assertSame( get_permalink( $this->copy( 'fair' ) ), Redirects::target( '/event/summer-fair/' ) );
		$this->assertSame( home_url( '/events/summer-fair/' ), Redirects::target( '/event/summer-fair/' ) );
	}

	public function test_pro_series_page_goes_to_its_first_copied_event(): void {
		TecData::add_pro_series( 'summer-season', array( $this->old['yoga'], $this->old['fair'] ) );
		$this->assertSame( home_url( '/events/summer-fair/' ), Redirects::target( '/series/summer-season/' ) );
	}

	public function test_pro_series_page_with_no_copied_event_goes_to_the_list(): void {
		TecData::add_pro_series( 'empty-season', array( 999999 ) );
		$this->assertSame( get_post_type_archive_link( PostTypes::EVENT ), Redirects::target( '/series/empty-season/' ) );
	}

	public function test_unknown_series_slug_is_left_alone(): void {
		$this->assertSame( '', Redirects::target( '/series/no-such-series/' ) );
	}

	public function test_one_date_of_a_series(): void {
		$this->assertSame( home_url( '/events/yoga-class/2027-03-14/' ), Redirects::target( '/event/yoga-class/2027-03-14/' ) );
	}

	public function test_a_date_the_series_does_not_have_goes_to_the_series(): void {
		$this->assertSame( home_url( '/events/yoga-class/' ), Redirects::target( '/event/yoga-class/2027-03-15/' ) );
	}

	public function test_dates_of_a_series_that_keeps_its_rule(): void {
		$old   = TecData::add_event( array( 'post_name' => 'choir' ) );
		$dates = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$day     = gmdate( 'Y-m-d', strtotime( "2027-03-01 +{$i} weeks UTC" ) );
			$dates[] = array( $day . ' 18:00:00', $day . ' 19:00:00' );
		}
		TecData::add_occurrences( $old, $dates, 'UTC', "DTSTART:20270301T180000Z\nRRULE:FREQ=WEEKLY" );
		$state = Importer::batch( true );
		while ( 'running' === $state['status'] ) {
			$state = Importer::batch();
		}
		$this->old['choir'] = $old;
		$copy               = $this->copy( 'choir' );
		$this->assertSame( Permalinks::occurrence_url( $copy, '2027-03-08 18:00:00' ), Redirects::target( '/event/choir/2027-03-08/' ) );

		// A date edited on its own in Datelark answers at its own address.
		$edit = Series::detach( $copy, '2027-03-15' );
		wp_update_post( array( 'ID' => $edit, 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( get_permalink( $edit ), Redirects::target( '/event/choir/2027-03-15/' ) );
	}

	public function test_all_dates_of_a_series(): void {
		$this->assertSame( home_url( '/events/yoga-class/' ), Redirects::target( '/event/yoga-class/all/' ) );
	}

	public function test_category(): void {
		$this->assertSame( home_url( '/event-category/music/' ), Redirects::target( '/events/category/music/' ) );
	}

	public function test_tag(): void {
		$this->assertSame( get_tag_link( get_term_by( 'slug', 'free', 'post_tag' ) ), Redirects::target( '/events/tag/free/' ) );
	}

	/**
	 * @dataProvider views
	 *
	 * @param string $path Old view address.
	 */
	public function test_views_go_to_the_events_list( string $path ): void {
		$this->assertSame( home_url( '/events/' ), Redirects::target( $path ) );
	}

	/**
	 * Old view addresses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function views(): array {
		return array(
			'list'      => array( '/events/list/' ),
			'month'     => array( '/events/month/' ),
			'today'     => array( '/events/today/' ),
			'a month'   => array( '/events/2027-03/' ),
			'a day'     => array( '/events/2027-03-14/' ),
			'photo'     => array( '/events/photo/' ),
			'venue'     => array( '/venue/main-hall/' ),
			'organizer' => array( '/organizer/jane/' ),
		);
	}

	public function test_unknown_and_unpublished_addresses_are_left_alone(): void {
		$this->assertSame( '', Redirects::target( '/event/no-such-event/' ) );
		$this->assertSame( '', Redirects::target( '/event/secret-plan/' ) );
		$this->assertSame( '', Redirects::target( '/about-us/' ) );
		$this->assertSame( '', Redirects::target( '/events/some-other-thing/' ) );
	}

	public function test_renamed_address_words_are_followed(): void {
		update_option(
			'tribe_events_calendar_options',
			array(
				'singleEventSlug' => 'evenement',
				'eventsSlug'      => 'agenda',
			)
		);
		Importer::set_redirects( true );
		$this->assertSame( home_url( '/events/summer-fair/' ), Redirects::target( '/evenement/summer-fair/' ) );
		$this->assertSame( home_url( '/events/' ), Redirects::target( '/agenda/list/' ) );
		$this->assertSame( '', Redirects::target( '/event/summer-fair/' ) );
	}

	public function test_saved_words_survive_the_old_settings_being_deleted(): void {
		update_option( 'tribe_events_calendar_options', array( 'singleEventSlug' => 'evenement' ) );
		Importer::set_redirects( true );
		delete_option( 'tribe_events_calendar_options' );
		Importer::set_redirects( true );
		$this->assertSame( home_url( '/events/summer-fair/' ), Redirects::target( '/evenement/summer-fair/' ) );
	}

	/**
	 * Makes any redirect throw, so the test sees it instead of the exit that follows.
	 */
	private function catch_redirects(): void {
		add_filter(
			'wp_redirect',
			static function ( $location, $status ) {
				throw new \RuntimeException( esc_html( $status . ' ' . $location ) );
			},
			10,
			2
		);
	}

	public function test_not_found_old_address_is_sent_on_with_301(): void {
		$this->go_to( home_url( '/event/summer-fair/' ) );
		$this->catch_redirects();
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( '301 ' . home_url( '/events/summer-fair/' ) );
		Redirects::maybe_redirect();
	}

	public function test_a_real_page_at_an_old_address_is_left_alone(): void {
		$parent = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'event',
				'post_status' => 'publish',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'summer-fair',
				'post_parent' => $parent,
				'post_status' => 'publish',
			)
		);
		$this->assertNotSame( '', Redirects::target( '/event/summer-fair/' ) );
		$this->go_to( home_url( '/event/summer-fair/' ) );
		$this->assertFalse( is_404() );
		$this->catch_redirects();
		Redirects::maybe_redirect();
		$this->addToAssertionCount( 1 ); // No exception: no redirect.
	}

	public function test_old_address_is_not_found_once_the_old_plugin_is_off(): void {
		$this->go_to( home_url( '/event/summer-fair/' ) );
		$this->assertTrue( is_404() );
	}

	public function test_switch_off_stops_redirects(): void {
		$this->assertTrue( Importer::redirects_enabled() );
		Importer::set_redirects( false );
		$this->go_to( home_url( '/event/summer-fair/' ) );
		$this->assertTrue( is_404() );
		$this->catch_redirects();
		Redirects::maybe_redirect();
		$this->addToAssertionCount( 1 ); // No exception: no redirect.
	}

	/**
	 * @dataProvider routes
	 *
	 * @param string $method Method.
	 * @param string $route  Route under the namespace.
	 */
	public function test_routes_need_the_import_capability( string $method, string $route ): void {
		$request = new \WP_REST_Request( $method, '/datelark/v1/import/tec' . $route );
		// Valid arguments, so only the permission check can refuse.
		if ( '/redirects' === $route ) {
			$request->set_param( 'enabled', true );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
	}

	/**
	 * Every route.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function routes(): array {
		return array(
			'scan'      => array( 'GET', '' ),
			'preview'   => array( 'POST', '/preview' ),
			'batch'     => array( 'POST', '/batch' ),
			'undo'      => array( 'POST', '/undo' ),
			'keep'      => array( 'POST', '/keep' ),
			'redirects' => array( 'POST', '/redirects' ),
			'report'    => array( 'GET', '/report' ),
		);
	}

	public function test_admin_can_scan_preview_and_read_the_report(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$scan = rest_do_request( new \WP_REST_Request( 'GET', '/datelark/v1/import/tec' ) );
		$this->assertSame( 200, $scan->get_status() );
		// The draft counts too: drafts are copied as drafts.
		$this->assertSame( 3, $scan->get_data()['counts']['events'] );
		$this->assertSame( 'done', $scan->get_data()['state']['status'] );

		$request = new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/preview' );
		$request->set_param( 'phase', 'events' );
		$preview = rest_do_request( $request );
		$this->assertSame( 200, $preview->get_status() );
		$this->assertSame( 'unchanged', $preview->get_data()['items'][0]['action'] );

		$report = rest_do_request( new \WP_REST_Request( 'GET', '/datelark/v1/import/tec/report' ) );
		$this->assertSame( 200, $report->get_status() );
		$this->assertContains( 'summer-fair', array_map( static fn( $row ) => basename( (string) $row['link'] ), $report->get_data() ) );
	}

	public function test_arguments_are_validated(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/preview' );
		$request->set_param( 'phase', 'everything' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );

		$request = new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/redirects' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );

		$request = new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/redirects' );
		$request->set_param( 'enabled', false );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['redirects'] );
	}

	public function test_undo_route_reports_kept_import(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		rest_do_request( new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/keep' ) );
		$response = rest_do_request( new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/undo' ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( PostTypes::EVENT, get_post_type( $this->copy( 'fair' ) ) );
	}
}
