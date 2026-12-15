<?php
/**
 * Front-end markup for the past events link: "Past events" on the events
 * list, "Upcoming events" on the past list, nothing elsewhere.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package Datelark
 */

use Datelark\Templates;

defined( 'ABSPATH' ) || exit;

$datelark_link = Templates::list_switch_html();
if ( '' === $datelark_link ) {
	return;
}
$datelark_link = str_replace( '<p class="datelark-list-switch">', '<p ' . get_block_wrapper_attributes( array( 'class' => 'datelark-list-switch' ) ) . '>', $datelark_link );
echo $datelark_link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Templates::list_switch_html().
