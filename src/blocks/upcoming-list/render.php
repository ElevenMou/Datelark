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
use Datelark\Featured;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Subscribe;
use Datelark\SummaryView;

defined( 'ABSPATH' ) || exit;

$datelark_count    = min( 50, max( 1, (int) ( $attributes['count'] ?? 5 ) ) );
$datelark_layout   = in_array( $attributes['layout'] ?? 'list', array( 'compact', 'summary' ), true ) ? $attributes['layout'] : 'list';
$datelark_full     = 'list' === $datelark_layout;
$datelark_show_img = $datelark_full && ! empty( $attributes['showImage'] );
$datelark_show_ven = $datelark_full && ( $attributes['showVenue'] ?? true );
$datelark_show_exc = $datelark_full && ! empty( $attributes['showExcerpt'] );
$datelark_page_var = Blocks::list_page_var( (string) ( $attributes['listId'] ?? '' ) );
$datelark_page     = Blocks::list_page( $datelark_page_var );
$datelark_utc      = new DateTimeZone( 'UTC' );
$datelark_now      = new DateTimeImmutable( 'now', $datelark_utc );

// Round "now" to the hour so the cached query is reused for a while. One row
// more than a page tells whether there is a next page.
$datelark_rows     = Occurrences::between(
	$datelark_now->format( 'Y-m-d H:00:00' ),
	$datelark_now->modify( '+2 years' )->format( 'Y-m-d 00:00:00' ),
	array(
		'categories' => Blocks::category_ids( $attributes['categories'] ?? array() ),
		'meta'       => empty( $attributes['onlyFeatured'] ) ? array() : Featured::query_meta(),
		'limit'      => $datelark_count + 1,
		'offset'     => ( $datelark_page - 1 ) * $datelark_count,
	)
);
$datelark_has_next = count( $datelark_rows ) > $datelark_count;
$datelark_rows     = array_slice( $datelark_rows, 0, $datelark_count );

// Load every event, venue and image of the page in a few queries.
Blocks::prime_list_caches( $datelark_rows, $datelark_show_img );

