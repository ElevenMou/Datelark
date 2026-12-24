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

use Datelark\Bindings;
use Datelark\Details;
use Datelark\PostTypes;

defined( 'ABSPATH' ) || exit;

$datelark_id = (int) ( $block->context['postId'] ?? 0 );
if ( ! $datelark_id ) {
	$datelark_id = (int) get_the_ID();
}
// Editor preview of a template (the editor asks with datelark_preview): show
// the newest event, as the bound blocks do. Nowhere else.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag.
if ( ( ! $datelark_id || PostTypes::EVENT !== get_post_type( $datelark_id ) ) && ( wp_is_serving_rest_request() || did_action( 'rest_api_init' ) ) && ! empty( $_GET['datelark_preview'] ) && current_user_can( 'edit_posts' ) ) {
	$datelark_id = Bindings::sample_event_id();
}
if ( ! $datelark_id || PostTypes::EVENT !== get_post_type( $datelark_id ) ) {
	return;
}

$datelark_compact = 'compact' === ( $attributes['layout'] ?? 'full' );
$datelark_hide    = array_keys(
	array_filter(
		array(
			'directions' => empty( $attributes['showDirections'] ),
			'map'        => empty( $attributes['showMap'] ),
			'phone'      => empty( $attributes['showVenuePhone'] ),
			'website'    => empty( $attributes['showVenueWebsite'] ),
		)
	)
);
$datelark_html    = Details::html( $datelark_id, $datelark_compact, ! empty( $attributes['showCalendarLinks'] ), $datelark_hide, ! empty( $attributes['showRepeat'] ), ! empty( $attributes['showCategories'] ) );
if ( '' === $datelark_html ) {
	return;
}

$datelark_wrapper = get_block_wrapper_attributes( array( 'class' => 'datelark-details' . ( $datelark_compact ? ' is-compact' : '' ) ) );
?>
<div <?php echo $datelark_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php echo $datelark_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in Details::html(). ?>
</div>
