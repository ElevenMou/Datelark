<?php
/**
 * Front-end markup for the month calendar block.
 *
 * Every month and view is a real address, so the calendar works with no
 * JavaScript. With JavaScript, the Interactivity API router fetches that
 * address and swaps only the router region (the grid and list), while the
 * header stays in place so focus stays on the pressed button.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Datelark
 */

use Datelark\Blocks;
use Datelark\Clock;
use Datelark\DateField;
use Datelark\DayView;
use Datelark\Featured;
use Datelark\Meta;
use Datelark\Month;
use Datelark\MonthView;
use Datelark\Occurrences;
use Datelark\Search;
use Datelark\Subscribe;
use Datelark\SummaryView;

defined( 'ABSPATH' ) || exit;

$datelark_id         = Month::calendar_id( $attributes['calendarId'] ?? '' );
$datelark_tz         = wp_timezone();
$datelark_utc        = new DateTimeZone( 'UTC' );
$datelark_start      = Month::start_day( $attributes['startDate'] ?? '' );
$datelark_month      = Month::requested_month( $datelark_id, $datelark_tz, $datelark_start );
$datelark_this_month = Month::this_month( $datelark_tz );
$datelark_enabled    = Month::enabled_views( $attributes['views'] ?? null );
$datelark_default    = Month::default_view( $attributes['defaultView'] ?? 'month', $datelark_enabled );
$datelark_view       = Month::requested_view( $datelark_id, $datelark_default, $datelark_enabled );
$datelark_week_start = Month::week_start( $attributes['startOfWeek'] ?? -1 );
$datelark_max        = min( 10, max( 1, (int) ( $attributes['maxPerDay'] ?? 3 ) ) );
$datelark_cats       = Blocks::category_ids( $attributes['categories'] ?? array() );
$datelark_show_past  = (bool) ( $attributes['showPast'] ?? true );
$datelark_colors     = (bool) ( $attributes['showColors'] ?? true );
$datelark_featured   = ! empty( $attributes['onlyFeatured'] );
$datelark_keyword    = is_string( $attributes['keyword'] ?? null ) ? $attributes['keyword'] : '';
$datelark_term       = empty( $attributes['showSearch'] ) ? '' : Search::term();
// The List view shows the next events from a day on, page by page, or one month.
$datelark_list_next = 'upcoming' === ( $attributes['listShows'] ?? 'month' );
$datelark_per_page  = min( 50, max( 1, (int) ( $attributes['listCount'] ?? 10 ) ) );
$datelark_open      = 'open' === ( $attributes['layout'] ?? 'compact' );
$datelark_details   = $datelark_open && 'list' === $datelark_view;
$datelark_is_next   = $datelark_list_next && 'list' === $datelark_view;

// Only months from the first to the last with events are shown, so odd
// addresses cannot fill the cache with empty months or days.
[ $datelark_min, $datelark_max_month ]      = Month::allowed( $datelark_this_month );
$datelark_today                             = Clock::now()->setTimezone( $datelark_tz )->format( 'Y-m-d' );
[ $datelark_first_day, $datelark_last_day ] = Month::day_bounds( $datelark_min, $datelark_max_month );
if ( 'day' === $datelark_view ) {
	// The day view shows one day; the month around it is the one the other views open on.
	$datelark_day   = Month::clamp_day( Month::requested_day( $datelark_id, $datelark_tz, $datelark_start ), $datelark_min, $datelark_max_month );
	$datelark_month = new DateTimeImmutable( substr( $datelark_day, 0, 7 ) . '-01', $datelark_tz );
} else {
	$datelark_month = Month::clamp( $datelark_month, $datelark_min, $datelark_max_month );
	// The Day button opens today when it is in the month shown, else the month's first day.
	$datelark_day = substr( $datelark_today, 0, 7 ) === $datelark_month->format( 'Y-m' ) ? $datelark_today : $datelark_month->format( 'Y-m-d' );
}
// The month and day that need no address argument: where this calendar opens.
$datelark_home_day   = '' !== $datelark_start ? Month::clamp_day( $datelark_start, $datelark_min, $datelark_max_month ) : $datelark_today;
$datelark_home_month = substr( $datelark_home_day, 0, 7 );
if ( $datelark_is_next ) {
	// The list starts on the day in the address, or on the first day of a month
	// that is not the one the calendar opens on. Otherwise it starts now, or on
	// the calendar's own start date.
	$datelark_from_day = Month::asked_day( $datelark_id );
	if ( '' !== $datelark_from_day ) {
		$datelark_from_day = Month::clamp_day( $datelark_from_day, $datelark_min, $datelark_max_month );
	} elseif ( $datelark_month->format( 'Y-m' ) !== $datelark_home_month ) {
		$datelark_from_day = $datelark_month->format( 'Y-m-d' );
	}
	$datelark_day      = '' !== $datelark_from_day ? $datelark_from_day : $datelark_home_day;
	$datelark_is_dated = '' !== $datelark_from_day || '' !== $datelark_start;
	if ( ! $datelark_show_past && $datelark_day <= $datelark_today ) {
		$datelark_day      = $datelark_today;
		$datelark_is_dated = false;
	}
	$datelark_month = new DateTimeImmutable( substr( $datelark_day, 0, 7 ) . '-01', $datelark_tz );
	$datelark_page  = Month::requested_page( $datelark_id );
}
$datelark_grid  = Month::grid( $datelark_month, $datelark_week_start );
$datelark_title = (string) wp_date( _x( 'F Y', 'calendar month heading', 'datelark' ), $datelark_month->getTimestamp(), $datelark_tz );

