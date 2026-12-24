<?php
/**
 * Datelark's own shortcodes: attributes, IDs, late styles and places they run.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Blocks;
use Datelark\PostTypes;
use Datelark\Shortcodes;

/**
 * Renders [datelark_calendar] and [datelark_events].
 */
class ShortcodesTest extends TestCase {

	/**
	 * Attributes of the blocks rendered, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $blocks = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$_GET = array();
		Shortcodes::reset();
		$this->blocks = array();
		add_filter( 'render_block_data', array( $this, 'remember' ) );
	}

	public function tear_down(): void {
		remove_filter( 'render_block_data', array( $this, 'remember' ) );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * On `render_block_data`: keeps the attributes of Datelark's blocks.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public function remember( $block ) {
		if ( str_starts_with( (string) $block['blockName'], 'datelark/' ) ) {
			$this->blocks[] = array( 'name' => $block['blockName'] ) + $block['attrs'];
		}
		return $block;
	}

	/**
	 * Publishes an event some days from now.
	 *
	 * @param string               $title Title.
	 * @param int                  $days  Days from now.
	 * @param array<string, mixed> $meta  More meta.
	 * @param int                  $term  Category.
	 */
	private function event( string $title, int $days, array $meta = array(), int $term = 0 ): int {
		$start = gmdate( 'Y-m-d', time() + $days * DAY_IN_SECONDS );
		$id    = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::EVENT,
				'post_title' => $title,
				'meta_input' => array(
					'_datelark_start'    => $start . ' 00:00:00',
					'_datelark_end'      => $start . ' 23:59:00',
					'_datelark_timezone' => 'UTC',
				) + $meta,
			)
		);
		if ( $term ) {
			wp_set_object_terms( $id, $term, PostTypes::CATEGORY );
		}
		return $id;
	}

	/**
	 * The attributes a shortcode gives its block.
	 *
	 * @param string $shortcode Shortcode.
	 * @return array<string, mixed>
	 */
	private function attrs( string $shortcode ): array {
		$this->blocks = array();
		do_shortcode( $shortcode );
		$this->assertCount( 1, $this->blocks );
		return $this->blocks[0];
	}

	public function test_defaults_match_a_new_block_with_the_search_box_on(): void {
		foreach ( array(
			'[datelark_calendar]' => 'datelark/month-calendar',
			'[datelark_events]'   => 'datelark/upcoming-list',
		) as $shortcode => $name ) {
			$attrs = $this->attrs( $shortcode );
			$this->assertSame( $name, $attrs['name'] );
			$this->assertTrue( $attrs['showSearch'] );
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
			foreach ( $attrs as $key => $value ) {
				if ( isset( $type->attributes[ $key ] ) && ! in_array( $key, array( 'showSearch', 'calendarId', 'listId' ), true ) ) {
					$this->assertSame( $type->attributes[ $key ]['default'], $value, "{$name} {$key}" );
				}
			}
		}
	}

	public function test_attributes_reach_the_block(): void {
		$attrs = $this->attrs( '[datelark_calendar VIEWS="list, day" view="day" featured keyword="jazz" date="2027-03" week_start="Sunday" per_day="5" past="no" colors="off" search="no" jump="yes" subscribe="0" id="Town"]' );
		$this->assertSame( array( 'list', 'day' ), $attrs['views'] );
		$this->assertSame( 'day', $attrs['defaultView'] );
		$this->assertTrue( $attrs['onlyFeatured'] );
		$this->assertSame( 'jazz', $attrs['keyword'] );
		$this->assertSame( '2027-03-01', $attrs['startDate'] );
		$this->assertSame( 0, $attrs['startOfWeek'] );
		$this->assertSame( 5, $attrs['maxPerDay'] );
		$this->assertFalse( $attrs['showPast'] );
		$this->assertFalse( $attrs['showColors'] );
		$this->assertFalse( $attrs['showSearch'] );
		$this->assertTrue( $attrs['showDateField'] );
		$this->assertFalse( $attrs['showSubscribe'] );
		$this->assertSame( 'town', $attrs['calendarId'] );

		$attrs = $this->attrs( '[datelark_events number="12" layout="compact" excerpt="no" venue="no" image="yes" day_numbers="yes" all_link="yes"]' );
		$this->assertSame( 12, $attrs['count'] );
		$this->assertSame( 'compact', $attrs['layout'] );
		$this->assertFalse( $attrs['showExcerpt'] );
		$this->assertFalse( $attrs['showVenue'] );
		$this->assertTrue( $attrs['showImage'] );
		$this->assertTrue( $attrs['showDayNumbers'] );
		$this->assertTrue( $attrs['showAllLink'] );
	}

	public function test_values_that_make_no_sense_fall_back(): void {
		$attrs = $this->attrs( '[datelark_calendar views="orbit" view="orbit" week_start="someday" per_day="many" past="perhaps" date="2027-13-40" colour="red"]' );
		$this->assertSame( array( 'month', 'list', 'day', 'summary' ), $attrs['views'] );
		$this->assertSame( 'month', $attrs['defaultView'] );
		$this->assertSame( -1, $attrs['startOfWeek'] );
		$this->assertSame( 3, $attrs['maxPerDay'] );
		$this->assertTrue( $attrs['showPast'] );
		$this->assertSame( '', $attrs['startDate'] );
		$this->assertArrayNotHasKey( 'colour', $attrs );

		$attrs = $this->attrs( '[datelark_events number="-4" layout="orbit"]' );
		$this->assertSame( 5, $attrs['count'] );
		$this->assertSame( 'list', $attrs['layout'] );
	}

	public function test_output_is_escaped_and_returned(): void {
		ob_start();
		$html = Shortcodes::calendar(
			array(
				'id'      => '"><script>x</script>',
				'keyword' => '"><script>x</script>',
				'date'    => '"><script>',
			)
		) . Shortcodes::events( array( 'id' => '"><script>x</script>' ) );
		$this->assertSame( '', ob_get_clean() );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_categories_by_slug_and_id(): void {
		$music = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY, 'slug' => 'music' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$art   = self::factory()->term->create( array( 'taxonomy' => PostTypes::CATEGORY, 'slug' => 'art' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->event( 'Brass night', 2, array(), $music );
		$this->event( 'Sketch hour', 3, array(), $art );
		$this->event( 'Plain talk', 4 );

		$this->assertSame( array( $music, $art ), $this->attrs( "[datelark_events category=\"music, {$art}\"]" )['categories'] );
		$html = do_shortcode( '[datelark_events category="music,gone"]' );
		$this->assertStringContainsString( 'Brass night', $html );
		$this->assertStringNotContainsString( 'Sketch hour', $html );

		// Empty means no filter.
		$this->assertSame( array(), $this->attrs( '[datelark_events category=" , "]' )['categories'] );
	}

	public function test_a_category_that_does_not_exist_shows_nothing(): void {
		$this->event( 'Plain talk', 2 );
		// Category 1 is WordPress's own "Uncategorized", not one of Datelark's.
		foreach ( array( 'gone', '1', '-1', '999999' ) as $value ) {
			foreach ( array( 'datelark_events', 'datelark_calendar view="list"' ) as $shortcode ) {
				$html = do_shortcode( "[{$shortcode} category=\"{$value}\"]" );
				$this->assertStringContainsString( 'datelark-', $html );
				$this->assertStringNotContainsString( 'Plain talk', $html );
				$this->assertStringNotContainsString( 'datelark-subscribe', $html );
			}
		}
	}

	public function test_featured_and_keyword_limit_both_blocks(): void {
		// Near enough to be in the month shown whatever today is.
		$this->event( 'Jazz picnic', 0, array( '_datelark_featured' => '1' ) );
		$this->event( 'Jazz evening', 0 );
		$this->event( 'Chess evening', 0 );
		foreach ( array( 'datelark_events', 'datelark_calendar', 'datelark_calendar view="day"' ) as $shortcode ) {
			$html = do_shortcode( "[{$shortcode} featured=\"yes\"]" );
			$this->assertStringContainsString( 'Jazz picnic', $html );
			$this->assertStringNotContainsString( 'evening', $html );

			$html = do_shortcode( "[{$shortcode} keyword=\"jazz\"]" );
			$this->assertStringContainsString( 'Jazz picnic', $html );
			$this->assertStringContainsString( 'Jazz evening', $html );
			$this->assertStringNotContainsString( 'Chess', $html );

			// A visitor's search narrows it further, never past the keyword.
			$_GET = array( 'datelark_search' => 'evening' );
			$html = do_shortcode( "[{$shortcode} keyword=\"jazz\"]" );
			$this->assertStringContainsString( 'Jazz evening', $html );
			$this->assertStringNotContainsString( 'Jazz picnic', $html );
			$this->assertStringNotContainsString( 'Chess', $html );
			$_GET = array();
		}
	}

	public function test_a_calendar_opens_on_its_date_and_can_leave_it(): void {
		$this->event( 'Now', 0 );
		$this->event( 'Much later', 200 );
		$tz    = new \DateTimeZone( 'UTC' );
		$first = new \DateTimeImmutable( 'first day of this month', $tz );
		$open  = $first->modify( '+2 months' );
		$html  = do_shortcode( '[datelark_calendar id="cal" date="' . $open->format( 'Y-m' ) . '"]' );
		$title = static fn( $month ) => 'data-wp-text="state.calendars.cal.title">' . wp_date( 'F Y', $month->getTimestamp(), $tz ) . '<';
		$this->assertStringContainsString( $title( $open ), $html );

		// The month before has an address, and so has this month: only the opening month needs none.
		$this->assertStringContainsString( 'datelark_month_cal=' . $open->modify( '-1 month' )->format( 'Y-m' ), $html );
		$_GET = array( 'datelark_month_cal' => $open->modify( '-1 month' )->format( 'Y-m' ) );
		Shortcodes::reset();
		$html = do_shortcode( '[datelark_calendar id="cal" date="' . $open->format( 'Y-m' ) . '"]' );
		$this->assertStringContainsString( $title( $open->modify( '-1 month' ) ), $html );
		$this->assertStringContainsString( 'datelark_month_cal=' . $first->format( 'Y-m' ), $html );
	}

	public function test_ids_differ_on_a_page_and_stay_the_same_on_the_next_load(): void {
		$content = '[datelark_calendar][datelark_calendar][datelark_calendar views="list"][datelark_events][datelark_events][datelark_calendar id="7"][datelark_calendar id="7"][datelark_calendar id="main"]';
		$ids     = function () use ( $content ): array {
			Shortcodes::reset();
			preg_match_all( '/data-wp-router-region="([^"]+)"/', do_shortcode( $content ), $found );
			return $found[1];
		};
		$first   = $ids();
		$this->assertCount( 8, $first );
		$this->assertCount( 8, array_unique( $first ) );
		$this->assertContains( 'datelark/month-c7', $first );
		// A block placed with its own ID, or none, is another one again.
		$this->assertNotContains( 'datelark/month-main', $first );
		$this->assertNotContains( 'datelark/list-main', $first );
		$this->assertSame( $first, $ids() );

		$_GET = array( 'datelark_search' => 'x' );
		$this->assertSame( $first, $ids() );
	}

	public function test_several_on_a_page_have_names_of_their_own(): void {
		$html = do_shortcode( '[datelark_calendar][datelark_calendar][datelark_events][datelark_events]' );
		preg_match_all( '/<(?:nav|form)[^>]* aria-label="([^"]+)"/', $html, $found );
		$this->assertContains( 'Calendar view', $found[1] );
		$this->assertContains( 'Calendar view (2)', $found[1] );
		$this->assertContains( 'Search upcoming events (2)', $found[1] );
		$this->assertSame( array_unique( $found[1] ), $found[1] );
	}

	public function test_content_rendered_in_the_head_does_not_change_ids(): void {
		$region = static function (): string {
			preg_match( '/data-wp-router-region="([^"]+)"/', do_shortcode( '[datelark_calendar]' ), $found );
			return $found[1];
		};
		$plain  = $region();

		Shortcodes::reset();
		remove_all_actions( 'wp_head' );
		add_action( 'wp_head', $region );
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertSame( $plain, $region() );
	}

	public function test_styles_and_scripts_load_after_the_head(): void {
		foreach ( array( 'datelark-month-calendar-style', 'datelark-upcoming-list-style' ) as $style ) {
			wp_dequeue_style( $style );
		}
		do_shortcode( '[datelark_calendar][datelark_events]' );
		$this->assertTrue( wp_style_is( 'datelark-month-calendar-style', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'datelark-upcoming-list-style', 'enqueued' ) );
		$modules = wp_script_modules()->get_queue();
		$this->assertContains( 'datelark-month-calendar-view-script-module', $modules );
		$this->assertContains( '@datelark/search', $modules );
	}

	public function test_directives_are_processed_once(): void {
		$seen = array();
		// What the block hands over holds plain directives; what comes back has them filled in.
		add_filter(
			'render_block_datelark/month-calendar',
			static function ( $html ) use ( &$seen ) {
				$seen[] = $html;
				return $html;
			}
		);
		$html = do_shortcode( '[datelark_calendar id="once"]' );
		$this->assertCount( 1, $seen );
		$this->assertSame( 1, substr_count( $html, 'data-wp-router-region=' ) );
		// Running the finished markup through the content filters again changes nothing.
		$this->assertSame( $html, do_shortcode( $html ) );
	}

	public function test_content_filters_leave_the_markup_whole(): void {
		$this->event( 'Plain talk', 0 );
		// The date field's ID is new each time.
		$same  = static fn( string $html ): string => (string) preg_replace( '/datelark-date-\d+/', 'datelark-date-1', $html );
		$plain = $same( do_shortcode( '[datelark_calendar id="same" search="no" jump="yes" subscribe="no"]' ) );
		$this->assertStringContainsString( 'id="datelark-date-1"', $plain );
		foreach ( array( "Hello\n\n[datelark_calendar id=\"same\" search=\"no\" jump=\"yes\" subscribe=\"no\"]\n\nBye", '<!-- wp:shortcode -->[datelark_calendar id="same" search="no" jump="yes" subscribe="no"]<!-- /wp:shortcode -->' ) as $content ) {
			Shortcodes::reset();
			Blocks::reset_names();
			$html = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$this->assertStringContainsString( trim( $plain ), $same( $html ) );
			$this->assertStringNotContainsString( '<p><div', $html );
		}
	}

	public function test_a_shortcode_block_in_a_template_keeps_the_markup(): void {
		// Block templates run shortcodes first, then blocks (get_the_block_template_html()).
		$template = '<!-- wp:shortcode -->[datelark_events search="no"]<!-- /wp:shortcode -->';
		$made     = do_shortcode( $template );
		$this->assertStringContainsString( 'datelark-list', $made );
		$this->assertSame( str_replace( array( '<!-- wp:shortcode -->', '<!-- /wp:shortcode -->' ), '', $made ), do_blocks( $made ) );

		// Other Shortcode blocks still get their paragraphs.
		$this->assertStringContainsString( '<p>Hello</p>', do_blocks( '<!-- wp:shortcode -->Hello<!-- /wp:shortcode -->' ) );
	}

	public function test_nothing_in_feeds_and_excerpts(): void {
		$post = self::factory()->post->create( array( 'post_content' => 'Before [datelark_calendar] after', 'post_excerpt' => '' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array(), $this->blocks );
		$this->assertStringNotContainsString( 'datelark', get_the_excerpt( $post ) );
		$this->assertSame( array(), $this->blocks );

		$this->go_to( get_feed_link() );
		$this->assertTrue( is_feed() );
		$this->assertSame( 'Before  after', do_shortcode( 'Before [datelark_calendar] after' ) );
		$this->assertSame( array(), $this->blocks );
	}
}
