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
use Datelark\Meta;
use Datelark\Month;
use Datelark\MonthView;
use Datelark\Occurrences;
use Datelark\Subscribe;

defined( 'ABSPATH' ) || exit;

$datelark_id         = Month::calendar_id( $attributes['calendarId'] ?? '' );
$datelark_tz         = wp_timezone();
$datelark_utc        = new DateTimeZone( 'UTC' );
$datelark_month      = Month::requested_month( $datelark_id, $datelark_tz );
$datelark_this_month = Month::this_month( $datelark_tz );
$datelark_default    = 'list' === ( $attributes['defaultView'] ?? 'month' ) ? 'list' : 'month';
$datelark_view       = Month::requested_view( $datelark_id, $datelark_default );
$datelark_week_start = Month::week_start( $attributes['startOfWeek'] ?? -1 );
$datelark_max        = min( 10, max( 1, (int) ( $attributes['maxPerDay'] ?? 3 ) ) );
$datelark_cats       = Blocks::category_ids( $attributes['categories'] ?? array() );
$datelark_show_past  = (bool) ( $attributes['showPast'] ?? true );
$datelark_colors     = (bool) ( $attributes['showColors'] ?? true );

// Only months from the first to the last with events are shown, so odd
// addresses cannot fill the cache with empty months.
[ $datelark_min, $datelark_max_month ] = Month::allowed( $datelark_this_month );
$datelark_month                        = Month::clamp( $datelark_month, $datelark_min, $datelark_max_month );
$datelark_grid                         = Month::grid( $datelark_month, $datelark_week_start );
$datelark_title                        = (string) wp_date( _x( 'F Y', 'calendar month heading', 'datelark' ), $datelark_month->getTimestamp(), $datelark_tz );

// Addresses keep the page's other arguments and drop this calendar's own.
$datelark_month_arg = Month::month_arg( $datelark_id );
$datelark_view_arg  = Month::view_arg( $datelark_id );
$datelark_base      = remove_query_arg( array_unique( array( $datelark_month_arg, $datelark_view_arg, Month::MONTH_ARG, Month::VIEW_ARG ) ) );
$datelark_url       = static function ( DateTimeImmutable $month, string $view ) use ( $datelark_base, $datelark_month_arg, $datelark_view_arg, $datelark_this_month, $datelark_default ): string {
	$args = array(
		$datelark_month_arg => $month->format( 'Y-m' ) === $datelark_this_month->format( 'Y-m' ) ? false : $month->format( 'Y-m' ),
		$datelark_view_arg  => $view === $datelark_default ? false : $view,
	);
	return add_query_arg( array_filter( $args ), $datelark_base );
};

// Previous and next stop at the first and last month with events.
$datelark_prev_month = $datelark_month->modify( '-1 month' );
$datelark_next_month = $datelark_month->modify( '+1 month' );
$datelark_prev       = $datelark_prev_month->format( 'Y-m' ) >= $datelark_min ? $datelark_url( $datelark_prev_month, $datelark_view ) : null;
$datelark_next       = $datelark_next_month->format( 'Y-m' ) <= $datelark_max_month ? $datelark_url( $datelark_next_month, $datelark_view ) : null;
$datelark_month_name = static fn( DateTimeImmutable $month ): string => (string) wp_date( _x( 'F Y', 'calendar month heading', 'datelark' ), $month->getTimestamp(), $datelark_tz );

$datelark_today = Clock::now()->setTimezone( $datelark_tz )->format( 'Y-m-d' );
$datelark_list  = $datelark_url( $datelark_month, 'list' );

$datelark_inner = Month::cached(
	array(
		'id'     => $datelark_id,
		'month'  => $datelark_month->format( 'Y-m' ),
		'view'   => $datelark_view,
		'week'   => $datelark_week_start,
		'max'    => $datelark_max,
		'cats'   => $datelark_cats,
		'past'   => $datelark_show_past ? 1 : Clock::now()->format( 'Y-m-d H' ),
		'colors' => $datelark_colors,
		'today'  => $datelark_today,
		'title'  => $datelark_title,
	),
	static function () use ( $datelark_grid, $datelark_month, $datelark_utc, $datelark_cats, $datelark_show_past, $datelark_max, $datelark_colors, $datelark_today, $datelark_id, $datelark_title, $datelark_view ): string {
		$rows = Occurrences::between(
			$datelark_grid['start']->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ),
			$datelark_grid['end']->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ),
			array( 'categories' => $datelark_cats )
		);
		if ( ! $datelark_show_past ) {
			$now  = Clock::now()->format( Meta::DATETIME_FORMAT );
			$rows = array_values( array_filter( $rows, static fn( $row ) => $row->end_utc >= $now ) );
		}
		MonthView::prime( $rows );

		$view = new MonthView(
			array(
				'month'    => $datelark_month,
				'start'    => $datelark_grid['start'],
				'end'      => $datelark_grid['end'],
				'days'     => Month::place( $rows, $datelark_grid['start']->format( 'Y-m-d' ), $datelark_grid['end']->format( 'Y-m-d' ) ),
				'today'    => $datelark_today,
				'max'      => $datelark_max,
				'colors'   => $datelark_colors,
				'list_url' => MonthView::LIST_URL_TOKEN,
				'id'       => $datelark_id,
				'title'    => $datelark_title,
			)
		);

		// The month view also carries the list, which takes over on narrow screens.
		return 'list' === $datelark_view ? $view->agenda() : $view->grid() . $view->agenda();
	}
);
// The cached markup holds a stand-in for the list address, which depends on
// the page's own address and is filled in on every render.
$datelark_inner = str_replace( esc_url( MonthView::LIST_URL_TOKEN ), esc_url( $datelark_list ), $datelark_inner );

