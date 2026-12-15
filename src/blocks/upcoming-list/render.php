<?php
/**
 * Front-end markup for the upcoming events list block.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Datelark
 */

use Datelark\Blocks;
use Datelark\Meta;
use Datelark\Occurrences;
use Datelark\Permalinks;

defined( 'ABSPATH' ) || exit;

$datelark_count  = min( 50, max( 1, (int) ( $attributes['count'] ?? 5 ) ) );
$datelark_layout = 'compact' === ( $attributes['layout'] ?? 'list' ) ? 'compact' : 'list';
$datelark_utc    = new DateTimeZone( 'UTC' );
$datelark_now    = new DateTimeImmutable( 'now', $datelark_utc );

// Round "now" to the hour so the cached query is reused for a while.
$datelark_rows = Occurrences::between(
	$datelark_now->format( 'Y-m-d H:00:00' ),
	$datelark_now->modify( '+2 years' )->format( 'Y-m-d 00:00:00' ),
	array(
		'categories' => Blocks::category_ids( $attributes['categories'] ?? array() ),
		'limit'      => $datelark_count,
	)
);

$datelark_wrapper = get_block_wrapper_attributes( array( 'class' => 'datelark-list is-layout-' . $datelark_layout ) );
?>
<div <?php echo $datelark_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( ! $datelark_rows ) : ?>
		<p class="datelark-list__empty"><?php esc_html_e( 'No upcoming events.', 'datelark' ); ?></p>
	<?php else : ?>
		<ul class="datelark-list__items">
			<?php
			foreach ( $datelark_rows as $datelark_row ) :
				$datelark_id      = (int) $datelark_row->event_id;
				$datelark_all_day = (bool) get_post_meta( $datelark_id, '_datelark_all_day', true );
				$datelark_date    = Blocks::format_local( $datelark_row->start_local, (string) get_option( 'date_format' ) );
				$datelark_time    = $datelark_all_day
					? __( 'All day', 'datelark' )
					: Blocks::format_local( $datelark_row->start_local ) . ' – ' . Blocks::format_local( $datelark_row->end_local );
				?>
				<li class="datelark-list__item">
					<time class="datelark-list__when" datetime="<?php echo esc_attr( str_replace( ' ', 'T', $datelark_row->start_local ) ); ?>">
						<span class="datelark-list__date"><?php echo esc_html( $datelark_date ); ?></span>
						<span class="datelark-list__time"><?php echo esc_html( $datelark_time ); ?></span>
					</time>
					<a class="datelark-list__title" href="<?php echo esc_url( Permalinks::occurrence_url( $datelark_id, $datelark_row->start_local ) ); ?>">
						<?php echo esc_html( get_the_title( $datelark_id ) ); ?>
					</a>
					<?php
					$datelark_venue_id = (int) get_post_meta( $datelark_id, '_datelark_venue_id', true );
					if ( $datelark_venue_id && 'compact' !== $datelark_layout ) :
						?>
						<span class="datelark-list__venue"><?php echo esc_html( get_the_title( $datelark_venue_id ) ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $attributes['showExcerpt'] ) && 'compact' !== $datelark_layout && has_excerpt( $datelark_id ) ) : ?>
						<div class="datelark-list__excerpt"><?php echo wp_kses_post( wpautop( get_the_excerpt( $datelark_id ) ) ); ?></div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