// Addresses keep the page's other arguments and drop this calendar's own.
$datelark_month_arg = Month::month_arg( $datelark_id );
$datelark_view_arg  = Month::view_arg( $datelark_id );
$datelark_day_arg   = Month::day_arg( $datelark_id );
$datelark_page_arg  = Month::page_arg( $datelark_id );
$datelark_base      = remove_query_arg( array_unique( array( $datelark_month_arg, $datelark_view_arg, $datelark_day_arg, $datelark_page_arg, Month::MONTH_ARG, Month::VIEW_ARG, Month::DAY_ARG, Month::PAGE_ARG ) ) );
// The list of next events: from now on for '', else from a day on.
$datelark_next_url = static function ( string $day, int $page = 1 ) use ( $datelark_base, $datelark_view_arg, $datelark_day_arg, $datelark_page_arg, $datelark_default ): string {
	$args = array(
		$datelark_view_arg => 'list' === $datelark_default ? false : 'list',
		$datelark_day_arg  => $day,
		$datelark_page_arg => $page > 1 ? $page : false,
	);
	return add_query_arg( array_filter( $args ), $datelark_base );
};
$datelark_url      = static function ( DateTimeImmutable $month, string $view, string $day = '' ) use ( $datelark_base, $datelark_month_arg, $datelark_view_arg, $datelark_day_arg, $datelark_home_month, $datelark_default, $datelark_home_day, $datelark_list_next, $datelark_next_url ): string {
	if ( 'list' === $view && $datelark_list_next ) {
		return $datelark_next_url( $month->format( 'Y-m' ) === $datelark_home_month ? '' : $month->format( 'Y-m-d' ) );
	}
	// The day view names its day; the other views name their month.
	$args = array(
		$datelark_month_arg => 'day' === $view || $month->format( 'Y-m' ) === $datelark_home_month ? false : $month->format( 'Y-m' ),
		$datelark_view_arg  => $view === $datelark_default ? false : $view,
		$datelark_day_arg   => 'day' === $view && '' !== $day && $day !== $datelark_home_day ? $day : false,
	);
	return add_query_arg( array_filter( $args ), $datelark_base );
};
$datelark_day_url  = static fn( string $day ): string => $datelark_url( new DateTimeImmutable( substr( $day, 0, 7 ) . '-01', $datelark_tz ), 'day', $day );

