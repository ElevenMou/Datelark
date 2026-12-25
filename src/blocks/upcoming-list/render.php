<?php
/**
 * Front-end markup for the upcoming events list block.
 *
 * Pages work with plain links (no JavaScript): each list reads its own page
 * number from the address, named after its list ID, so two lists on one page
 * never move together.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Datelark
 */

use Datelark\Blocks;
use Datelark\Clock;
use Datelark\ContactPage;
use Datelark\Details;
use Datelark\Featured;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Repeats;
use Datelark\Search;
use Datelark\Subscribe;
use Datelark\SummaryView;
use Datelark\Templates;

defined( 'ABSPATH' ) || exit;

$datelark_count    = min( 50, max( 1, (int) ( $attributes['count'] ?? 5 ) ) );
$datelark_layout   = in_array( $attributes['layout'] ?? 'list', array( 'compact', 'summary' ), true ) ? $attributes['layout'] : 'list';
$datelark_full     = 'list' === $datelark_layout;
$datelark_show_img = $datelark_full && ! empty( $attributes['showImage'] );
$datelark_show_ven = $datelark_full && ( $attributes['showVenue'] ?? true );
$datelark_show_exc = $datelark_full && ! empty( $attributes['showExcerpt'] );
$datelark_show_day = $datelark_full && ! empty( $attributes['showDayNumbers'] );
$datelark_once     = ! empty( $attributes['repeatsOnce'] );
$datelark_page_var = Blocks::list_page_var( (string) ( $attributes['listId'] ?? '' ) );
$datelark_page     = Blocks::list_page( $datelark_page_var );
$datelark_now      = Clock::now();

// On the page of an event series, a venue or an organizer the block can list
// its events, with the past ones at their own address.
$datelark_series  = Blocks::category_ids( $attributes['eventSeries'] ?? array() );
$datelark_past    = false;
$datelark_page_of = empty( $attributes['followSeriesPage'] ) ? 0 : ContactPage::current();
if ( $datelark_page_of ) {
	if ( ! ContactPage::can_show( $datelark_page_of ) ) {
		return; // Behind a password.
	}
	$datelark_past = Templates::is_past_list();
}
if ( ! empty( $attributes['followSeriesPage'] ) && is_tax( PostTypes::EVENT_SERIES ) ) {
	$datelark_series = array( (int) get_queried_object_id() );
	$datelark_past   = Templates::is_past_list();
}

$datelark_term = empty( $attributes['showSearch'] ) ? '' : Search::term();

// Round "now" to the hour so the cached query is reused for a while. One row
// more than a page tells whether there is a next page.
$datelark_from  = $datelark_now->format( 'Y-m-d H:00:00' );
$datelark_to    = $datelark_now->modify( '+2 years' )->format( 'Y-m-d 00:00:00' );
$datelark_query = array(
	'categories'   => Blocks::category_ids( $attributes['categories'] ?? array() ),
	'event_series' => $datelark_series,
	'meta'         => empty( $attributes['onlyFeatured'] ) ? array() : Featured::query_meta(),
	'search'       => $datelark_term,
	'keyword'      => is_string( $attributes['keyword'] ?? null ) ? $attributes['keyword'] : '',
	'once'         => $datelark_once,
) + ContactPage::query( $datelark_page_of );
if ( $datelark_past ) {
	$datelark_query['ended_by'] = $datelark_from;

	$datelark_to   = $datelark_from;
	$datelark_from = '1000-01-01 00:00:00';
}
$datelark_rows     = Occurrences::between(
	$datelark_from,
	$datelark_to,
	$datelark_query + array(
		'limit'  => $datelark_count + 1,
		'offset' => ( $datelark_page - 1 ) * $datelark_count,
	)
);
$datelark_has_next = count( $datelark_rows ) > $datelark_count;
$datelark_rows     = array_slice( $datelark_rows, 0, $datelark_count );

// Load every event, venue and image of the page in a few queries.
Blocks::prime_list_caches( $datelark_rows, $datelark_show_img );
$datelark_ids = array_map( 'intval', array_column( $datelark_rows, 'event_id' ) );

// Under a heading for each month, or all together without one.
$datelark_today  = $datelark_past ? '' : wp_date( 'Y-m-d', $datelark_now->getTimestamp() ); // A date that is over is listed under its first day.
$datelark_months = $datelark_show_day ? SummaryView::months( $datelark_rows, $datelark_today ) : array( $datelark_rows );
if ( $datelark_past ) {
	$datelark_months = array_reverse( $datelark_months, true );
}

$datelark_wrapper = get_block_wrapper_attributes( array( 'class' => 'datelark-list is-layout-' . $datelark_layout ) );

