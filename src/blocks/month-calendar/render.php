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
$datelark_grid       = Month::grid( $datelark_month, $datelark_week_start );
$datelark_title      = (string) wp_date( _x( 'F Y', 'calendar month heading', 'datelark' ), $datelark_month->getTimestamp(), $datelark_tz );

// Addresses keep the page's other arguments and drop this calendar's own.
$datelark_month_arg = Month::month_arg( $datelark_id );
$datelark_view_arg  = Month::view_arg( $datelark_id );
$datelark_day_arg   = Month::day_arg( $datelark_id );
$datelark_base      = remove_query_arg( array_unique( array( $datelark_month_arg, $datelark_view_arg, $datelark_day_arg, Month::MONTH_ARG, Month::VIEW_ARG, Month::DAY_ARG ) ) );
$datelark_url       = static function ( DateTimeImmutable $month, string $view, string $day = '' ) use ( $datelark_base, $datelark_month_arg, $datelark_view_arg, $datelark_day_arg, $datelark_home_month, $datelark_default, $datelark_home_day ): string {
	// The day view names its day; the other views name their month.
	$args = array(
		$datelark_month_arg => 'day' === $view || $month->format( 'Y-m' ) === $datelark_home_month ? false : $month->format( 'Y-m' ),
		$datelark_view_arg  => $view === $datelark_default ? false : $view,
		$datelark_day_arg   => 'day' === $view && '' !== $day && $day !== $datelark_home_day ? $day : false,
	);
	return add_query_arg( array_filter( $args ), $datelark_base );
};
$datelark_day_url   = static fn( string $day ): string => $datelark_url( new DateTimeImmutable( substr( $day, 0, 7 ) . '-01', $datelark_tz ), 'day', $day );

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
	$soon  = Occurrences::between( $after, gmdate( Meta::DATETIME_FORMAT, (int) strtotime( $after . ' UTC +3 years' ) ), array( 'limit' => 1 ) + $datelark_query );
	$first = $soon ? max( $day, substr( (string) $soon[0]->start_local, 0, 10 ) ) : '';
	return $first <= $datelark_last_day ? $first : '';
};

if ( 'day' === $datelark_view ) {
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
			'only'     => array( $datelark_featured, $datelark_keyword ),
			'search'   => $datelark_term,
		),
		static function () use ( $datelark_grid, $datelark_month, $datelark_utc, $datelark_query, $datelark_show_past, $datelark_max, $datelark_colors, $datelark_today, $datelark_id, $datelark_title, $datelark_view, $datelark_day_links, $datelark_soonest, $datelark_term, $datelark_url, $datelark_tz, $datelark_month_name, &$datelark_found ): string {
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
					'empty'     => $empty,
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
// Without the day view, a day number leads to that day in its month's list.
$datelark_inner = DayView::fill_urls(
	$datelark_inner,
	$datelark_day_links ? $datelark_day_url : static fn( string $day ): string => $datelark_url( new DateTimeImmutable( substr( $day, 0, 7 ) . '-01', $datelark_tz ), 'list' ) . '#' . MonthView::day_anchor( $datelark_id, $day )
);

$datelark_key = '' !== $datelark_id ? $datelark_id : 'main';
if ( 'list' === $datelark_view ) {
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
	$datelark_announce = Search::calendar_text( $datelark_title, $datelark_found, $datelark_term );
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
	$datelark_is_day = 'day' === $datelark_view;
	$datelark_goto   = array(
		'base' => $datelark_url( new DateTimeImmutable( $datelark_home_month . '-01', $datelark_tz ), $datelark_view ),
		'arg'  => $datelark_is_day ? $datelark_day_arg : $datelark_month_arg,
		'home' => $datelark_is_day ? $datelark_home_day : $datelark_home_month,
		'now'  => $datelark_is_day ? $datelark_day : $datelark_month->format( 'Y-m' ),
	);

	$datelark_calendar['goto'] = $datelark_goto;
}
// For each view: its address, whether it is shown (isMonth...) and aria-current.
foreach ( Month::VIEWS as $datelark_each ) {
	$datelark_calendar[ $datelark_each . 'Url' ]           = 'day' === $datelark_each ? $datelark_day_url( $datelark_day ) : $datelark_url( $datelark_month, $datelark_each );
	$datelark_calendar[ 'is' . ucfirst( $datelark_each ) ] = $datelark_each === $datelark_view;
	$datelark_calendar[ $datelark_each . 'Now' ]           = $datelark_each === $datelark_view ? 'page' : null;
}
wp_interactivity_state(
	'datelark/month',
	array(
		'calendars' => array( $datelark_key => $datelark_calendar ),
		'isPicked'  => static fn(): bool => MonthView::is_picked(),
	)
);

$datelark_context = array(
	'id'           => $datelark_key,
	'loading'      => false,
	'announcement' => '',
	'lastAnnounce' => $datelark_announce,
);

$datelark_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'datelark-month is-view-' . $datelark_view,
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

$datelark_view_link = static function ( string $view, string $href, string $label, bool $current ) use ( $datelark_path ): string {
	return '<a class="datelark-month__view-link" href="' . esc_url( $href ) . '" rel="nofollow"'
		. ( $current ? ' aria-current="page"' : '' )
		. ' data-wp-bind--href="' . $datelark_path . $view . 'Url" data-wp-bind--aria-current="' . $datelark_path . $view . 'Now"'
		. ' data-wp-on--click="actions.go">' . esc_html( $label ) . '</a>';
};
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
	<div class="datelark-month__header">
		<?php echo $datelark_nav( 'prev', $datelark_prev, $datelark_calendar['prevLabel'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<h2 class="datelark-month__title" tabindex="-1" data-wp-text="<?php echo esc_attr( $datelark_path . 'title' ); ?>"><?php echo esc_html( $datelark_title ); ?></h2>
		<?php echo $datelark_nav( 'next', $datelark_next, $datelark_calendar['nextLabel'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php if ( count( $datelark_views ) > 1 ) : ?>
		<nav class="datelark-month__views" aria-label="<?php echo esc_attr( Blocks::unique_name( __( 'Calendar view', 'datelark' ) ) ); ?>">
			<?php
			foreach ( $datelark_views as $datelark_view_key => $datelark_view_item ) {
				if ( in_array( $datelark_view_key, Month::VIEWS, true ) ) {
					// Built-in views change in place through the router.
					echo $datelark_view_link( $datelark_view_key, $datelark_view_item['url'], $datelark_view_item['label'], $datelark_view_key === $datelark_view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					// Views added by add-ons load their own page.
					echo '<a class="datelark-month__view-link is-' . esc_attr( $datelark_view_key ) . '" href="' . esc_url( $datelark_view_item['url'] ) . '" rel="nofollow">' . esc_html( $datelark_view_item['label'] ) . '</a>';
				}
			}
			?>
		</nav>
		<?php endif; ?>
	</div>
	<?php
	// Outside the router region, so focus stays in the field.
	$datelark_search_form = Search::shows_form( $attributes, 'datelark/month-calendar' ) ? Search::form( $datelark_term, __( 'Search the calendar', 'datelark' ) ) : '';
	if ( $datelark_goto ) {
		$datelark_search_form = '<div class="datelark-month__tools">' . $datelark_search_form . DateField::form( $datelark_goto['base'], $datelark_goto['arg'], $datelark_first_day, $datelark_last_day ) . '</div>';
	}
	echo $datelark_search_form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Search::form() and DateField::form().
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