// Previous and next stop at the first and last month (or day) with events.
$datelark_month_name = static fn( DateTimeImmutable $month ): string => (string) wp_date( _x( 'F Y', 'calendar month heading', 'datelark' ), $month->getTimestamp(), $datelark_tz );
if ( 'day' === $datelark_view ) {
	$datelark_prev_day = Month::previous_day( $datelark_day );
	$datelark_next_day = Month::next_day( $datelark_day );
	$datelark_prev     = $datelark_prev_day >= $datelark_first_day ? $datelark_day_url( $datelark_prev_day ) : null;
	$datelark_next     = $datelark_next_day <= $datelark_last_day ? $datelark_day_url( $datelark_next_day ) : null;
	$datelark_title    = MonthView::day_heading( $datelark_day );
	/* translators: %s: a day such as "Tuesday 2 February". */
	$datelark_prev_label = sprintf( __( 'Previous day, %s', 'datelark' ), MonthView::day_label( $datelark_prev_day ) );
	/* translators: %s: a day such as "Thursday 4 February". */
	$datelark_next_label = sprintf( __( 'Next day, %s', 'datelark' ), MonthView::day_label( $datelark_next_day ) );
} elseif ( $datelark_is_next ) {
	$datelark_title = __( 'Upcoming events', 'datelark' );
	if ( $datelark_is_dated ) {
		/* translators: %s: a day such as "Tuesday 2 February". */
		$datelark_title = sprintf( __( 'Events from %s', 'datelark' ), MonthView::day_with_year( $datelark_day, $datelark_today ) );
	}
	if ( $datelark_page > 1 ) {
		/* translators: 1: heading of the list, such as "Upcoming events", 2: page number. */
		$datelark_title = sprintf( __( '%1$s, page %2$s', 'datelark' ), $datelark_title, number_format_i18n( $datelark_page ) );
	}
	$datelark_prev       = $datelark_page > 1 ? $datelark_next_url( $datelark_from_day, $datelark_page - 1 ) : null;
	$datelark_prev_label = __( 'Sooner events', 'datelark' );
	$datelark_next_label = __( 'Later events', 'datelark' );
} else {
	$datelark_prev_month = $datelark_month->modify( '-1 month' );
	$datelark_next_month = $datelark_month->modify( '+1 month' );
	$datelark_prev       = $datelark_prev_month->format( 'Y-m' ) >= $datelark_min ? $datelark_url( $datelark_prev_month, $datelark_view ) : null;
	$datelark_next       = $datelark_next_month->format( 'Y-m' ) <= $datelark_max_month ? $datelark_url( $datelark_next_month, $datelark_view ) : null;
	/* translators: %s: a month and year, such as "January 2027". */
	$datelark_prev_label = sprintf( __( 'Previous month, %s', 'datelark' ), $datelark_month_name( $datelark_prev_month ) );
	/* translators: %s: a month and year, such as "March 2027". */
	$datelark_next_label = sprintf( __( 'Next month, %s', 'datelark' ), $datelark_month_name( $datelark_next_month ) );
}

$datelark_list      = $datelark_url( $datelark_month, 'list' );
$datelark_day_links = in_array( 'day', $datelark_enabled, true );
$datelark_query     = array(
	'categories' => $datelark_cats,
	'search'     => $datelark_term,
	'keyword'    => $datelark_keyword,
	'meta'       => $datelark_featured ? Featured::query_meta() : array(),
);
$datelark_found     = 0; // Matches in the month or day shown; counted only for a search.

// The first day from a day on (Y-m-d) that has events, up to the last month with events, or ''.
$datelark_soonest = static function ( string $day ) use ( $datelark_tz, $datelark_utc, $datelark_query, $datelark_show_past, $datelark_last_day ): string {
	$after = ( new DateTimeImmutable( $day, $datelark_tz ) )->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT );
	$after = $datelark_show_past ? $after : max( $after, Clock::now()->format( Meta::DATETIME_FORMAT ) );
	$soon  = Occurrences::between(
		$after,
		gmdate( Meta::DATETIME_FORMAT, (int) strtotime( $after . ' UTC +3 years' ) ),
		array(
			'limit'    => 1,
			'from_day' => $day,
		) + $datelark_query
	);
	$first = $soon ? max( $day, substr( (string) $soon[0]->start_local, 0, 10 ) ) : '';
	return $first <= $datelark_last_day ? $first : '';
};

