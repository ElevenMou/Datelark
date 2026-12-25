<?php
/**
 * Old address tests: each row of the plan's redirect table, plus the REST
 * routes' permission checks.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Calendar;
use Datelark\CalendarPage;
use Datelark\Clock;
use Datelark\Feed;
use Datelark\ImportCopies;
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
		// So does its calendar file, for now: the edit can be undone.
		$this->assertSame( '302 ' . add_query_arg( Calendar::QUERY_VAR, '1', get_permalink( $edit ) ), $this->redirect_of( home_url( '/event/choir/2027-03-15/?ical=1' ) ) );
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

	/**
	 * Old venue and organizer types.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function contacts(): array {
		return array(
			'venue'     => array( TecSource::VENUE, 'venue' ),
			'organizer' => array( TecSource::ORGANIZER, 'organizer' ),
		);
	}

	/**
	 * Imports again and returns the copy of an old item.
	 *
	 * @param string $source Source mark.
	 */
	private function import_again( string $source ): int {
		$state = Importer::batch( true );
		while ( 'running' === $state['status'] ) {
			$state = Importer::batch();
		}
		$copy = ImportCopies::post_copy( $source );
		$this->assertGreaterThan( 0, $copy );
		return $copy;
	}

	/**
	 * @dataProvider contacts
	 *
	 * @param string $type Old post type.
	 * @param string $word Address word.
	 */
	public function test_old_contact_address_finds_the_copy( string $type, string $word ): void {
		$old  = self::factory()->post->create(
			array(
				'post_type'  => $type,
				'post_title' => 'Main place',
				'post_name'  => 'main-place',
			)
		);
		$copy = $this->import_again( "tec:$word:$old" );
		$this->assertSame( '', Redirects::target( "/$word/main-place/" ), 'It has the address itself.' );

		// The owner renames the copy, and deletes the old data.
		wp_update_post(
			array(
				'ID'        => $copy,
				'post_name' => 'new-place',
			)
		);
		$new = home_url( "/$word/new-place/" );
		wp_delete_post( $old, true );
		$this->assertSame( $new, Redirects::target( "/$word/main-place/" ) );
		$this->assertSame( $new, Redirects::target( "/$word/main-place/page/2/" ) );
		$this->assertSame( "301 $new", $this->redirect_of( home_url( "/$word/main-place/" ) ) );

		// Another word in the old addresses, also of two parts.
		$option = get_option( Importer::REDIRECTS_OPTION );
		foreach ( array( 'lieu', 'agenda/lieu' ) as $base ) {
			$option['slugs'][ $word ] = $base;
			update_option( Importer::REDIRECTS_OPTION, $option );
			$this->assertSame( $new, Redirects::target( "/$base/main-place/" ) );
			$status = 301;
			$this->assertSame( home_url( '/events/' ), Redirects::target( "/$base/gone/", $status ) );
			$this->assertSame( 302, $status );
		}

		wp_update_post(
			array(
				'ID'          => $copy,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( home_url( '/events/' ), Redirects::target( '/agenda/lieu/main-place/' ) );
	}

	/**
	 * @dataProvider contacts
	 *
	 * @param string $type Old post type.
	 * @param string $word Address word.
	 */
	public function test_contact_copied_by_an_older_version_is_found( string $type, string $word ): void {
		$old  = self::factory()->post->create(
			array(
				'post_type'  => $type,
				'post_title' => 'Main place',
				'post_name'  => 'main-place',
			)
		);
		$copy = $this->import_again( "tec:$word:$old" );
		add_post_meta( $old, '_wp_old_slug', 'first-place' );
		delete_post_meta( $copy, Importer::SLUG_META );
		wp_update_post(
			array(
				'ID'        => $copy,
				'post_name' => 'new-place',
			)
		);
		foreach ( array( 'main-place', 'first-place' ) as $slug ) {
			$this->assertSame( home_url( "/$word/new-place/" ), Redirects::target( "/$word/$slug/" ), $slug );
		}
		// The next import keeps it, though the copy was edited.
		$this->import_again( "tec:$word:$old" );
		$this->assertSame( 'main-place', get_post_meta( $copy, Importer::SLUG_META, true ) );
	}

	public function test_words_of_the_old_plugin_are_kept_after_it_is_gone(): void {
		register_post_type(
			TecSource::VENUE,
			array(
				'public'  => true,
				'rewrite' => array( 'slug' => 'agenda/lieu' ),
			)
		);
		Importer::set_redirects( true );
		unregister_post_type( TecSource::VENUE );
		Importer::set_redirects( true );
		$slugs = get_option( Importer::REDIRECTS_OPTION )['slugs'];
		$this->assertSame( 'agenda/lieu', $slugs['venue'] );
		$this->assertSame( 'organizer', $slugs['organizer'] );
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

	/**
	 * Requests an address, runs the redirects and returns "status address", or '' when nothing was sent.
	 *
	 * @param string $url Full address.
	 */
	private function redirect_of( string $url ): string {
		$this->go_to( $url );
		$catch = static function ( $location, $status ) {
			throw new \RuntimeException( $status . ' ' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- compared as it is.
		};
		add_filter( 'wp_redirect', $catch, 10, 2 );
		try {
			Redirects::maybe_redirect();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $catch, 10 );
		}
		return '';
	}

	/**
	 * Old subscribe addresses of the whole calendar.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function feeds_of_everything(): array {
		return array(
			'events page'   => array( '/events/?ical=1' ),
			'no slash'      => array( '/events?ical=1' ),
			'capitals'      => array( '/Events/List/?ical=1' ),
			'outlook'       => array( '/events/?outlook-ical=1' ),
			'list'          => array( '/events/list/?ical=1' ),
			'list page'     => array( '/events/list/page/2/?ical=1' ),
			'month'         => array( '/events/month/?ical=1' ),
			'one month'     => array( '/events/month/2026-12/?ical=1' ),
			'a month'       => array( '/events/2026-12/?ical=1' ),
			'a day'         => array( '/events/2026-12-05/?ical=1' ),
			'more in query' => array( '/events/?ical=1&eventDisplay=list' ),
			'plain'         => array( '/?post_type=tribe_events&ical=1&eventDisplay=list' ),
		);
	}

	/**
	 * @dataProvider feeds_of_everything
	 *
	 * @param string $path Old address.
	 */
	public function test_old_calendar_feed_goes_to_the_feed( string $path ): void {
		$this->assertSame( '301 ' . Feed::url(), $this->redirect_of( home_url( $path ) ) );
	}

	public function test_old_category_feed_goes_to_that_categorys_feed(): void {
		$music = (int) get_term_by( 'slug', 'music', PostTypes::CATEGORY )->term_id;
		$jazz  = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => 'jazz',
				'parent'   => $music,
			)
		);
		$this->assertSame( '301 ' . Feed::url( $music ), $this->redirect_of( home_url( '/events/category/music/?ical=1' ) ) );
		$this->assertSame( '301 ' . Feed::url( $music ), $this->redirect_of( home_url( '/events/category/music/month/2026-12/?ical=1' ) ) );
		$this->assertSame( '301 ' . Feed::url( $jazz ), $this->redirect_of( home_url( '/events/category/music/jazz/list/?outlook-ical=1' ) ) );
		$this->assertSame( '301 ' . Feed::url( $music ), $this->redirect_of( home_url( '/?post_type=tribe_events&ical=1&tribe_events_cat=music' ) ) );
	}

	/**
	 * Requests that must never get the feed of everything: it would fill a calendar with unrelated events.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function not_the_whole_feed(): array {
		return array(
			'unknown category'       => array( '/events/category/no-such/?ical=1' ),
			'unknown category, view' => array( '/events/category/no-such/list/?ical=1' ),
			'unknown, plain'         => array( '/?post_type=tribe_events&ical=1&tribe_events_cat=no-such' ),
			'featured only'          => array( '/events/list/featured/?ical=1' ),
			'a tag'                  => array( '/events/tag/free/?ical=1' ),
			'a venue'                => array( '/venue/main-hall/?ical=1' ),
			'an organizer'           => array( '/organizer/jane/?ical=1' ),
			'a search'               => array( '/events/?ical=1&tribe-bar-search=yoga' ),
			'a plain venue'          => array( '/?post_type=tribe_events&ical=1&tribe_venue=main-hall' ),
			'an unknown event'       => array( '/event/no-such-event/?ical=1' ),
			'unknown event, plain'   => array( '/?post_type=tribe_events&tribe_events=no-such-event&ical=1' ),
			'a draft'                => array( '/event/secret-plan/?ical=1' ),
			'ical=0'                 => array( '/events/?ical=0' ),
			'no ical'                => array( '/events/' ),
			'another page'           => array( '/about-us/?ical=1' ),
			'the front page'         => array( '/?ical=1' ),
		);
	}

	/**
	 * @dataProvider not_the_whole_feed
	 *
	 * @param string $path Address.
	 */
	public function test_other_addresses_do_not_get_the_whole_feed( string $path ): void {
		$this->assertStringNotContainsString( Feed::NAME, $this->redirect_of( home_url( $path ) ) );
	}

	public function test_tag_and_venue_addresses_go_where_they_went(): void {
		$this->assertSame( '301 ' . get_tag_link( get_term_by( 'slug', 'free', 'post_tag' ) ), $this->redirect_of( home_url( '/events/tag/free/?ical=1' ) ) );
		$this->assertSame( '302 ' . home_url( '/events/' ), $this->redirect_of( home_url( '/venue/main-hall/?ical=1' ) ) );
	}

	public function test_old_event_file_goes_to_the_events_ics_file(): void {
		$fair = add_query_arg( Calendar::QUERY_VAR, '1', get_permalink( $this->copy( 'fair' ) ) );
		$this->assertSame( '301 ' . $fair, $this->redirect_of( home_url( '/event/summer-fair/?ical=1' ) ) );
		$this->assertSame( '301 ' . $fair, $this->redirect_of( home_url( '/?tribe_events=summer-fair&post_type=tribe_events&ical=1' ) ) );
		$this->assertSame( '301 ' . home_url( '/events/yoga-class/2027-03-14/?datelark_ics=1' ), $this->redirect_of( home_url( '/event/yoga-class/2027-03-14/?ical=1' ) ) );
		$this->assertSame( '301 ' . home_url( '/events/yoga-class/2027-03-14/?datelark_ics=1' ), $this->redirect_of( home_url( '/?tribe_events=yoga-class&eventDate=2027-03-14&ical=1' ) ) );
	}

	public function test_file_of_a_protected_event_ends_as_not_found(): void {
		$fair = $this->copy( 'fair' );
		wp_update_post(
			array(
				'ID'            => $fair,
				'post_password' => 'secret',
			)
		);
		$sent = $this->redirect_of( home_url( '/event/summer-fair/?ical=1' ) );
		$this->assertStringStartsWith( '301 ', $sent );
		$this->go_to( substr( $sent, 4 ) );
		Calendar::serve();
		$this->assertTrue( is_404() );
	}

	public function test_old_feeds_stay_alone_when_switched_off_or_the_old_plugin_runs(): void {
		register_post_type( TecSource::EVENT );
		$this->assertSame( '', $this->redirect_of( home_url( '/events/?ical=1' ) ) );
		unregister_post_type( TecSource::EVENT );
		$this->assertNotSame( '', $this->redirect_of( home_url( '/events/?ical=1' ) ) );
		Importer::set_redirects( false );
		$this->assertSame( '', $this->redirect_of( home_url( '/events/?ical=1' ) ) );
	}

	public function test_own_feed_and_posts_are_never_redirected(): void {
		$this->assertSame( '', $this->redirect_of( add_query_arg( 'ical', '1', Feed::url() ) ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$sent                      = $this->redirect_of( home_url( '/events/?ical=1' ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertSame( '', $sent );
	}

	public function test_renamed_words_and_plain_addresses_reach_the_feed(): void {
		update_option( 'tribe_events_calendar_options', array( 'eventsSlug' => 'agenda' ) );
		Importer::set_redirects( true );
		$this->assertSame( '301 ' . Feed::url(), $this->redirect_of( home_url( '/agenda/list/?ical=1' ) ) );
		$this->use_permalinks( '' );
		$this->assertSame( '301 ' . Feed::url(), $this->redirect_of( home_url( '/?post_type=tribe_events&ical=1' ) ) );
	}

	public function test_a_site_in_a_folder_reaches_the_feed(): void {
		$folder = static fn() => 'http://example.org/town';
		add_filter( 'pre_option_home', $folder );
		$this->assertSame( Feed::url(), Redirects::feed_target( '/town/events/list/', array() ) );
		remove_filter( 'pre_option_home', $folder );
	}

	public function test_category_addresses_that_end_in_a_view_word(): void {
		$music = home_url( '/event-category/music/' );
		foreach ( array( 'list/', 'month/', 'month/2026-12/', '2026-12-05/', 'list/page/3/', 'page/3/' ) as $extra ) {
			$this->assertSame( $music, Redirects::target( '/events/category/music/' . $extra ), $extra );
		}
		$this->assertSame( home_url( '/events/' ), Redirects::target( '/events/category/no-such/list/' ) );
	}

	public function test_a_real_category_named_like_a_view_still_works(): void {
		$make  = static fn( string $slug, int $below ): int => self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'slug'     => $slug,
				'parent'   => $below,
			)
		);
		$list  = $make( 'list', 0 );
		$photo = $make( 'photo', (int) get_term_by( 'slug', 'music', PostTypes::CATEGORY )->term_id );
		$this->assertSame( get_term_link( $list ), Redirects::target( '/events/category/list/' ) );
		$this->assertSame( get_term_link( $list ), Redirects::target( '/events/category/list/list/' ) );
		$this->assertSame( get_term_link( $photo ), Redirects::target( '/events/category/music/photo/' ) );
		// "list" is not under "music", so here it is the view.
		$this->assertSame( home_url( '/event-category/music/' ), Redirects::target( '/events/category/music/list/' ) );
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
	 * Saves the old calendar's word as it was at the import.
	 *
	 * @param string $word Such as "events2".
	 */
	private function old_word( string $word ): void {
		update_option( 'tribe_events_calendar_options', array( 'eventsSlug' => $word ) );
		Importer::set_redirects( true );
	}

	/**
	 * Makes a page.
	 *
	 * @param string $slug   Address.
	 * @param string $status Status.
	 */
	private function page( string $slug, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'My <page> & more',
				'post_name'   => $slug,
				'post_status' => $status,
			)
		);
	}

	public function test_a_renamed_calendar_address_goes_to_the_list_for_now(): void {
		$this->old_word( 'events2' );
		$list = home_url( '/events/' );
		$this->assertSame( '302 ' . $list, $this->redirect_of( home_url( '/events2/' ) ) );
		$this->assertSame( '302 ' . $list, $this->redirect_of( home_url( '/events2' ) ) );
		$this->assertSame( '302 ' . $list, $this->redirect_of( home_url( '/Events2/?utm_source=mail' ) ) );
		// Addresses under it can have no page of the owner's, so they stay permanent.
		$this->assertSame( '301 ' . $list, $this->redirect_of( home_url( '/events2/list/' ) ) );
		$this->assertSame( '301 ' . Feed::url(), $this->redirect_of( home_url( '/events2/?ical=1' ) ) );
		$this->assertSame( '', $this->redirect_of( home_url( '/events2/no-such-thing/' ) ) );
		// The old event word alone was no calendar.
		$this->assertSame( '', Redirects::target( '/event/' ) );
	}

	public function test_an_owners_page_at_the_old_calendar_address_goes_first(): void {
		$this->old_word( 'events2' );
		$page = $this->page( 'events2', 'draft' );
		$this->assertSame( '302 ' . home_url( '/events/' ), $this->redirect_of( home_url( '/events2/' ) ) );
		wp_publish_post( $page );
		$this->assertSame( '', $this->redirect_of( home_url( '/events2/' ) ) );
		$this->assertTrue( is_page( $page ) );
	}

	public function test_the_old_calendar_address_is_left_alone_when_switched_off(): void {
		$this->old_word( 'events2' );
		Importer::set_redirects( false );
		$this->assertSame( '', $this->redirect_of( home_url( '/events2/' ) ) );
		$this->assertTrue( is_404() );
	}

	public function test_the_events_list_is_never_sent_to_itself(): void {
		$status = 301;
		$this->assertSame( '', Redirects::target( '/events/', $status ) );
		$this->assertSame( '', Redirects::target( '/events', $status ) );
		$this->assertSame( 301, $status );
		// Another spelling is another address.
		$this->assertSame( home_url( '/events/' ), Redirects::target( '/Events/', $status ) );
		$this->assertSame( 302, $status );
	}

	public function test_sites_with_index_php_in_their_addresses(): void {
		$this->use_permalinks( '/index.php/%postname%/' );
		$list = home_url( '/index.php/events/' );
		$this->assertSame( $list, get_post_type_archive_link( PostTypes::EVENT ) );
		$this->assertSame( '302 ' . $list, $this->redirect_of( home_url( '/events/' ) ) );
		$this->assertSame( '', Redirects::target( '/index.php/events/' ) );
		$this->assertSame( '301 ' . $list, $this->redirect_of( home_url( '/index.php/events/list/' ) ) );
		$this->assertSame( '301 ' . home_url( '/index.php/event-category/music/' ), $this->redirect_of( home_url( '/index.php/events/category/music/' ) ) );
		$this->assertSame( '301 ' . home_url( '/index.php/events/summer-fair/' ), $this->redirect_of( home_url( '/index.php/event/summer-fair/2027-01-05/' ) ) );
		$this->assertSame( '301 ' . home_url( '/index.php/events/yoga-class/2027-03-14/' ), $this->redirect_of( home_url( '/index.php/event/yoga-class/2027-03-14/' ) ) );
		$this->assertSame( '301 ' . Feed::url(), $this->redirect_of( home_url( '/index.php/events/?ical=1' ) ) );
		$this->assertSame( '301 ' . Feed::url(), $this->redirect_of( home_url( '/index.php?post_type=tribe_events&ical=1' ) ) );
		$this->old_word( 'events2' );
		$this->assertSame( '302 ' . $list, $this->redirect_of( home_url( '/index.php/events2/' ) ) );
	}

	public function test_a_site_in_a_folder_sends_the_old_calendar_on(): void {
		$this->old_word( 'events2' );
		$folder = static fn() => 'http://example.org/town';
		add_filter( 'pre_option_home', $folder );
		$status = 301;
		$url    = Redirects::target( '/town/events2/', $status );
		$own    = Redirects::target( '/town/events/' );
		$index  = Redirects::target( '/town/index.php/events2/' );
		remove_filter( 'pre_option_home', $folder );
		$this->assertSame( 'http://example.org/town/events/', $url );
		$this->assertSame( 302, $status );
		$this->assertSame( '', $own );
		$this->assertSame( 'http://example.org/town/events/', $index );
	}

	public function test_the_importer_names_the_old_calendar_address(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame(
			array(
				'url'        => home_url( '/events/' ),
				'listed'     => true,
				'page'       => null,
				'can_create' => true,
			),
			CalendarPage::info()
		);
		$this->old_word( 'events2' );
		$info = Importer::scan()['calendar'];
		$this->assertSame( home_url( '/events2/' ), $info['url'] );
		$this->assertFalse( $info['listed'] );

		$page = $this->page( 'events2' );
		$info = CalendarPage::info();
		$this->assertSame( 'My <page> & more', $info['page']['title'] );
		$this->assertTrue( $info['page']['published'] );
		$this->assertStringContainsString( 'post=' . $page, $info['page']['edit'] );
		$this->assertFalse( $info['can_create'] );

		$this->use_permalinks( '/index.php/%postname%/' );
		$this->assertSame( home_url( '/index.php/events2/' ), CalendarPage::info()['url'] );
		$this->use_permalinks( '' );
		$this->assertNull( CalendarPage::info() );
		$this->assertWPError( CalendarPage::create() );
	}

	public function test_the_importer_drafts_the_calendar_page_once(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->old_word( 'events2' );
		$request  = new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/page' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['page']['published'] );
		$this->assertFalse( $response->get_data()['can_create'] );

		$page = get_page_by_path( 'events2' );
		$this->assertSame( 'draft', $page->post_status );
		$blocks = parse_blocks( $page->post_content );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'datelark/month-calendar', $blocks[0]['blockName'] );
		$this->assertTrue( $blocks[0]['attrs']['showSearch'] );

		// Again: the same page.
		$this->assertSame( $response->get_data(), rest_do_request( $request )->get_data() );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'page', 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// Published, it answers at the old address.
		wp_publish_post( $page );
		$this->assertSame( '', $this->redirect_of( home_url( '/events2/' ) ) );
		$this->assertTrue( is_page( $page->ID ) );
	}

	/**
	 * @dataProvider old_views
	 *
	 * @param string $old  View saved by the old plugin.
	 * @param string $view View of the page.
	 */
	public function test_the_page_opens_like_the_old_calendar_with_room_for_a_month( string $old, string $view ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( '' !== $old ) {
			update_option( TecSource::SETTINGS_OPTION, array( 'viewOption' => $old ) );
		}
		add_theme_support( 'align-wide' );
		CalendarPage::create();
		$attrs = parse_blocks( get_page_by_path( 'events' )->post_content )[0]['attrs'];
		$this->assertSame( $view, $attrs['defaultView'] );
		$this->assertSame( 'wide', $attrs['align'] );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function old_views(): array {
		return array(
			'month'        => array( 'month', 'month' ),
			'day'          => array( 'day', 'day' ),
			'only in Pro'  => array( 'photo', 'list' ),
			'never chosen' => array( '', 'list' ),
		);
	}

	public function test_the_page_answers_at_the_events_list_address_too(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		CalendarPage::create();
		$page = get_page_by_path( 'events' );
		wp_publish_post( $page );
		$this->go_to( home_url( '/events/' ) );
		$this->assertTrue( is_page( $page->ID ) );
	}

	public function test_the_calendar_page_needs_the_right_to_make_pages(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'import' );
		wp_set_current_user( $user->ID );
		$this->assertFalse( CalendarPage::info()['can_create'] );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'POST', '/datelark/v1/import/tec/page' ) )->get_status() );
		$this->assertNull( get_page_by_path( 'events' ) );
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
			'page'      => array( 'POST', '/page' ),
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
