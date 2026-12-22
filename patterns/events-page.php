<?php
/**
 * Pattern: an events page with an introduction and the upcoming events list.
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"metadata":{"name":"<?php echo Datelark\Patterns::json_text( __( 'Events', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"},"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
	<!-- wp:paragraph -->
	<p><?php echo esc_html__( 'Here is what is coming up. Pick an event to see the details and add it to your calendar.', 'datelark' ); ?></p>
	<!-- /wp:paragraph -->

	<!-- wp:datelark/upcoming-list {"count":10,"showImage":true,"showAllLink":true,"showSearch":true} /-->
</div>
<!-- /wp:group -->
