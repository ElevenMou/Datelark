<?php
/**
 * Web addresses: one page for each date of a repeating event.
 *
 * /events/yoga/                 the series page (next date)
 * /events/yoga/2027-03-14/      one date of the series
 * /events/yoga/2027-03-14/13-30/  a later time on that date, when it has several
 * /events/past/                 events whose dates have all ended
 * /event-category/music/past/   the same, in one category
 * /event-series/jazz-week/past/ the same, in one series of events
 * /venue/town-hall/past/        the same, at one venue, or with one organizer
 *
 * A dated request is checked once, on the `wp` action, before any output:
 *
 *   not a series ─────────────────────────────► 301 to the event's own page
 *   day has a row ────────────────────────────► the page, for that date
 *   day has rows, but none at the time asked ─► 404
 *   day edited on its own, edit published ────► 301 to the edit
 *   day outside the stored rows (old or far) ─► 301 to the series page
 *   anything else ────────────────────────────► 404
 *
 * A page the owner made at /events/, or under it, goes before the events
 * list and before "no such event": see prefer_page().
 *
 * Permalinks::current_occurrence() is the only place that knows which date
 * the page shows; the details block, canonical link and title read it.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrite rules, dated links and the date of the page being viewed.
 */
final class Permalinks {

	/**
	 * Query variable holding the requested day, Y-m-d.
	 */
	public const DATE_VAR = 'datelark_date';

	/**
	 * Query variable holding the requested time of that day, H-i. Only the
	 * second and later times of a day have it in their address: the first one
	 * keeps the day's own. An address with a time opens that time for as long as
	 * it is there, also once it is the day's first or only one.
	 */
	public const TIME_VAR = 'datelark_time';

	/**
	 * Query variable asking for the past-events list.
	 */
	public const PAST_VAR = 'datelark_past';

	/**
	 * Option storing which rules were last written to the database.
	 */
	public const RULES_OPTION = 'datelark_rewrite_rules';

	/**
	 * Bump when the rules below change. 2: the datelark-ics feed. 3: a time after the day.
	 * 4: event series. 5: venue and organizer pages.
	 */
	private const RULES_VERSION = '5';

	/**
	 * Request outcome: the date has its own page.
	 */
	public const SHOW = 'show';

	/**
	 * Request outcome: send the visitor to another address.
	 */
	public const REDIRECT = 'redirect';

	/**
	 * Request outcome: the date is on another event's page for now. The change
	 * behind it can be undone, so the redirect is a temporary one.
	 */
	public const MOVED = 'moved';

	/**
	 * Request outcome: no such date.
	 */
	public const NOT_FOUND = 'not_found';

	/**
	 * The occurrence shown on this request, once resolved.
	 *
	 * @var object|null
	 */
	private static ?object $current = null;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// After PostTypes::register (priority 10), so the event and category slugs are known.
		add_action( 'init', array( self::class, 'add_rules' ), 20 );
		add_filter( 'rewrite_rules_array', array( self::class, 'put_rules_first' ) );
		add_action( 'init', array( self::class, 'maybe_flush' ), 21 );
		add_filter( 'request', array( self::class, 'prefer_page' ) );
		add_action( 'wp', array( self::class, 'resolve_request' ) );
		add_filter( 'do_redirect_guess_404_permalink', array( self::class, 'no_guess_for_bad_date' ) );
		add_filter( 'wp_unique_post_slug_is_bad_flat_slug', array( self::class, 'reserve_past_slug' ), 10, 3 );
		add_filter( 'old_slug_redirect_url', array( self::class, 'keep_date' ) );
		add_filter( 'comment_post_redirect', array( self::class, 'comment_redirect' ), 10, 2 );
		add_action( 'comment_form', array( self::class, 'comment_form_field' ) );

