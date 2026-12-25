<?php
/**
 * Venue and organizer pages: addresses, what they show, links to them,
 * privacy, and what search engines are told.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\ContactPage;
use Datelark\Details;
use Datelark\Occurrences;
use Datelark\OrganizerIndex;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Schema;
use Datelark\TecSource;

/**
 * Checks the pages of the datelark_venue and datelark_organizer post types.
 */
class ContactPageTest extends TestCase {

	/**
	 * Venue post ID.
	 *
	 * @var int
	 */
	private int $hall;

	/**
	 * Organizer post ID.
	 *
	 * @var int
	 */
	private int $club;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->hall = $this->contact(
			PostTypes::VENUE,
			'Town hall',
			array(
				'_datelark_address' => '1 Market Street',
				'_datelark_city'    => 'Springfield',
				'_datelark_phone'   => '555 0100',
				'_datelark_website' => 'https://hall.example',
				'_datelark_lat'     => 33.5,
				'_datelark_lng'     => -7.6,
			)
		);
		$this->club = $this->contact(
			PostTypes::ORGANIZER,
			'Book club',
			array(
				'_datelark_email'   => 'jane@club.example',
				'_datelark_phone'   => '555 0199',
				'_datelark_website' => 'https://club.example',
			)
		);
	}

	public function tear_down(): void {
		Clock::freeze( null );
		foreach ( TecSource::CONTACTS as $old ) {
			if ( post_type_exists( $old ) ) {
				unregister_post_type( $old );
			}
		}
		switch_theme( 'default' );
		parent::tear_down();
	}

	/**
	 * A published venue or organizer.
	 *
	 * @param string               $type Post type.
	 * @param string               $name Name.
	 * @param array<string, mixed> $meta Meta.
	 * @param array<string, mixed> $post Other post fields.
	 */
	private function contact( string $type, string $name, array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_title'   => $name,
				'post_content' => '',
				'meta_input'   => $meta,
			)
		);
	}

	/**
	 * An event of one hour at the hall, by the club.
	 *
	 * @param string               $title Title.
	 * @param string               $start Local start.
	 * @param array<string, mixed> $post  Other post fields.
	 * @param array<string, mixed> $meta  Other meta.
	 */
	private function event( string $title, string $start, array $post = array(), array $meta = array() ): int {
		$id = self::factory()->post->create(
			$post + array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => $meta + array(
					'_datelark_start'         => $start,
					'_datelark_end'           => gmdate( 'Y-m-d H:i:s', (int) strtotime( $start . ' UTC +1 hour' ) ),
					'_datelark_timezone'      => 'UTC',
					'_datelark_venue_id'      => $this->hall,
					'_datelark_organizer_ids' => array( $this->club ),
				),
			)
		);
		Occurrences::rebuild( $id );
		return $id;
	}

	/**
	 * The HTML of the page being viewed, through the template of block themes.
	 */
	private function block_page(): string {
		$html = '';
		while ( have_posts() ) {
			the_post();
			$html .= do_blocks( '<!-- wp:post-title {"level":1} /--><!-- wp:post-content /--><!-- wp:datelark/event-details /--><!-- wp:datelark/upcoming-list {"count":10,"followSeriesPage":true,"showSubscribe":false,"listId":"page"} /--><!-- wp:datelark/list-switch /-->' );
		}
		return $html;
	}

	/**
	 * Both kinds of page.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function kinds(): array {
		return array(
			'venue'     => array( 'venue', 'town-hall' ),
			'organizer' => array( 'organizer', 'book-club' ),
		);
	}

	/**
	 * @dataProvider kinds
	 *
	 * @param string $base Address word.
	 * @param string $slug Slug.
	 */
	public function test_page_shows_its_upcoming_events_and_links_to_past_ones( string $base, string $slug ): void {
		$this->event( 'Reading night', '2027-02-20 18:00:00' );
		$this->event( 'Winter fair', '2027-01-20 18:00:00' );
		$this->event(
			'Elsewhere',
			'2027-02-21 18:00:00',
			array(),
			array(
				'_datelark_venue_id'      => 0,
				'_datelark_organizer_ids' => array(),
			)
		);

		$this->go_to( home_url( "/$base/$slug/" ) );
		$this->assertTrue( is_singular( "datelark_$base" ) );
		$html = $this->block_page();
		$this->assertStringContainsString( '<h2>Upcoming events</h2>', $html );
		$this->assertStringContainsString( 'Reading night', $html );
		$this->assertStringNotContainsString( 'Winter fair', $html );
		$this->assertStringNotContainsString( 'Elsewhere', $html );
		$this->assertStringContainsString( 'href="' . home_url( "/$base/$slug/past/" ) . '">Past events</a>', $html );

		$this->go_to( home_url( "/$base/$slug/past/" ) );
		$this->assertTrue( is_singular( "datelark_$base" ) );
		$html = $this->block_page();
		$this->assertStringContainsString( '<h2>Past events</h2>', $html );
		$this->assertStringContainsString( 'Winter fair', $html );
		$this->assertStringNotContainsString( 'Reading night', $html );
		$this->assertStringContainsString( 'href="' . home_url( "/$base/$slug/" ) . '">Upcoming events</a>', $html );
		$this->assertSame( home_url( "/$base/$slug/past/" ), wp_get_canonical_url() );
		$this->assertStringContainsString( ': past events', wp_get_document_title() );
	}

	public function test_no_past_link_without_past_events(): void {
		$this->event( 'Reading night', '2027-02-20 18:00:00' );
		$this->go_to( get_permalink( $this->hall ) );
		$this->assertStringNotContainsString( 'Past events', $this->block_page() );
	}

	/**
	 * Events that lists leave out.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function not_public(): array {
		return array(
			'draft'    => array( array( 'post_status' => 'draft' ), array() ),
			'private'  => array( array( 'post_status' => 'private' ), array() ),
			'password' => array( array( 'post_password' => 'secret' ), array() ),
			'hidden'   => array( array(), array( '_datelark_hidden' => true ) ),
		);
	}

	/**
	 * @dataProvider not_public
	 *
	 * @param array<string, mixed> $post Post fields.
	 * @param array<string, mixed> $meta Meta.
	 */
	public function test_events_that_are_not_public_never_show( array $post, array $meta ): void {
		$meta += array(
			'_datelark_timezone'      => 'UTC',
			'_datelark_venue_id'      => $this->hall,
			'_datelark_organizer_ids' => array( $this->club ),
		);
		$this->event(
			'Secret plan',
			'2027-02-20 18:00:00',
			$post,
			$meta + array(
				'_datelark_start' => '2027-02-20 18:00:00',
				'_datelark_end'   => '2027-02-20 19:00:00',
			)
		);
		$this->event(
			'Secret past',
			'2027-01-20 18:00:00',
			$post,
			$meta + array(
				'_datelark_start' => '2027-01-20 18:00:00',
				'_datelark_end'   => '2027-01-20 19:00:00',
			)
		);
		foreach ( array( $this->hall, $this->club ) as $id ) {
			$this->assertFalse( ContactPage::has_events( $id, false ) );
			$this->assertFalse( ContactPage::has_events( $id, true ) );
			$this->assertContains( $id, ContactPage::unlisted( get_post_type( $id ) ) );
			foreach ( array( get_permalink( $id ), Permalinks::contact_past_url( $id ) ) as $url ) {
				$this->go_to( $url );
				$html = $this->block_page();
				$this->assertStringNotContainsString( 'Secret', $html );
				$this->assertStringNotContainsString( 'href="' . Permalinks::contact_past_url( $id ), $html );
			}
		}
	}

	public function test_venue_details(): void {
		$html = Details::contact_html( $this->hall );
		foreach ( array( '1 Market Street, Springfield', 'Get directions', 'to Town hall', 'openstreetmap.org', 'tel:5550100', 'https://hall.example' ) as $part ) {
			$this->assertStringContainsString( $part, $html );
		}
		$html = Details::contact_html( $this->hall, array( 'directions', 'map', 'phone', 'website' ) );
		$this->assertStringContainsString( '1 Market Street', $html );
		$this->assertStringNotContainsString( '<a ', $html );
		$this->assertSame( '', Details::contact_html( $this->contact( PostTypes::VENUE, 'Bare' ) ) );
	}

	public function test_email_and_phone_show_only_when_turned_on(): void {
		$html = Details::contact_html( $this->club );
		$this->assertStringContainsString( 'https://club.example', $html );
		$this->assertStringNotContainsString( '555', $html );
		$this->assertStringNotContainsString( 'mailto', $html );

		update_post_meta( $this->club, ContactPage::SHOW_META, true );
		$html = Details::contact_html( $this->club );
		$this->assertStringContainsString( 'tel:5550199', $html );
		$this->assertStringNotContainsString( 'jane@club.example', $html, 'The address is written in codes.' );
		$this->assertStringContainsString( 'href="mailto:jane@club.example"', html_entity_decode( $html ) );
	}

	public function test_visitors_cannot_read_email_and_phone_over_rest(): void {
		wp_set_current_user( 0 );
		$meta = rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/datelark_organizer/' . $this->club ) )->get_data()['meta'];
		$this->assertSame( 'https://club.example', $meta['_datelark_website'] );
		foreach ( array( '_datelark_email', '_datelark_phone', ContactPage::SHOW_META ) as $key ) {
			$this->assertArrayNotHasKey( $key, $meta );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new \WP_REST_Request( 'GET', '/wp/v2/datelark_organizer/' . $this->club );
		$request->set_param( 'context', 'edit' );
		$meta = rest_do_request( $request )->get_data()['meta'];
		$this->assertSame( 'jane@club.example', $meta['_datelark_email'] );
		$this->assertFalse( $meta[ ContactPage::SHOW_META ] );
	}

	public function test_a_password_hides_details_and_events(): void {
		$this->event( 'Reading night', '2027-02-20 18:00:00' );
		$this->event( 'Winter fair', '2027-01-20 18:00:00' );
		wp_update_post(
			array(
				'ID'            => $this->hall,
				'post_password' => 'secret',
			)
		);
		$this->go_to( get_permalink( $this->hall ) );
		$html = $this->block_page();
		foreach ( array( 'Market Street', 'Reading night', 'Past events' ) as $part ) {
			$this->assertStringNotContainsString( $part, $html );
		}
		$this->assertFalse( ContactPage::has_page( $this->hall ) );
		$this->assertContains( $this->hall, ContactPage::unlisted( PostTypes::VENUE ) );
	}

	public function test_names_on_event_pages_link_to_published_pages_only(): void {
		$event = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		$html  = Details::html( $event );
		$this->assertStringContainsString( '<a href="' . home_url( '/venue/town-hall/' ) . '">Town hall</a>', $html );
		$this->assertStringContainsString( '<a href="' . home_url( '/organizer/book-club/' ) . '">Book club</a>', $html );
		$this->assertStringNotContainsString( '/venue/', Details::html( $event, true ), 'The short version has the name only.' );

		wp_update_post(
			array(
				'ID'          => $this->hall,
				'post_status' => 'draft',
			)
		);
		$this->assertStringNotContainsString( '/venue/', Details::html( $event ) );
	}

	public function test_a_page_of_the_site_goes_first(): void {
		$event  = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		$parent = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Venue',
				'post_name'  => 'venue',
			)
		);
		$this->go_to( home_url( '/venue/' ) );
		$this->assertTrue( is_page( $parent ) );
		$this->go_to( home_url( '/venue/town-hall/' ) );
		$this->assertTrue( is_singular( PostTypes::VENUE ), 'No page has this address.' );

		$child = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Our hall',
				'post_name'   => 'town-hall',
				'post_parent' => $parent,
			)
		);
		$under = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Prices',
				'post_name'   => 'prices',
				'post_parent' => $child,
			)
		);
		$this->go_to( home_url( '/venue/town-hall/' ) );
		$this->assertTrue( is_page( $child ) );
		$this->go_to( home_url( '/venue/town-hall/prices/' ) );
		$this->assertTrue( is_page( $under ) );
		$this->go_to( home_url( '/venue/town-hall/past/' ) );
		$this->assertTrue( is_404() );
		$this->assertStringNotContainsString( '/venue/', Details::html( $event ) );
		$this->assertContains( $this->hall, ContactPage::unlisted( PostTypes::VENUE ) );
		$this->go_to( home_url( '/organizer/book-club/' ) );
		$this->assertTrue( is_singular( PostTypes::ORGANIZER ) );
	}

	public function test_the_old_plugin_keeps_its_addresses_while_active(): void {
		$event = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		register_post_type(
			TecSource::VENUE,
			array(
				'public'  => true,
				'rewrite' => array(
					'slug'       => 'venue',
					'with_front' => false,
				),
			)
		);
		Permalinks::maybe_flush();
		$old = self::factory()->post->create(
			array(
				'post_type'  => TecSource::VENUE,
				'post_title' => 'Town hall',
				'post_name'  => 'town-hall',
			)
		);
		$this->go_to( home_url( '/venue/town-hall/' ) );
		$this->assertTrue( is_singular( TecSource::VENUE ) );
		$this->assertSame( $old, get_queried_object_id() );
		$html = Details::html( $event );
		$this->assertStringNotContainsString( '/venue/', $html );
		$this->assertStringContainsString( '/organizer/book-club/', $html );

		// No rules are left over from it once it is gone.
		unregister_post_type( TecSource::VENUE );
		Permalinks::maybe_flush();
		$this->go_to( home_url( '/venue/town-hall/' ) );
		$this->assertSame( $this->hall, get_queried_object_id() );
	}

	public function test_plain_permalinks(): void {
		$this->event( 'Winter fair', '2027-01-20 18:00:00' );
		$this->use_permalinks( '' );
		$this->go_to( get_permalink( $this->hall ) );
		$this->assertTrue( is_singular( PostTypes::VENUE ) );
		$this->go_to( Permalinks::contact_past_url( $this->hall ) );
		$this->assertStringContainsString( 'Winter fair', $this->block_page() );
	}

	public function test_empty_pages_stay_out_of_search_engines(): void {
		$robots = function ( string $url ): bool {
			$this->go_to( $url );
			return ! empty( ContactPage::robots( array() )['noindex'] );
		};
		$listed = static fn(): array => wp_list_pluck( ( new \WP_Sitemaps_Posts() )->get_url_list( 1, PostTypes::VENUE ), 'loc' );
		$url    = get_permalink( $this->hall );
		$this->assertTrue( $robots( $url ) );
		$this->assertSame( array(), $listed() );
		$this->assertSame( 'noindex', ContactPage::seo_robots( array( 'index' => 'index' ) )['index'] );
		$this->assertFalse( ContactPage::rank_math_sitemap( array( 'loc' => $url ), 'post', get_post( $this->hall ) ) );
		$this->assertContains( $this->hall, ContactPage::yoast_sitemap( array() ) );

		$event = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		$this->assertFalse( $robots( $url ) );
		$this->assertSame( array( $url ), $listed() );
		$this->assertTrue( $robots( Permalinks::contact_past_url( $this->hall ) ), 'It has no past events.' );

		wp_delete_post( $event, true );
		$this->assertTrue( $robots( $url ) );
		wp_update_post(
			array(
				'ID'           => $this->hall,
				'post_content' => '<!-- wp:paragraph --><p>&nbsp;</p><!-- /wp:paragraph -->',
			)
		);
		$this->assertTrue( $robots( $url ), 'An empty paragraph says nothing.' );
		wp_update_post(
			array(
				'ID'           => $this->hall,
				'post_content' => '<!-- wp:paragraph --><p>Built in 1902.</p><!-- /wp:paragraph -->',
			)
		);
		$this->assertFalse( $robots( $url ) );
		$this->assertSame( array( $url ), $listed() );
	}

	public function test_classic_theme_shows_the_same_once(): void {
		$this->event( 'Reading night', '2027-02-20 18:00:00' );
		$this->event( 'Winter fair', '2027-01-20 18:00:00' );
		wp_update_post(
			array(
				'ID'           => $this->hall,
				'post_content' => 'Built in 1902.',
			)
		);
		$this->go_to( get_permalink( $this->hall ) );
		$html = '';
		while ( have_posts() ) {
			the_post();
			$html .= get_echo( 'the_content' );
		}
		$last = -1;
		foreach ( array( 'Built in 1902.', '1 Market Street', 'Upcoming events', 'Reading night', '/venue/town-hall/past/' ) as $part ) {
			$this->assertSame( 1, substr_count( $html, $part ), $part );
			$this->assertGreaterThan( $last, strpos( $html, $part ), $part );
			$last = strpos( $html, $part );
		}
	}

	public function test_schema_has_the_page_address(): void {
		$event = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		$json  = wp_json_encode( Schema::event( $event, Occurrences::next_or_last( $event ) ), JSON_UNESCAPED_SLASHES );
		$this->assertStringContainsString( '"url":"' . home_url( '/venue/town-hall/' ) . '","sameAs":"https://hall.example"', $json );
		$this->assertStringContainsString( '"url":"' . home_url( '/organizer/book-club/' ) . '","sameAs":"https://club.example"', $json );
	}

	public function test_organizer_query_and_rest(): void {
		$other = $this->contact( PostTypes::ORGANIZER, 'Choir' );
		$both  = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		$this->event( 'Alone', '2027-02-21 18:00:00' );
		update_post_meta( $both, OrganizerIndex::META, array( $this->club, $other ) );
		$ids = static fn( int $organizer ): array => array_map( 'intval', wp_list_pluck( Occurrences::between( '2027-02-01 00:00:00', '2027-03-01 00:00:00', array( 'organizer' => $organizer ) ), 'event_id' ) );
		$this->assertCount( 2, $ids( $this->club ) );
		$this->assertSame( array( $both ), $ids( $other ) );
		$this->assertSame( 1, Occurrences::count_between( '2027-02-01 00:00:00', '2027-03-01 00:00:00', array( 'organizer' => $other ) ) );
		$this->assertSame( array(), $ids( 999999 ) );

		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_query_params(
			array(
				'start'     => '2027-02-01',
				'end'       => '2027-03-01',
				'organizer' => $other,
			)
		);
		$this->assertCount( 1, rest_do_request( $request )->get_data() );
	}

	public function test_index_follows_the_events(): void {
		$rows  = static function (): array {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table itself is checked.
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT organizer_id FROM %i ORDER BY organizer_id', OrganizerIndex::table() ) ) );
		};
		$event = $this->event( 'Reading night', '2027-02-20 18:00:00' );
		$choir = $this->contact( PostTypes::ORGANIZER, 'Choir' );
		$this->assertSame( array( $this->club ), $rows() );
		update_post_meta( $event, OrganizerIndex::META, array( $choir, $this->club, $this->club ) );
		$this->assertSame( array( $this->club, $choir ), $rows() );
		delete_post_meta( $event, OrganizerIndex::META );
		$this->assertSame( array(), $rows() );

		update_post_meta( $event, OrganizerIndex::META, array( $this->club ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', OrganizerIndex::table() ) );
		OrganizerIndex::backfill();
		$this->assertSame( array( $this->club ), $rows() );

		wp_trash_post( $event );
		$this->assertSame( array( $this->club ), $rows() );
		wp_delete_post( $event, true );
		$this->assertSame( array(), $rows() );
	}

	public function test_pages_are_not_in_site_search(): void {
		$this->go_to( home_url( '/?s=Town+hall' ) );
		$this->assertFalse( have_posts() );
	}
}
