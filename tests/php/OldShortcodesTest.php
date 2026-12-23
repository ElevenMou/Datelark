<?php
/**
 * Old shortcodes answered after an import, and the importer's check of them.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Importer;
use Datelark\OldShortcodes;
use Datelark\PostTypes;
use Datelark\Shortcodes;
use Datelark\TecSource;

/**
 * Answers [tribe_events] and [tribe_events_list].
 */
class OldShortcodesTest extends TestCase {

	/**
	 * The last Datelark block rendered.
	 *
	 * @var array<string, mixed>
	 */
	private array $block = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Importer::reset();
		TecSource::reset();
		Shortcodes::reset();
		$this->forget();
		add_filter( 'render_block_data', array( $this, 'remember' ) );
	}

	public function tear_down(): void {
		remove_filter( 'render_block_data', array( $this, 'remember' ) );
		$this->forget();
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Takes the old shortcodes away.
	 */
	private function forget(): void {
		remove_shortcode( 'tribe_events' );
		remove_shortcode( 'tribe_events_list' );
	}

	/**
	 * On `render_block_data`: keeps the block.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public function remember( $block ) {
		if ( str_starts_with( (string) $block['blockName'], 'datelark/' ) ) {
			$this->block = array( 'name' => $block['blockName'] ) + $block['attrs'];
		}
		return $block;
	}

	/**
	 * Answers the old shortcodes, as after an import.
	 *
	 * @param string $view The old plugin's default view.
	 */
	private function answer( string $view = '' ): void {
		if ( '' !== $view ) {
			update_option( 'tribe_events_calendar_options', array( 'viewOption' => $view ) );
		}
		OldShortcodes::set_answered( true );
		OldShortcodes::register();
		$this->assertTrue( shortcode_exists( 'tribe_events' ) );
	}

	/**
	 * The block an old shortcode becomes.
	 *
	 * @param string $shortcode Shortcode.
	 * @return array<string, mixed>
	 */
	private function block( string $shortcode ): array {
		$this->block = array();
		do_shortcode( $shortcode );
		return $this->block;
	}

	/**
	 * An old category, written as the old plugin leaves it when it is off.
	 *
	 * @param string $slug   Slug.
	 * @param int    $above  Parent's ID.
	 */
	private function old_category( string $slug, int $above = 0 ): int {
		register_taxonomy( 'tribe_events_cat', 'post', array( 'hierarchical' => true ) );
		$id = self::factory()->term->create(
			array(
				'taxonomy' => 'tribe_events_cat',
				'slug'     => $slug,
				'name'     => ucfirst( $slug ),
				'parent'   => $above,
			)
		);
		unregister_taxonomy( 'tribe_events_cat' );
		return $id;
	}

	/**
	 * Runs a whole import.
	 */
	private function import(): void {
		$state = Importer::batch( true );
		while ( 'running' === $state['status'] ) {
			$state = Importer::batch();
		}
		$this->assertSame( 'done', $state['status'] );
	}

	/**
	 * The Datelark category copied from an old one.
	 *
	 * @param int $old Old ID.
	 */
	private function copy( int $old ): int {
		Importer::reset();
		return Importer::term_copy( 'tec:category:' . $old );
	}

	public function test_only_after_an_import_and_until_it_is_undone(): void {
		OldShortcodes::register();
		$this->assertFalse( shortcode_exists( 'tribe_events' ) );
		$this->assertIsArray( get_option( OldShortcodes::OPTION ), 'The answer is stored, so it is worked out once.' );

		$this->old_category( 'music' );
		$this->import();
		OldShortcodes::register();
		$this->assertTrue( shortcode_exists( 'tribe_events' ) );
		$this->assertTrue( shortcode_exists( 'tribe_events_list' ) );

		$this->forget();
		Importer::undo();
		OldShortcodes::register();
		$this->assertFalse( shortcode_exists( 'tribe_events' ) );
	}

	public function test_sites_that_imported_with_an_older_version(): void {
		update_option( Importer::STATE_OPTION, array( 'status' => 'done' ) );
		delete_option( OldShortcodes::OPTION );
		OldShortcodes::register();
		$this->assertTrue( shortcode_exists( 'tribe_events' ) );
	}

	public function test_a_shortcode_that_exists_is_never_replaced(): void {
		add_shortcode( 'tribe_events', static fn() => 'theirs' );
		$this->answer();
		$this->assertSame( 'theirs', do_shortcode( '[tribe_events]' ) );
		$this->assertTrue( shortcode_exists( 'tribe_events_list' ) );

		// A plugin that registers after Datelark wins too.
		add_shortcode( 'tribe_events_list', static fn() => 'theirs' );
		$this->assertSame( 'theirs', do_shortcode( '[tribe_events_list]' ) );
		$this->assertSame( PHP_INT_MAX, has_action( 'init', array( OldShortcodes::class, 'register' ) ) );
	}

	public function test_not_while_the_old_plugin_is_active_or_when_turned_off(): void {
		OldShortcodes::set_answered( true );
		register_post_type( 'tribe_events' );
		OldShortcodes::register();
		unregister_post_type( 'tribe_events' );
		$this->assertFalse( shortcode_exists( 'tribe_events' ) );

		add_filter( 'datelark_old_shortcodes', '__return_false' );
		OldShortcodes::register();
		$this->assertFalse( shortcode_exists( 'tribe_events' ) );
		$this->assertFalse( OldShortcodes::check( '[tribe_events]' )['works'] );
	}

	public function test_views_go_to_the_closest_one(): void {
		$this->answer( 'month' );
		foreach ( array(
			'month'   => array( Shortcodes::CALENDAR, 'month' ),
			'day'     => array( Shortcodes::CALENDAR, 'day' ),
			'summary' => array( Shortcodes::CALENDAR, 'summary' ),
			'list'    => array( Shortcodes::LIST, null ),
			'week'    => array( Shortcodes::LIST, null ),
			'map'     => array( Shortcodes::LIST, null ),
			'photo'   => array( Shortcodes::LIST, null ),
			'orbit'   => array( Shortcodes::LIST, null ),
		) as $view => $expected ) {
			$block = $this->block( "[tribe_events view=\"{$view}\"]" );
			$this->assertSame( $expected, array( $block['name'], $block['defaultView'] ?? null ), $view );
		}
		$this->assertTrue( $this->block( '[tribe_events view="photo"]' )['showImage'] );
		// No view: the old plugin's own default, even once its settings are gone.
		delete_option( 'tribe_events_calendar_options' );
		OldShortcodes::set_answered( true );
		$this->assertSame( 'month', $this->block( '[tribe_events]' )['defaultView'] );
	}

	public function test_attributes_are_matched(): void {
		$this->answer( 'list' );
		$block = $this->block( '[tribe_events view="month" featured="true" keyword="jazz" tribe-bar="false" month_events_per_day="6" date="2027-03"]' );
		$this->assertTrue( $block['onlyFeatured'] );
		$this->assertSame( 'jazz', $block['keyword'] );
		$this->assertFalse( $block['showSearch'] );
		$this->assertFalse( $block['showDateField'] );
		$this->assertSame( 6, $block['maxPerDay'] );
		$this->assertSame( '2027-03-01', $block['startDate'] );

		$block = $this->block( '[tribe_events events_per_page="7"]' );
		$this->assertSame( Shortcodes::LIST, $block['name'] );
		$this->assertSame( 7, $block['count'] );
		$this->assertTrue( $block['showSearch'] );

		// The upcoming list always starts today, so a dated list is the calendar's.
		$block = $this->block( '[tribe_events view="list" date="2027-03-09"]' );
		$this->assertSame( array( Shortcodes::CALENDAR, 'list', '2027-03-09' ), array( $block['name'], $block['defaultView'], $block['startDate'] ) );
		$this->assertTrue( $block['showDateField'] );

		$block = $this->block( '[tribe_events_list limit="3" venue="yes"]' );
		$this->assertSame( array( Shortcodes::LIST, 3, 'compact', false ), array( $block['name'], $block['count'], $block['layout'], $block['showSearch'] ) );
	}

	public function test_dates_in_words(): void {
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->answer();
		foreach ( array(
			'today'     => '2027-02-10',
			'Tomorrow'  => '2027-02-11',
			'yesterday' => '2027-02-09',
			'-3 days'   => '2027-02-07',
			'1 month'   => '2027-03-10',
			'2027-05'   => '2027-05-01',
			'whenever'  => '',
			'@86400'    => '',
		) as $word => $day ) {
			$this->assertSame( $day, $this->block( "[tribe_events view=\"day\" date=\"{$word}\"]" )['startDate'], $word );
		}
	}

	public function test_categories_lead_to_their_copies(): void {
		$music = $this->old_category( 'music' );
		$jazz  = $this->old_category( 'jazz', $music );
		$art   = $this->old_category( 'art' );
		$this->import();
		$copies = array_map( array( $this, 'copy' ), array( $music, $jazz, $art ) );
		wp_update_term( $copies[0], PostTypes::CATEGORY, array( 'slug' => 'concerts' ) );
		$this->answer();

		// By slug, with the categories below it, after a rename.
		$this->assertEqualSets( array( $copies[0], $copies[1] ), $this->block( '[tribe_events category="music"]' )['categories'] );
		$this->assertSame( array( $copies[2] ), $this->block( "[tribe_events category=\"{$art}\"]" )['categories'] );
		$this->assertSame( array( $copies[2], $copies[1] ), $this->block( "[tribe_events_list categories=\"#{$art}, jazz\"]" )['categories'] );

		// The same once the old data is deleted.
		global $wpdb;
		$wpdb->delete( $wpdb->term_taxonomy, array( 'taxonomy' => 'tribe_events_cat' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		Importer::reset();
		$this->assertEqualSets( array( $copies[0], $copies[1] ), $this->block( '[tribe_events category="music"]' )['categories'] );
		$this->assertSame( array( $copies[2] ), $this->block( "[tribe_events category=\"{$art}\"]" )['categories'] );

		// Never every event for a category that is not there.
		$this->assertSame( array( Shortcodes::NO_CATEGORY ), $this->block( '[tribe_events category="gone"]' )['categories'] );
	}

	public function test_editors_see_what_is_not_matched_and_visitors_do_not(): void {
		$this->answer();
		$this->assertStringNotContainsString( 'Only editors', do_shortcode( '[tribe_events tag="outdoor"]' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringNotContainsString( 'Only editors', do_shortcode( '[tribe_events tag="outdoor"]' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$html = do_shortcode( '[tribe_events tag="<b>outdoor"]' );
		$this->assertStringContainsString( 'Only editors see this note', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'Only editors', do_shortcode( '[tribe_events view="month" category="" tag=""]' ) );
	}

	public function test_check_tells_pages_that_work_from_those_that_do_not(): void {
		$this->old_category( 'music' );
		// Before the import, a category that will be copied counts as found.
		foreach ( array( '[tribe_events]', '[tribe_events view="week" category="music"]', '[tribe_events_list limit="4" venue="yes"]', '[tribe_events tribe-bar="false" featured="true" keyword="x" date="2027-01"]' ) as $content ) {
			$this->assertSame(
				array(
					'found' => true,
					'works' => true,
					'notes' => array(),
				),
				OldShortcodes::check( $content ),
				$content
			);
		}

		foreach ( array(
			'exclude-category="music"',
			'tag="a"',
			'exclude-tag="a"',
			'venue="12"',
			'organizer="12"',
			'author="2"',
			'featured="false"',
			'filter-bar="true"',
			'category="gone"',
			'category="music,art" tax-operand="AND"',
			'date="whenever"',
		) as $filter ) {
			$check = OldShortcodes::check( "Text [tribe_events view=\"month\" {$filter}] text" );
			$this->assertFalse( $check['works'], $filter );
			$this->assertNotEmpty( $check['notes'], $filter );
		}

		// Only a list needs it: the calendar shows past events anyway.
		$this->assertTrue( OldShortcodes::check( '[tribe_events view="month" past="yes"]' )['works'] );
		$this->assertFalse( OldShortcodes::check( '[tribe_events view="list" past="yes"]' )['works'] );

		foreach ( array( '[tribe_this_week]', '[tribe_mini_calendar]', '[tribe_event_inline id="1"]{title}[/tribe_event_inline]', '<!-- wp:tribe/events-list /-->', '[tribe_events] [tribe_event_countdown id="3"]' ) as $content ) {
			$check = OldShortcodes::check( $content );
			$this->assertTrue( $check['found'], $content );
			$this->assertFalse( $check['works'], $content );
		}

		$this->assertFalse( OldShortcodes::check( 'Type [[tribe_events]] here' )['found'] );
		$this->assertFalse( OldShortcodes::check( '[tribe_tickets post_id="1"]' )['found'] );
	}

	public function test_scan_lists_pages_with_their_check(): void {
		$page  = static fn( string $content ): int => self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => $content ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$works = $page( '[tribe_events]' );
		$other = $page( '[tribe_this_week]' );
		$page( '[[tribe_events]]' );
		$page( '[tribe_tickets post_id="1"]' );

		$pages = Importer::scan()['pages'];
		$this->assertSame( array( $works, $other ), wp_list_pluck( $pages, 'id' ) );
		$this->assertSame( array( true, false ), wp_list_pluck( $pages, 'works' ) );
		$this->assertArrayNotHasKey( 'content', $pages[0] );
	}

	public function test_an_add_on_can_show_its_own_block(): void {
		$this->answer();
		add_filter(
			'datelark_old_shortcode_block',
			static function ( $block, $tag, $atts ) {
				return 'tribe_events' === $tag && 'week' === ( $atts['view'] ?? '' )
					? array(
						'blockName' => 'core/paragraph',
						'attrs'     => array(),
					)
					: ( 'photo' === ( $atts['view'] ?? '' ) ? 'nonsense' : $block );
			},
			10,
			3
		);
		$this->assertSame( array(), $this->block( '[tribe_events view="week"]' ) );
		$this->assertSame( Shortcodes::LIST, $this->block( '[tribe_events view="photo"]' )['name'] );
	}
}