$datelark_key = '' !== $datelark_id ? $datelark_id : 'main';
if ( 'list' === $datelark_view ) {
	/* translators: %s: a month and year, such as "February 2027". */
	$datelark_announce = sprintf( __( 'Now showing %s as a list', 'datelark' ), $datelark_title );
} else {
	/* translators: %s: a month and year, such as "February 2027". */
	$datelark_announce = sprintf( __( 'Now showing %s', 'datelark' ), $datelark_title );
}

$datelark_calendar = array(
	'title'     => $datelark_title,
	'announce'  => $datelark_announce,
	'prev'      => $datelark_prev,
	'next'      => $datelark_next,
	/* translators: %s: a month and year, such as "January 2027". */
	'prevLabel' => sprintf( __( 'Previous month, %s', 'datelark' ), $datelark_month_name( $datelark_prev_month ) ),
	/* translators: %s: a month and year, such as "March 2027". */
	'nextLabel' => sprintf( __( 'Next month, %s', 'datelark' ), $datelark_month_name( $datelark_next_month ) ),
	'monthUrl'  => $datelark_url( $datelark_month, 'month' ),
	'listUrl'   => $datelark_list,
	'view'      => $datelark_view,
	'isList'    => 'list' === $datelark_view,
	'isMonth'   => 'list' !== $datelark_view,
	// null removes the attribute; "true" marks a button that goes nowhere.
	'prevOff'   => null === $datelark_prev ? 'true' : null,
	'nextOff'   => null === $datelark_next ? 'true' : null,
	'monthNow'  => 'list' === $datelark_view ? null : 'page',
	'listNow'   => 'list' === $datelark_view ? 'page' : null,
);
wp_interactivity_state( 'datelark/month', array( 'calendars' => array( $datelark_key => $datelark_calendar ) ) );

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
	$arrow  = 'prev' === $which ? '&lsaquo;' : '&rsaquo;';
	return '<a ' . $attrs . '><span class="datelark-month__arrow" aria-hidden="true">' . $arrow . '</span>'
		. '<span class="datelark-sr" data-wp-text="' . $datelark_path . $which . 'Label">' . esc_html( $label ) . '</span></a>';
};

$datelark_views = Month::views(
	array(
		'month' => array(
			'label' => __( 'Month', 'datelark' ),
			'url'   => $datelark_calendar['monthUrl'],
		),
		'list'  => array(
			'label' => __( 'List', 'datelark' ),
			'url'   => $datelark_list,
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
>
	<div class="datelark-month__header">
		<?php echo $datelark_nav( 'prev', $datelark_prev, $datelark_calendar['prevLabel'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<h2 class="datelark-month__title" data-wp-text="<?php echo esc_attr( $datelark_path . 'title' ); ?>"><?php echo esc_html( $datelark_title ); ?></h2>
		<?php echo $datelark_nav( 'next', $datelark_next, $datelark_calendar['nextLabel'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<nav class="datelark-month__views" aria-label="<?php esc_attr_e( 'Calendar view', 'datelark' ); ?>">
			<?php
			foreach ( $datelark_views as $datelark_view_key => $datelark_view_item ) {
				if ( 'month' === $datelark_view_key || 'list' === $datelark_view_key ) {
					// Month and list change in place through the router.
					echo $datelark_view_link( $datelark_view_key, $datelark_view_item['url'], $datelark_view_item['label'], $datelark_view_key === $datelark_view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					// Views added by add-ons load their own page.
					echo '<a class="datelark-month__view-link is-' . esc_attr( $datelark_view_key ) . '" href="' . esc_url( $datelark_view_item['url'] ) . '" rel="nofollow">' . esc_html( $datelark_view_item['label'] ) . '</a>';
				}
			}
			?>
		</nav>
	</div>
	<p class="datelark-sr" role="status" data-wp-text="context.announcement"></p>
	<div
		class="datelark-month__body"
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
