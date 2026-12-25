<?php
/**
 * Tests of the hooks add-ons use (docs/extending.md).
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Details;
use Datelark\Fields;
use Datelark\Month;
use Datelark\Occurrences;
use Datelark\Plugin;
use Datelark\PostTypes;

/**
 * Checks each public hook for add-ons.
 */
class ExtendingTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-03-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		foreach ( array( 'datelark_occurrence_query_args', 'datelark_event_details_rows', 'datelark_binding_fields', 'datelark_binding_values', 'datelark_calendar_views', 'datelark_cache_month' ) as $hook ) {
			remove_all_filters( $hook );
		}
		Clock::freeze( null );
		Fields::reset();
		parent::tear_down();
	}

	/**
	 * A published one-off event in March 2027.
	 *
	 * @param string               $title   Title.
	 * @param string               $content Description.
	 * @param array<string, mixed> $meta    Extra meta.
	 */
	private function event( string $title, string $content = '', array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => PostTypes::EVENT,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
				'meta_input'   => array_merge(
					array(
						'_datelark_start'    => '2027-03-10 19:00:00',
						'_datelark_end'      => '2027-03-10 20:00:00',
						'_datelark_timezone' => 'UTC',
					),
					$meta
				),
			)
		);
	}

	/**
	 * Event IDs of March 2027's occurrences.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return int[]
	 */
	private function march( array $args = array() ): array {
		$ids = array_map( 'intval', wp_list_pluck( Occurrences::between( '2027-03-01 00:00:00', '2027-04-01 00:00:00', $args ), 'event_id' ) );
		sort( $ids );
		return $ids;
	}

	public function test_loaded_action_fires_at_the_end_of_boot_with_the_version(): void {
		$this->assertGreaterThan( 0, did_action( 'datelark_loaded' ) );

		// Boot again on a fresh instance, to see the argument.
		$version = null;
		add_action(
			'datelark_loaded',
			static function ( $given ) use ( &$version ) {
				$version = $given;
			}
		);
		$boot   = new \ReflectionMethod( Plugin::class, 'boot' );
		$plugin = ( new \ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
		$boot->invoke( $plugin );
		remove_all_actions( 'datelark_loaded' );

		$this->assertSame( DATELARK_VERSION, $version );
	}

	public function test_search_matches_title_or_description(): void {
		$jazz    = $this->event( 'Jazz night' );
		$concert = $this->event( 'Evening concert', 'Live jazz by the river.' );
		$this->event( 'Yoga', 'Stretching 100% guaranteed.' );

		$this->assertSame( array( $jazz, $concert ), $this->march( array( 'search' => 'jazz' ) ) );
		$this->assertSame( 2, Occurrences::count_between( '2027-03-01 00:00:00', '2027-04-01 00:00:00', array( 'search' => 'jazz' ) ) );
		$this->assertSame( array(), $this->march( array( 'search' => '_' ) ), 'LIKE wildcards are matched literally.' );
		$this->assertCount( 1, $this->march( array( 'search' => '100%' ) ) );
	}

	public function test_meta_argument_matches_exact_values(): void {
		$kids = $this->event( 'Puppets', '', array( '_my_audience' => 'kids' ) );
		$this->event( 'Wine tasting', '', array( '_my_audience' => 'adults' ) );
		$this->assertSame( array( $kids ), $this->march( array( 'meta' => array( '_my_audience' => 'kids' ) ) ) );
	}

	public function test_from_and_to_only_narrow_the_range(): void {
		$early = $this->event(
			'Early',
			'',
			array(
				'_datelark_start' => '2027-03-05 10:00:00',
				'_datelark_end'   => '2027-03-05 11:00:00',
			)
		);
		$mid   = $this->event(
			'Middle',
			'',
			array(
				'_datelark_start' => '2027-03-15 10:00:00',
				'_datelark_end'   => '2027-03-15 11:00:00',
			)
		);
		$late  = $this->event(
			'Late',
			'',
			array(
				'_datelark_start' => '2027-03-25 10:00:00',
				'_datelark_end'   => '2027-03-25 11:00:00',
			)
		);

		$this->assertSame(
			array( $mid ),
			$this->march(
				array(
					'from_utc' => '2027-03-10 00:00:00',
					'to_utc'   => '2027-03-20 00:00:00',
				)
			)
		);
		$this->assertSame( 1, Occurrences::count_between( '2027-03-01 00:00:00', '2027-04-01 00:00:00', array( 'from_utc' => '2027-03-20 00:00:00' ) ) );
		// Bounds outside the asked range never widen it; bad values are dropped.
		$this->assertSame( array( $early, $mid, $late ), $this->march( array( 'from_utc' => '2026-01-01 00:00:00' ) ) );
		$this->assertSame( array( $early, $mid, $late ), $this->march( array( 'to_utc' => 'soon' ) ) );
	}

	public function test_query_args_filter_changes_rows_and_counts(): void {
		$jazz = $this->event( 'Jazz night' );
		$this->event( 'Yoga' );

		$contexts = array();
		add_filter(
			'datelark_occurrence_query_args',
			static function ( $args, $start, $end, $context ) use ( &$contexts ) {
				$contexts[]     = $context;
				$args['search'] = 'jazz';
				return $args;
			},
			10,
			4
		);

		$this->assertSame( array( $jazz ), $this->march() );
		$this->assertSame( 1, Occurrences::count_between( '2027-03-01 00:00:00', '2027-04-01 00:00:00' ) );
		$this->assertSame( array( 'between', 'count' ), $contexts );
	}

	public function test_bad_query_args_from_a_filter_are_cleaned(): void {
		$this->event( 'Jazz night' );
		add_filter(
			'datelark_occurrence_query_args',
			static fn() => array(
				'categories' => 'nope',
				'search'     => array( 'x' ),
				'meta'       => array( "bad key'" => array( 1 ) ),
				'limit'      => -5,
			)
		);
		// No categories, no search, no usable meta; absint() turns the limit into 5.
		$this->assertCount( 1, Occurrences::between( '2027-03-01 00:00:00', '2027-04-01 00:00:00' ) );
	}

	public function test_rest_search_argument(): void {
		$jazz = $this->event( 'Jazz night' );
		$this->event( 'Yoga' );

		$request = new \WP_REST_Request( 'GET', '/datelark/v1/occurrences' );
		$request->set_query_params(
			array(
				'start'  => '2027-03-01',
				'end'    => '2027-04-01',
				'search' => 'jazz',
			)
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $jazz ), wp_list_pluck( $response->get_data(), 'event_id' ) );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );

		$request->set_param( 'search', str_repeat( 'a', 101 ) );
		$this->assertSame( 400, rest_get_server()->dispatch( $request )->get_status(), 'At most 100 characters.' );
	}

	public function test_details_rows_filter_adds_a_row(): void {
		$id = $this->event( 'Jazz night' );
		add_filter(
			'datelark_event_details_rows',
			static function ( $items, $event_id, $compact ) {
				$items[] = array( 'Ages <b>', esc_html( $compact ? 'compact' : '12+' ) );
				$items[] = array( 'Empty', '' );
				$items[] = 'not a row';
				return $items;
			},
			10,
			3
		);

		$html = Details::html( $id );
		$this->assertStringContainsString( '<dt>Ages &lt;b&gt;</dt><dd>12+</dd>', $html );
		$this->assertStringNotContainsString( 'Empty', $html );
		$this->assertStringContainsString( '<dd>compact</dd>', Details::html( $id, true ) );
	}

	public function test_binding_fields_and_values_filters(): void {
		$id = $this->event( 'Jazz night', '', array( '_my_age' => '12+ <b>' ) );
		add_filter(
			'datelark_binding_fields',
			static function ( $fields ) {
				$fields['age_range'] = array(
					'label' => 'Age range',
					'kind'  => 'text',
				);
				$fields['Bad Key!']  = 'not a field';
				return $fields;
			}
		);
		add_filter(
			'datelark_binding_values',
			static function ( $values, $event_id ) {
				$values['age_range'] = (string) get_post_meta( $event_id, '_my_age', true );
				$values['unknown']   = 'dropped';
				return $values;
			},
			10,
			2
		);

		$fields = Fields::all();
		$this->assertSame(
			array(
				'label' => 'Age range',
				'kind'  => 'text',
			),
			$fields['age_range']
		);
		$this->assertArrayNotHasKey( 'badkey', $fields );
		$this->assertArrayHasKey( 'venue', $fields );

		$values = Fields::values( $id );
		$this->assertSame( '12+ <b>', $values['age_range'] );
		$this->assertArrayNotHasKey( 'unknown', $values );

		$block = new \WP_Block(
			parse_blocks( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"datelark/event","args":{"field":"age_range"}}}}} --><p>Fallback</p><!-- /wp:paragraph -->' )[0],
			array(
				'postId'   => $id,
				'postType' => PostTypes::EVENT,
			)
		);
		$this->assertStringContainsString( '12+ &lt;b&gt;', $block->render() );
	}

	public function test_calendar_views_filter_adds_a_plain_link(): void {
		$this->event( 'Jazz night' );
		$context = null;
		add_filter(
			'datelark_calendar_views',
			static function ( $views, $given ) use ( &$context ) {
				$context       = $given;
				$views['week'] = array(
					'label' => 'Week',
					'url'   => add_query_arg( $given['view_arg'], 'week', $given['base_url'] ),
				);
				$views['bad']  = array( 'label' => 'No address' );
				return $views;
			},
			10,
			2
		);

		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' );

		$this->assertSame( 'cal', $context['calendar_id'] );
		$this->assertSame( 'month', $context['view'] );
		$this->assertSame( Month::view_arg( 'cal' ), $context['view_arg'] );
		$this->assertMatchesRegularExpression( '#<a class="datelark-month__view-link is-week" href="[^"]*datelark_view_cal=week[^"]*" rel="nofollow"[^>]*>Week</a>#', $html );
		$this->assertStringNotContainsString( 'No address', $html );
		$this->assertSame( 5, substr_count( $html, 'datelark-month__view-link' ) ); // Month, List, Day, Summary, Week.
		$this->assertStringContainsString( '>Month</a>', $html );
	}

	/**
	 * An added view's link follows the calendar when it changes in place, as
	 * the built-in ones do: its address is in the calendar's state too.
	 */
	public function test_an_added_views_address_is_refreshed_like_the_others(): void {
		$this->event( 'Jazz night' );
		add_filter(
			'datelark_calendar_views',
			static function ( $views, $given ) {
				$views['week'] = array(
					'label' => 'Week',
					'url'   => add_query_arg( $given['view_arg'], 'week', $given['base_url'] ),
				);
				return $views;
			},
			10,
			2
		);

		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"cal"} /-->' );
		$this->assertMatchesRegularExpression( '#<a class="datelark-month__view-link is-week" href="[^"]*datelark_view_cal=week[^"]*"[^>]* data-wp-bind--href="state\.calendars\.cal\.weekUrl"#', $html );
		$this->assertStringContainsString( 'datelark_view_cal=week', wp_interactivity_state( 'datelark/month' )['calendars']['cal']['weekUrl'] );
		// It opens its own page: no action takes the click over.
		$this->assertDoesNotMatchRegularExpression( '#is-week"[^>]*data-wp-on#', $html );
	}

	public function test_views_fall_back_to_built_ins_when_a_filter_empties_them(): void {
		add_filter( 'datelark_calendar_views', '__return_empty_array' );
		$views = array(
			'month' => array(
				'label' => 'Month',
				'url'   => 'https://example.org/',
			),
		);
		$this->assertSame( $views, Month::views( $views, array() ) );
	}
}