if ( $datelark_is_next ) {
	// "Now" is rounded to the hour, so the cached query is reused for a while.
	$datelark_from = Clock::now()->format( 'Y-m-d H:00:00' );
	if ( $datelark_is_dated ) {
		// By the events' own days, as in the month grid; so look a day further
		// back, for events that are on this day in another time zone.
		$datelark_from              = ( new DateTimeImmutable( Month::previous_day( $datelark_day ), $datelark_tz ) )->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT );
		$datelark_query['from_day'] = $datelark_day;
	}
	// A day more than the last month with events: some are in another time zone.
	$datelark_to = ( new DateTimeImmutable( Month::next_day( Month::next_day( $datelark_last_day ) ), $datelark_tz ) )->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT );
	// One event more than a page tells whether there is a next page.
	$datelark_rows = Occurrences::between(
		$datelark_from,
		$datelark_to,
		array(
			'limit'  => $datelark_per_page + 1,
			'offset' => ( $datelark_page - 1 ) * $datelark_per_page,
		) + $datelark_query
	);
	$datelark_next = count( $datelark_rows ) > $datelark_per_page && $datelark_page < Blocks::MAX_LIST_PAGES ? $datelark_next_url( $datelark_from_day, $datelark_page + 1 ) : null;
	$datelark_rows = array_slice( $datelark_rows, 0, $datelark_per_page );
	MonthView::prime( $datelark_rows );
	if ( $datelark_details ) {
		Blocks::prime_list_caches( $datelark_rows, true );
	}
	// Each event once: one already under way is on the first day of the list.
	$datelark_days = SummaryView::group( $datelark_rows, $datelark_day );

	$datelark_empty = esc_html( $datelark_is_dated || $datelark_page > 1 ? __( 'No more events.', 'datelark' ) : __( 'No upcoming events.', 'datelark' ) );
	if ( '' !== $datelark_term ) {
		$datelark_found = Occurrences::count_between( $datelark_from, $datelark_to, $datelark_query );
		if ( 0 === $datelark_found ) {
			$datelark_empty = esc_html( Search::list_text( 0, $datelark_term ) );
			if ( $datelark_is_dated ) {
				// Nothing from this day on: point to the first match from today.
				$datelark_match = $datelark_soonest( $datelark_today );
				$datelark_empty = Search::none_html( $datelark_title, $datelark_term, '' !== $datelark_match ? $datelark_next_url( $datelark_match ) : '', '' !== $datelark_match ? MonthView::day_with_year( $datelark_match, $datelark_today ) : '' );
			}
		}
	}
	$datelark_list_view = new MonthView(
		array(
			'month'    => $datelark_month,
			'start'    => $datelark_grid['start'],
			'end'      => $datelark_grid['end'],
			'days'     => $datelark_days,
			'today'    => $datelark_today,
			'max'      => $datelark_max,
			'colors'   => $datelark_colors,
			'list_url' => MonthView::LIST_URL_TOKEN,
			'id'       => $datelark_id,
			'title'    => $datelark_title,
			'empty'    => $datelark_empty,
			'details'  => $datelark_details,
		)
	);
	$datelark_inner     = $datelark_list_view->upcoming();
	if ( $datelark_page > 1 && $datelark_days ) {
		// The other views open where this page is.
		$datelark_day   = Month::clamp_day( (string) array_key_first( $datelark_days ), $datelark_min, $datelark_max_month );
		$datelark_month = new DateTimeImmutable( substr( $datelark_day, 0, 7 ) . '-01', $datelark_tz );
	}
} elseif ( 'day' === $datelark_view ) {
	$datelark_inner = Month::cached(
		array(
			'id'     => $datelark_id,
			'day'    => $datelark_day,
			'view'   => 'day',
			'cats'   => $datelark_cats,
			'past'   => $datelark_show_past ? 1 : Clock::now()->format( 'Y-m-d H' ),
			'colors' => $datelark_colors,
			'last'   => $datelark_last_day,
			'only'   => array( $datelark_featured, $datelark_keyword ),
			'search' => $datelark_term,
		),
		static function () use ( $datelark_day, $datelark_tz, $datelark_utc, $datelark_query, $datelark_show_past, $datelark_colors, $datelark_soonest, $datelark_term, &$datelark_found ): string {
			// A day either side: events are placed on the days of their own time zone.
			$from = new DateTimeImmutable( Month::previous_day( $datelark_day ), $datelark_tz );
			$to   = new DateTimeImmutable( Month::next_day( Month::next_day( $datelark_day ) ), $datelark_tz );
			$now  = Clock::now()->format( Meta::DATETIME_FORMAT );
			$rows = Occurrences::between( $from->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ), $to->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ), $datelark_query );
			if ( ! $datelark_show_past ) {
				$rows = array_values( array_filter( $rows, static fn( $row ) => $row->end_utc >= $now ) );
			}
			MonthView::prime( $rows );
			Blocks::prime_list_caches( $rows, true );
			$entries = Month::place( $rows, $datelark_day, Month::next_day( $datelark_day ) )[ $datelark_day ] ?? array();

			// An empty day points to the next day that has events.
			$next           = $entries ? '' : $datelark_soonest( Month::next_day( $datelark_day ) );
			$datelark_found = count( $entries );
			if ( ! $entries && '' !== $datelark_term ) {
				return '<div class="datelark-day"><p class="datelark-month__empty">'
					. Search::none_html( MonthView::day_label( $datelark_day ), $datelark_term, '' !== $next ? DayView::token( $next ) : '', '' !== $next ? MonthView::day_label( $next ) : '' )
					. '</p></div>';
			}
			return DayView::html( $datelark_day, $entries, $next, $datelark_colors );
		}
	);
} else {
	$datelark_inner = Month::cached(
		array(
			'id'       => $datelark_id,
			'month'    => $datelark_month->format( 'Y-m' ),
			'view'     => $datelark_view,
			'week'     => $datelark_week_start,
			'max'      => $datelark_max,
			'cats'     => $datelark_cats,
			'past'     => $datelark_show_past ? 1 : Clock::now()->format( 'Y-m-d H' ),
			'colors'   => $datelark_colors,
			'today'    => $datelark_today,
			'title'    => $datelark_title,
			'dayLinks' => $datelark_day_links,
			'listNext' => $datelark_list_next,
			'details'  => $datelark_details,
			'only'     => array( $datelark_featured, $datelark_keyword ),
			'search'   => $datelark_term,
		),
		static function () use ( $datelark_grid, $datelark_month, $datelark_utc, $datelark_query, $datelark_show_past, $datelark_max, $datelark_colors, $datelark_today, $datelark_id, $datelark_title, $datelark_view, $datelark_day_links, $datelark_list_next, $datelark_soonest, $datelark_term, $datelark_url, $datelark_tz, $datelark_month_name, $datelark_details, &$datelark_found ): string {
			$rows = Occurrences::between(
				$datelark_grid['start']->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ),
				$datelark_grid['end']->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ),
				$datelark_query
			);
			if ( ! $datelark_show_past ) {
				$now  = Clock::now()->format( Meta::DATETIME_FORMAT );
				$rows = array_values( array_filter( $rows, static fn( $row ) => $row->end_utc >= $now ) );
			}
			MonthView::prime( $rows );
			if ( $datelark_details ) {
				Blocks::prime_list_caches( $rows, true );
			}

			// The month itself, each event once on its first day.
			$after   = $datelark_month->modify( 'first day of next month' )->format( 'Y-m-d' );
			$summary = 'summary' === $datelark_view || '' !== $datelark_term ? SummaryView::group( $rows, $datelark_month->format( 'Y-m-d' ), $after ) : array();
			$empty   = '';
			if ( '' !== $datelark_term ) {
				$datelark_found = array_sum( array_map( 'count', $summary ) );
				if ( 0 === $datelark_found ) {
					// A search that finds nothing here points to the month of the next match.
					$next  = $datelark_soonest( $after );
					$next  = '' !== $next ? new DateTimeImmutable( substr( $next, 0, 7 ) . '-01', $datelark_tz ) : null;
					$empty = Search::none_html( $datelark_title, $datelark_term, $next ? $datelark_url( $next, $datelark_view ) : '', $next ? $datelark_month_name( $next ) : '' );
				}
			}

			if ( 'summary' === $datelark_view ) {
				if ( '' !== $empty ) {
					return '<div class="datelark-summary"><p class="datelark-month__empty">' . $empty . '</p></div>';
				}
				return SummaryView::html(
					$summary,
					$datelark_today,
					/* translators: %s: a month and year, such as "February 2027". */
					sprintf( __( 'No events in %s.', 'datelark' ), $datelark_title )
				);
			}

			$view = new MonthView(
				array(
					'month'     => $datelark_month,
					'start'     => $datelark_grid['start'],
					'end'       => $datelark_grid['end'],
					'days'      => Month::place( $rows, $datelark_grid['start']->format( 'Y-m-d' ), $datelark_grid['end']->format( 'Y-m-d' ) ),
					'today'     => $datelark_today,
					'max'       => $datelark_max,
					'colors'    => $datelark_colors,
					'list_url'  => MonthView::LIST_URL_TOKEN,
					'id'        => $datelark_id,
					'title'     => $datelark_title,
					'day_links' => $datelark_day_links,
					'list_from' => $datelark_list_next,
					'empty'     => $empty,
					'details'   => $datelark_details,
				)
			);

			// The month view also carries the list: on narrow screens it shows the chosen day.
			return 'list' === $datelark_view ? $view->agenda() : $view->month( $datelark_term );
		}
	);
}
// The cached markup holds stand-ins for the list and day addresses, which
// depend on the page's own address and are filled in on every render.
$datelark_inner = str_replace( esc_url( MonthView::LIST_URL_TOKEN ), esc_url( $datelark_list ), $datelark_inner );
$datelark_inner = DayView::fill_urls( $datelark_inner, $datelark_next_url, MonthView::FROM_URL_TOKEN );
// Without the day view, a day number leads to that day in the list.
$datelark_inner = DayView::fill_urls(
	$datelark_inner,
	$datelark_day_links ? $datelark_day_url : static fn( string $day ): string => ( $datelark_list_next ? $datelark_next_url( $day ) : $datelark_url( new DateTimeImmutable( substr( $day, 0, 7 ) . '-01', $datelark_tz ), 'list' ) ) . '#' . MonthView::day_anchor( $datelark_id, $day )
);

