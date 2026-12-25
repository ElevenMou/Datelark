<?php
/**
 * Shortcodes for classic themes, text widgets and page builders:
 *
 *   [datelark_calendar]  ──► the Event Calendar block
 *   [datelark_events]    ──► the Upcoming Events block
 *
 * Each one turns its attributes into block attributes and renders the block,
 * so the markup exists once, and WordPress loads the block's styles and
 * scripts and processes its directives, however late the shortcode runs.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders Datelark's shortcodes.
 */
final class Shortcodes {

	public const CALENDAR = 'datelark/month-calendar';
	public const LIST     = 'datelark/upcoming-list';

	/**
	 * A term ID no site has. A shortcode that names only categories or event
	 * series that do not exist shows no events; an empty list would show them all.
	 */
	public const NO_CATEGORY = PHP_INT_MAX;

	/**
	 * Week days for `week_start`, as WordPress numbers them.
	 */
	private const DAYS = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );

	/**
	 * IDs given out on this request.
	 *
	 * @var array<string, true>
	 */
	private static array $ids = array();

	/**
	 * Markup made on this request, for keep_markup().
	 *
	 * @var string[]
	 */
	private static array $made = array();

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'pre_render_block', array( self::class, 'keep_markup' ), 10, 2 );
	}

	/**
	 * Registers the shortcodes.
	 */
	public static function register(): void {
		add_shortcode( 'datelark_calendar', array( self::class, 'calendar' ) );
		add_shortcode( 'datelark_events', array( self::class, 'events' ) );
	}

	/**
	 * Forgets the IDs given out, as a new request does.
	 */
	public static function reset(): void {
		self::$ids  = array();
		self::$made = array();
	}

	/**
	 * [datelark_calendar].
	 *
	 * @param array<int|string, string>|string $atts Attributes; '' when there are none.
	 */
	public static function calendar( $atts ): string {
		$raw  = self::clean( $atts );
		$atts = shortcode_atts(
			array(
				'views'      => '',
				'view'       => 'month',
				'category'   => '',
				'featured'   => 'no',
				'keyword'    => '',
				'date'       => '',
				'week_start' => '',
				'per_day'    => '3',
				'list'       => 'month', // Calendars placed before 1.8 do not change.
				'list_count' => '10',
				'layout'     => 'compact', // Calendars placed before 1.12 do not change.
				'past'       => 'yes',
				'colors'     => 'yes',
				'search'     => 'yes',
				'jump'       => 'no', // Calendars placed before 1.5 do not change.
				'subscribe'  => 'yes',
				'id'         => '',
			),
			$raw,
			'datelark_calendar'
		);
		$week = array_search( strtolower( trim( (string) $atts['week_start'] ) ), self::DAYS, true );
		$view = strtolower( trim( (string) $atts['view'] ) );

		$attributes = array(
			'views'         => Month::enabled_views( self::words( strtolower( (string) $atts['views'] ) ) ),
			'defaultView'   => in_array( $view, Month::VIEWS, true ) ? $view : 'month',
			'startOfWeek'   => false === $week ? self::number( $atts['week_start'], -1 ) : $week,
			'maxPerDay'     => self::number( $atts['per_day'], 3 ),
			'listShows'     => 'upcoming' === strtolower( trim( (string) $atts['list'] ) ) ? 'upcoming' : 'month',
			'listCount'     => self::number( $atts['list_count'], 10 ),
			'layout'        => 'open' === strtolower( trim( (string) $atts['layout'] ) ) ? 'open' : 'compact',
			'showPast'      => self::flag( $atts['past'], true ),
			'showColors'    => self::flag( $atts['colors'], true ),
			'onlyFeatured'  => self::flag( $atts['featured'], false ),
			'keyword'       => sanitize_text_field( (string) $atts['keyword'] ),
			'startDate'     => Month::start_day( trim( (string) $atts['date'] ) ),
			'showSearch'    => self::flag( $atts['search'], true ),
			'showDateField' => self::flag( $atts['jump'], false ),
			'showSubscribe' => self::flag( $atts['subscribe'], true ),
		);
		return self::render( self::CALENDAR, self::with_categories( $attributes, self::categories( (string) $atts['category'] ) ), (string) $atts['id'], $raw );
	}

	/**
	 * [datelark_events].
	 *
	 * @param array<int|string, string>|string $atts Attributes; '' when there are none.
	 */
	public static function events( $atts ): string {
		$raw    = self::clean( $atts );
		$atts   = shortcode_atts(
			array(
				'number'      => '5',
				'layout'      => 'list',
				'category'    => '',
				'series'      => '',
				'featured'    => 'no',
				'keyword'     => '',
				'repeats'     => 'all',
				'excerpt'     => 'yes',
				'venue'       => 'yes',
				'image'       => 'no',
				'day_numbers' => 'no',
				'all_link'    => 'no',
				'search'      => 'yes',
				'subscribe'   => 'yes',
				'id'          => '',
			),
			$raw,
			'datelark_events'
		);
		$layout = strtolower( trim( (string) $atts['layout'] ) );

		$attributes = array(
			'count'          => self::number( $atts['number'], 5 ),
			'layout'         => in_array( $layout, array( 'list', 'compact', 'summary' ), true ) ? $layout : 'list',
			'onlyFeatured'   => self::flag( $atts['featured'], false ),
			'keyword'        => sanitize_text_field( (string) $atts['keyword'] ),
			'repeatsOnce'    => 'once' === strtolower( trim( (string) $atts['repeats'] ) ),
			'showExcerpt'    => self::flag( $atts['excerpt'], true ),
			'showVenue'      => self::flag( $atts['venue'], true ),
			'showImage'      => self::flag( $atts['image'], false ),
			'showDayNumbers' => self::flag( $atts['day_numbers'], false ),
			'showAllLink'    => self::flag( $atts['all_link'], false ),
			'showSearch'     => self::flag( $atts['search'], true ),
			'showSubscribe'  => self::flag( $atts['subscribe'], true ),
		);
		$attributes = self::with_categories( $attributes, self::categories( (string) $atts['category'] ) );
		$attributes = self::with_event_series( $attributes, self::terms( (string) $atts['series'], PostTypes::EVENT_SERIES ) );
		return self::render( self::LIST, $attributes, (string) $atts['id'], $raw );
	}

	/**
	 * Renders a block for a shortcode, with an ID of its own.
	 *
	 * @param string                    $block      Block name.
	 * @param array<string, mixed>      $attributes Block attributes.
	 * @param string                    $id         ID the shortcode asks for, or ''.
	 * @param array<int|string, string> $atts       The shortcode's attributes, which an automatic ID is made from.
	 * @return string Markup; '' in feeds, where a calendar cannot work.
	 */
	public static function render( string $block, array $attributes, string $id, array $atts ): string {
		if ( did_action( 'parse_query' ) && is_feed() ) {
			return '';
		}
		$id = self::unique_id( $id, $block . wp_json_encode( $atts ) );

		$html = render_block(
			array(
				'blockName'    => $block,
				'attrs'        => array(
					'calendarId' => $id,
					'listId'     => $id,
				) + $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
		if ( '' !== $html ) {
			self::$made[] = $html;
		}
		return $html;
	}

	/**
	 * On `pre_render_block`: a Shortcode block in a block theme's template
	 * holds our finished markup, because templates run shortcodes before
	 * blocks. The Shortcode block would then add paragraphs inside it.
	 *
	 * @param string|null          $pre    Markup so far; null to render normally.
	 * @param array<string, mixed> $parsed Parsed block.
	 * @return string|null
	 */
	public static function keep_markup( $pre, $parsed ) {
		if ( null !== $pre || 'core/shortcode' !== ( $parsed['blockName'] ?? '' ) ) {
			return $pre;
		}
		foreach ( self::$made as $html ) {
			if ( str_contains( (string) $parsed['innerHTML'], $html ) ) {
				return $parsed['innerHTML'];
			}
		}
		return $pre;
	}

	/**
	 * Adds a category filter to block attributes.
	 *
	 * @param array<string, mixed>                 $attributes Block attributes.
	 * @param array{ids: int[], unknown: string[]} $found      Categories asked for.
	 * @return array<string, mixed>
	 */
	public static function with_categories( array $attributes, array $found ): array {
		$attributes['categories'] = $found['ids'];
		if ( ! $found['ids'] && $found['unknown'] ) {
			$attributes['categories'] = array( self::NO_CATEGORY );
			// The feed of a category that does not exist would be every event.
			$attributes['showSubscribe'] = false;
		}
		return $attributes;
	}

	/**
	 * Adds an event series filter to block attributes.
	 *
	 * @param array<string, mixed>                 $attributes Block attributes.
	 * @param array{ids: int[], unknown: string[]} $found      Event series asked for.
	 * @return array<string, mixed>
	 */
	private static function with_event_series( array $attributes, array $found ): array {
		$attributes['eventSeries'] = $found['ids'];
		if ( ! $found['ids'] && $found['unknown'] ) {
			$attributes['eventSeries']   = array( self::NO_CATEGORY );
			$attributes['showSubscribe'] = false; // As in with_categories().
		}
		return $attributes;
	}

	/**
	 * Attribute names in lowercase. A name alone, such as [datelark_events featured],
	 * means yes.
	 *
	 * @param mixed $atts Attributes as WordPress gives them.
	 * @return array<string, string>
	 */
	public static function clean( $atts ): array {
		$clean = array();
		foreach ( is_array( $atts ) ? $atts : array() as $key => $value ) {
			if ( is_int( $key ) ) {
				$clean[ strtolower( (string) $value ) ] = 'yes';
			} else {
				$clean[ strtolower( $key ) ] = is_scalar( $value ) ? (string) $value : '';
			}
		}
		return $clean;
	}

	/**
	 * The parts of a comma-separated value, or null when there are none.
	 *
	 * @param string $value Attribute value.
	 * @return string[]|null
	 */
	public static function words( string $value ): ?array {
		$words = array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
		return $words ? $words : null;
	}

	/**
	 * Reads a yes or no.
	 *
	 * @param mixed $value    Attribute value.
	 * @param bool  $fallback For anything that is neither.
	 */
	public static function flag( $value, bool $fallback ): bool {
		return filter_var( trim( (string) $value ), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) ?? $fallback;
	}

	/**
	 * Reads a whole number. The block keeps it in its own range.
	 *
	 * @param mixed $value    Attribute value.
	 * @param int   $fallback For anything that is not a number.
	 */
	public static function number( $value, int $fallback ): int {
		$value = trim( (string) $value );
		return ctype_digit( $value ) ? (int) $value : $fallback;
	}

	/**
	 * Datelark categories from slugs or IDs.
	 *
	 * @param string $value Comma-separated slugs or IDs.
	 * @return array{ids: int[], unknown: string[]}
	 */
	private static function categories( string $value ): array {
		return self::terms( $value, PostTypes::CATEGORY );
	}

	/**
	 * Terms from slugs or IDs.
	 *
	 * @param string $value    Comma-separated slugs or IDs.
	 * @param string $taxonomy Taxonomy.
	 * @return array{ids: int[], unknown: string[]}
	 */
	private static function terms( string $value, string $taxonomy ): array {
		$found = array(
			'ids'     => array(),
			'unknown' => array(),
		);
		foreach ( self::words( $value ) ?? array() as $word ) {
			$term = ctype_digit( $word ) ? get_term( (int) $word, $taxonomy ) : null;
			$term = $term instanceof \WP_Term ? $term : get_term_by( 'slug', sanitize_title( $word ), $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$found['ids'][] = $term->term_id;
			} else {
				$found['unknown'][] = $word;
			}
		}
		return $found;
	}

	/**
	 * An ID that is the same on every load of a page, and used once on it, so
	 * no two calendars or lists share a month, a page or a router region.
	 *
	 * @param string $id   ID the shortcode asks for, or ''.
	 * @param string $seed What an automatic ID is made from.
	 */
	private static function unique_id( string $id, string $seed ): string {
		$id = substr( Month::calendar_id( $id ), 0, 16 );
		if ( '' === $id ) {
			$id = 's' . substr( md5( $seed ), 0, 8 );
		} elseif ( ctype_digit( $id ) || 'main' === $id ) {
			// Number keys would turn the scripts' state into a list, and "main" is a block without an ID.
			$id = 'c' . $id;
		}
		// SEO plugins may render the content once more in the page's head, not on every load.
		if ( doing_action( 'wp_head' ) ) {
			return $id;
		}
		$unique = $id;
		for ( $n = 2; isset( self::$ids[ $unique ] ); $n++ ) {
			$unique = $id . 'x' . $n;
		}
		self::$ids[ $unique ] = true;
		return $unique;
	}
}