		add_filter( 'get_canonical_url', array( self::class, 'canonical_url' ), 10, 2 );
		add_filter( 'document_title_parts', array( self::class, 'title_parts' ) );
		// SEO plugins build their own title and addresses; give them the dated ones too.
		add_filter( 'wpseo_title', array( self::class, 'seo_title' ) );
		add_filter( 'rank_math/frontend/title', array( self::class, 'seo_title' ) );
		add_filter( 'wpseo_canonical', array( self::class, 'seo_url' ) );
		add_filter( 'wpseo_opengraph_url', array( self::class, 'seo_url' ) );
		add_filter( 'rank_math/frontend/canonical', array( self::class, 'seo_url' ) );
		add_filter( 'rank_math/opengraph/url', array( self::class, 'seo_url' ) );
	}

	/**
	 * The event type's URL slug, as registered (it is translatable).
	 */
	public static function event_slug(): string {
		$type = get_post_type_object( PostTypes::EVENT );
		return $type && is_array( $type->rewrite ) ? (string) $type->rewrite['slug'] : 'events';
	}

	/**
	 * The category's URL slug, as registered.
	 */
	public static function category_slug(): string {
		$tax = get_taxonomy( PostTypes::CATEGORY );
		return $tax && is_array( $tax->rewrite ) ? (string) $tax->rewrite['slug'] : 'event-category';
	}

	/**
	 * The event series' URL slug, as registered.
	 */
	public static function event_series_slug(): string {
		$tax = get_taxonomy( PostTypes::EVENT_SERIES );
		return $tax && is_array( $tax->rewrite ) ? (string) $tax->rewrite['slug'] : 'event-series';
	}

	/**
	 * The URL slug of venues or organizers, as registered.
	 *
	 * @param string $post_type Post type.
	 */
	public static function contact_slug( string $post_type ): string {
		$type = get_post_type_object( $post_type );
		return $type && is_array( $type->rewrite ) ? trim( (string) $type->rewrite['slug'], '/' ) : ContactPage::TYPES[ $post_type ];
	}

	/**
	 * The URL word for past events.
	 */
	public static function past_slug(): string {
		return sanitize_title( _x( 'past', 'URL slug for past events', 'datelark' ) );
	}

	/**
	 * Registers the query variables. The rules themselves are added when
	 * WordPress builds its rule list (see put_rules_first()).
	 */
	public static function add_rules(): void {
		add_rewrite_tag( '%' . self::DATE_VAR . '%', '([0-9]{4}-[0-9]{2}-[0-9]{2})' );
		add_rewrite_tag( '%' . self::TIME_VAR . '%', '([0-9]{2}-[0-9]{2})' );
		add_rewrite_tag( '%' . self::PAST_VAR . '%', '([01])' );
	}

	/**
	 * Our rules: dated pages and past-events lists.
	 *
	 * @return array<string, string> Regex => query.
	 */
	public static function rules(): array {
		$events = preg_quote( self::event_slug(), '#' );
		$cat    = preg_quote( self::category_slug(), '#' );
		$group  = preg_quote( self::event_series_slug(), '#' );
		$past   = preg_quote( self::past_slug(), '#' );
		$type   = 'post_type=' . PostTypes::EVENT;
		$is_old = self::PAST_VAR . '=1';

		$rules = array();
		foreach ( array_keys( ContactPage::TYPES ) as $contact ) {
			$rules[ '^' . preg_quote( self::contact_slug( $contact ), '#' ) . "/([^/]+)/{$past}/?$" ] = "index.php?{$contact}=\$matches[1]&{$is_old}";
		}

		return $rules + array(
			"^{$events}/{$past}/?$"                     => "index.php?{$type}&{$is_old}",
			"^{$events}/{$past}/page/([0-9]{1,})/?$"    => "index.php?{$type}&{$is_old}&paged=\$matches[1]",
			"^{$cat}/(.+?)/{$past}/?$"                  => 'index.php?' . PostTypes::CATEGORY . "=\$matches[1]&{$is_old}",
			"^{$cat}/(.+?)/{$past}/page/([0-9]{1,})/?$" => 'index.php?' . PostTypes::CATEGORY . "=\$matches[1]&{$is_old}&paged=\$matches[2]",
			"^{$group}/([^/]+)/{$past}/?$"              => 'index.php?' . PostTypes::EVENT_SERIES . "=\$matches[1]&{$is_old}",
			"^{$group}/([^/]+)/{$past}/page/([0-9]{1,})/?$" => 'index.php?' . PostTypes::EVENT_SERIES . "=\$matches[1]&{$is_old}&paged=\$matches[2]",
			"^{$events}/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$" => 'index.php?' . PostTypes::EVENT . '=$matches[1]&' . self::DATE_VAR . '=$matches[2]',
			"^{$events}/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/([0-9]{2}-[0-9]{2})/?$" => 'index.php?' . PostTypes::EVENT . '=$matches[1]&' . self::DATE_VAR . '=$matches[2]&' . self::TIME_VAR . '=$matches[3]',
		);
	}

	/**
	 * Puts our rules before all others when WordPress builds its rule list,
	 * so core's attachment rule never reads "2027-03-14" as an attachment
	 * name and no event can be called "past". Done here rather than with
	 * add_rewrite_rule( …, 'top' ), whose order depends on when other code
	 * first builds the rules.
	 *
	 * @param array<string, string> $rules Rules.
	 * @return array<string, string>
	 */
	public static function put_rules_first( $rules ) {
		return array_merge( self::rules(), is_array( $rules ) ? $rules : array() );
	}

	/**
	 * Fingerprint of the rules: changes with the code or a translated slug, and
	 * when The Events Calendar comes or goes. Its rule for /venue/ is the same
	 * as ours, so WordPress keeps only one of them, and an old one of a plugin
	 * that is gone would show the home page there.
	 */
	public static function rules_fingerprint(): string {
		$words = array( self::event_slug(), self::category_slug(), self::event_series_slug(), self::past_slug() );
		foreach ( array_keys( ContactPage::TYPES ) as $contact ) {
			$words[] = self::contact_slug( $contact );
			$words[] = TecSource::live_slug( $contact );
		}
		return self::RULES_VERSION . ':' . md5( implode( '|', $words ) );
	}

	/**
	 * Writes the rules once when they changed (an update, or a new site language),
	 * never on every request. A soft flush: no .htaccess change is needed.
	 */
	public static function maybe_flush(): void {
		// The slugs are translated, so only a request in the site language may
		// rewrite them; an editor with another profile language must not.
		if ( determine_locale() !== get_locale() || get_option( self::RULES_OPTION ) === self::rules_fingerprint() ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::RULES_OPTION, self::rules_fingerprint(), true );
	}

	/**
	 * On `request`: shows the owner's own page at /events/ or under it, such as
	 * /events/hall-rental/. WordPress gives the whole /events/ address to the
	 * event type, and would show the events list or "Page not found" instead.
	 *
	 * Looked up on each request and not written in the rules, so a page works
	 * as soon as it is published, renamed or deleted. A published event goes
	 * before a page of the same name: links to events never change.
	 *
	 * @param array<string, mixed> $vars Query variables.
	 * @return array<string, mixed>
	 */
	public static function prefer_page( $vars ) {
		global $wp, $wp_rewrite;
		if ( ! is_array( $vars ) || '' === (string) get_option( 'permalink_structure' ) ) {
			return $vars;
		}
		if ( ! empty( $vars[ PostTypes::EVENT_SERIES ] ) ) {
			return self::prefer_page_to_series( $vars );
		}
		$path = trim( rawurldecode( (string) $wp->request ), '/' );
		$path = (string) preg_replace( '#^' . preg_quote( $wp_rewrite->index, '#' ) . '/#', '', $path );
		foreach ( array_keys( ContactPage::TYPES ) as $contact ) {
			if ( ( ! empty( $vars[ $contact ] ) || isset( $vars['attachment'] ) ) && str_starts_with( $path, self::contact_slug( $contact ) . '/' ) ) {
				return self::prefer_page_to_contact( $vars, $contact, $path );
			}
		}
		foreach ( array( self::PAST_VAR, self::DATE_VAR, PostTypes::CATEGORY, 'feed', 'embed', 'tb', 's' ) as $ours ) {
			if ( isset( $vars[ $ours ] ) && '' !== $vars[ $ours ] ) {
				return $vars;
			}
		}

		$base  = trim( self::event_slug(), '/' );
		$event = (string) ( $vars[ PostTypes::EVENT ] ?? '' );
		if ( '' === $event && ! isset( $vars['attachment'] ) ) {
			// The events list, on its first or a later page.
			$path = (string) preg_replace( '#/' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/[0-9]+$#', '', $path );
			if ( PostTypes::EVENT !== ( $vars['post_type'] ?? '' ) || $path !== $base ) {
				return $vars;
			}
			$page = self::published_page( $path );
			// WordPress sends the front page's own address to the home page, and
			// the events list would then have no address left.
			if ( ! $page || ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $page ) ) {
				return $vars;
			}
		} else {
			if ( ! str_starts_with( $path, $base . '/' ) ) {
				return $vars;
			}
			$path = self::page_path( $path, $vars );
			if ( '' === $path || ( '' !== $event && self::is_published_event( $event ) ) ) {
				return $vars;
			}
		}

		unset( $vars['post_type'], $vars['name'], $vars['attachment'], $vars[ PostTypes::EVENT ] );
		$vars['pagename'] = $path;
		return $vars;
	}

	/**
	 * A page that was at /event-series/something/ before there were event
	 * series keeps its address, with its later parts and comment pages.
	 *
	 * @param array<string, mixed> $vars Query variables of a series request.
	 * @return array<string, mixed>
	 */
	private static function prefer_page_to_series( array $vars ): array {
		global $wp;
		if ( ! empty( $vars['feed'] ) || ! empty( $vars[ self::PAST_VAR ] ) || ! empty( $vars['embed'] ) ) {
			return $vars;
		}
		$path = trim( self::event_series_slug(), '/' ) . '/' . $vars[ PostTypes::EVENT_SERIES ];
		if ( ! str_contains( '/' . trim( rawurldecode( (string) $wp->request ), '/' ) . '/', '/' . rawurldecode( $path ) . '/' ) || ! self::published_page( $path ) ) {
			return $vars;
		}
		unset( $vars[ PostTypes::EVENT_SERIES ] );
		$vars['pagename'] = $path;
		return $vars;
	}

	/**
	 * A page of the site at /venue/something/, or under it, keeps its address,
	 * and so do the pages of The Events Calendar while that is active and uses
	 * the same word. Both keep the address of past events under it too.
	 *
	 * @param array<string, mixed> $vars      Query variables of a venue or organizer request.
	 * @param string               $post_type Venue or organizer.
	 * @param string               $path      Address after the site's own.
	 * @return array<string, mixed>
	 */
	private static function prefer_page_to_contact( array $vars, string $post_type, string $path ): array {
		$slug  = (string) ( $vars[ $post_type ] ?? '' );
		$clean = array_diff_key( $vars, array_flip( array( 'post_type', 'name', 'attachment', $post_type, self::PAST_VAR ) ) );
		$page  = self::page_path( $path, $vars );
		$under = self::contact_slug( $post_type ) . '/' . $slug;
		if ( '' === $page && '' !== $slug && self::published_page( $under ) ) {
			// The page's own embed; anything else under it that is not there is "Page not found".
			$page = empty( $vars['embed'] ) ? $path : $under;
		}
		if ( '' !== $page ) {
			return array( 'pagename' => $page ) + $clean;
		}
		if ( '' !== $slug && self::old_plugin_has( $post_type ) ) {
			$old = TecSource::CONTACTS[ $post_type ];
			return array(
				$old        => $slug,
				'post_type' => $old,
				'name'      => $slug,
			) + $clean;
		}
		return $vars;
	}

	/**
	 * Whether The Events Calendar is active and uses the same word for the
	 * addresses of its own venues or organizers.
	 *
	 * @param string $post_type Venue or organizer.
	 */
	private static function old_plugin_has( string $post_type ): bool {
		return TecSource::live_slug( $post_type ) === self::contact_slug( $post_type );
	}

	/**
	 * Whether some addresses of venues or organizers may be another page's:
	 * there is a page at /venue/, or The Events Calendar serves them.
	 *
	 * @param string $post_type Venue or organizer.
	 */
	public static function contact_base_taken( string $post_type ): bool {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return false;
		}
		return self::old_plugin_has( $post_type ) || get_page_by_path( self::contact_slug( $post_type ) ) instanceof \WP_Post;
	}

	/**
	 * Whether the address of a venue or organizer is another page's.
	 *
	 * @param \WP_Post $post Venue or organizer.
	 */
	public static function contact_address_taken( \WP_Post $post ): bool {
		return self::contact_base_taken( $post->post_type )
			&& ( self::old_plugin_has( $post->post_type ) || self::published_page( self::contact_slug( $post->post_type ) . '/' . $post->post_name ) );
	}

	/**
	 * The path of the published page a request is for, or ''. Without what
	 * follows it for a later part of the page, or of its comments.
	 *
	 * @param string               $path Address after the site's own.
	 * @param array<string, mixed> $vars Query variables.
	 */
	private static function page_path( string $path, array $vars ): string {
		global $wp_rewrite;
		if ( self::published_page( $path ) ) {
			return $path;
		}
		if ( empty( $vars['page'] ) && empty( $vars['paged'] ) && empty( $vars['cpage'] ) ) {
			return '';
		}
		$parts = preg_quote( $wp_rewrite->pagination_base, '#' ) . '/|' . preg_quote( $wp_rewrite->comments_pagination_base, '#' ) . '-';
		$path  = (string) preg_replace( '#/(?:' . $parts . ')?[0-9]+$#', '', $path );
		return self::published_page( $path ) ? $path : '';
	}

	/**
	 * The published page with exactly this address, or 0.
	 *
	 * @param string $path Address after the site's own, such as "events/hall-rental".
	 */
	private static function published_page( string $path ): int {
		$page = get_page_by_path( $path );
		return $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status ? $page->ID : 0;
	}

	/**
	 * Whether a published event has this name in its address.
	 *
	 * @param string $slug Event slug.
	 */
	private static function is_published_event( string $slug ): bool {
		return array() !== get_posts(
			array(
				'post_type'        => PostTypes::EVENT,
				'post_status'      => 'publish',
				'name'             => $slug,
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * Whether an event has dates of its own pages: a repeating series, not a
	 * single event and not a one-date edit.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function is_series( int $event_id ): bool {
		if ( Series::series_of( $event_id ) ) {
			return false;
		}
		return '' !== (string) get_post_meta( $event_id, '_datelark_rrule', true )
			|| array() !== (array) get_post_meta( $event_id, '_datelark_rdates', true );
	}

	/**
	 * The address of one date of an event: dated for a series, the event's own
	 * address otherwise. With the time for the second and later times of a day.
	 *
	 * @param int    $event_id    Event post ID.
	 * @param string $start_local Local start, Y-m-d H:i:s (or Y-m-d for the day's first time).
	 */
	public static function occurrence_url( int $event_id, string $start_local ): string {
		$link = (string) get_permalink( $event_id );
		$day  = substr( $start_local, 0, 10 );
		if ( '' === $link || ! self::is_series( $event_id ) || ! self::is_day( $day ) ) {
			return $link;
		}
		return self::dated( $link, $day, self::later_time( $event_id, $start_local ) );
	}

	/**
	 * The time that tells a date apart from an earlier one on the same day, as
	 * written in addresses (13-30), or '' for the first or only one of its day.
	 *
	 * @param int    $event_id    Event post ID.
	 * @param string $start_local Local start, Y-m-d H:i:s.
	 */
	public static function later_time( int $event_id, string $start_local ): string {
		$starts = Occurrences::shared_days( $event_id )[ substr( $start_local, 0, 10 ) ] ?? array();
		return in_array( $start_local, array_slice( $starts, 1 ), true ) ? Occurrences::address_time( $start_local ) : '';
	}

	/**
	 * Adds a day, and a time if any, to an event address, in the site's permalink style.
	 *
	 * @param string $link Event address.
	 * @param string $day  Y-m-d.
	 * @param string $time H-i, or ''.
	 */
	private static function dated( string $link, string $day, string $time = '' ): string {
		if ( '' === (string) get_option( 'permalink_structure' ) || str_contains( $link, '?' ) ) {
			$link = add_query_arg( self::DATE_VAR, $day, $link );
			return '' !== $time ? add_query_arg( self::TIME_VAR, $time, $link ) : $link;
		}
		return user_trailingslashit( trailingslashit( $link ) . $day . ( '' !== $time ? '/' . $time : '' ) );
	}

	/**
	 * The address of the past-events list, for the whole calendar, one category
	 * or one event series.
	 *
	 * @param int $term_id Category or event series term ID, or 0.
	 */
	public static function past_url( int $term_id = 0 ): string {
		$base = $term_id ? get_term_link( $term_id ) : get_post_type_archive_link( PostTypes::EVENT );
		return is_string( $base ) ? self::past_of( $base ) : '';
	}

	/**
	 * The address of the past events of a venue or organizer.
	 *
	 * @param int $post_id Venue or organizer post ID.
	 */
	public static function contact_past_url( int $post_id ): string {
		return self::past_of( (string) get_permalink( $post_id ) );
	}

	/**
	 * The address of past events that belongs to the address of upcoming ones.
	 *
	 * @param string $base Address, or ''.
	 */
	private static function past_of( string $base ): string {
		if ( '' === $base ) {
			return '';
		}
		// The preview of a draft has no address of its own either.
		if ( '' === (string) get_option( 'permalink_structure' ) || str_contains( $base, '?' ) ) {
			return add_query_arg( self::PAST_VAR, '1', $base );
		}
		return user_trailingslashit( trailingslashit( $base ) . self::past_slug() );
	}

	/**
	 * Whether a string is a real calendar day in Y-m-d form.
	 *
	 * @param string $day Value to check.
	 */
	public static function is_day( string $day ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Whether a string is a time of day as written in addresses, such as 13-30.
	 *
	 * @param string $time Value to check.
	 */
	private static function is_time( string $time ): bool {
		return 1 === preg_match( '/^([01][0-9]|2[0-3])-[0-5][0-9]$/D', $time );
	}

	/**
	 * Decides what a request for one day of an event gets.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Requested day.
	 * @param string $time     Requested time of that day (H-i), or '' for its first.
	 * @return array{0: string, 1: mixed} Outcome and its value: the row to show, or the address to redirect to.
	 */
	public static function decide( int $event_id, string $day, string $time = '' ): array {
		if ( ! self::is_day( $day ) || ( '' !== $time && ! self::is_time( $time ) ) ) {
			return array( self::NOT_FOUND, null );
		}
		if ( ! self::is_series( $event_id ) ) {
			return array( self::REDIRECT, (string) get_permalink( $event_id ) );
		}
		$row = Occurrences::on_day( $event_id, $day );
		if ( $row && '' !== $time ) {
			$row = Occurrences::at( $event_id, $day, $time );
			return $row ? array( self::SHOW, $row ) : array( self::NOT_FOUND, null );
		}
		if ( $row ) {
			return array( self::SHOW, $row );
		}
		// The day has no row: a one-date edit or a later part may have it instead.
		$moved = self::moved_url( $event_id, $day, $time );
		if ( '' !== $moved ) {
			return array( self::MOVED, $moved );
		}
		// The engine keeps a window of rows: the oldest past dates of a long series
		// and dates beyond the window have no row, but may well be real dates.
		$range = Occurrences::local_range( $event_id );
		if ( null !== $range ) {
			$filled = (string) get_post_meta( $event_id, Occurrences::FILLED_UNTIL_META, true );
			$older  = $day < substr( $range[0], 0, 10 );
			$later  = '' !== $filled && $day > substr( $range[1], 0, 10 );
			if ( $older || $later ) {
				return array( self::REDIRECT, (string) get_permalink( $event_id ) );
			}
		}
		return array( self::NOT_FOUND, null );
	}

	/**
	 * The event that has a day another event no longer has: its published
	 * one-date edit, or the event that took over from an earlier day on (see
	 * Continuation). 0 when the day did not move.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day, Y-m-d.
	 */
	public static function moved_to( int $event_id, string $day ): int {
		$edit_id = Series::edit_on( $event_id, $day, Series::LIVE_STATUSES );
		return $edit_id ? $edit_id : Continuation::taken_over_by( $event_id, $day );
	}

	/**
	 * Where a day went that an event no longer has: see moved_to().
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day, Y-m-d.
	 * @param string $time     Time of that day (H-i), kept when the other event has it too, or ''.
	 * @return string Address, or '' when the day did not move.
	 */
	public static function moved_url( int $event_id, string $day, string $time = '' ): string {
		$other_id = self::moved_to( $event_id, $day );
		if ( ! $other_id ) {
			return '';
		}
		$row = '' !== $time ? Occurrences::at( $other_id, $day, $time ) : null;
		$row = $row ?? Occurrences::on_day( $other_id, $day );
		return $row ? self::occurrence_url( $other_id, $row->start_local ) : (string) get_permalink( $other_id );
	}

	/**
	 * On `wp`: resolves a dated request into a page, a redirect or a 404.
	 */
	public static function resolve_request(): void {
		global $wp_query;
		self::$current = null;

		$day = (string) get_query_var( self::DATE_VAR );
		if ( '' === $day || is_admin() || ! $wp_query->is_singular( PostTypes::EVENT ) ) {
			return;
		}

		$event_id         = (int) $wp_query->get_queried_object_id();
		[ $what, $value ] = self::decide( $event_id, $day, (string) get_query_var( self::TIME_VAR ) );

		if ( self::SHOW === $what ) {
			self::$current = $value;
			return;
		}
		if ( in_array( $what, array( self::REDIRECT, self::MOVED ), true ) && '' !== $value ) {
			// A calendar file asked for at an old address still ends as a calendar file.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
			if ( isset( $_GET[ Calendar::QUERY_VAR ] ) ) {
				$value = add_query_arg( Calendar::QUERY_VAR, '1', $value );
			}
			// A one-date edit or a later part can be undone, and browsers remember a 301.
			if ( wp_safe_redirect( $value, self::MOVED === $what ? 302 : 301, 'Datelark' ) ) {
				exit;
			}
			return;
		}
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * The occurrence of the dated page being viewed, or null.
	 *
	 * @return object|null Row with start_local, end_local, start_utc, end_utc and all_day.
	 */
	public static function current_occurrence(): ?object {
		return self::$current;
	}

	/**
	 * The occurrence to show for an event on this request: the requested date
	 * when the event is the one being viewed, otherwise its next (or last) date.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function occurrence_for( int $event_id ): ?object {
		if ( null !== self::$current && get_queried_object_id() === $event_id ) {
			return self::$current;
		}
		return Occurrences::next_or_last( $event_id );
	}

	/**
	 * Sets the shown occurrence. For tests and for code that renders a date page itself.
	 *
	 * @param object|null $row Occurrence row.
	 */
	public static function set_current( ?object $row ): void {
		self::$current = $row;
	}

	/**
	 * Stops WordPress guessing a "close" address for a bad date, which would
	 * send /events/yoga/2027-02-30/ to /events/yoga/ instead of a 404.
	 *
	 * @param bool $guess Whether to guess.
	 */
	public static function no_guess_for_bad_date( $guess ) {
		return '' !== (string) get_query_var( self::DATE_VAR ) ? false : $guess;
	}

	/**
	 * Keeps the date when an event's old address redirects to its new one.
	 *
	 * @param string $link New address.
	 */
	public static function keep_date( $link ) {
		$day = (string) get_query_var( self::DATE_VAR );
		if ( ! is_string( $link ) || ! self::is_day( $day ) ) {
			return $link;
		}
		$time = (string) get_query_var( self::TIME_VAR );
		return self::dated( $link, $day, self::is_time( $time ) ? $time : '' );
	}

	/**
	 * Marks the comment form of a date page with its day, and its time when the
	 * day has an earlier one.
	 */
	public static function comment_form_field(): void {
		if ( null === self::$current ) {
			return;
		}
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::DATE_VAR ), esc_attr( substr( self::$current->start_local, 0, 10 ) ) );
		$time = self::later_time( get_queried_object_id(), self::$current->start_local );
		if ( '' !== $time ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TIME_VAR ), esc_attr( $time ) );
		}
	}

	/**
	 * Sends commenters back to the date page they commented on.
	 *
	 * @param string      $location Redirect address.
	 * @param \WP_Comment $comment  The new comment.
	 */
	public static function comment_redirect( $location, $comment ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the comment form has no nonce; the values only pick a page of the same event and are validated.
		$day  = isset( $_POST[ self::DATE_VAR ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::DATE_VAR ] ) ) : '';
		$time = isset( $_POST[ self::TIME_VAR ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::TIME_VAR ] ) ) : '';
		// phpcs:enable
		if ( ! is_string( $location ) || ! $comment instanceof \WP_Comment || ! self::is_day( $day ) ) {
			return $location;
		}
		$event_id = (int) $comment->comment_post_ID;
		if ( PostTypes::EVENT !== get_post_type( $event_id ) ) {
			return $location;
		}
		$row = '' !== $time ? Occurrences::at( $event_id, $day, $time ) : null;
		$row = $row ?? Occurrences::on_day( $event_id, $day );
		if ( ! $row ) {
			return $location;
		}
		$link = (string) get_permalink( $event_id );
		// Date pages have no comment pages of their own; keep core's paged address.
		if ( ! str_starts_with( $location, $link ) || str_contains( $location, '/comment-page-' ) || str_contains( $location, 'cpage=' ) ) {
			return $location;
		}
		// Keep core's query arguments, such as the moderation preview, and the anchor.
		$fragment = (string) wp_parse_url( $location, PHP_URL_FRAGMENT );
		$query    = (string) wp_parse_url( $location, PHP_URL_QUERY );
		$dated    = self::occurrence_url( $event_id, $row->start_local );
		if ( '' !== $query ) {
			$dated = add_query_arg( wp_parse_args( $query ), $dated );
		}
		return $dated . ( '' !== $fragment ? '#' . $fragment : '' );
	}

	/**
	 * Refuses the slug of the past-events list for events.
	 *
	 * @param bool   $bad       Whether the slug is already refused.
	 * @param string $slug      Proposed slug.
	 * @param string $post_type Post type.
	 */
	public static function reserve_past_slug( $bad, $slug, $post_type ) {
		if ( PostTypes::EVENT === $post_type && self::past_slug() === $slug ) {
			return true;
		}
		return $bad;
	}

	/**
	 * Dated canonical link for a date page. Comment pages keep core's address.
	 *
	 * @param string   $url  Canonical address.
	 * @param \WP_Post $post Post.
	 */
	public static function canonical_url( $url, $post ) {
		if ( null === self::$current || ! $post instanceof \WP_Post || get_queried_object_id() !== $post->ID || (int) get_query_var( 'cpage' ) > 0 ) {
			return $url;
		}
		return self::occurrence_url( $post->ID, self::$current->start_local );
	}

	/**
	 * Address for SEO plugins' canonical and social tags.
	 *
	 * @param string $url Address the plugin chose.
	 */
	public static function seo_url( $url ) {
		if ( null === self::$current || ! is_string( $url ) || '' === $url ) {
			return $url;
		}
		return self::occurrence_url( get_queried_object_id(), self::$current->start_local );
	}

	/**
	 * The shown date in the site's date format, with the time when the event
	 * starts more than once that day.
	 */
	public static function current_date_label(): string {
		if ( null === self::$current ) {
			return '';
		}
		return self::date_label( (int) get_queried_object_id(), self::$current->start_local );
	}

	/**
	 * A date of an event in the site's date format, with the time when the event
	 * starts more than once that day.
	 *
	 * @param int    $event_id    Event post ID.
	 * @param string $start_local Local start, Y-m-d H:i:s.
	 */
	public static function date_label( int $event_id, string $start_local ): string {
		$format = (string) get_option( 'date_format' );
		return isset( Occurrences::shared_days( $event_id )[ substr( $start_local, 0, 10 ) ] )
			? Details::date_and_time_text( $start_local, $format )
			: Blocks::format_local( $start_local, $format );
	}

	/**
	 * Adds the date to the browser title: "Yoga – 14 March 2027".
	 *
	 * @param array<string, string> $parts Title parts.
	 */
	public static function title_parts( $parts ) {
		if ( null === self::$current || ! is_array( $parts ) || ! isset( $parts['title'] ) ) {
			return $parts;
		}
		$parts['title'] = self::with_date( (string) $parts['title'] );
		return $parts;
	}

	/**
	 * Adds the date after the event title inside an SEO plugin's title.
	 *
	 * @param string $title Full title.
	 */
	public static function seo_title( $title ) {
		if ( null === self::$current || ! is_string( $title ) ) {
			return $title;
		}
		$name = get_the_title( get_queried_object_id() );
		$pos  = '' !== $name ? strpos( $title, $name ) : false;
		if ( false === $pos ) {
			return self::with_date( $title );
		}
		return substr_replace( $title, self::with_date( $name ), $pos, strlen( $name ) );
	}

	/**
	 * "Title – date" for the shown date.
	 *
	 * @param string $title Title.
	 */
	private static function with_date( string $title ): string {
		return sprintf(
			/* translators: 1: event title, 2: date of this occurrence. */
			_x( '%1$s – %2$s', 'event title with its date', 'datelark' ),
			$title,
			self::current_date_label()
		);
	}
}