$datelark_key = '' !== $datelark_id ? $datelark_id : 'main';
if ( $datelark_is_next ) {
	/* translators: %s: heading of the list, such as "Upcoming events". */
	$datelark_announce = sprintf( __( 'Now showing: %s', 'datelark' ), $datelark_title );
} elseif ( 'list' === $datelark_view ) {
	/* translators: %s: a month and year, such as "February 2027". */
	$datelark_announce = sprintf( __( 'Now showing %s as a list', 'datelark' ), $datelark_title );
} elseif ( 'summary' === $datelark_view ) {
	/* translators: %s: a month and year, such as "February 2027". */
	$datelark_announce = sprintf( __( 'Now showing %s as a summary', 'datelark' ), $datelark_title );
} elseif ( 'day' === $datelark_view ) {
	/* translators: %s: a month and year, such as "February 2027", or a day, such as "Wednesday 3 February". */
	$datelark_announce = sprintf( __( 'Now showing %s', 'datelark' ), MonthView::day_label( $datelark_day ) );
} else {
	/* translators: %s: a month and year, such as "February 2027", or a day, such as "Wednesday 3 February". */
	$datelark_announce = sprintf( __( 'Now showing %s', 'datelark' ), $datelark_title );
}

if ( '' !== $datelark_term ) {
	$datelark_announce = $datelark_is_next && ! $datelark_is_dated && 1 === $datelark_page
		? Search::list_text( $datelark_found, $datelark_term )
		: Search::calendar_text( $datelark_title, $datelark_found, $datelark_term );
}

