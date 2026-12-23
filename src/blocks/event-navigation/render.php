<?php
/**
 * Front-end markup for the event navigation block: links to the events before
 * and after the date being viewed. Nothing outside an event.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Datelark
 */

use Datelark\EventNavigation;

defined( 'ABSPATH' ) || exit;

$datelark_id    = (int) ( $block->context['postId'] ?? 0 );
$datelark_links = EventNavigation::links_html( $datelark_id ? $datelark_id : (int) get_the_ID() );
if ( '' === $datelark_links ) {
	return;
}
?>
<nav <?php echo get_block_wrapper_attributes( EventNavigation::nav_attributes() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WordPress. ?>>
	<?php echo $datelark_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in EventNavigation. ?>
</nav>
