<?php
/**
 * Front-end markup for the event details block.
 *
 * On a date page (/events/yoga/2027-03-14/) it shows that date for the event
 * being viewed; elsewhere, and for other events in a loop, the next date.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Datelark
 */

use Datelark\Details;
use Datelark\PostTypes;

defined( 'ABSPATH' ) || exit;

$datelark_id = (int) ( $block->context['postId'] ?? 0 );
if ( ! $datelark_id ) {
	$datelark_id = (int) get_the_ID();
}
if ( ! $datelark_id || PostTypes::EVENT !== get_post_type( $datelark_id ) ) {
	return;
}

$datelark_compact = 'compact' === ( $attributes['layout'] ?? 'full' );
$datelark_html    = Details::html( $datelark_id, $datelark_compact );
if ( '' === $datelark_html ) {
	return;
}

$datelark_wrapper = get_block_wrapper_attributes( array( 'class' => 'datelark-details' . ( $datelark_compact ? ' is-compact' : '' ) ) );
?>
<div <?php echo $datelark_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo $datelark_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in Details::html(). ?>
</div>