$datelark_calendar = array(
	'title'     => $datelark_title,
	'announce'  => $datelark_announce,
	'prev'      => $datelark_prev,
	'next'      => $datelark_next,
	'prevLabel' => $datelark_prev_label,
	'nextLabel' => $datelark_next_label,
	'view'      => $datelark_view,
	// null removes the attribute; "true" marks a button that goes nowhere.
	'prevOff'   => null === $datelark_prev ? 'true' : null,
	'nextOff'   => null === $datelark_next ? 'true' : null,
);
// The "Go to date" field: the address of this view without a month or day, the
// argument that takes one, the month or day that needs none, and the one shown.
$datelark_goto = null;
if ( ! empty( $attributes['showDateField'] ) ) {
	$datelark_is_day = 'day' === $datelark_view || $datelark_is_next;
	$datelark_goto   = array(
		'base' => $datelark_url( new DateTimeImmutable( $datelark_home_month . '-01', $datelark_tz ), $datelark_view ),
		'arg'  => $datelark_is_day ? $datelark_day_arg : $datelark_month_arg,
		'home' => $datelark_is_day ? $datelark_home_day : $datelark_home_month,
		'now'  => $datelark_is_day ? $datelark_day : $datelark_month->format( 'Y-m' ),
	);
	if ( $datelark_is_next && $datelark_page > 1 ) {
		$datelark_goto['now'] = '0000-00-00'; // Any day leads to another page than this one.
	}

	$datelark_calendar['goto'] = $datelark_goto;
}
// The Today button of the open layout. A calendar with a start date has none.
if ( $datelark_open ) {
	if ( 'day' === $datelark_view ) {
		$datelark_today_url = $datelark_day_url( $datelark_today );
		$datelark_is_today  = $datelark_day === $datelark_today;
	} elseif ( $datelark_is_next ) {
		$datelark_today_url = $datelark_next_url( '' );
		$datelark_is_today  = '' === $datelark_from_day && 1 === $datelark_page;
	} else {
		$datelark_today_url = $datelark_url( $datelark_this_month, $datelark_view );
		$datelark_is_today  = $datelark_month->format( 'Y-m' ) === $datelark_this_month->format( 'Y-m' );
	}
	$datelark_calendar['today']    = $datelark_is_today ? null : $datelark_today_url;
	$datelark_calendar['todayOff'] = $datelark_is_today ? 'true' : null;
}
// For each view: its address, whether it is shown (isMonth...) and aria-current.
foreach ( Month::VIEWS as $datelark_each ) {
	$datelark_calendar[ $datelark_each . 'Url' ] = 'day' === $datelark_each ? $datelark_day_url( $datelark_day ) : $datelark_url( $datelark_month, $datelark_each );
	if ( 'list' === $datelark_each && $datelark_list_next && in_array( $datelark_view, array( 'list', 'day' ), true ) ) {
		// From a day, the list starts on it. In the list, the link leads back to now.
		$datelark_calendar['listUrl'] = $datelark_next_url( 'list' === $datelark_view || $datelark_day === $datelark_home_day ? '' : $datelark_day );
	}
	$datelark_calendar[ 'is' . ucfirst( $datelark_each ) ] = $datelark_each === $datelark_view;
	$datelark_calendar[ $datelark_each . 'Now' ]           = $datelark_each === $datelark_view ? 'page' : null;
}
$datelark_context = array(
	'id'           => $datelark_key,
	'loading'      => false,
	'announcement' => '',
	'lastAnnounce' => $datelark_announce,
);