$datelark_wrapper = get_block_wrapper_attributes( array( 'class' => 'datelark-list is-layout-' . $datelark_layout ) );
?>
<div <?php echo $datelark_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( ! $datelark_rows ) : ?>
		<p class="datelark-list__empty"><?php esc_html_e( 'No upcoming events.', 'datelark' ); ?></p>
	<?php elseif ( 'summary' === $datelark_layout ) : ?>
		<?php
		// Grouped under date headings, each event once on its first day; one
		// already under way is listed under today.
		foreach ( SummaryView::group( $datelark_rows, wp_date( 'Y-m-d' ) ) as $datelark_day => $datelark_entries ) :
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
		<ul class="datelark-list__items">
			<?php
			foreach ( $datelark_rows as $datelark_row ) :
				$datelark_id      = (int) $datelark_row->event_id;
				$datelark_all_day = (bool) (int) $datelark_row->all_day;
				$datelark_date    = Blocks::format_local( $datelark_row->start_local, (string) get_option( 'date_format' ) );
				$datelark_time    = $datelark_all_day
					? __( 'All day', 'datelark' )
					: sprintf(
						/* translators: 1: start time, 2: end time. */
						__( '%1$s – %2$s', 'datelark' ),
						Blocks::format_local( $datelark_row->start_local ),
						Blocks::format_local( $datelark_row->end_local )
					);
				// An event behind a password shows its title and date only.
				$datelark_open  = ! post_password_required( $datelark_id );
				$datelark_link  = Permalinks::occurrence_url( $datelark_id, $datelark_row->start_local );
				$datelark_thumb = $datelark_show_img && $datelark_open ? (int) get_post_thumbnail_id( $datelark_id ) : 0;
				$datelark_star  = Featured::is( $datelark_id );
				$datelark_off   = 'cancelled' === get_post_meta( $datelark_id, '_datelark_status', true );
				?>
				<li class="datelark-list__item<?php echo $datelark_thumb ? ' has-image' : ''; ?><?php echo $datelark_star ? ' is-featured' : ''; ?><?php echo $datelark_off ? ' is-cancelled' : ''; ?>">
					<?php if ( $datelark_thumb ) : ?>
						<a class="datelark-list__image" href="<?php echo esc_url( $datelark_link ); ?>" tabindex="-1" aria-hidden="true">
							<?php echo wp_get_attachment_image( $datelark_thumb, 'medium', false, array( 'alt' => '' ) ); ?>
						</a>
					<?php endif; ?>
					<time class="datelark-list__when" datetime="<?php echo esc_attr( str_replace( ' ', 'T', $datelark_row->start_local ) ); ?>">
						<span class="datelark-list__date"><?php echo esc_html( $datelark_date ); ?></span>
						<span class="datelark-list__time"><?php echo esc_html( $datelark_time ); ?></span>
					</time>
					<a class="datelark-list__title" href="<?php echo esc_url( $datelark_link ); ?>">
						<?php if ( $datelark_off ) : ?>
							<span class="datelark-month__flag"><?php esc_html_e( 'Cancelled', 'datelark' ); ?></span>
						<?php endif; ?>
						<span class="datelark-list__name"><?php echo esc_html( get_the_title( $datelark_id ) ); ?></span>
					</a>
					<?php
					if ( $datelark_star ) {
						echo Featured::label_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Featured::label_html().
					}
					?>
					<?php
					$datelark_venue_id = (int) get_post_meta( $datelark_id, '_datelark_venue_id', true );
					if ( $datelark_show_ven && $datelark_open && $datelark_venue_id && 'publish' === get_post_status( $datelark_venue_id ) ) :
						?>
						<span class="datelark-list__venue"><?php echo esc_html( get_the_title( $datelark_venue_id ) ); ?></span>
					<?php endif; ?>
					<?php if ( $datelark_show_exc && $datelark_open && has_excerpt( $datelark_id ) ) : ?>
						<div class="datelark-list__excerpt"><?php echo wp_kses_post( wpautop( get_the_excerpt( $datelark_id ) ) ); ?></div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $datelark_page > 1 || $datelark_has_next ) : ?>
		<nav class="datelark-list__pages" aria-label="<?php esc_attr_e( 'More events', 'datelark' ); ?>">
			<?php if ( $datelark_page > 1 ) : ?>
				<a class="datelark-list__prev" rel="nofollow" href="<?php echo esc_url( 2 === $datelark_page ? remove_query_arg( $datelark_page_var ) : add_query_arg( $datelark_page_var, $datelark_page - 1 ) ); ?>"><?php esc_html_e( 'Sooner events', 'datelark' ); ?></a>
			<?php endif; ?>
			<?php if ( $datelark_has_next && $datelark_page < Blocks::MAX_LIST_PAGES ) : ?>
				<a class="datelark-list__next" rel="nofollow" href="<?php echo esc_url( add_query_arg( $datelark_page_var, $datelark_page + 1 ) ); ?>"><?php esc_html_e( 'Later events', 'datelark' ); ?></a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

	<?php
	$datelark_all = ! empty( $attributes['showAllLink'] ) ? get_post_type_archive_link( PostTypes::EVENT ) : '';
	if ( is_string( $datelark_all ) && '' !== $datelark_all ) :
		?>
		<p class="datelark-list__all"><a href="<?php echo esc_url( $datelark_all ); ?>"><?php esc_html_e( 'See all events', 'datelark' ); ?></a></p>
	<?php endif; ?>

	<?php
	if ( $attributes['showSubscribe'] ?? true ) {
		echo Subscribe::html( Blocks::category_ids( $attributes['categories'] ?? array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Subscribe::html().
	}
	?>
</div>