// With a search box, the router swaps the events and page links in place.
$datelark_box    = Search::shows_form( $attributes, 'datelark/upcoming-list' );
$datelark_result = '' === $datelark_term ? '' : Search::list_text( Occurrences::count_between( $datelark_from, $datelark_to, $datelark_query ), $datelark_term );
if ( $datelark_box ) {
	$datelark_key = substr( $datelark_page_var, strlen( 'datelark_list_' ) );
	$datelark_key = '' !== $datelark_key ? $datelark_key : 'main';
	wp_interactivity_state( 'datelark/search', array( 'lists' => array( $datelark_key => $datelark_result ) ) );
}
?>
<div <?php echo $datelark_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $datelark_box ? ' data-wp-interactive="datelark/search"' : ''; ?>>
	<?php if ( $datelark_page_of ) : ?>
		<h2><?php echo esc_html( $datelark_past ? __( 'Past events', 'datelark' ) : __( 'Upcoming events', 'datelark' ) ); ?></h2>
	<?php endif; ?>
	<?php if ( $datelark_box ) : ?>
		<?php echo Search::form( $datelark_term, __( 'Search upcoming events', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Search::form(). ?>
		<p role="status" data-wp-text="<?php echo esc_attr( 'state.lists.' . $datelark_key ); ?>"><?php echo esc_html( $datelark_result ); ?></p>
		<?php // WordPress 6.9 swaps a region only when it has data-wp-interactive itself. ?>
		<div data-wp-interactive="datelark/search" data-wp-router-region="<?php echo esc_attr( 'datelark/list-' . $datelark_key ); ?>">
	<?php elseif ( '' !== $datelark_result ) : ?>
		<p><?php echo esc_html( $datelark_result ); ?></p>
	<?php endif; ?>
	<?php if ( ! $datelark_rows && '' !== $datelark_term ) : ?>
		<?php // The line above says that nothing matches. ?>
	<?php elseif ( ! $datelark_rows ) : ?>
		<p class="datelark-list__empty"><?php echo esc_html( $datelark_past ? __( 'No past events.', 'datelark' ) : __( 'No upcoming events.', 'datelark' ) ); ?></p>
	<?php elseif ( 'summary' === $datelark_layout ) : ?>
		<?php
		// Grouped under date headings, each event once on its first day; one
		// already under way is listed under today.
		$datelark_days_shown = SummaryView::group( $datelark_rows, $datelark_today );
		foreach ( $datelark_past ? array_reverse( $datelark_days_shown, true ) : $datelark_days_shown as $datelark_day => $datelark_entries ) :
			?>
			<h3 class="datelark-list__day"><?php echo esc_html( Blocks::format_local( $datelark_day . ' 00:00:00', (string) get_option( 'date_format' ) ) ); ?></h3>
			<ul class="datelark-list__summary">
				<?php
				foreach ( $datelark_entries as $datelark_entry ) {
					echo SummaryView::line( $datelark_entry ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SummaryView::line().
				}
				?>
			</ul>
		<?php endforeach; ?>
	<?php else : ?>
		<?php
		foreach ( $datelark_months as $datelark_month => $datelark_month_rows ) :
			if ( $datelark_show_day ) :
				?>
				<h2 class="datelark-list__day"><?php echo esc_html( Blocks::format_local( $datelark_month . '-01 00:00:00', _x( 'F Y', 'calendar month heading', 'datelark' ) ) ); ?></h2>
			<?php endif; ?>
			<ul class="datelark-list__items">
				<?php
				foreach ( $datelark_month_rows as $datelark_row ) :
					$datelark_id      = (int) $datelark_row->event_id;
					$datelark_all_day = (bool) (int) $datelark_row->all_day;
					$datelark_date    = Blocks::format_local( $datelark_row->start_local, (string) get_option( 'date_format' ) );
					$datelark_time    = $datelark_all_day
						? __( 'All day', 'datelark' )
						: Details::with_zone(
							Details::time_range( $datelark_row ),
							$datelark_id
						);
					$datelark_span    = Details::span( $datelark_row );
					$datelark_days    = $datelark_span['end_day'] > $datelark_span['start_day'];
					// An event behind a password shows its title and date only.
					$datelark_open  = ! post_password_required( $datelark_id );
					$datelark_link  = Permalinks::occurrence_url( $datelark_id, $datelark_row->start_local );
					$datelark_thumb = $datelark_show_img && $datelark_open ? (int) get_post_thumbnail_id( $datelark_id ) : 0;
					$datelark_star  = Featured::is( $datelark_id );
					$datelark_off   = 'cancelled' === get_post_meta( $datelark_id, '_datelark_status', true );
					$datelark_label = Details::status_label( $datelark_id );
					?>
					<li class="datelark-list__item<?php echo $datelark_show_day ? ' has-marker' : ''; ?><?php echo $datelark_thumb ? ' has-image' : ''; ?><?php echo $datelark_star ? ' is-featured' : ''; ?><?php echo $datelark_off ? ' is-cancelled' : ''; ?>">
						<?php
						if ( $datelark_show_day ) :
							$datelark_mark = SummaryView::listed_day( $datelark_row, $datelark_today ) . ' 00:00:00';
							// Hidden from screen readers, which get the full date right after it.
							?>
							<span class="datelark-list__marker" aria-hidden="true"><?php echo esc_html( Blocks::format_local( $datelark_mark, 'D' ) ); ?><b><?php echo esc_html( Blocks::format_local( $datelark_mark, 'j' ) ); ?></b></span>
						<?php endif; ?>
						<?php if ( $datelark_thumb ) : ?>
							<a class="datelark-list__image" href="<?php echo esc_url( $datelark_link ); ?>" tabindex="-1" aria-hidden="true">
								<?php echo wp_get_attachment_image( $datelark_thumb, 'medium', false, array( 'alt' => '' ) ); ?>
							</a>
						<?php endif; ?>
						<?php if ( $datelark_days ) : ?>
							<?php // Several days: the first and the last, each with its own time, as on the event's page. ?>
							<span class="datelark-list__when">
								<span class="datelark-list__date"><?php echo Details::when_items( $datelark_row, $datelark_id )[0][1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Details::when_items(). ?></span>
								<?php if ( $datelark_all_day ) : ?>
									<span class="datelark-list__time"><?php echo esc_html( $datelark_time ); ?></span>
								<?php endif; ?>
							</span>
						<?php else : ?>
						<time class="datelark-list__when" datetime="<?php echo esc_attr( str_replace( ' ', 'T', $datelark_row->start_local ) ); ?>">
							<span class="datelark-list__date"><?php echo esc_html( $datelark_date ); ?></span>
							<span class="datelark-list__time"><?php echo esc_html( $datelark_time ); ?></span>
						</time>
						<?php endif; ?>
						<a class="datelark-list__title" href="<?php echo esc_url( $datelark_link ); ?>">
							<?php if ( '' !== $datelark_label ) : ?>
								<span class="datelark-month__flag"><?php echo esc_html( $datelark_label ); ?></span>
							<?php endif; ?>
							<span class="datelark-list__name"><?php echo esc_html( get_the_title( $datelark_id ) ); ?></span>
						</a>
						<?php
						if ( $datelark_star ) {
							echo Featured::label_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Featured::label_html().
						}
						?>
						<?php
						$datelark_repeat = $datelark_once && $datelark_open ? Repeats::text( $datelark_id, $datelark_ids ) : '';
						if ( '' !== $datelark_repeat ) :
							?>
							<span class="datelark-list__repeat"><?php echo esc_html( $datelark_repeat ); ?></span>
						<?php endif; ?>
						<?php
						$datelark_venue_id = (int) get_post_meta( $datelark_id, '_datelark_venue_id', true );
						if ( $datelark_show_ven && $datelark_open && $datelark_venue_id && 'publish' === get_post_status( $datelark_venue_id ) ) :
							?>
							<span class="datelark-list__venue"><?php echo esc_html( get_the_title( $datelark_venue_id ) ); ?></span>
						<?php endif; ?>
						<?php
						if ( $datelark_show_exc && $datelark_open ) :
							// Without an excerpt typed by hand, the start of the description.
							$datelark_text = wpautop( has_excerpt( $datelark_id ) ? get_the_excerpt( $datelark_id ) : esc_html( Details::opening_text( $datelark_id ) ) );
							if ( '' !== $datelark_text ) :
								?>
							<div class="datelark-list__excerpt"><?php echo wp_kses_post( $datelark_text ); ?></div>
							<?php endif; ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>
	<?php endif; ?>

	<?php if ( $datelark_page > 1 || $datelark_has_next ) : ?>
		<nav class="datelark-list__pages" aria-label="<?php echo esc_attr( Blocks::unique_name( __( 'More events', 'datelark' ) ) ); ?>">
			<?php if ( $datelark_page > 1 ) : ?>
				<a class="datelark-list__prev" rel="nofollow" href="<?php echo esc_url( 2 === $datelark_page ? remove_query_arg( $datelark_page_var ) : add_query_arg( $datelark_page_var, $datelark_page - 1 ) ); ?>"><?php echo esc_html( $datelark_past ? __( 'Later events', 'datelark' ) : __( 'Sooner events', 'datelark' ) ); ?></a>
			<?php endif; ?>
			<?php if ( $datelark_has_next && $datelark_page < Blocks::MAX_LIST_PAGES ) : ?>
				<a class="datelark-list__next" rel="nofollow" href="<?php echo esc_url( add_query_arg( $datelark_page_var, $datelark_page + 1 ) ); ?>"><?php echo esc_html( $datelark_past ? __( 'Earlier events', 'datelark' ) : __( 'Later events', 'datelark' ) ); ?></a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>
	<?php echo $datelark_box ? '</div>' : ''; ?>

	<?php
	$datelark_all = ! empty( $attributes['showAllLink'] ) ? get_post_type_archive_link( PostTypes::EVENT ) : '';
	if ( is_string( $datelark_all ) && '' !== $datelark_all ) :
		?>
		<p class="datelark-list__all"><a href="<?php echo esc_url( $datelark_all ); ?>"><?php esc_html_e( 'See all events', 'datelark' ); ?></a></p>
	<?php endif; ?>

	<?php
	// Venues and organizers have no feed of their own.
	if ( ! $datelark_page_of && ( $attributes['showSubscribe'] ?? true ) ) {
		echo Subscribe::html( Blocks::category_ids( $attributes['categories'] ?? array() ), $datelark_series ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Subscribe::html().
	}
	?>
</div>
