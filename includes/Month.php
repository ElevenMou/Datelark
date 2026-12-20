<?php
/**
 * The month calendar: which month and view a visitor asked for, the days of
 * the grid, where each event goes, and the cache of the rendered month.
 *
 * The markup itself is in MonthView; render.php puts the two together.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Month calendar logic shared by the block, its tests and later views.
 */
final class Month {

	/**
	 * Address argument holding the month (Y-m). A calendar with an ID reads
	 * `datelark_month_<id>` first, so two calendars on a page move on their own.
	 */
	public const MONTH_ARG = 'datelark_month';

	/**
	 * Address argument holding the view ("month" or "list").
	 */
	public const VIEW_ARG = 'datelark_view';

	/**
	 * How long a rendered month is kept. The cache version also changes on
	 * every event, category or venue change, so this only bounds old entries.
	 */
	public const CACHE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Longest stretch of days one event is drawn across, so a broken row can
	 * never make the grid loop for long.
	 */
	private const MAX_SPAN_DAYS = 62;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'wp_robots', array( self::class, 'robots' ) );

		// Rendered months show category colors and names, and the list shows venues.
		foreach ( array( 'created_', 'edited_', 'delete_' ) as $action ) {
			add_action( $action . PostTypes::CATEGORY, array( Occurrences::class, 'flush_cache' ) );
		}
		add_action( 'save_post_' . PostTypes::VENUE, array( self::class, 'on_venue_change' ) );
		add_action( 'trashed_post', array( self::class, 'on_venue_change' ) );
		add_action( 'untrashed_post', array( self::class, 'on_venue_change' ) );
	}

	/**
	 * Clears cached months when a venue changes.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_venue_change( int $post_id ): void {
		if ( PostTypes::VENUE === get_post_type( $post_id ) && ! wp_is_post_revision( $post_id ) ) {
			Occurrences::flush_cache();
		}
	}

	/**
	 * A calendar's ID as stored in its block attributes, made safe for
	 * address arguments and router region names.
	 *
	 * @param mixed $value Raw attribute value.
	 */
	public static function calendar_id( $value ): string {
		return substr( sanitize_key( is_string( $value ) ? $value : '' ), 0, 20 );
	}

	/**
	 * The month argument of one calendar.
	 *
	 * @param string $calendar_id Calendar ID; '' for the shared argument.
	 */
	public static function month_arg( string $calendar_id ): string {
		return '' !== $calendar_id ? self::MONTH_ARG . '_' . $calendar_id : self::MONTH_ARG;
	}

	/**
	 * The view argument of one calendar.
	 *
	 * @param string $calendar_id Calendar ID; '' for the shared argument.
	 */
	public static function view_arg( string $calendar_id ): string {
		return '' !== $calendar_id ? self::VIEW_ARG . '_' . $calendar_id : self::VIEW_ARG;
	}

	/**
	 * The first day of the month a visitor asked for, or of this month.
	 *
	 * @param string             $calendar_id Calendar ID.
	 * @param \DateTimeZone|null $tz          Time zone; the site's by default.
	 */
	public static function requested_month( string $calendar_id, ?\DateTimeZone $tz = null ): \DateTimeImmutable {
		$tz = $tz ?? wp_timezone();
		foreach ( array_unique( array( self::month_arg( $calendar_id ), self::MONTH_ARG ) ) as $arg ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
			$raw = isset( $_GET[ $arg ] ) && is_string( $_GET[ $arg ] ) ? sanitize_text_field( wp_unslash( $_GET[ $arg ] ) ) : '';
			if ( '' === $raw ) {
				continue;
			}
			$month = \DateTimeImmutable::createFromFormat( '!Y-m', $raw, $tz );
			if ( $month && $month->format( 'Y-m' ) === $raw && (int) $month->format( 'Y' ) >= 1970 && (int) $month->format( 'Y' ) <= 2200 ) {
				return $month;
			}
		}
		return self::this_month( $tz );
	}

	/**
	 * The first day of the current month.
	 *
	 * @param \DateTimeZone|null $tz Time zone; the site's by default.
	 */
	public static function this_month( ?\DateTimeZone $tz = null ): \DateTimeImmutable {
		$tz  = $tz ?? wp_timezone();
		$now = Clock::now()->setTimezone( $tz );
		return $now->modify( 'first day of this month' )->setTime( 0, 0 );
	}

	/**
	 * The view a visitor asked for, or the block's default.
	 *
	 * @param string $calendar_id Calendar ID.
	 * @param string $fallback    The block's default view.
	 * @return string "month" or "list".
	 */
	public static function requested_view( string $calendar_id, string $fallback ): string {
		foreach ( array_unique( array( self::view_arg( $calendar_id ), self::VIEW_ARG ) ) as $arg ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
			$raw = isset( $_GET[ $arg ] ) && is_string( $_GET[ $arg ] ) ? sanitize_key( wp_unslash( $_GET[ $arg ] ) ) : '';
			if ( 'month' === $raw || 'list' === $raw ) {
				return $raw;
			}
		}
		return 'list' === $fallback ? 'list' : 'month';
	}

	/**
	 * The views offered by a calendar's view switch, after add-ons had their say.
	 *
	 * @param array<string, array{label: string, url: string}> $views   Built-in views: month and list.
	 * @param array<string, mixed>                             $context Calendar ID, month (Y-m), current view, query argument names, base address and block attributes.
	 * @return array<string, array{label: string, url: string}> Clean views; the built-in ones if none is left.
	 */
	public static function views( array $views, array $context ): array {
		/**
		 * Filters the views offered by the Event Calendar block's view switch.
		 *
		 * Month and List change in place. Other views are plain links: an
		 * add-on gives each one its address, for example the base address
		 * with the calendar's view argument set to its own key, and renders it.
		 *
		 * @param array<string, array{label: string, url: string}> $views   View key => label and address.
		 * @param array<string, mixed>                             $context {
		 *     @type string $calendar_id Calendar ID, '' for the page's main calendar.
		 *     @type string $month       Month shown, Y-m.
		 *     @type string $view        View shown: month or list.
		 *     @type string $view_arg    Query argument that picks this calendar's view.
		 *     @type string $month_arg   Query argument that picks this calendar's month.
		 *     @type string $base_url    The page's address without this calendar's arguments.
		 *     @type array  $attributes  Block attributes.
		 * }
		 */
		$filtered = apply_filters( 'datelark_calendar_views', $views, $context );
		$clean    = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $view ) {
			$key = is_string( $key ) ? sanitize_key( $key ) : '';
			if ( '' === $key || ! is_array( $view ) || ! isset( $view['label'], $view['url'] ) || ! is_scalar( $view['label'] ) || ! is_string( $view['url'] ) ) {
				continue;
			}
			$clean[ $key ] = array(
				'label' => (string) $view['label'],
				'url'   => $view['url'],
			);
		}
		return $clean ? $clean : $views;
	}

	/**
	 * The first day of the week: the block's choice, else the site's.
	 *
	 * @param mixed $value Block attribute; -1 for the site setting.
	 */
	public static function week_start( $value ): int {
		$day = (int) $value;
		if ( $day < 0 || $day > 6 ) {
			$day = (int) get_option( 'start_of_week', 1 );
		}
		return ( $day >= 0 && $day <= 6 ) ? $day : 1;
	}

	/**
	 * The whole weeks that cover a month.
	 *
	 * @param \DateTimeImmutable $month      First day of the month, at midnight.
	 * @param int                $week_start 0 = Sunday ... 6 = Saturday.
	 * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable, weeks: int}
	 *         `end` is the day after the last day shown.
	 */
	public static function grid( \DateTimeImmutable $month, int $week_start ): array {
		$lead  = ( (int) $month->format( 'w' ) - $week_start + 7 ) % 7;
		$days  = $lead + (int) $month->format( 't' );
		$weeks = (int) ceil( $days / 7 );
		$start = $month->modify( "-{$lead} days" );
		$total = $weeks * 7;
		return array(
			'start' => $start,
			'end'   => $start->modify( "+{$total} days" ),
			'weeks' => $weeks,
		);
	}

	/**
	 * Places rows on every day they cover, between two days.
	 *
	 * Each day lists its events with all-day and multi-day ones first, then by
	 * start time. Days come from the event's own local times, the same way the
	 * event page shows them.
	 *
	 * @param array<int, object> $rows       Occurrence rows.
	 * @param string             $first_day  First day, Y-m-d.
	 * @param string             $after_day  Day after the last day, Y-m-d.
	 * @return array<string, array<int, array{row: object, first: bool, last: bool, start_day: string, end_day: string, long: bool}>>
	 */
	public static function place( array $rows, string $first_day, string $after_day ): array {
		$days = array();
		foreach ( $rows as $row ) {
			$span  = Details::span( $row );
			$start = $span['start_day'];
			$end   = $span['end_day'] < $start ? $start : $span['end_day'];
			$long  = $span['all_day'] || $end !== $start;

			$day = max( $start, $first_day );
			$n   = 0;
			while ( $day <= $end && $day < $after_day && $n < self::MAX_SPAN_DAYS ) {
				$days[ $day ][] = array(
					'row'       => $row,
					'first'     => $day === $start,
					'last'      => $day === $end,
					'start_day' => $start,
					'end_day'   => $end,
					'long'      => $long,
				);
				$day            = self::next_day( $day );
				++$n;
			}
		}

		foreach ( $days as &$entries ) {
			usort(
				$entries,
				static function ( array $a, array $b ): int {
					return array( $a['long'] ? 0 : 1, $a['row']->start_local, (int) $a['row']->id )
						<=> array( $b['long'] ? 0 : 1, $b['row']->start_local, (int) $b['row']->id );
				}
			);
		}
		unset( $entries );
		ksort( $days );
		return $days;
	}

	/**
	 * The day after a Y-m-d day.
	 *
	 * @param string $day Y-m-d.
	 */
	public static function next_day( string $day ): string {
		return gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC +1 day' ) );
	}

	/**
	 * The first and last month (Y-m) that hold a published event date, or
	 * null when there are none. Cached until an event changes.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	public static function range(): ?array {
		global $wpdb;
		$key    = 'month_range_' . Occurrences::cache_version();
		$cached = wp_cache_get( $key, Occurrences::CACHE_GROUP );
		if ( false === $cached ) {
			$cached = get_transient( 'datelark_' . $key );
		}
		if ( is_array( $cached ) ) {
			return $cached ? array( (string) $cached[0], (string) $cached[1] ) : null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached below; the table name is ours.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(o.start_local) AS first_start, MAX(o.end_local) AS last_end FROM %i o INNER JOIN %i p ON p.ID = o.event_id AND p.post_status = 'publish'", Installer::occurrences_table(), $wpdb->posts ) );

		$range = ( $row && null !== $row->first_start ) ? array( substr( (string) $row->first_start, 0, 7 ), substr( (string) $row->last_end, 0, 7 ) ) : array();
		wp_cache_set( $key, $range, Occurrences::CACHE_GROUP, self::CACHE_TTL );
		set_transient( 'datelark_' . $key, $range, self::CACHE_TTL );
		return $range ? $range : null;
	}

	/**
	 * The months the previous and next links may go to: from the first to
	 * the last month with events, always including the current month.
	 *
	 * @param \DateTimeImmutable $current The first day of the current month.
	 * @return array{0: string, 1: string} First and last allowed month, Y-m.
	 */
	public static function allowed( \DateTimeImmutable $current ): array {
		$now   = $current->format( 'Y-m' );
		$range = self::range();
		if ( ! $range ) {
			return array( $now, $now );
		}
		return array( min( $range[0], $now ), max( $range[1], $now ) );
	}

	/**
	 * Moves a month into the allowed range.
	 *
	 * @param \DateTimeImmutable $month First day of the month.
	 * @param string             $min   First allowed month, Y-m.
	 * @param string             $max   Last allowed month, Y-m.
	 */
	public static function clamp( \DateTimeImmutable $month, string $min, string $max ): \DateTimeImmutable {
		$key = $month->format( 'Y-m' );
		if ( $key < $min ) {
			return $month->modify( $min . '-01' );
		}
		if ( $key > $max ) {
			return $month->modify( $max . '-01' );
		}
		return $month;
	}

	/**
	 * Keeps month and view addresses out of search results: the calendar
	 * page itself stays indexed, its hundreds of other months do not.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of argument names.
		foreach ( array_keys( $_GET ) as $name ) {
			if ( is_string( $name ) && ( str_starts_with( $name, self::MONTH_ARG ) || str_starts_with( $name, self::VIEW_ARG ) ) ) {
				$robots['noindex'] = true;
				$robots['follow']  = true;
				unset( $robots['index'] );
				break;
			}
		}
		return $robots;
	}

	/**
	 * Returns cached markup for a key, or builds and caches it.
	 *
	 * @param array<string, mixed> $parts Everything the markup depends on.
	 * @param callable(): string   $build Builds the markup.
	 */
	public static function cached( array $parts, callable $build ): string {
		/**
		 * Filters whether rendered months are cached. Off while developing a theme, for example.
		 *
		 * @param bool $cache Default true.
		 */
		if ( ! apply_filters( 'datelark_cache_month', true ) ) {
			return $build();
		}

		$parts['locale']  = determine_locale();
		$parts['version'] = Occurrences::cache_version();
		$parts['plugin']  = DATELARK_VERSION;
		$key              = 'month_' . md5( (string) wp_json_encode( $parts ) );

		$html = wp_cache_get( $key, Occurrences::CACHE_GROUP );
		if ( false === $html ) {
			$html = get_transient( 'datelark_' . $key );
		}
		if ( is_string( $html ) ) {
			return $html;
		}

		$html = $build();
		wp_cache_set( $key, $html, Occurrences::CACHE_GROUP, self::CACHE_TTL );
		set_transient( 'datelark_' . $key, $html, self::CACHE_TTL );
		return $html;
	}
}
