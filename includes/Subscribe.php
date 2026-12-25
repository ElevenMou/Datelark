<?php
/**
 * "Subscribe" links under the month calendar and the upcoming list:
 * Google Calendar, Apple Calendar, Outlook (Microsoft 365 and Outlook.com),
 * and the feed address to copy.
 *
 * Plain links: no outside script is loaded, and nothing is sent to Google,
 * Apple or Microsoft unless a visitor clicks one.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the subscribe links markup.
 */
final class Subscribe {

	/**
	 * Script module with the "Copy feed address" button.
	 */
	public const MODULE = '@datelark/subscribe';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register_module' ) );
	}

	/**
	 * Registers the copy button's script module; blocks enqueue it when they
	 * show the links.
	 */
	public static function register_module(): void {
		$asset_file = DATELARK_DIR . 'build/shared/subscribe.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;
		wp_register_script_module(
			self::MODULE,
			DATELARK_URL . 'build/shared/subscribe.js',
			is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array( '@wordpress/interactivity' ),
			(string) ( $asset['version'] ?? DATELARK_VERSION )
		);
	}

	/**
	 * The category or event series a block's feed covers: the only one it
	 * shows, or 0 for every event when it shows several or all.
	 *
	 * @param int[] $categories   Block's categories.
	 * @param int[] $event_series Block's event series.
	 */
	public static function feed_term( array $categories, array $event_series = array() ): int {
		if ( 1 !== count( $categories ) + count( $event_series ) ) {
			return 0;
		}
		$term = $categories ? get_term( (int) $categories[0], PostTypes::CATEGORY ) : get_term( (int) $event_series[0], PostTypes::EVENT_SERIES );
		return $term instanceof \WP_Term ? (int) $term->term_id : 0;
	}

	/**
	 * The subscribe links for a block, or '' when the feed has no address.
	 *
	 * @param int[] $categories   Block's categories.
	 * @param int[] $event_series Block's event series.
	 * @return string HTML, escaped.
	 */
	public static function html( array $categories, array $event_series = array() ): string {
		$term_id = self::feed_term( $categories, $event_series );
		$url     = Feed::url( $term_id );
		if ( '' === $url ) {
			return '';
		}
		$links = Feed::subscribe_links( $url, Feed::calendar_name( $term_id ) );
		$names = array(
			'google'      => __( 'Google Calendar', 'datelark' ),
			'apple'       => __( 'Apple Calendar', 'datelark' ),
			'outlook_365' => __( 'Outlook (Microsoft 365)', 'datelark' ),
			'outlook'     => __( 'Outlook.com', 'datelark' ),
		);

		wp_enqueue_script_module( self::MODULE );

		$field   = wp_unique_id( 'datelark-feed-' );
		$context = array(
			'url'     => $url,
			'message' => '',
			'copied'  => __( 'Feed address copied.', 'datelark' ),
			'failed'  => __( 'Copying failed. The address is selected; copy it with your keyboard.', 'datelark' ),
		);

		$items = '';
		foreach ( $links as $key => $href ) {
			$items .= '<li><a href="' . esc_url( $href, array( 'http', 'https', 'webcal' ) ) . '" rel="nofollow">' . esc_html( $names[ $key ] ) . '</a></li>';
		}

		return '<details class="datelark-subscribe" data-wp-interactive="datelark/subscribe" ' . wp_interactivity_data_wp_context( $context ) . '>'
			. '<summary>' . esc_html__( 'Subscribe to calendar', 'datelark' ) . '</summary>'
			. '<ul class="datelark-subscribe__links">' . $items . '</ul>'
			. '<p class="datelark-subscribe__address">'
			. '<label for="' . esc_attr( $field ) . '">' . esc_html__( 'Feed address, for other calendar apps', 'datelark' ) . '</label>'
			. '<input type="text" id="' . esc_attr( $field ) . '" value="' . esc_attr( $url ) . '" readonly />'
			. '<button type="button" class="wp-element-button" hidden data-wp-init="callbacks.show" data-wp-on--click="actions.copy">' . esc_html__( 'Copy feed address', 'datelark' ) . '</button>'
			. '</p>'
			. '<p class="datelark-subscribe__status" role="status" data-wp-text="context.message"></p>'
			. '</details>';
	}
}
