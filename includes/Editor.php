<?php
/**
 * Block editor assets for the event screen.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the event details sidebar panel.
 */
final class Editor {

	/**
	 * Enqueues the sidebar only when editing an event.
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || PostTypes::EVENT !== $screen->post_type ) {
			return;
		}

		$asset_file = DATELARK_DIR . 'build/editor/event-sidebar.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;

		wp_enqueue_script(
			'datelark-event-sidebar',
			DATELARK_URL . 'build/editor/event-sidebar.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_add_inline_script(
			'datelark-event-sidebar',
			'window.datelarkEditor = ' . wp_json_encode(
				array(
					'siteTimezone' => wp_timezone_string(),
					'timezones'    => timezone_identifiers_list(),
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'datelark-event-sidebar', 'datelark' );
	}
}
