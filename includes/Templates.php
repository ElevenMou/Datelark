<?php
/**
 * Event pages: block templates for block themes, details in classic themes,
 * and the upcoming and past lists.
 *
 * Block themes get a plugin template for each kind of page (event, events
 * list, category, series, venue, organizer). A theme's own template of the same name always wins, and
 * site owners can edit ours in the Site Editor. Classic themes keep their own
 * templates; the details are added above the content instead, and the links to
 * the events before and after below it. One check,
 * wp_is_block_theme(), picks the road, so details never print twice.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers templates and adapts the events lists.
 */
final class Templates {

	/**
	 * Template names (file name in templates/ = slug in the template hierarchy).
	 */
	private const TEMPLATES = array(
		'single-datelark_event',
		'archive-datelark_event',
		'taxonomy-datelark_event_cat',
		'taxonomy-datelark_event_series',
		'single-datelark_venue',
		'single-datelark_organizer',
	);

	/**
	 * Whether the details were already added to this request's content.
	 *
	 * @var bool
	 */
	private static int $content_done_for = 0;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register_templates' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_lists' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_classic_styles' ) );
		add_filter( 'the_content', array( self::class, 'add_details_to_content' ), 20 );
		add_filter( 'the_excerpt', array( self::class, 'add_date_to_excerpt' ), 20 );
		add_filter( 'get_the_archive_description', array( self::class, 'add_list_switch' ) );
		add_filter( 'post_type_archive_title', array( self::class, 'past_archive_title' ), 10, 2 );
	}

	/**
	 * Whether the details are added to classic themes' content and excerpts.
	 */
	private static function inject(): bool {
		/**
		 * Filters whether Datelark adds event details to the content of classic themes.
		 *
		 * Return false to place them yourself with datelark_event_details().
		 *
		 * @param bool $inject Default true for classic themes.
		 */
		return ! wp_is_block_theme() && (bool) apply_filters( 'datelark_inject_details', true );
	}

	/**
	 * Registers the block templates, for block themes only. A classic theme that
	 * opts into block templates would otherwise get our templates, which use
	 * header and footer parts it may not have.
	 */
	public static function register_templates(): void {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}
		$titles = array(
			'single-datelark_event'          => array( __( 'Single event', 'datelark' ), __( 'Shows one event, or one date of a repeating event.', 'datelark' ) ),
			'archive-datelark_event'         => array( __( 'Events list', 'datelark' ), __( 'Lists upcoming events, soonest first, or past events.', 'datelark' ) ),
			'taxonomy-datelark_event_cat'    => array( __( 'Event category', 'datelark' ), __( 'Lists the upcoming events of one category.', 'datelark' ) ),
			'taxonomy-datelark_event_series' => array( __( 'Event series', 'datelark' ), __( 'Shows a series of events: its description and its upcoming dates.', 'datelark' ) ),
			'single-datelark_venue'          => array( __( 'Venue', 'datelark' ), __( 'Shows a venue: its address, map and text, and its upcoming events.', 'datelark' ) ),
			'single-datelark_organizer'      => array( __( 'Organizer', 'datelark' ), __( 'Shows an organizer: its website and text, and its upcoming events.', 'datelark' ) ),
		);
		foreach ( self::TEMPLATES as $slug ) {
			$file = DATELARK_DIR . 'templates/' . $slug . '.html';
			if ( ! is_readable( $file ) ) {
				continue;
			}
			$content = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file shipped with the plugin.
			// Templates are saved as markup, so their few words are translated here.
			$content = str_replace( '{{no_events}}', esc_html__( 'No events to show.', 'datelark' ), $content );
			register_block_template(
				'datelark//' . $slug,
				array(
					'title'       => $titles[ $slug ][0],
					'description' => $titles[ $slug ][1],
					'content'     => $content,
				)
			);
		}
	}

	/**
	 * Whether a query is the main front-end events list (archive, category or event series),
	 * as a page or as an RSS feed.
	 *
	 * @param \WP_Query $query Query.
	 */
	private static function is_events_list( \WP_Query $query ): bool {
		return ! is_admin()
			&& $query->is_main_query()
			&& ( $query->is_post_type_archive( PostTypes::EVENT ) || $query->is_tax( PostTypes::LISTED_TAXONOMIES ) );
	}

	/**
	 * Whether the past-events list was asked for.
	 *
	 * @param \WP_Query|null $query Query; the main one by default.
	 */
	public static function is_past_list( ?\WP_Query $query = null ): bool {
		$value = $query ? $query->get( Permalinks::PAST_VAR ) : get_query_var( Permalinks::PAST_VAR );
		return '1' === (string) $value;
	}

	/**
	 * Lists upcoming events, soonest first, or past events, most recent first.
	 * Pages of past events stay open; they only leave the default list. RSS
	 * feeds keep WordPress's own order. None of them has events hidden from lists.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_lists( \WP_Query $query ): void {
		if ( ! self::is_events_list( $query ) ) {
			return;
		}
		if ( $query->is_feed() ) {
			$query->set( 'has_password', false );
			Hidden::leave_out( $query );
			return;
		}
		$past = self::is_past_list( $query );
		/**
		 * Filters whether the events archive, category and event series pages hide events that have ended.
		 *
		 * @param bool $hide Default true.
		 */
		if ( ! $past && ! apply_filters( 'datelark_hide_past_events', true ) ) {
			$query->set( 'has_password', false );
			Hidden::leave_out( $query );
			return;
		}
		$ids = Occurrences::list_event_ids( $past );
		// An empty post__in means "no limit" to WP_Query; [0] means "nothing".
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
		$query->set( 'orderby', 'post__in' );
		$query->set( 'post_type', PostTypes::EVENT );
	}

	/**
	 * Classic themes: the blocks' small stylesheets on event pages and lists,
	 * where the details and the event links are added without the blocks.
	 */
	public static function enqueue_classic_styles(): void {
		if ( ! self::inject() ) {
			return;
		}
		if ( ContactPage::current() ) {
			wp_enqueue_style( 'datelark-event-details-style' );
			wp_enqueue_style( 'datelark-upcoming-list-style' );
		}
		if ( is_singular( PostTypes::EVENT ) || is_post_type_archive( PostTypes::EVENT ) || is_tax( PostTypes::LISTED_TAXONOMIES ) ) {
			wp_enqueue_style( 'datelark-event-details-style' );
		}
		if ( is_singular( PostTypes::EVENT ) ) {
			wp_enqueue_style( 'datelark-event-navigation-style' );
		}
	}

	/**
	 * Classic themes: event details above the content of a single event, and
	 * links to the events before and after it below, once. On the page of a venue
	 * or organizer, its details and events below.
	 *
	 * @param string $content Post content.
	 */
	public static function add_details_to_content( $content ) {
		// An excerpt is made from the content of any post, also of another one than this page's.
		if ( doing_filter( 'get_the_excerpt' ) || get_the_ID() === self::$content_done_for || ! is_string( $content ) || ! self::inject() || is_feed() || ! is_singular( array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ) ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		self::$content_done_for = (int) get_the_ID();
		if ( ContactPage::current() ) {
			return ContactPage::can_show( self::$content_done_for )
				? $content . self::wrap( Details::contact_html( self::$content_done_for ), 'is-classic' ) . ContactPage::events_html( self::$content_done_for )
				: $content;
		}
		// The owner may have placed the links in the event's own content.
		$links = has_block( EventNavigation::BLOCK, self::$content_done_for ) ? '' : EventNavigation::html( self::$content_done_for );
		return self::wrap( Details::html( get_the_ID(), false, true, array(), false, true ), 'is-classic' ) . $content . $links;
	}

	/**
	 * Classic themes: the date, repeat and venue above each excerpt in the events lists.
	 * Uses the display filter only, so SEO descriptions and feeds are untouched.
	 *
	 * @param string $excerpt Excerpt HTML.
	 */
	public static function add_date_to_excerpt( $excerpt ) {
		if ( ! is_string( $excerpt ) || ! self::inject() || is_feed() || ! in_the_loop() || ! is_main_query() || PostTypes::EVENT !== get_post_type() ) {
			return $excerpt;
		}
		if ( ! is_post_type_archive( PostTypes::EVENT ) && ! is_tax( PostTypes::LISTED_TAXONOMIES ) ) {
			return $excerpt;
		}
		return self::wrap( Details::html( (int) get_the_ID(), true, true, array(), true ), 'is-compact' ) . $excerpt;
	}

	/**
	 * Wraps details markup.
	 *
	 * @param string $inner Details HTML.
	 * @param string $extra_class Extra class.
	 */
	public static function wrap( string $inner, string $extra_class = '' ): string {
		if ( '' === $inner ) {
			return '';
		}
		return '<div class="datelark-details ' . esc_attr( $extra_class ) . '">' . $inner . '</div>';
	}

	/**
	 * Link between the upcoming and past lists, for the current list. On the
	 * page of a venue or organizer, only when it has past events to show.
	 *
	 * @return string HTML, escaped; '' outside the events lists.
	 */
	public static function list_switch_html(): string {
		$contact = ContactPage::current();
		if ( $contact ) {
			if ( ! ContactPage::can_show( $contact ) || ( ! self::is_past_list() && ! ContactPage::has_events( $contact, true ) ) ) {
				return '';
			}
			return self::is_past_list()
				? self::switch_html( (string) get_permalink( $contact ), __( 'Upcoming events', 'datelark' ) )
				: self::switch_html( Permalinks::contact_past_url( $contact ), __( 'Past events', 'datelark' ) );
		}
		if ( ! is_post_type_archive( PostTypes::EVENT ) && ! is_tax( PostTypes::LISTED_TAXONOMIES ) ) {
			return '';
		}
		$term_id = is_tax( PostTypes::LISTED_TAXONOMIES ) ? (int) get_queried_object_id() : 0;
		if ( self::is_past_list() ) {
			$url   = $term_id ? get_term_link( $term_id ) : get_post_type_archive_link( PostTypes::EVENT );
			$label = __( 'Upcoming events', 'datelark' );
		} else {
			$url   = Permalinks::past_url( $term_id );
			$label = __( 'Past events', 'datelark' );
		}
		return self::switch_html( is_string( $url ) ? $url : '', $label );
	}

	/**
	 * The markup of a link between two lists.
	 *
	 * @param string $url   Address, or ''.
	 * @param string $label Link text.
	 */
	private static function switch_html( string $url, string $label ): string {
		return '' === $url ? '' : '<p class="datelark-list-switch"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * Classic themes: the list switch under the archive title.
	 *
	 * @param string $description Archive description.
	 */
	public static function add_list_switch( $description ) {
		if ( ! is_string( $description ) || ! self::inject() || ! is_main_query() ) {
			return $description;
		}
		return $description . self::list_switch_html();
	}

	/**
	 * "Past events" as the archive title of the past list.
	 *
	 * @param string $title     Archive title.
	 * @param string $post_type Post type.
	 */
	public static function past_archive_title( $title, $post_type = '' ) {
		if ( PostTypes::EVENT === $post_type && self::is_past_list() ) {
			return __( 'Past events', 'datelark' );
		}
		return $title;
	}
}
