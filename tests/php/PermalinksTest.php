<?php
/**
 * Event addresses: a page for each date of a repeating event.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Series;

/**
 * Checks dated addresses, their checks, redirects, canonical links and titles.
 */
class PermalinksTest extends TestCase {

	/**
	 * Redirects captured instead of sent.
	 *
	 * @var string[]
	 */
	private array $redirects = array();

	/**
	 * Statuses of those redirects.
	 *
	 * @var int[]
	 */
	private array $statuses = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
		$this->redirects = array();
		$this->statuses  = array();
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		Permalinks::set_current( null );
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Records a redirect and stops it.
	 *
	 * @param string $location Address.
	 * @param int    $status   Redirect status.
	 */
	public function capture_redirect( $location, $status ) {
		$this->redirects[] = $location;
		$this->statuses[]  = $status;
		return false;
	}

	/**
	 * A published weekly series: Tuesdays 5, 12 and 19 January 2027 at 19:00.
	 *
	 * @param array<string, mixed> $meta Extra meta.
	 * @param string               $slug Post slug.
	 */
	private function series( array $meta = array(), string $slug = 'yoga' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'Yoga',
				'post_name'   => $slug,
				'meta_input'  => array_merge(
					array(
						'_datelark_start'    => '2027-01-05 19:00:00',
						'_datelark_end'      => '2027-01-05 20:00:00',
						'_datelark_timezone' => 'UTC',
						'_datelark_rrule'    => 'FREQ=WEEKLY;BYDAY=TU;COUNT=3',
					),
					$meta
				),
			)
		);
	}

	public function test_every_date_of_a_series_opens_its_own_page(): void {
		$id = $this->series();
		foreach ( array( '2027-01-05', '2027-01-12', '2027-01-19' ) as $day ) {
			$url = Permalinks::occurrence_url( $id, $day . ' 19:00:00' );
			$this->assertSame( home_url( "/events/yoga/{$day}/" ), $url );

			$this->go_to( $url );
			$this->assertTrue( is_singular( PostTypes::EVENT ), $day );
			$this->assertFalse( is_404(), $day );
			$this->assertSame( $id, get_queried_object_id() );
			$this->assertSame( $day . ' 19:00:00', Permalinks::current_occurrence()->start_local );
		}
	}

	/**
	 * Days that are not dates of the series.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_wrong_days(): array {
		return array(
			'not a date of the rule'    => array( '2027-01-06' ),
			'impossible calendar date'  => array( '2027-02-30' ),
			'after the last date'       => array( '2027-03-02' ),
			'a skipped date in between' => array( '2027-01-12' ),
		);
	}

	/**
	 * A wrong date is a 404, with no guessed redirect to the series.
	 *
	 * @dataProvider data_wrong_days
	 *
	 * @param string $day Requested day.
	 */
	public function test_a_wrong_date_is_not_found( string $day ): void {
		$this->series( array( '_datelark_exdates' => array( '2027-01-12' ) ) );
		$this->go_to( home_url( "/events/yoga/{$day}/" ) );
		$this->assertTrue( is_404() );
		$this->assertNull( Permalinks::current_occurrence() );
		$this->assertFalse( apply_filters( 'do_redirect_guess_404_permalink', true ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$this->assertSame( array(), $this->redirects );
	}

	public function test_a_published_one_date_edit_takes_the_visitor_to_the_edit(): void {
		$id      = $this->series();
		$edit_id = Series::detach( $id, '2027-01-12' );
		$this->assertIsInt( $edit_id );

		// While the edit is a draft, the series still shows that date.
		$this->assertSame( Permalinks::SHOW, Permalinks::decide( $id, '2027-01-12' )[0] );

		wp_publish_post( $edit_id );
		Occurrences::rebuild( $id );
		$this->assertSame( array( Permalinks::MOVED, get_permalink( $edit_id ) ), Permalinks::decide( $id, '2027-01-12' ) );

		$this->go_to( home_url( '/events/yoga/2027-01-12/' ) );
		$this->assertSame( array( get_permalink( $edit_id ) ), $this->redirects );
	}

	public function test_a_dated_address_of_a_single_event_goes_to_its_own_page(): void {
		$id = $this->series( array( '_datelark_rrule' => '' ), 'concert' );
		$this->assertFalse( Permalinks::is_series( $id ) );
		$this->assertSame( get_permalink( $id ), Permalinks::occurrence_url( $id, '2027-01-05 19:00:00' ) );
		$this->assertSame( array( Permalinks::REDIRECT, get_permalink( $id ) ), Permalinks::decide( $id, '2027-01-05' ) );
	}

	public function test_only_moves_that_can_be_undone_are_temporary(): void {
		$id   = $this->series( array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU;COUNT=6' ) );
		$edit = Series::detach( $id, '2027-01-12' );
		$part = \Datelark\Continuation::start_part( $id, '2027-01-26' );
		wp_publish_post( $edit );
		wp_update_post(
			array(
				'ID'          => $part,
				'post_status' => 'publish',
				'post_name'   => 'yoga-later',
			)
		);

		$this->go_to( home_url( '/events/yoga/2027-01-12/' ) );
		$this->go_to( home_url( '/events/yoga/2027-02-02/' ) );
		$this->go_to( home_url( '/events/yoga/2027-01-03/' ) ); // Before the first date: the event's page.
		$this->assertSame( array( get_permalink( $edit ), Permalinks::occurrence_url( $part, '2027-02-02' ), get_permalink( $id ) ), $this->redirects );
		$this->assertSame( array( 302, 302, 301 ), $this->statuses );
	}

	public function test_dates_outside_the_stored_rows_go_to_the_series_page(): void {
		// An open-ended daily series keeps a window of rows; older dates fall out of it.
		$id = $this->series(
			array(
				'_datelark_start' => '2027-01-01 08:00:00',
				'_datelark_end'   => '2027-01-01 09:00:00',
				'_datelark_rrule' => 'FREQ=DAILY',
			),
			'daily'
		);
		global $wpdb;
		// Drop the first week, as the row cap does for long-running series.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE event_id = %d AND start_local < %s', \Datelark\Installer::occurrences_table(), $id, '2027-01-08 00:00:00' ) );

		$this->assertSame( array( Permalinks::REDIRECT, get_permalink( $id ) ), Permalinks::decide( $id, '2027-01-03' ) );
		$this->assertSame( array( Permalinks::REDIRECT, get_permalink( $id ) ), Permalinks::decide( $id, '2031-06-01' ) );
		$this->assertSame( Permalinks::SHOW, Permalinks::decide( $id, '2027-01-09' )[0] );
	}

	public function test_canonical_link_and_title_carry_the_date(): void {
		$id = $this->series();
		$this->go_to( home_url( '/events/yoga/2027-01-12/' ) );

		$this->assertSame( home_url( '/events/yoga/2027-01-12/' ), wp_get_canonical_url( $id ) );
		$this->assertStringContainsString( 'Yoga – January 12, 2027', wp_get_document_title() );
		$this->assertSame( 'Yoga – January 12, 2027 - Site', Permalinks::seo_title( 'Yoga - Site' ) );
		$this->assertSame( home_url( '/events/yoga/2027-01-12/' ), apply_filters( 'wpseo_canonical', home_url( '/events/yoga/' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		// The series page keeps its own address.
		$this->go_to( home_url( '/events/yoga/' ) );
		$this->assertSame( home_url( '/events/yoga/' ), wp_get_canonical_url( $id ) );
	}

	public function test_a_draft_has_no_canonical_link(): void {
		$id = $this->series();
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		Permalinks::set_current( Occurrences::on_day( $id, '2027-01-12' ) );
		$this->assertFalse( wp_get_canonical_url( $id ) );
	}

	public function test_plain_permalinks_use_query_arguments(): void {
		$this->use_permalinks( '' );
		$id  = $this->series();
		$url = Permalinks::occurrence_url( $id, '2027-01-12 19:00:00' );
		$this->assertStringContainsString( Permalinks::DATE_VAR . '=2027-01-12', $url );

		$this->go_to( $url );
		$this->assertFalse( is_404() );
		$this->assertSame( '2027-01-12 19:00:00', Permalinks::current_occurrence()->start_local );
	}

	public function test_the_past_list_slug_is_reserved(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'Past',
			)
		);
		$this->assertNotSame( 'past', get_post_field( 'post_name', $id ) );
		$this->go_to( home_url( '/events/past/' ) );
		$this->assertTrue( is_post_type_archive( PostTypes::EVENT ) );
		$this->assertSame( '1', (string) get_query_var( Permalinks::PAST_VAR ) );
	}

	public function test_the_rule_is_stored_and_wins_over_attachments(): void {
		global $wp_rewrite;
		$rules = $wp_rewrite->wp_rewrite_rules();
		$keys  = array_keys( $rules );
		$dated = '^events/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$';
		$this->assertArrayHasKey( $dated, $rules );
		$this->assertLessThan( array_search( 'events/[^/]+/([^/]+)/?$', $keys, true ), array_search( $dated, $keys, true ) );
	}

	public function test_renamed_events_keep_the_date(): void {
		$this->series();
		set_query_var( Permalinks::DATE_VAR, '2027-01-12' );
		$this->assertSame( home_url( '/events/yoga-flow/2027-01-12/' ), apply_filters( 'old_slug_redirect_url', home_url( '/events/yoga-flow/' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
	}

	public function test_comments_return_to_the_date_page(): void {
		$id                            = $this->series();
		$comment                       = get_comment( self::factory()->comment->create( array( 'comment_post_ID' => $id ) ) );
		$_POST[ Permalinks::DATE_VAR ] = '2027-01-12';
		$location                      = apply_filters( 'comment_post_redirect', get_permalink( $id ) . '#comment-' . $comment->comment_ID, $comment ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$held                          = Permalinks::comment_redirect( add_query_arg( 'unapproved', $comment->comment_ID, get_permalink( $id ) ) . '#comment-' . $comment->comment_ID, $comment );
		$_POST[ Permalinks::DATE_VAR ] = '2027-01-13';
		$no_row                        = Permalinks::comment_redirect( get_permalink( $id ), $comment );
		unset( $_POST[ Permalinks::DATE_VAR ] );
		$this->assertSame( home_url( '/events/yoga/2027-01-12/' ) . '#comment-' . $comment->comment_ID, $location );
		$this->assertSame( home_url( '/events/yoga/2027-01-12/?unapproved=' . $comment->comment_ID ) . '#comment-' . $comment->comment_ID, $held );
		$this->assertSame( get_permalink( $id ), $no_row );
	}

	public function test_a_request_in_another_language_does_not_flush(): void {
		delete_option( Permalinks::RULES_OPTION );
		add_filter( 'determine_locale', fn() => 'fr_FR' );
		Permalinks::maybe_flush();
		$this->assertFalse( get_option( Permalinks::RULES_OPTION ) );
	}

	public function test_rest_occurrences_link_to_the_date(): void {
		$id      = $this->series();
		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_query_params(
			array(
				'start' => '2027-01-01',
				'end'   => '2027-02-01',
			)
		);
		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertSame( home_url( '/events/yoga/2027-01-12/' ), $data[1]['link'] );
		$this->assertSame( $id, $data[1]['event_id'] );
	}

	public function test_rules_are_flushed_once_when_they_change(): void {
		delete_option( Permalinks::RULES_OPTION );
		update_option( 'rewrite_rules', array() );
		Permalinks::maybe_flush();
		$this->assertSame( Permalinks::rules_fingerprint(), get_option( Permalinks::RULES_OPTION ) );
		$this->assertArrayHasKey( '^events/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$', (array) get_option( 'rewrite_rules' ) );

		$flushes = did_action( 'generate_rewrite_rules' );
		Permalinks::maybe_flush();
		$this->assertSame( $flushes, did_action( 'generate_rewrite_rules' ) );
	}

	public function test_activation_writes_the_dated_rule_first(): void {
		remove_filter( 'rewrite_rules_array', array( Permalinks::class, 'put_rules_first' ) );
		delete_option( Permalinks::RULES_OPTION );
		\Datelark\Installer::activate();
		$rules = array_keys( (array) get_option( 'rewrite_rules' ) );
		$dated = array_search( '^events/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$', $rules, true );
		$this->assertNotFalse( $dated );
		$this->assertLessThan( array_search( 'events/[^/]+/attachment/([^/]+)/?$', $rules, true ), $dated );
		$this->assertSame( Permalinks::rules_fingerprint(), get_option( Permalinks::RULES_OPTION ) );
	}

	/**
	 * A page.
	 *
	 * @param string $slug   Slug.
	 * @param int    $under  Parent page.
	 * @param string $status Status.
	 */
	private function page( string $slug, int $under = 0, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => $status,
				'post_title'   => 'Page ' . $slug,
				'post_name'    => $slug,
				'post_parent'  => $under,
				'post_content' => 'One<!--nextpage-->Two',
			)
		);
	}

	/**
	 * Opens an address and checks that it shows this page.
	 *
	 * @param string $path Address.
	 * @param int    $id   Page ID.
	 */
	private function assert_shows_page( string $path, int $id ): void {
		$this->go_to( home_url( $path ) );
		$this->assertTrue( is_page( $id ), $path );
		$this->assertFalse( is_404(), $path );
		$this->assertFalse( is_post_type_archive(), $path );
		$this->assertNull( redirect_canonical( home_url( $path ), false ), $path );
	}

	/**
	 * Opens an address and checks that it shows Datelark's list.
	 *
	 * @param string $path Address.
	 */
	private function assert_shows_list( string $path ): void {
		$this->go_to( home_url( $path ) );
		$this->assertTrue( is_post_type_archive( PostTypes::EVENT ), $path );
		$this->assertFalse( is_page(), $path );
	}

	public function test_the_owners_page_goes_before_the_events_list(): void {
		$this->series();
		$this->assert_shows_list( '/events/' );

		$page = $this->page( 'events' );
		$this->assert_shows_page( '/events/', $page );
		$this->go_to( home_url( '/events/page/2/' ) );
		$this->assertTrue( is_page( $page ), 'A list block on the page has pages of its own.' );

		// What Datelark answers under the address stays.
		$this->assert_shows_list( '/events/past/' );
		$this->assertSame( '1', (string) get_query_var( Permalinks::PAST_VAR ) );
		$this->go_to( home_url( '/events/feed/' ) );
		$this->assertTrue( is_feed() );
		$this->assertTrue( is_post_type_archive( PostTypes::EVENT ) );
		$this->go_to( home_url( '/events/feed/datelark-ics/' ) );
		$this->assertTrue( is_feed( 'datelark-ics' ) );
		$this->go_to( home_url( '/events/?s=yoga' ) );
		$this->assertTrue( is_search() );
		$this->assertFalse( is_page() );
		$this->go_to( home_url( '/events/yoga/' ) );
		$this->assertTrue( is_singular( PostTypes::EVENT ) );
		$this->go_to( home_url( '/events/yoga/2027-01-12/' ) );
		$this->assertSame( '2027-01-12 19:00:00', Permalinks::current_occurrence()->start_local );

		wp_delete_post( $page, true );
		$this->assert_shows_list( '/events/' );
	}

	public function test_a_page_not_everyone_can_see_changes_nothing(): void {
		foreach ( array( 'draft', 'private', 'pending', 'trash' ) as $status ) {
			$page = $this->page( 'events', 0, $status );
			$this->assert_shows_list( '/events/' );
			wp_delete_post( $page, true );
		}
		// Published, but another kind of post.
		self::factory()->attachment->create( array( 'post_name' => 'events' ) );
		$this->assert_shows_list( '/events/' );
	}

	public function test_the_list_stays_when_the_page_is_the_front_page(): void {
		$page = $this->page( 'events' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		$this->assert_shows_list( '/events/' );

		// A front page that was turned off does not count.
		update_option( 'show_on_front', 'posts' );
		$this->assert_shows_page( '/events/', $page );
	}

	public function test_pages_under_the_owners_page_open(): void {
		$this->series();
		$events = $this->page( 'events' );
		$hall   = $this->page( 'hall-rental', $events );
		$prices = $this->page( 'prices', $hall );
		$deep   = $this->page( 'groups', $prices );
		$this->assert_shows_page( '/events/hall-rental/', $hall );
		$this->assert_shows_page( '/events/hall-rental/prices/', $prices );
		$this->assert_shows_page( '/events/hall-rental/prices/groups/', $deep );

		$this->go_to( home_url( '/events/hall-rental/2/' ) );
		$this->assertTrue( is_page( $hall ), 'The second part of a page.' );
		$this->assertSame( 2, (int) get_query_var( 'page' ) );

		$this->go_to( home_url( '/events/nothing-here/' ) );
		$this->assertTrue( is_404() );
		$this->go_to( home_url( '/events/hall-rental/nothing/' ) );
		$this->assertTrue( is_404() );

		wp_update_post(
			array(
				'ID'          => $hall,
				'post_status' => 'draft',
			)
		);
		$this->go_to( home_url( '/events/hall-rental/' ) );
		$this->assertFalse( is_page() );
	}

	public function test_a_published_event_goes_before_a_page_of_the_same_name(): void {
		$event = $this->series();
		$page  = $this->page( 'yoga', $this->page( 'events' ) );
		$this->go_to( home_url( '/events/yoga/' ) );
		$this->assertSame( $event, get_queried_object_id() );
		$this->go_to( home_url( '/events/yoga/2027-01-12/' ) );
		$this->assertSame( $event, get_queried_object_id() );

		wp_update_post(
			array(
				'ID'          => $event,
				'post_status' => 'draft',
			)
		);
		$this->assert_shows_page( '/events/yoga/', $page );
	}

	public function test_other_addresses_and_plain_links_are_left_alone(): void {
		$other = $this->page( 'about' );
		$this->page( 'events' );
		$this->assert_shows_page( '/about/', $other );

		$this->use_permalinks( '' );
		$this->go_to( home_url( '/?post_type=' . PostTypes::EVENT ) );
		$this->assertTrue( is_post_type_archive( PostTypes::EVENT ) );
	}

	public function test_the_owners_page_opens_with_index_php_in_the_address(): void {
		$page = $this->page( 'events' );
		$hall = $this->page( 'hall-rental', $page );
		$this->use_permalinks( '/index.php/%postname%/' );
		$this->go_to( home_url( '/index.php/events/' ) );
		$this->assertTrue( is_page( $page ) );
		$this->go_to( home_url( '/index.php/events/hall-rental/' ) );
		$this->assertTrue( is_page( $hall ) );
	}
}