$datelark_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'datelark-month is-view-' . $datelark_view . ( $datelark_open ? ' is-layout-open' : '' ),
	)
);

// Directives read this calendar's part of the state, which the server fills
// in for the first render and the client replaces after each navigation.
$datelark_path = 'state.calendars.' . $datelark_key . '.';

$datelark_nav = static function ( string $which, ?string $href, string $label ) use ( $datelark_path ): string {
	$attrs  = 'class="datelark-month__nav is-' . $which . '" role="link" tabindex="0" rel="nofollow"'
		. ' data-wp-bind--href="' . $datelark_path . $which . '" data-wp-bind--aria-disabled="' . $datelark_path . $which . 'Off"'
		. ' data-wp-on--click="actions.go" data-wp-on--mouseenter="actions.prefetch" data-wp-on--focus="actions.prefetch"';
	$attrs .= null !== $href ? ' href="' . esc_url( $href ) . '"' : ' aria-disabled="true"';
	// Browsers mirror these two characters in right-to-left text themselves.
	$arrow = 'prev' === $which ? '&lsaquo;' : '&rsaquo;';
	return '<a ' . $attrs . '><span class="datelark-month__arrow" aria-hidden="true">' . $arrow . '</span>'
		. '<span class="datelark-sr" data-wp-text="' . $datelark_path . $which . 'Label">' . esc_html( $label ) . '</span></a>';
};

$datelark_views = Month::views(
	array(
		'month'   => array(
			'label' => __( 'Month', 'datelark' ),
			'url'   => $datelark_calendar['monthUrl'],
		),
		'list'    => array(
			'label' => __( 'List', 'datelark' ),
			'url'   => $datelark_calendar['listUrl'],
		),
		'day'     => array(
			'label' => __( 'Day', 'datelark' ),
			'url'   => $datelark_calendar['dayUrl'],
		),
		'summary' => array(
			'label' => __( 'Summary', 'datelark' ),
			'url'   => $datelark_calendar['summaryUrl'],
		),
	),
	array(
		'calendar_id' => $datelark_id,
		'month'       => $datelark_month->format( 'Y-m' ),
		'view'        => $datelark_view,
		'view_arg'    => $datelark_view_arg,
		'month_arg'   => $datelark_month_arg,
		'base_url'    => $datelark_base,
		'attributes'  => $attributes,
	)
);

// Views added by add-ons too: their links are outside the router region, so
// they follow the month, the filters and the search through the state as well.
foreach ( $datelark_views as $datelark_each => $datelark_view_item ) {
	$datelark_calendar[ $datelark_each . 'Url' ] = $datelark_view_item['url'];
}
wp_interactivity_state(
	'datelark/month',
	array(
		'calendars' => array( $datelark_key => $datelark_calendar ),
		'isPicked'  => static fn(): bool => MonthView::is_picked(),
	)
);

$datelark_view_link = static function ( string $view, string $href, string $label, bool $current ) use ( $datelark_path ): string {
	return '<a class="datelark-month__view-link" href="' . esc_url( $href ) . '" rel="nofollow"'
		. ( $current ? ' aria-current="page"' : '' )
		. ' data-wp-bind--href="' . $datelark_path . $view . 'Url" data-wp-bind--aria-current="' . $datelark_path . $view . 'Now"'
		. ' data-wp-on--click="actions.go">' . esc_html( $label ) . '</a>';
};

$datelark_prev_link = $datelark_nav( 'prev', $datelark_prev, $datelark_calendar['prevLabel'] );
$datelark_next_link = $datelark_nav( 'next', $datelark_next, $datelark_calendar['nextLabel'] );
$datelark_heading   = '<h2 class="datelark-month__title" tabindex="-1" data-wp-text="' . esc_attr( $datelark_path . 'title' ) . '">' . esc_html( $datelark_title ) . '</h2>';

