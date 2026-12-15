<?php
/**
 * Front-end markup for the month calendar block.
 *
 * Month navigation uses a ?datelark_month=YYYY-MM link, so it works with no
 * JavaScript. Loading months through the REST API without a reload comes later.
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

$datelark_tz  = wp_timezone();
$datelark_utc = new DateTimeZone( 'UTC' );

// Which month to show.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
$datelark_requested = isset( $_GET['datelark_month'] ) ? sanitize_text_field( wp_unslash( $_GET['datelark_month'] ) ) : '';
$datelark_month     = DateTimeImmutable::createFromFormat( '!Y-m', $datelark_requested, $datelark_tz );
if ( ! $datelark_month || $datelark_month->format( 'Y-m' ) !== $datelark_requested ) {
	$datelark_month = ( new DateTimeImmutable( 'now', $datelark_tz ) )->modify( 'first day of this month' )->setTime( 0, 0 );
}

// Grid bounds: whole weeks covering the month.
$datelark_week_start = (int) ( $attributes['startOfWeek'] ?? -1 );
if ( $datelark_week_start < 0 || $datelark_week_start > 6 ) {
	$datelark_week_start = (int) get_option( 'start_of_week', 1 );
}
$datelark_lead       = ( (int) $datelark_month->format( 'w' ) - $datelark_week_start + 7 ) % 7;
$datelark_grid_start = $datelark_month->modify( "-{$datelark_lead} days" );
$datelark_month_end  = $datelark_month->modify( 'first day of next month' );
$datelark_trail      = ( 7 - ( ( $datelark_lead + (int) $datelark_month->format( 't' ) ) % 7 ) ) % 7;
$datelark_grid_end   = $datelark_month_end->modify( "+{$datelark_trail} days" );

$datelark_rows = Occurrences::between(
	$datelark_grid_start->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ),
	$datelark_grid_end->setTimezone( $datelark_utc )->format( Meta::DATETIME_FORMAT ),
	array( 'categories' => Blocks::category_ids( $attributes['categories'] ?? array() ) )
);

// Group by local start date. Multi-day events show on their first day for now.
$datelark_by_day = array();
foreach ( $datelark_rows as $datelark_row ) {
	$datelark_by_day[ substr( $datelark_row->start_local, 0, 10 ) ][] = $datelark_row;
}

$datelark_max_per_day = max( 1, (int) ( $attributes['maxPerDay'] ?? 3 ) );
$datelark_today       = ( new DateTimeImmutable( 'now', $datelark_tz ) )->format( 'Y-m-d' );
$datelark_prev        = add_query_arg( 'datelark_month', $datelark_month->modify( '-1 month' )->format( 'Y-m' ) );
$datelark_next        = add_query_arg( 'datelark_month', $datelark_month->modify( '+1 month' )->format( 'Y-m' ) );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'datelark-month' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="datelark-month__header">
		<a class="datelark-month__nav" href="<?php echo esc_url( $datelark_prev ); ?>" rel="nofollow">
			<span aria-hidden="true">&larr;</span>
			<span class="screen-reader-text"><?php esc_html_e( 'Previous month', 'datelark' ); ?></span>
		</a>
		<h2 class="datelark-month__title"><?php echo esc_html( wp_date( 'F Y', $datelark_month->getTimestamp(), $datelark_tz ) ); ?></h2>
		<a class="datelark-month__nav" href="<?php echo esc_url( $datelark_next ); ?>" rel="nofollow">
			<span aria-hidden="true">&rarr;</span>
			<span class="screen-reader-text"><?php esc_html_e( 'Next month', 'datelark' ); ?></span>
		</a>
	</div>

	<table class="datelark-month__grid">
		<thead>
			<tr>
				<?php
				for ( $datelark_i = 0; $datelark_i < 7; $datelark_i++ ) {
					$datelark_day_head = $datelark_grid_start->modify( "+{$datelark_i} days" );
					printf(
						'<th scope="col"><abbr title="%1$s">%2$s</abbr></th>',
						esc_attr( wp_date( 'l', $datelark_day_head->getTimestamp(), $datelark_tz ) ),
						esc_html( wp_date( 'D', $datelark_day_head->getTimestamp(), $datelark_tz ) )
					);
				}
				?>
			</tr>
		</thead>
		<tbody>
			<?php
			$datelark_day = $datelark_grid_start;
			while ( $datelark_day < $datelark_grid_end ) :
				?>
				<tr>
					<?php
					for ( $datelark_i = 0; $datelark_i < 7; $datelark_i++ ) :
						$datelark_key     = $datelark_day->format( 'Y-m-d' );
						$datelark_classes = array( 'datelark-month__day' );
						if ( $datelark_day->format( 'm' ) !== $datelark_month->format( 'm' ) ) {
							$datelark_classes[] = 'is-other-month';
						}
						if ( $datelark_key === $datelark_today ) {
							$datelark_classes[] = 'is-today';
						}
						$datelark_events = $datelark_by_day[ $datelark_key ] ?? array();
						?>
						<td class="<?php echo esc_attr( implode( ' ', $datelark_classes ) ); ?>">
							<span class="datelark-month__date"><?php echo esc_html( $datelark_day->format( 'j' ) ); ?></span>
							<?php if ( $datelark_events ) : ?>
								<ul class="datelark-month__events">
									<?php foreach ( array_slice( $datelark_events, 0, $datelark_max_per_day ) as $datelark_event ) : ?>
										<li>
											<a href="<?php echo esc_url( Permalinks::occurrence_url( (int) $datelark_event->event_id, $datelark_event->start_local ) ); ?>">
												<?php if ( ! get_post_meta( (int) $datelark_event->event_id, '_datelark_all_day', true ) ) : ?>
													<time datetime="<?php echo esc_attr( str_replace( ' ', 'T', $datelark_event->start_local ) ); ?>"><?php echo esc_html( Blocks::format_local( $datelark_event->start_local ) ); ?></time>
												<?php endif; ?>
												<?php echo esc_html( get_the_title( (int) $datelark_event->event_id ) ); ?>
											</a>
										</li>
									<?php endforeach; ?>
								</ul>
								<?php if ( count( $datelark_events ) > $datelark_max_per_day ) : ?>
									<span class="datelark-month__more">
										<?php
										/* translators: %d: number of hidden events. */
										echo esc_html( sprintf( __( '+%d more', 'datelark' ), count( $datelark_events ) - $datelark_max_per_day ) );
										?>
									</span>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<?php
						$datelark_day = $datelark_day->modify( '+1 day' );
					endfor;
					?>
				</tr>
			<?php endwhile; ?>
		</tbody>
	</table>
</div>
