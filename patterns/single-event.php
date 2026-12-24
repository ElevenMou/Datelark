<?php
/**
 * Pattern: a whole single event page, without header and footer. Used by the
 * Single event template; offered when someone builds that template.
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"main","metadata":{"name":"<?php echo Datelark\Patterns::json_text( __( 'Event', 'datelark' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-escaped. ?>"},"layout":{"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:post-title {"level":1} /-->


	<!-- wp:datelark/event-details /-->

	<!-- wp:post-featured-image /-->

	<!-- wp:post-content {"layout":{"type":"constrained"}} /-->

	<!-- wp:post-terms {"term":"datelark_event_cat"} /-->

	<!-- wp:datelark/event-navigation /-->

	<!-- wp:comments -->
	<div class="wp-block-comments">
		<!-- wp:comments-title /-->
		<!-- wp:comment-template -->
			<!-- wp:comment-author-name /-->
			<!-- wp:comment-date /-->
			<!-- wp:comment-content /-->
			<!-- wp:comment-reply-link /-->
		<!-- /wp:comment-template -->
		<!-- wp:comments-pagination -->
			<!-- wp:comments-pagination-previous /-->
			<!-- wp:comments-pagination-numbers /-->
			<!-- wp:comments-pagination-next /-->
		<!-- /wp:comments-pagination -->
		<!-- wp:post-comments-form /-->
	</div>
	<!-- /wp:comments -->
</main>
<!-- /wp:group -->
