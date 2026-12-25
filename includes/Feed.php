<?php
/**
 * The subscribe feed: an iCalendar file of every published event that
 * calendar apps fetch again on their own.
 *
 * /events/feed/datelark-ics/                 every event
 * /event-category/music/feed/datelark-ics/   one category
 * /event-series/jazz-week/feed/datelark-ics/ one event series
 *
 * Registered with add_feed(), so WordPress writes the addresses of all
 * (and the plain-permalink ?feed=datelark-ics forms) itself.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the feed and builds the subscribe links that point at it.
 */
final class Feed {

	/**
	 * Feed name, as it appears in the address. Prefixed, so it never clashes
	 * with another calendar plugin's feed.
	 */
	public const NAME = 'datelark-ics';

	/**
	 * Days before today that the feed still lists.
	 */
	public const PAST_DAYS = 30;

	/**
	 * Months after today that the feed lists.
	 */
	public const AHEAD_MONTHS = 12;

	/**
	 * Most dates in one feed, so a big calendar stays a small download.
	 */
	public const MAX_DATES = 500;

	/**
	 * How often calendar apps are asked to fetch the feed again, as an
	 * iCalendar duration.
	 */
	public const REFRESH = 'PT6H';

	/**
	 * How long a built feed is kept. The cache version also changes whenever
	 * an event, venue, organizer, category or event series changes.
	 */
	public const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Before PostTypes::register (priority 10): the events archive copies the
		// list of feed names into its rules when it is registered.
		add_action( 'init', array( self::class, 'register' ), 5 );
		add_filter( 'feed_content_type', array( self::class, 'content_type' ), 10, 2 );
		add_action( 'save_post_' . PostTypes::ORGANIZER, array( self::class, 'on_organizer_change' ) );
		add_action( 'parse_request', array( self::class, 'skip_core_conditional_get' ) );
		add_filter( 'wp_headers', array( self::class, 'headers' ), 10, 2 );
	}

	/**
	 * Whether a parsed request asks for this feed.
	 *
	 * @param \WP $wp Request.
	 */
	private static function is_request( $wp ): bool {
		return $wp instanceof \WP && self::NAME === ( $wp->query_vars['feed'] ?? '' );
	}

	/**
	 * On `parse_request`: keeps WordPress from answering "not modified" for
	 * this feed. Core compares If-Modified-Since with the newest published
	 * post, which misses trashed events, venue edits and the moving date
	 * window. The feed's own ETag (see serve()) decides instead.
	 *
	 * @param \WP $wp Request.
	 */
	public static function skip_core_conditional_get( $wp ): void {
		if ( self::is_request( $wp ) ) {
			unset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] );
		}
	}

	/**
	 * On `wp_headers`: drops core's Last-Modified and ETag for this feed;
	 * serve() sends an ETag of its own.
	 *
	 * @param array<string, string> $headers Headers.
	 * @param \WP                   $wp      Request.
	 * @return array<string, string>
	 */
	public static function headers( $headers, $wp ) {
		if ( is_array( $headers ) && self::is_request( $wp ) ) {
			unset( $headers['Last-Modified'], $headers['ETag'] );
		}
		return $headers;
	}

	/**
	 * Adds the feed. Also called on activation, before the rules are written.
	 */
	public static function register(): void {
		add_feed( self::NAME, array( self::class, 'serve' ) );
	}

	/**
	 * The feed's content type, for code that asks WordPress for it.
	 *
	 * @param string $content_type Content type.
	 * @param string $type         Feed name.
	 */
	public static function content_type( $content_type, $type ) {
		return self::NAME === $type ? 'text/calendar' : $content_type;
	}

	/**
	 * Clears cached feeds when an organizer changes.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_organizer_change( int $post_id ): void {
		if ( ! wp_is_post_revision( $post_id ) ) {
			Occurrences::flush_cache();
		}
	}

	/**
	 * The category or event series with an ID, or null.
	 *
	 * @param int $term_id Term ID, or 0.
	 */
	private static function term( int $term_id ): ?\WP_Term {
		$term = $term_id ? get_term( $term_id ) : null;
		return $term instanceof \WP_Term && in_array( $term->taxonomy, PostTypes::LISTED_TAXONOMIES, true ) ? $term : null;
	}

	/**
	 * The feed's address: every event, one category or one event series.
	 *
	 * @param int $term_id Category or event series term ID, or 0 for every event.
	 */
	public static function url( int $term_id = 0 ): string {
		$term = self::term( $term_id );
		$url  = $term_id
			? ( $term ? get_term_feed_link( $term_id, $term->taxonomy, self::NAME ) : '' )
			: get_post_type_archive_feed_link( PostTypes::EVENT, self::NAME );
		// With plain permalinks WordPress gives a term's feed address written for HTML.
		return is_string( $url ) ? str_replace( '&amp;', '&', $url ) : '';
	}

	/**
	 * The feed's address with the webcal scheme, which opens the visitor's
	 * calendar app (Apple Calendar, Outlook for desktop) to subscribe.
	 *
	 * @param string $url Feed address.
	 */
	public static function webcal( string $url ): string {
		return (string) preg_replace( '#^https?://#i', 'webcal://', $url );
	}

	/**
	 * Subscribe links for a feed: label => address. Plain links; nothing is
	 * sent anywhere until a visitor clicks one.
	 *
	 * @param string $url  Feed address.
	 * @param string $name Calendar name shown in Outlook.
	 * @return array<string, string>
	 */
	public static function subscribe_links( string $url, string $name ): array {
		$webcal = self::webcal( $url );
		return array(
			'google'      => 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $webcal ),
			'apple'       => $webcal,
			'outlook_365' => 'https://outlook.office.com/calendar/0/addfromweb?url=' . rawurlencode( $url ) . '&name=' . rawurlencode( $name ),
			'outlook'     => 'https://outlook.live.com/calendar/0/addfromweb?url=' . rawurlencode( $url ) . '&name=' . rawurlencode( $name ),
		);
	}

	/**
	 * The calendar name: the site name, and the category or event series when the feed has one.
	 *
	 * @param int $term_id Category or event series term ID, or 0.
	 */
	public static function calendar_name( int $term_id = 0 ): string {
		$site = trim( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$term = self::term( $term_id );
		if ( '' === $site ) {
			return $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : __( 'Events', 'datelark' );
		}
		if ( ! $term instanceof \WP_Term ) {
			/* translators: %s: site name. */
			return sprintf( __( '%s events', 'datelark' ), $site );
		}
		return sprintf(
			/* translators: 1: site name, 2: name of an event category or event series. */
			__( '%1$s: %2$s', 'datelark' ),
			$site,
			html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' )
		);
	}

	/**
	 * On `do_feed_datelark-ics`: sends the feed of the events archive, of a
	 * category or of an event series, or a 404 for any other address.
	 */
	public static function serve(): void {
		$term_id = 0;
		if ( is_tax( PostTypes::LISTED_TAXONOMIES ) ) {
			$term    = get_queried_object();
			$term_id = $term instanceof \WP_Term ? (int) $term->term_id : 0;
		}
		if ( ! $term_id && ! is_post_type_archive( PostTypes::EVENT ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html__( 'No calendar feed here.', 'datelark' );
			return;
		}

		$body = self::build( $term_id );
		$etag = '"' . md5( $body ) . '"';

		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( self::file_name( $term_id ) ) . '"' );
		header( 'Cache-Control: public, max-age=' . HOUR_IN_SECONDS );
		header( 'ETag: ' . $etag );
		header( 'X-Robots-Tag: noindex, nofollow', true );

		if ( self::etag_matches( $etag ) ) {
			status_header( 304 );
			return;
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a text/calendar file, escaped for iCalendar in Calendar.
	}

	/**
	 * Whether the client already holds this version: its If-None-Match list
	 * names the ETag, weak (W/) or with a server's "-gzip" suffix.
	 *
	 * @param string $etag The feed's ETag, quoted.
	 */
	public static function etag_matches( string $etag ): bool {
		$header = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		$want   = trim( $etag, '"' );
		foreach ( explode( ',', $header ) as $tag ) {
			$tag = trim( preg_replace( '#^W/#', '', trim( $tag ) ), '"' );
			if ( '*' === $tag || $want === $tag || $want . '-gzip' === $tag ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The feed file, from the cache when it is there.
	 *
	 * @param int $term_id Category or event series term ID, or 0 for every event.
	 */
	public static function build( int $term_id = 0 ): string {
		$today = Clock::now()->format( 'Y-m-d' );
		$key   = 'datelark_feed_' . md5( $term_id . '|' . $today . '|' . determine_locale() . '|' . home_url() ) . '_' . Occurrences::cache_version();

		/**
		 * Filters whether built feeds are cached.
		 *
		 * @param bool $cache Default true.
		 */
		$use_cache = (bool) apply_filters( 'datelark_cache_feed', true );
		if ( $use_cache ) {
			$cached = get_transient( $key );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$name  = self::calendar_name( $term_id );
		$props = array(
			'NAME:' . Calendar::text( $name ),
			'X-WR-CALNAME:' . Calendar::text( $name ),
		);
		// Times are written in UTC; the zone name only helps apps show the
		// calendar's own zone, and a bare offset such as "+02:00" is not a zone.
		$zone = wp_timezone_string();
		if ( in_array( $zone, timezone_identifiers_list(), true ) ) {
			$props[] = 'X-WR-TIMEZONE:' . $zone;
		}
		$props[] = 'REFRESH-INTERVAL;VALUE=DURATION:' . self::REFRESH;
		$props[] = 'X-PUBLISHED-TTL:' . self::REFRESH;
		$props[] = 'SOURCE;VALUE=URI:' . esc_url_raw( self::url( $term_id ) );
		$header  = Calendar::header_lines( $props );

		$events = array();
		foreach ( self::rows( $term_id ) as $row ) {
			$events = array_merge( $events, Calendar::vevent( (int) $row->event_id, $row ) );
		}
		$body = Calendar::document( $header, $events );

		if ( $use_cache ) {
			set_transient( $key, $body, self::CACHE_TTL );
		}
		return $body;
	}

	/**
	 * The dates in the feed: published, public, no password, from 30 days
	 * ago to 12 months ahead, soonest first, at most 500.
	 *
	 * @param int $term_id Category or event series term ID, or 0 for every event.
	 * @return array<int, object>
	 */
	public static function rows( int $term_id = 0 ): array {
		$utc  = new \DateTimeZone( 'UTC' );
		$now  = Clock::now()->setTimezone( $utc );
		$term = self::term( $term_id );
		$by   = $term && PostTypes::EVENT_SERIES === $term->taxonomy ? 'event_series' : 'categories';
		$rows = Occurrences::between(
			$now->modify( '-' . self::PAST_DAYS . ' days' )->format( 'Y-m-d 00:00:00' ),
			$now->modify( '+' . self::AHEAD_MONTHS . ' months' )->format( 'Y-m-d 00:00:00' ),
			array(
				$by     => $term_id ? array( $term_id ) : array(),
				'limit' => self::MAX_DATES,
			)
		);
		MonthView::prime( $rows );
		return array_values( array_filter( $rows, static fn( $row ) => Visibility::is_public( (int) $row->event_id ) ) );
	}

	/**
	 * A file name for the feed.
	 *
	 * @param int $term_id Category or event series term ID, or 0.
	 */
	private static function file_name( int $term_id ): string {
		$term = self::term( $term_id );
		return ( $term instanceof \WP_Term ? 'events-' . $term->slug : 'events' ) . '.ics';
	}
}
