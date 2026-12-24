<?php
/**
 * Keeps pages with The Events Calendar's shortcodes working after a switch.
 *
 * Once an import has finished and the old plugin is off, Datelark answers:
 *
 *   [tribe_events]       ──► the Event Calendar block, or Upcoming Events for list-like views
 *   [tribe_events_list]  ──► the Upcoming Events block
 *
 * A filter Datelark has no match for is never dropped in silence: the
 * importer lists it per page, and logged-in editors see a note on the page.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Answers and checks old shortcodes.
 */
final class OldShortcodes {

	/**
	 * Option: whether old shortcodes are answered, and the old plugin's
	 * default view. Autoloaded, as it is read on every request.
	 */
	public const OPTION = 'datelark_tec_shortcodes';

	/**
	 * Old shortcodes Datelark answers.
	 */
	private const ANSWERED = array( 'tribe_events', 'tribe_events_list' );

	/**
	 * Old shortcodes with no match in Datelark. Those of the separate ticket
	 * plugin are left out: it can stay.
	 */
	private const OTHERS = array( 'tribe_mini_calendar', 'tribe_this_week', 'tribe_event_countdown', 'tribe_featured_venue', 'tribe_event_inline', 'tribe_community_events', 'tribe_community_tickets', 'tribe:event-details', 'tec_event_qr' );