$datelark_views_nav = '';
if ( count( $datelark_views ) > 1 ) {
	$datelark_views_nav = '<nav class="datelark-month__views" aria-label="' . esc_attr( Blocks::unique_name( __( 'Calendar view', 'datelark' ) ) ) . '">';
	foreach ( $datelark_views as $datelark_view_key => $datelark_view_item ) {
		if ( in_array( $datelark_view_key, Month::VIEWS, true ) ) {
			// Built-in views change in place through the router.
			$datelark_views_nav .= $datelark_view_link( $datelark_view_key, $datelark_view_item['url'], $datelark_view_item['label'], $datelark_view_key === $datelark_view );
		} else {
			// Views added by add-ons load their own page.
			$datelark_views_nav .= '<a class="datelark-month__view-link is-' . esc_attr( $datelark_view_key ) . '" href="' . esc_url( $datelark_view_item['url'] ) . '" rel="nofollow" data-wp-bind--href="' . esc_attr( $datelark_path . $datelark_view_key ) . 'Url">' . esc_html( $datelark_view_item['label'] ) . '</a>';
		}
	}
	$datelark_views_nav .= '</nav>';
}

$datelark_today_link = '';
if ( $datelark_open ) {
	wp_enqueue_style( Blocks::OPEN_STYLE );
	if ( '' === $datelark_start ) {
		$datelark_today_link = '<a class="datelark-month__today" role="link" tabindex="0" rel="nofollow"'
			. ( $datelark_calendar['today'] ? ' href="' . esc_url( $datelark_calendar['today'] ) . '"' : ' aria-disabled="true"' )
			. ' data-wp-bind--href="' . $datelark_path . 'today" data-wp-bind--aria-disabled="' . $datelark_path . 'todayOff"'
			. ' data-wp-on--click="actions.go">' . esc_html__( 'Today', 'datelark' ) . '</a>';
	}
}

// The forms are outside the router region, so focus stays in the field.
$datelark_search_form = Search::shows_form( $attributes, 'datelark/month-calendar' ) ? Search::form( $datelark_term, __( 'Search the calendar', 'datelark' ) ) : '';
$datelark_date_form   = $datelark_goto ? DateField::form( $datelark_goto['base'], $datelark_goto['arg'], $datelark_first_day, $datelark_last_day ) : '';
?>
<div
	<?php echo $datelark_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	data-wp-interactive="datelark/month"
	<?php echo wp_interactivity_data_wp_context( $datelark_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	data-wp-watch="callbacks.sync"
	data-wp-class--is-view-list="<?php echo esc_attr( $datelark_path . 'isList' ); ?>"
	data-wp-class--is-view-month="<?php echo esc_attr( $datelark_path . 'isMonth' ); ?>"
	data-wp-class--is-view-day="<?php echo esc_attr( $datelark_path . 'isDay' ); ?>"
	data-wp-class--is-view-summary="<?php echo esc_attr( $datelark_path . 'isSummary' ); ?>"
>
	<?php
	// The parts are escaped where they are made. In the open layout, the search
	// and the views share a bar above the title; their order on the page is the
	// order on the screen.
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
	if ( $datelark_open ) :
		if ( '' !== $datelark_search_form . $datelark_views_nav ) :
			?>
	<div class="datelark-month__bar"><?php echo $datelark_search_form . $datelark_views_nav; ?></div>
		<?php endif; ?>
	<div class="datelark-month__header">
		<?php echo $datelark_prev_link . $datelark_next_link . $datelark_today_link . $datelark_heading . $datelark_date_form; ?>
	</div>
	<?php else : ?>
	<div class="datelark-month__header">
		<?php echo $datelark_prev_link . $datelark_heading . $datelark_next_link . $datelark_views_nav; ?>
	</div>
		<?php
		echo '' !== $datelark_date_form ? '<div class="datelark-month__tools">' . $datelark_search_form . $datelark_date_form . '</div>' : $datelark_search_form;
	endif;
	// phpcs:enable
	?>
	<p class="datelark-sr" role="status" data-wp-text="context.announcement"></p>
	<?php // WordPress 6.9 swaps a region only when it has data-wp-interactive itself. ?>
	<div
		class="datelark-month__body"
		data-wp-interactive="datelark/month"
		data-wp-router-region="<?php echo esc_attr( 'datelark/month-' . $datelark_key ); ?>"
		data-wp-bind--aria-busy="context.loading"
	>
		<?php echo $datelark_inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in MonthView. ?>
	</div>
	<?php
	// Outside the router region: the feed is the same for every month.
	if ( $attributes['showSubscribe'] ?? true ) {
		echo Subscribe::html( $datelark_cats ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Subscribe::html().
	}
	?>
</div>
