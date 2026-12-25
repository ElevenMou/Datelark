<?php
/**
 * The pages of venues and organizers:
 *
 * /venue/town-hall/            the venue, with its upcoming events
 * /venue/town-hall/past/       the same, with its past events
 * /organizer/book-club/        the same for an organizer
 *
 * A page of the site at one of these addresses goes first, and while The
 * Events Calendar is active under the same word the address is its own (see
 * Permalinks::prefer_page()). Datelark then links nowhere: has_page() is the
 * one place that knows.
 *
 * Block themes print the parts of the page with blocks, in the templates
 * single-datelark_venue and single-datelark_organizer. Classic themes get the
 * same parts around the text (see Templates::add_details_to_content()).
 *
 * A page that says nothing, without text and without upcoming events, is kept
 * out of search engines and sitemaps until it does. A text that is hidden from
 * visitors (see HiddenText) counts as none.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Venue and organizer pages: addresses, events and search engines.
 */
final class ContactPage {

	/**
	 * The post types with such a page, and their argument in an occurrence query.
	 */
	public const TYPES = array(
		PostTypes::VENUE     => 'venue',
		PostTypes::ORGANIZER => 'organizer',
	);

	/**
	 * Organizer meta: show the email address and phone number to visitors.
	 */
	public const SHOW_META = '_datelark_show_contact';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'get_canonical_url', array( self::class, 'canonical_url' ) );
		add_filter( 'document_title_parts', array( self::class, 'title_parts' ) );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'sitemap_args' ), 10, 2 );

		// SEO plugins build their own title, address, robots tag and sitemap.
		add_filter( 'wpseo_title', array( self::class, 'seo_title' ) );
		add_filter( 'rank_math/frontend/title', array( self::class, 'seo_title' ) );
		foreach ( array( 'wpseo_canonical', 'wpseo_opengraph_url', 'rank_math/frontend/canonical', 'rank_math/opengraph/url' ) as $filter ) {
			add_filter( $filter, array( self::class, 'canonical_url' ) );
		}
		add_filter( 'wpseo_robots_array', array( self::class, 'seo_robots' ) );
		add_filter( 'rank_math/frontend/robots', array( self::class, 'seo_robots' ) );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( self::class, 'yoast_sitemap' ) );
		add_filter( 'rank_math/sitemap/entry', array( self::class, 'rank_math_sitemap' ), 10, 3 );
	}

	/**
	 * The venue or organizer whose page is being viewed, or 0.
	 */
	public static function current(): int {
		return is_singular( array_keys( self::TYPES ) ) ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Whether visitors can open the page of a venue or organizer: it is
	 * published without a password, and its address is not another page's.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function has_page( int $post_id ): bool {
		$post = $post_id ? get_post( $post_id ) : null;
		return $post instanceof \WP_Post
			&& isset( self::TYPES[ $post->post_type ] )
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& is_post_type_viewable( $post->post_type )
			&& ! Permalinks::contact_address_taken( $post );
	}

	/**
	 * A name, linked to its page when it has one.
	 *
	 * @param int $post_id Venue or organizer post ID.
	 * @return string HTML, escaped.
	 */
	public static function name_html( int $post_id ): string {
		$name = esc_html( get_the_title( $post_id ) );
		return '' !== $name && self::has_page( $post_id ) ? '<a href="' . esc_url( (string) get_permalink( $post_id ) ) . '">' . $name . '</a>' : $name;
	}

	/**
	 * Whether the current visitor may see what a venue or organizer page holds.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function can_show( int $post_id ): bool {
		return isset( self::TYPES[ (string) get_post_type( $post_id ) ] )
			&& ! post_password_required( $post_id )
			&& ( is_post_publicly_viewable( $post_id ) || current_user_can( 'read_post', $post_id ) );
	}

	/**
	 * The filter that keeps an occurrence query to the events of a venue or organizer.
	 *
	 * @param int $post_id Venue or organizer post ID.
	 * @return array<string, int>
	 */
	public static function query( int $post_id ): array {
		$type = (string) get_post_type( $post_id );
		return isset( self::TYPES[ $type ] ) ? array( self::TYPES[ $type ] => $post_id ) : array();
	}

	/**
	 * Whether a venue or organizer has events that visitors can find in lists.
	 *
	 * @param int  $post_id Venue or organizer post ID.
	 * @param bool $past    Dates that are over, instead of those to come.
	 */
	public static function has_events( int $post_id, bool $past ): bool {
		$query = self::query( $post_id );
		if ( ! $query ) {
			return false;
		}
		// The bounds of the Upcoming Events block, so this never says something else than the list.
		$now = Clock::now();
		$day = $now->format( 'Y-m-d H:00:00' );
		return 0 < ( $past
			? Occurrences::count_between( '1000-01-01 00:00:00', $day, $query + array( 'ended_by' => $day ) )
			: Occurrences::count_between( $day, $now->modify( '+2 years' )->format( 'Y-m-d 00:00:00' ), $query ) );
	}

	/**
	 * The events of the page being viewed, for classic themes: the same list
	 * and link as in the block templates.
	 *
	 * @param int $post_id Venue or organizer post ID.
	 * @return string HTML, escaped.
	 */
	public static function events_html( int $post_id ): string {
		// A venue's name would be the same on every row of its own page.
		$venue = PostTypes::VENUE === get_post_type( $post_id ) ? 'false' : 'true';
		return do_blocks( '<!-- wp:datelark/upcoming-list {"count":10,"showVenue":' . $venue . ',"followSeriesPage":true,"showSubscribe":false,"listId":"page"} /-->' ) . Templates::list_switch_html();
	}

	/**
	 * Whether a page has something of its own to read or see.
	 *
	 * @param string $content Post content.
	 */
	private static function has_text( string $content ): bool {
		$text = html_entity_decode( strip_tags( $content, array( 'img', 'video', 'audio', 'iframe' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wp_strip_all_tags() cannot keep images; nothing is printed.
		return '' !== (string) preg_replace( '/[\s\x{00A0}]+/u', '', $text );
	}

	/**
	 * Whether the page being viewed should stay out of search engines.
	 */
	private static function is_empty_page(): bool {
		$post_id = self::current();
		if ( ! $post_id ) {
			return false;
		}
		if ( Templates::is_past_list() ) {
			return ! self::has_events( $post_id, true );
		}
		return ( HiddenText::is_hidden( $post_id ) || ! self::has_text( (string) get_post_field( 'post_content', $post_id ) ) ) && ! self::has_events( $post_id, false );
	}

	/**
	 * Published venues or organizers that sitemaps leave out: their page is
	 * empty, or cannot be opened.
	 *
	 * @param string $post_type Post type.
	 * @return int[]
	 */
	public static function unlisted( string $post_type ): array {
		if ( ! isset( self::TYPES[ $post_type ] ) ) {
			return array();
		}
		global $wpdb;
		$busy = array_flip( Occurrences::upcoming_contacts( self::TYPES[ $post_type ] ) );
		$mute = array_flip( HiddenText::ids() );
		$skip = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sitemaps only.
		$posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_type, post_password, post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $post_type ) );
		$taken = Permalinks::contact_base_taken( $post_type );
		foreach ( $posts as $post ) {
			$id    = (int) $post->ID;
			$empty = ! isset( $busy[ $id ] ) && ( isset( $mute[ $id ] ) || ! self::has_text( (string) $post->post_content ) );
			if ( '' !== $post->post_password || $empty || ( $taken && ! self::has_page( $id ) ) ) {
				$skip[] = $id;
			}
		}
		return $skip;
	}

	/**
	 * On `wp_sitemaps_posts_query_args`: WordPress's own sitemap.
	 *
	 * @param array<string, mixed> $args      Query arguments.
	 * @param string               $post_type Post type.
	 * @return array<string, mixed>
	 */
	public static function sitemap_args( $args, $post_type ) {
		$skip = is_array( $args ) ? self::unlisted( (string) $post_type ) : array();
		if ( $skip ) {
			$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), $skip ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- sitemaps only.
		}
		return $args;
	}

	/**
	 * On `wpseo_exclude_from_sitemap_by_post_ids`: Yoast SEO's sitemap.
	 *
	 * @param int[] $ids Posts left out.
	 * @return int[]
	 */
	public static function yoast_sitemap( $ids ) {
		return array_merge( is_array( $ids ) ? $ids : array(), ...array_map( array( self::class, 'unlisted' ), array_keys( self::TYPES ) ) );
	}

	/**
	 * On `rank_math/sitemap/entry`: Rank Math's sitemap.
	 *
	 * @param array<string, mixed>|false $entry Entry; false leaves it out.
	 * @param string                     $type  "post", "term" or "user".
	 * @param mixed                      $item  The post.
	 */
	public static function rank_math_sitemap( $entry, $type = '', $item = null ) {
		static $skip = array();
		if ( ! $entry || 'post' !== $type || ! is_object( $item ) || ! isset( $item->ID ) ) {
			return $entry;
		}
		$post_type = (string) get_post_type( (int) $item->ID );
		if ( ! isset( self::TYPES[ $post_type ] ) ) {
			return $entry;
		}
		$skip[ $post_type ] = $skip[ $post_type ] ?? array_flip( self::unlisted( $post_type ) );
		return isset( $skip[ $post_type ][ (int) $item->ID ] ) ? false : $entry;
	}

	/**
	 * On `wp_robots`: keeps an empty page out of search results.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		if ( self::is_empty_page() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}
		return $robots;
	}

	/**
	 * The same for Yoast SEO and Rank Math, which keep "index" or "noindex" under one key.
	 *
	 * @param array<string, string> $robots Robots directives.
	 * @return array<string, string>
	 */
	public static function seo_robots( $robots ) {
		if ( is_array( $robots ) && self::is_empty_page() ) {
			$robots['index'] = 'noindex';
		}
		return $robots;
	}

	/**
	 * The page of past events is a page of its own.
	 *
	 * @param string $url Canonical address.
	 */
	public static function canonical_url( $url ) {
		$post_id = is_string( $url ) && '' !== $url && Templates::is_past_list() ? self::current() : 0;
		return $post_id ? Permalinks::contact_past_url( $post_id ) : $url;
	}

	/**
	 * "Town hall: past events" as the browser title of the page of past events.
	 *
	 * @param array<string, string> $parts Title parts.
	 */
	public static function title_parts( $parts ) {
		if ( is_array( $parts ) && isset( $parts['title'] ) && Templates::is_past_list() && self::current() ) {
			$parts['title'] = self::past_title( (string) $parts['title'] );
		}
		return $parts;
	}

	/**
	 * The same inside an SEO plugin's title.
	 *
	 * @param string $title Full title.
	 */
	public static function seo_title( $title ) {
		$post_id = is_string( $title ) && Templates::is_past_list() ? self::current() : 0;
		if ( ! $post_id ) {
			return $title;
		}
		$name = get_the_title( $post_id );
		$pos  = '' !== $name ? strpos( $title, $name ) : false;
		return false === $pos ? self::past_title( $title ) : substr_replace( $title, self::past_title( $name ), $pos, strlen( $name ) );
	}

	/**
	 * A title with "past events" after it.
	 *
	 * @param string $title Title.
	 */
	private static function past_title( string $title ): string {
		/* translators: %s: name of a venue or organizer. */
		return sprintf( __( '%s: past events', 'datelark' ), $title );
	}
}