	/**
	 * Old filters with no match in Datelark.
	 */
	private const NOT_KEPT = array( 'exclude-category', 'tag', 'tags', 'exclude-tag', 'venue', 'organizer', 'author' );

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// After every plugin that registers on init, so a shortcode that exists is never replaced.
		add_action( 'init', array( self::class, 'register' ), PHP_INT_MAX );
	}

	/**
	 * Old shortcodes to look for on pages.
	 *
	 * @return string[]
	 */
	public static function known(): array {
		return array_merge( self::ANSWERED, self::OTHERS );
	}

	/**
	 * Answers the old shortcodes, if it is Datelark's place to.
	 */
	public static function register(): void {
		if ( ! self::settings()['answer'] || post_type_exists( TecSource::EVENT ) || ! self::allowed() ) {
			return;
		}
		foreach ( self::ANSWERED as $tag ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( self::class, 'render' ) );
			}
		}
	}

	/**
	 * Turns the answers on when an import finishes, and off when it is undone.
	 *
	 * @param bool $answer On or off.
	 */
	public static function set_answered( bool $answer ): void {
		$saved    = get_option( self::OPTION );
		$settings = get_option( TecSource::SETTINGS_OPTION );
		$view     = is_array( $settings ) ? ( $settings['viewOption'] ?? '' ) : ( $saved['view'] ?? '' );
		update_option(
			self::OPTION,
			array(
				'answer' => $answer,
				'view'   => is_string( $view ) ? sanitize_key( $view ) : '',
			),
			true
		);
	}

	/**
	 * The saved choice. Sites that imported with an older version have none
	 * yet: it is then worked out from the import log, once.
	 *
	 * @return array{answer: bool, view: string}
	 */
	private static function settings(): array {
		if ( ! is_array( get_option( self::OPTION ) ) ) {
			self::set_answered( 'done' === Importer::state()['status'] );
		}
		return (array) get_option( self::OPTION ) + array(
			'answer' => false,
			'view'   => '',
		);
	}

	/**
	 * Whether the site lets Datelark answer old shortcodes.
	 */
	private static function allowed(): bool {
		/**
		 * Filters whether Datelark answers The Events Calendar's shortcodes
		 * after an import, while that plugin is off.
		 *
		 * @param bool $answer Default true.
		 */
		return (bool) apply_filters( 'datelark_old_shortcodes', true );
	}

	/**
	 * Renders an old shortcode.
	 *
	 * @param array<int|string, string>|string $atts    Attributes.
	 * @param string|null                      $content Enclosed content (unused).
	 * @param string                           $tag     Shortcode.
	 */
	public static function render( $atts, $content = '', string $tag = 'tribe_events' ): string {
		$atts  = Shortcodes::clean( $atts );
		$found = self::map( $tag, $atts );

		/**
		 * Filters the block shown in place of an old shortcode. An add-on
		 * with a view of its own, such as a week view, can return its block.
		 *
		 * @param array{blockName: string, attrs: array<string, mixed>} $block Block name and attributes.
		 * @param string                                                $tag   Old shortcode, `tribe_events` or `tribe_events_list`.
		 * @param array<string, string>                                 $atts  Its attributes, names in lowercase.
		 */
		$block = apply_filters( 'datelark_old_shortcode_block', $found['block'], $tag, $atts );
		if ( ! is_array( $block ) || ! is_string( $block['blockName'] ?? null ) || ! is_array( $block['attrs'] ?? null ) ) {
			$block = $found['block'];
		}

		$html = Shortcodes::render( $block['blockName'], $block['attrs'], '', array( $tag ) + $atts );
		if ( '' === $html || ! $found['notes'] || ! current_user_can( 'edit_posts' ) ) {
			return $html;
		}
		return '<p><strong>' . esc_html__( 'Only editors see this note:', 'datelark' ) . '</strong> ' . esc_html( implode( ' ', $found['notes'] ) ) . '</p>' . $html;
	}

	/**
	 * What a page's old blocks and shortcodes will do once the old plugin is off.
	 *
	 * @param string $content Post content.
	 * @return array{found: bool, works: bool, notes: string[]} works is true when nothing on the page needs a change.
	 */
	public static function check( string $content ): array {
		$notes = array();
		$found = str_contains( $content, '<!-- wp:tribe/' );
		$works = ! $found;
		if ( $found ) {
			$notes[] = __( 'It holds blocks of the old plugin.', 'datelark' );
		}

		preg_match_all( '/' . get_shortcode_regex( self::known() ) . '/', $content, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue; // [[shortcode]] only prints its name.
			}
			$found = true;
			if ( ! in_array( $match[2], self::ANSWERED, true ) ) {
				/* translators: %s: a shortcode, such as [tribe_this_week]. */
				$notes[] = sprintf( __( 'Datelark has nothing that matches %s.', 'datelark' ), '[' . $match[2] . ']' );
				continue;
			}
			$works = $works && self::allowed();
			$notes = array_merge( $notes, self::map( $match[2], Shortcodes::clean( shortcode_parse_atts( $match[3] ) ), true )['notes'] );
		}
		return array(
			'found' => $found,
			'works' => $works && ! $notes,
			'notes' => array_values( array_unique( $notes ) ),
		);
	}

	/**
	 * The block that matches an old shortcode, and what it cannot match.
	 *
	 * @param string                $tag   Old shortcode.
	 * @param array<string, string> $atts  Its attributes, from Shortcodes::clean().
	 * @param bool                  $ahead True before the import: old categories count as found.
	 * @return array{block: array{blockName: string, attrs: array<string, mixed>}, notes: string[]}
	 */
	private static function map( string $tag, array $atts, bool $ahead = false ): array {
		$atts  = array_map( 'trim', $atts );
		$atts  = array_filter( $atts, 'strlen' );
		$notes = array();

		foreach ( self::NOT_KEPT as $name ) {
			// In [tribe_events_list], venue="yes" only shows the venue's name.
			$shows = 'tribe_events_list' === $tag && in_array( $name, array( 'venue', 'organizer' ), true ) && null !== filter_var( $atts[ $name ] ?? '', FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( isset( $atts[ $name ] ) && ! $shows ) {
				/* translators: %s: a filter of the old shortcode, such as tag="music". */
				$notes[] = sprintf( __( 'The filter %s has no match in Datelark, so more events may show than before.', 'datelark' ), $name . '="' . $atts[ $name ] . '"' );
			}
		}

		$featured = Shortcodes::flag( $atts['featured'] ?? 'no', false );
		if ( isset( $atts['featured'] ) && ! $featured ) {
			$notes[] = __( 'Featured events cannot be left out, so they show too.', 'datelark' );
		}
		if ( Shortcodes::flag( $atts['filter-bar'] ?? 'no', false ) ) {
			$notes[] = __( 'The filter bar is not shown.', 'datelark' );
		}

		$categories = self::categories( implode( ',', array_intersect_key( $atts, array_flip( array( 'category', 'categories' ) ) ) ), $ahead );
		foreach ( $categories['unknown'] as $word ) {
			/* translators: %s: a category's slug or ID. */
			$notes[] = sprintf( __( 'The category "%s" was not found.', 'datelark' ), $word );
		}
		if ( $categories['asked'] > 1 && 'and' === strtolower( $atts['tax-operand'] ?? '' ) ) {
			$notes[] = __( 'Events in any of the categories show, not only events in all of them.', 'datelark' );
		}

		$attrs = array(
			'onlyFeatured' => $featured,
			'keyword'      => sanitize_text_field( $atts['keyword'] ?? '' ),
			'showSearch'   => Shortcodes::flag( $atts['tribe-bar'] ?? 'yes', true ),
		);

		if ( 'tribe_events_list' === $tag ) {
			// The old one is a small list without a search field.
			$block = Shortcodes::LIST;
			$attrs = array(
				'layout'        => 'compact',
				'count'         => Shortcodes::number( $atts['limit'] ?? '', 5 ),
				'showSearch'    => false,
				'showSubscribe' => false,
				'showAllLink'   => true,
			) + $attrs;
		} else {
			$view = strtolower( $atts['view'] ?? self::settings()['view'] );
			$date = self::day( $atts['date'] ?? '' );
			if ( isset( $atts['date'] ) && '' === $date ) {
				/* translators: %s: a date as written on the page. */
				$notes[] = sprintf( __( 'The date "%s" could not be read, so the calendar opens on today.', 'datelark' ), $atts['date'] );
			}
			if ( in_array( $view, array( 'month', 'day', 'summary' ), true ) || '' !== $date ) {
				$block  = Shortcodes::CALENDAR;
				$attrs += array(
					// The upcoming list always starts today; the calendar's List view can start elsewhere.
					'defaultView'   => in_array( $view, Month::VIEWS, true ) ? $view : 'list',
					'startDate'     => $date,
					// Part of the old bar, like the search.
					'showDateField' => $attrs['showSearch'],
					'maxPerDay'     => Shortcodes::number( $atts['month_events_per_day'] ?? '', 3 ),
				);
			} else {
				// List, and the week, map and photo views Datelark does not have.
				if ( Shortcodes::flag( $atts['past'] ?? 'no', false ) ) {
					$notes[] = __( 'A list of past events has no match in Datelark.', 'datelark' );
				}
				$block  = Shortcodes::LIST;
				$attrs += array(
					'count'     => Shortcodes::number( $atts['events_per_page'] ?? '', 10 ),
					'showImage' => 'photo' === $view,
				);
			}
		}

		return array(
			'block' => array(
				'blockName' => $block,
				'attrs'     => Shortcodes::with_categories( $attrs, $categories ),
			),
			'notes' => $notes,
		);
	}

	/**
	 * A date of an old shortcode as Y-m-d or Y-m, or ''. Reads dates, months,
	 * the words the old plugin knew, and distances such as "-3 days".
	 *
	 * @param string $value Attribute value.
	 */
	private static function day( string $value ): string {
		$value = strtolower( $value );
		if ( preg_match( '/^(today|now|tomorrow|yesterday|[+-]?\d{1,3} (day|week|month|year)s?)$/', $value ) ) {
			$date = Clock::now()->setTimezone( wp_timezone() )->modify( $value );
			return $date ? Month::start_day( $date->format( 'Y-m-d' ) ) : '';
		}
		return Month::start_day( $value );
	}

	/**
	 * Datelark categories from an old shortcode's slugs or IDs, with the
	 * categories below them, as the old plugin did.
	 *
	 * @param string $value Comma-separated slugs, IDs or #IDs of old categories.
	 * @param bool   $ahead Count an old category without a copy as found.
	 * @return array{ids: int[], unknown: string[], asked: int}
	 */
	private static function categories( string $value, bool $ahead ): array {
		$words = Shortcodes::words( $value ) ?? array();
		$found = array(
			'ids'     => array(),
			'unknown' => array(),
			'asked'   => count( $words ),
		);
		foreach ( $words as $word ) {
			$old  = self::old_category( $word );
			$copy = self::category_copy( $word, $old );
			if ( $copy ) {
				$below        = get_term_children( $copy, PostTypes::CATEGORY );
				$found['ids'] = array_merge( $found['ids'], array( $copy ), is_array( $below ) ? $below : array() );
			} elseif ( ! $ahead || ! $old ) {
				$found['unknown'][] = $word;
			}
		}
		$found['ids'] = array_values( array_unique( $found['ids'] ) );
		return $found;
	}

	/**
	 * The ID of an old category that is still in the database, or 0. A number
	 * is an ID even when its category is gone: its copy remembers it.
	 *
	 * @param string $word Slug, ID or #ID.
	 */
	private static function old_category( string $word ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the old taxonomy is not registered; indexed by slug and ID.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = %s
				WHERE t.slug = %s OR t.term_id = %d ORDER BY t.term_id = %d DESC LIMIT 1",
				TecSource::CATEGORY,
				sanitize_title( $word ),
				self::id( $word ),
				self::id( $word )
			)
		);
	}

	/**
	 * The Datelark category made for an old one, or 0.
	 *
	 * @param string $word Slug, ID or #ID.
	 * @param int    $old  Old category's ID, if it is still there.
	 */
	private static function category_copy( string $word, int $old ): int {
		$old  = $old ? $old : self::id( $word );
		$copy = $old ? Importer::term_copy( 'tec:category:' . $old ) : 0;
		if ( $copy ) {
			return $copy;
		}
		// The old data is gone: the copy remembers the old slug, whatever it is called now.
		$copies = get_terms(
			array(
				'taxonomy'   => PostTypes::CATEGORY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				'meta_key'   => Importer::SLUG_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => sanitize_title( $word ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( is_array( $copies ) && $copies ) {
			return (int) $copies[0];
		}
		$term = get_term_by( 'slug', sanitize_title( $word ), PostTypes::CATEGORY );
		return $term instanceof \WP_Term ? $term->term_id : 0;
	}

	/**
	 * The number in "12" or "#12", or 0.
	 *
	 * @param string $word Slug, ID or #ID.
	 */
	private static function id( string $word ): int {
		return preg_match( '/^#?(\d+)$/', $word, $match ) ? (int) $match[1] : 0;
	}
}
