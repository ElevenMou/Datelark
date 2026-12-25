<?php
/**
 * Texts and pictures of venues and organizers that were there before their
 * pages existed: an update must not publish them.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\ContactPage;
use Datelark\HiddenText;
use Datelark\ImportCopies;
use Datelark\Installer;
use Datelark\PostTypes;
use Datelark\Schema;

/**
 * Checks which texts are marked in the upgrade, and that marked ones show nowhere.
 */
class HiddenTextTest extends TestCase {

	private const NOTE = 'Gate code is four seven.';

	/**
	 * A venue with a hidden text and picture.
	 *
	 * @var int
	 */
	private int $hall;

	/**
	 * The picture.
	 *
	 * @var int
	 */
	private int $picture;

	public function set_up(): void {
		parent::set_up();
		$this->use_permalinks();
		$this->picture = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->hall    = $this->venue( 'Town hall', array( HiddenText::META => true ) );
		set_post_thumbnail( $this->hall, $this->picture );
	}

	public function tear_down(): void {
		wp_delete_attachment( $this->picture, true );
		switch_theme( 'default' );
		Schema::reset();
		parent::tear_down();
	}

	/**
	 * A venue with the note as its text.
	 *
	 * @param string               $name Name.
	 * @param array<string, mixed> $meta Meta.
	 * @param array<string, mixed> $post Other post fields.
	 */
	private function venue( string $name, array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'    => PostTypes::VENUE,
				'post_status'  => 'publish',
				'post_title'   => $name,
				'post_content' => '<!-- wp:paragraph --><p>' . self::NOTE . '</p><!-- /wp:paragraph -->',
				'post_excerpt' => '',
				'meta_input'   => $meta,
			)
		);
	}

	/**
	 * Upgrades from the version before the pages existed.
	 */
	private function upgrade(): void {
		update_option( Installer::DB_VERSION_OPTION, '2' );
		// Creating tables inside a test would commit its data.
		$tables = static fn(): array => array();
		add_filter( 'dbdelta_create_queries', $tables );
		add_filter( 'dbdelta_insert_queries', $tables );
		Installer::maybe_upgrade();
		remove_filter( 'dbdelta_create_queries', $tables );
		remove_filter( 'dbdelta_insert_queries', $tables );
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::DB_VERSION_OPTION ) );
	}

	/**
	 * A copy of an old venue, as the importer leaves it.
	 *
	 * @param string $old_text Text of the old venue.
	 * @param int    $minutes  Minutes between the import and the last change.
	 * @return int[] Copy, old venue.
	 */
	private function imported( string $old_text, int $minutes ): array {
		$copy = $this->venue( 'Old hall' );
		$old  = self::factory()->post->create(
			array(
				'post_type'    => 'tribe_venue',
				'post_status'  => 'publish',
				'post_content' => $old_text,
			)
		);
		update_post_meta( $copy, ImportCopies::SOURCE_META, 'tec:venue:' . $old );
		update_post_meta( $copy, ImportCopies::AT_META, gmdate( 'Y-m-d H:i:s', strtotime( get_post( $copy )->post_modified_gmt ) - $minutes * 60 ) );
		return array( $copy, $old );
	}

	public function test_upgrade_hides_what_was_never_public(): void {
		$note    = $this->venue( 'With a note' );
		$draft   = $this->venue( 'Draft', array(), array( 'post_status' => 'draft' ) );
		$picture = $this->venue( 'Only a picture', array( '_thumbnail_id' => $this->picture ), array( 'post_content' => '' ) );
		$club    = $this->venue( 'Club', array(), array( 'post_type' => PostTypes::ORGANIZER ) );
		$file    = $this->venue( 'From a file', array( ImportCopies::SOURCE_META => 'file:venue:abc' ) );
		$empty   = $this->venue( 'Nothing to hide', array(), array( 'post_content' => '' ) );
		$event   = $this->venue( 'An event', array(), array( 'post_type' => PostTypes::EVENT ) );
		$chosen  = $this->venue( 'Shown by its owner', array( HiddenText::META => false ) );

		$this->upgrade();
		foreach ( array( $note, $draft, $picture, $club, $file ) as $id ) {
			$this->assertTrue( HiddenText::is_hidden( $id ), get_the_title( $id ) );
		}
		foreach ( array( $empty, $event, $chosen ) as $id ) {
			$this->assertFalse( HiddenText::is_hidden( $id ), get_the_title( $id ) );
		}
		$this->assertCount( 1, get_post_meta( $note, HiddenText::META, false ) );

		$new = $this->venue( 'Made after the update' );
		Installer::create_tables();
		$this->assertFalse( HiddenText::is_hidden( $new ), 'Switching the plugin off and on hides nothing new.' );
	}

	public function test_upgrade_that_stopped_halfway_goes_on(): void {
		$done  = $this->venue( 'Marked, then shown by its owner', array( HiddenText::META => false ) );
		$waits = $this->venue( 'Not reached yet' );
		$this->upgrade();
		$this->assertFalse( HiddenText::is_hidden( $done ) );
		$this->assertTrue( HiddenText::is_hidden( $waits ) );
		$this->assertCount( 1, get_post_meta( $done, HiddenText::META, false ) );
	}

	public function test_more_than_one_batch_is_marked(): void {
		$ids = array();
		for ( $i = 0; $i < 203; $i++ ) {
			$ids[] = $this->venue( 'Venue ' . $i );
		}
		HiddenText::mark_existing();
		$this->assertSame( array(), array_diff( $ids, HiddenText::ids() ) );
	}

	public function test_upgrade_keeps_imported_texts_public(): void {
		$text = '<!-- wp:paragraph --><p>' . self::NOTE . '</p><!-- /wp:paragraph -->';

		list( $untouched )   = $this->imported( 'The old text was changed later.', 0 );
		list( $address )     = $this->imported( $text, 5 );
		list( $rewritten )   = $this->imported( 'Built in 1902.', 5 );
		list( $gone, $old )  = $this->imported( $text, 5 );
		list( $new_picture ) = $this->imported( $text, 5 );
		wp_delete_post( $old, true );
		update_post_meta( $new_picture, '_thumbnail_id', $this->picture );

		$this->upgrade();
		$this->assertFalse( HiddenText::is_hidden( $untouched ), 'Not changed since the import.' );
		$this->assertFalse( HiddenText::is_hidden( $address ), 'Something else was changed.' );
		$this->assertTrue( HiddenText::is_hidden( $rewritten ), 'A new text.' );
		$this->assertTrue( HiddenText::is_hidden( $gone ), 'Changed, and nothing left to compare it with.' );
		$this->assertTrue( HiddenText::is_hidden( $new_picture ), 'A new picture.' );
	}

	public function test_hidden_text_shows_on_no_page_feed_or_embed(): void {
		$image = basename( (string) get_attached_file( $this->picture ), '.jpg' );
		$views = array(
			'text'    => static fn(): string => get_echo( 'the_content' ),
			'excerpt' => static fn(): string => get_the_excerpt(),
			'picture' => static fn(): string => get_the_post_thumbnail() . ( has_post_thumbnail() ? $image : '' ),
			'feed'    => static fn(): string => get_the_content_feed( 'rss2' ) . get_echo( 'the_excerpt_rss' ),
			'blocks'  => static fn(): string => do_blocks( '<!-- wp:post-featured-image /--><!-- wp:post-content /--><!-- wp:post-excerpt /-->' ),
			'embed'   => static fn(): string => (string) wp_json_encode( get_oembed_response_data( get_the_ID(), 600 ) ),
		);
		foreach ( array( true, false ) as $hidden ) {
			update_post_meta( $this->hall, HiddenText::META, $hidden );
			foreach ( $views as $name => $view ) {
				$this->go_to( get_permalink( $this->hall ) );
				the_post();
				$html = $view();
				$this->assertSame( ! $hidden, str_contains( $html, 'Gate code' ) || str_contains( $html, $image ), $name . ( $hidden ? ' hidden' : ' shown' ) );
			}
		}
	}

	public function test_excerpt_of_an_event_on_the_page_of_a_hidden_venue_stays(): void {
		$event = self::factory()->post->create(
			array(
				'post_type'    => PostTypes::EVENT,
				'post_excerpt' => '',
				'post_content' => 'Bring a book.',
			)
		);
		$this->go_to( get_permalink( $this->hall ) );
		the_post();
		$this->assertSame( 'Bring a book.', get_the_excerpt( $event ) );
	}

	public function test_only_the_edit_context_of_the_rest_api_has_it(): void {
		$path = '/wp/v2/' . PostTypes::VENUE . '/' . $this->hall;
		foreach ( array( 'view', 'embed' ) as $context ) {
			$request = new \WP_REST_Request( 'GET', $path );
			$request->set_param( 'context', $context );
			$data = rest_do_request( $request );
			$this->assertSame( 200, $data->get_status() );
			$json = (string) wp_json_encode( rest_get_server()->response_to_data( $data, true ) );
			$this->assertStringNotContainsString( 'Gate code', $json, $context );
			$this->assertStringNotContainsString( 'canola', $json, $context );
			$this->assertStringNotContainsString( HiddenText::META, $json, $context );
			$this->assertSame( 0, $data->get_data()['featured_media'], $context );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'GET', $path );
		$request->set_param( 'context', 'edit' );
		$data = rest_do_request( $request )->get_data();
		$this->assertStringContainsString( 'Gate code', $data['content']['raw'] );
		$this->assertStringContainsString( 'Gate code', $data['content']['rendered'] );
		$this->assertSame( $this->picture, $data['featured_media'] );
		$this->assertTrue( $data['meta'][ HiddenText::META ] );

		// A save of something else keeps the mark; the setting takes it off.
		$request = new \WP_REST_Request( 'POST', $path );
		$request->set_body_params(
			array(
				'title' => 'New name',
				'meta'  => array( '_datelark_city' => 'Springfield' ),
			)
		);
		$data = rest_do_request( $request )->get_data();
		$this->assertTrue( $data['meta'][ HiddenText::META ] );
		$this->assertSame( $this->picture, $data['featured_media'] );
		$request = new \WP_REST_Request( 'POST', $path );
		$request->set_body_params( array( 'meta' => array( HiddenText::META => false ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertFalse( HiddenText::is_hidden( $this->hall ) );
		HiddenText::mark_existing();
		$this->assertFalse( HiddenText::is_hidden( $this->hall ), 'The owner chose to show it.' );
	}

	public function test_search_does_not_tell_what_a_hidden_text_says(): void {
		$find = static function ( string $words, string $route ): array {
			$request = new \WP_REST_Request( 'GET', $route );
			$request->set_param( 'search', $words );
			return wp_list_pluck( rest_do_request( $request )->get_data(), 'id' );
		};
		foreach ( array( '/wp/v2/' . PostTypes::VENUE, '/wp/v2/search' ) as $route ) {
			$this->assertSame( array(), $find( 'Gate code', $route ), $route );
			$this->assertSame( array( $this->hall ), $find( 'Town hall', $route ), $route );
		}
		$open = $this->venue( 'Open house' );
		$this->assertSame( array( $open ), $find( 'Gate code', '/wp/v2/' . PostTypes::VENUE ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertEqualSets( array( $this->hall, $open ), $find( 'Gate code', '/wp/v2/' . PostTypes::VENUE ) );
	}

	public function test_hidden_text_counts_as_none_for_search_engines(): void {
		$listed = static fn(): array => wp_list_pluck( ( new \WP_Sitemaps_Posts() )->get_url_list( 1, PostTypes::VENUE ), 'loc' );
		$url    = get_permalink( $this->hall );
		$this->go_to( $url );
		$this->assertNotEmpty( ContactPage::robots( array() )['noindex'] );
		$this->assertSame( array(), $listed() );

		update_post_meta( $this->hall, HiddenText::META, false );
		$this->go_to( $url );
		$this->assertArrayNotHasKey( 'noindex', ContactPage::robots( array() ) );
		$this->assertSame( array( $url ), $listed() );
	}

	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidHookName -- filters of SEO plugins.
	public function test_seo_plugins_get_no_hidden_text_or_picture(): void {
		$this->go_to( get_permalink( $this->hall ) );
		$made = 'Gate code is';
		foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description', 'rank_math/frontend/description', 'rank_math/opengraph/facebook/og_description', 'rank_math/opengraph/twitter/twitter_description', 'slim_seo_meta_description', 'seopress_titles_desc', 'seopress_social_og_desc', 'seopress_social_og_thumb' ) as $filter ) {
			$this->assertSame( '', apply_filters( $filter, $made ), $filter );
		}
		$tags = array(
			'og:title'       => 'Town hall',
			'og:description' => $made,
			'og:image'       => 'canola.jpg',
			'og:image:width' => 640,
		);
		$this->assertSame( array( 'og:title' => 'Town hall' ), apply_filters( 'aioseo_facebook_tags', $tags ) );
		$this->assertSame( array( 'og:title' => 'Town hall' ), apply_filters( 'jetpack_open_graph_tags', $tags ) );

		$graph = array(
			array(
				'@type'              => array( 'WebPage', 'FAQPage' ),
				'name'               => 'Town hall',
				'description'        => $made,
				'primaryImageOfPage' => array( '@id' => '#primaryimage' ),
			),
			array(
				'@type' => 'ImageObject',
				'url'   => 'canola.jpg',
			),
			array(
				'@type'          => 'Question',
				'acceptedAnswer' => $made,
			),
			array(
				'@type' => 'Organization',
				'logo'  => 'logo.png',
			),
		);
		$left  = array(
			array(
				'@type' => array( 'WebPage', 'FAQPage' ),
				'name'  => 'Town hall',
			),
			$graph[3],
		);
		$this->assertSame( $left, apply_filters( 'wpseo_schema_graph', $graph, null ) );
		$this->assertSame( array( 'page' => $left[0] ), apply_filters( 'rank_math/json_ld', array( 'page' => $graph[0], 'richSnippet' => $graph[2] ), null ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array(), apply_filters( 'wpseo_sitemap_urlimages', array( array( 'src' => 'canola.jpg' ) ), $this->hall ) );
		$this->assertTrue( apply_filters( 'rank_math/opengraph/pre_set_featured_image', false, $this->hall ) );

		// What the owner wrote for search engines shows; a variable would bring the text back.
		update_post_meta( $this->hall, '_yoast_wpseo_metadesc', 'The hall on the square.' );
		$this->assertSame( 'The hall on the square.', apply_filters( 'wpseo_metadesc', 'The hall on the square.' ) );
		$this->assertSame( 'The hall on the square.', apply_filters( 'wpseo_opengraph_desc', $made ) );
		update_post_meta( $this->hall, '_yoast_wpseo_metadesc', 'Hall: %%excerpt%%' );
		$this->assertSame( '', apply_filters( 'wpseo_metadesc', 'Hall: ' . $made ) );

		update_post_meta( $this->hall, HiddenText::META, false );
		$this->assertSame( $made, apply_filters( 'wpseo_metadesc', $made ) );
		$this->assertSame( $tags, apply_filters( 'aioseo_facebook_tags', $tags ) );
		$this->assertSame( $graph, apply_filters( 'wpseo_schema_graph', $graph, null ) );
	}
	// phpcs:enable
}
