<?php
/**
 * Importer tests for the series pages of The Events Calendar Pro: import,
 * second import, undo and old addresses.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Importer;
use Datelark\PostTypes;
use Datelark\Redirects;
use Datelark\TecSource;
use Datelark\Tests\Support\TecData;

/**
 * Checks that old series pages become event series.
 */
class ImportEventSeriesTest extends TestCase {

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
		$this->old = array(
			'fair' => TecData::add_event( array( 'post_name' => 'summer-fair' ) ),
			'yoga' => TecData::add_event( array( 'post_name' => 'yoga-class' ) ),
			'talk' => TecData::add_event( array( 'post_name' => 'talk' ) ),
		);
	}

	public function tear_down(): void {
		Clock::freeze( null );
		TecSource::reset();
		parent::tear_down();
	}

	/**
	 * Runs a full import.
	 *
	 * @return array<string, mixed> Run log.
	 */
	private function import(): array {
		$state = Importer::batch( true );
		while ( is_array( $state ) && 'running' === $state['status'] ) {
			$state = Importer::batch();
		}
		$this->assertIsArray( $state );
		$this->assertSame( 'done', $state['status'] );
		return $state;
	}

	/**
	 * Runs a full undo.
	 */
	private function undo(): void {
		do {
			$state = Importer::undo( false );
			$this->assertIsArray( $state );
		} while ( 'undoing' === $state['status'] );
		$this->assertSame( 'undone', $state['status'] );
	}

	/**
	 * What a dry run says about each item: "type:old ID" => item.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function preview(): array {
		$items  = array();
		$cursor = array();
		do {
			$result = Importer::preview( $cursor );
			foreach ( $result['items'] as $item ) {
				$items[ $item['type'] . ':' . $item['old_id'] ] = $item;
			}
			$cursor = $result['cursor'];
		} while ( ! $result['done'] );
		return $items;
	}

	/**
	 * The copy of an old event.
	 *
	 * @param string $key Key in $old.
	 */
	private function copy( string $key ): int {
		return Importer::post_copy( 'tec:event:' . $this->old[ $key ] );
	}

	/**
	 * The event series made for an old one.
	 *
	 * @param int $id Old series ID.
	 */
	private function group( int $id ): int {
		return Importer::term_copy( 'tec:series:' . $id, PostTypes::EVENT_SERIES );
	}

	/**
	 * IDs of the event series of an old event's copy.
	 *
	 * @param string $key Key in $old.
	 * @return int[]
	 */
	private function groups_of( string $key ): array {
		$ids = wp_get_object_terms( $this->copy( $key ), PostTypes::EVENT_SERIES, array( 'fields' => 'ids' ) );
		sort( $ids );
		return array_map( 'intval', $ids );
	}

	public function test_series_are_copied_with_text_and_events(): void {
		$first  = TecData::add_pro_series(
			'summer-season',
			array( $this->old['fair'], $this->old['yoga'] ),
			array(
				'post_title'   => 'Summer & sun',
				'post_content' => "<!-- wp:paragraph --><p>All <strong>summer</strong>.</p><!-- /wp:paragraph -->\n<!-- wp:paragraph --><p>See the <a href=\"https://example.org/map\">map</a>.</p><!-- /wp:paragraph --><!-- wp:image --><figure><img src=\"https://example.org/a.jpg\"/></figure><!-- /wp:image -->[gallery]",
			)
		);
		$second = TecData::add_pro_series( 'open-air', array( $this->old['fair'] ), array( 'post_title' => 'Summer & sun' ) );
		$empty  = TecData::add_pro_series( 'next-year', array() );
		$draft  = TecData::add_pro_series( 'secret', array( $this->old['fair'] ), array( 'post_status' => 'draft' ) );
		$before = TecData::fingerprint();
		$this->assertSame( 3, TecSource::counts()['event_series'] );

		$preview = $this->preview();
		$this->assertSame( 'create', $preview[ 'series:' . $first ]['action'] );
		$this->assertSame( 'series_text_only', $preview[ 'series:' . $first ]['warnings'][0]['code'] );
		$this->assertArrayNotHasKey( 'series:' . $draft, $preview );
		$this->assertSame( array(), get_terms( array( 'taxonomy' => PostTypes::EVENT_SERIES, 'hide_empty' => false ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$state = $this->import();
		$this->assertSame( $state['total'] ?? 6, 6 );
		$term = get_term( $this->group( $first ) );
		$this->assertInstanceOf( \WP_Term::class, $term );
		$this->assertSame( 'summer-season', $term->slug );
		$this->assertSame( 'Summer & sun', html_entity_decode( $term->name ) );
		$this->assertSame( "All <strong>summer</strong>.\n\nSee the <a href=\"https://example.org/map\">map</a>.", $term->description );
		$this->assertSame( 'open-air', get_term( $this->group( $second ) )->slug, 'Two series may share a name.' );
		$this->assertGreaterThan( 0, $this->group( $empty ) );
		$this->assertSame( 0, $this->group( $draft ) );

		$both = array( $this->group( $first ), $this->group( $second ) );
		sort( $both );
		$this->assertSame( $both, $this->groups_of( 'fair' ) );
		$this->assertSame( array( $this->group( $first ) ), $this->groups_of( 'yoga' ) );
		$this->assertSame( array(), $this->groups_of( 'talk' ) );
		$this->assertSame( $before, TecData::fingerprint(), 'The old data is only read.' );

		// Nothing left to do.
		$actions = array_column( $this->preview(), 'action' );
		$this->assertSame( array( 'unchanged' ), array_values( array_unique( $actions ) ) );
	}

	public function test_a_second_import_adds_series_without_touching_events(): void {
		$this->import();
		$yoga = $this->copy( 'yoga' );
		$fair = $this->copy( 'fair' );
		$meta = array( get_post_meta( $yoga, Importer::HASH_META, true ), get_post_field( 'post_modified', $yoga ) );
		wp_update_post(
			array(
				'ID'         => $fair,
				'post_title' => 'My own title',
			)
		);
		// Sites that imported with an older version have no series at all.
		$series = TecData::add_pro_series( 'summer-season', array( $this->old['fair'], $this->old['yoga'] ), array( 'post_title' => 'Summer &amp; sun' ) );

		$preview = $this->preview();
		$this->assertSame( 'update', $preview[ 'event:' . $this->old['yoga'] ]['action'] );
		$this->assertSame( 'unchanged', $preview[ 'event:' . $this->old['talk'] ]['action'] );
		$kept = $preview[ 'event:' . $this->old['fair'] ];
		$this->assertSame( 'kept', $kept['action'] );
		$this->assertContains( 'series_not_added', array_column( $kept['warnings'], 'code' ) );
		$this->assertStringContainsString( 'Summer & sun', wp_json_encode( $kept['warnings'], JSON_UNESCAPED_UNICODE ) );

		$fired = array();
		add_action(
			'datelark_imported_event',
			static function ( int $id, int $old, string $action ) use ( &$fired ): void {
				$fired[] = array( $id, $old, $action );
			},
			10,
			3
		);
		$this->import();
		$this->assertSame( array( array( $yoga, $this->old['yoga'], 'update' ) ), $fired );
		$this->assertSame( array( $this->group( $series ) ), $this->groups_of( 'yoga' ) );
		$this->assertSame( $meta, array( get_post_meta( $yoga, Importer::HASH_META, true ), get_post_field( 'post_modified', $yoga ) ) );
		$this->assertSame( array(), $this->groups_of( 'fair' ) );
		$this->assertSame( 'My own title', get_the_title( $fair ) );

		// Once the owner added it by hand there is nothing left to say.
		wp_set_object_terms( $fair, array( $this->group( $series ) ), PostTypes::EVENT_SERIES );
		$this->assertNotContains( 'series_not_added', array_column( $this->preview()[ 'event:' . $this->old['fair'] ]['warnings'], 'code' ) );
	}

	public function test_a_rerun_follows_the_old_event_but_keeps_the_owners_series(): void {
		global $wpdb;
		$series = TecData::add_pro_series( 'summer-season', array( $this->old['yoga'] ) );
		$this->import();
		$own = self::factory()->term->create( array( 'taxonomy' => PostTypes::EVENT_SERIES ) );
		wp_set_object_terms( $this->copy( 'yoga' ), array( $own ), PostTypes::EVENT_SERIES, true );
		$wpdb->delete( $wpdb->prefix . 'tec_series_relationships', array( 'series_post_id' => $series ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->import();
		$this->assertSame( array( $own ), $this->groups_of( 'yoga' ) );
		$this->assertSame( '', get_post_meta( $this->copy( 'yoga' ), Importer::EVENT_SERIES_META, true ) );
	}

	public function test_undo_removes_series_except_those_in_use(): void {
		$used  = TecData::add_pro_series( 'used', array( $this->old['yoga'] ) );
		$gone  = TecData::add_pro_series( 'gone', array( $this->old['fair'] ) );
		$mine  = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::EVENT_SERIES,
				'slug'     => 'mine',
			)
		);
		$reuse = TecData::add_pro_series( 'mine', array( $this->old['fair'] ) );
		$this->import();
		$used_id = $this->group( $used );
		$gone_id = $this->group( $gone );
		$this->assertSame( $mine, $this->group( $reuse ), 'An event series with the same address is reused.' );

		$event = self::factory()->post->create( array( 'post_type' => PostTypes::EVENT ) );
		wp_set_object_terms( $event, array( $used_id ), PostTypes::EVENT_SERIES );
		$this->undo();
		$this->assertNull( get_term( $gone_id ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $used_id ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $mine ) );
		$this->assertSame( 0, $this->group( $reuse ), 'The link to the old series is gone.' );
	}

	public function test_old_series_addresses_go_to_the_new_page(): void {
		TecData::add_pro_series( 'summer-season', array( $this->old['yoga'] ) );
		TecData::add_pro_series( 'next-year', array() );
		$this->import();
		$this->assertSame( home_url( '/event-series/summer-season/' ), Redirects::target( '/series/summer-season/' ) );
		$this->assertSame( home_url( '/event-series/next-year/' ), Redirects::target( '/series/next-year/' ) );

		// Also after the owner renames it and deletes the old plugin's data.
		$term = get_term_by( 'slug', 'summer-season', PostTypes::EVENT_SERIES );
		wp_update_term( $term->term_id, PostTypes::EVENT_SERIES, array( 'slug' => 'summer' ) );
		foreach ( get_posts( array( 'post_type' => 'tribe_event_series', 'numberposts' => -1 ) ) as $post ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_delete_post( $post->ID, true );
		}
		$this->assertSame( home_url( '/event-series/summer/' ), Redirects::target( '/series/summer-season/' ) );
	}

	public function test_a_title_too_long_for_a_term_is_shortened(): void {
		TecData::add_pro_series( 'long', array( $this->old['fair'] ), array( 'post_title' => str_repeat( 'é', 230 ) ) );
		$this->import();
		$groups = $this->groups_of( 'fair' );
		$this->assertCount( 1, $groups );
		$this->assertSame( str_repeat( 'é', 200 ), get_term( $groups[0] )->name );
	}

	public function test_a_site_without_the_series_table_imports_as_before(): void {
		// Hidden, not renamed: MySQL commits the open transaction on ALTER TABLE,
		// and the import would stay in the database for the tests after this one.
		add_filter(
			'query',
			static fn( $query ) => preg_match( '/^SHOW TABLES LIKE .*series/', $query ) ? "SHOW TABLES LIKE 'no_such_table'" : $query
		);
		TecSource::reset();
		$this->assertNull( TecSource::table( 'tec_series_relationships' ) );
		$this->import();
		$this->assertSame( array(), $this->groups_of( 'fair' ) );
	}
}
