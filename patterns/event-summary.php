<?php
/**
 * Pattern: the date, place and price of an event with "Add to calendar"
 * buttons, for the top of an event's own content.
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"metadata":{"name":"<?php echo Datelark\Patterns::json_text( __( 'Event summary', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"},"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
	<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"datelark/event","args":{"field":"datetime"}}},"name":"<?php echo Datelark\Patterns::json_text( __( 'Event Date and Time', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"}} -->
	<p></p>
	<!-- /wp:paragraph -->

	<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"datelark/event","args":{"field":"venue"}}},"name":"<?php echo Datelark\Patterns::json_text( __( 'Event Venue', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"}} -->
	<p></p>
	<!-- /wp:paragraph -->

	<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"datelark/event","args":{"field":"cost"}}},"name":"<?php echo Datelark\Patterns::json_text( __( 'Event Cost', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"}} -->
	<p></p>
	<!-- /wp:paragraph -->

	<!-- wp:buttons {"metadata":{"name":"<?php echo Datelark\Patterns::json_text( __( 'Add to calendar', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"}} -->
	<div class="wp-block-buttons">
		<!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"google"}}}},"rel":"nofollow"} -->
		<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" rel="nofollow"><?php echo esc_html__( 'Google Calendar', 'datelark' ); ?></a></div>
		<!-- /wp:button -->

		<!-- wp:button {"metadata":{"bindings":{"url":{"source":"datelark/event","args":{"field":"ics"}}}},"rel":"nofollow","className":"is-style-outline"} -->
		<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" rel="nofollow"><?php echo esc_html__( 'Download .ics', 'datelark' ); ?></a></div>
		<!-- /wp:button -->
	</div>
	<!-- /wp:buttons -->
</div>
<!-- /wp:group -->
