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
		$style_file = DATELARK_DIR . 'build/editor/style-event-sidebar.css';
		if ( file_exists( $style_file ) ) {
			wp_enqueue_style(
				'datelark-event-sidebar',
				DATELARK_URL . 'build/editor/style-event-sidebar.css',
				array( 'wp-components' ),
				$asset['version']
			);
			wp_style_add_data( 'datelark-event-sidebar', 'rtl', 'replace' );
		}

		$post = get_post();

		wp_add_inline_script(
			'datelark-event-sidebar',
			'window.datelarkEditor = ' . wp_json_encode(
				array(
					// Only for a saved event the user may copy; a new event has nothing to copy yet.
					'duplicateUrl'         => $post && 'auto-draft' !== $post->post_status && Duplicate::can( $post->ID ) ? Duplicate::url( $post->ID ) : '',
					'siteTimezone'         => wp_timezone_string(),
					// A raw offset such as UTC+1 ignores daylight saving, so the panel suggests a city.
					'siteTimezoneIsOffset' => '' === (string) get_option( 'timezone_string' ),
					'timezones'            => self::timezone_options(),
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'datelark-event-sidebar', 'datelark' );
	}

	/**
	 * Time zones with city and region names in the site's language, using the
	 * same "continents-cities" translations as Settings > General.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	public static function timezone_options(): array {
		self::load_city_translations();

		$options = array();
		foreach ( timezone_identifiers_list() as $zone ) {
			$parts = explode( '/', $zone );
			if ( 1 === count( $parts ) ) {
				// "UTC".
				$options[] = array(
					'value' => $zone,
					'label' => $zone,
				);
				continue;
			}
			$names  = array_map(
				static function ( $part ) {
					// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.NonSingularStringLiteralDomain, WordPress.WP.I18n.TextDomainMismatch -- core's own city names, as in wp_timezone_choice().
					return translate( str_replace( '_', ' ', $part ), 'continents-cities' );
				},
				$parts
			);
			$region = array_shift( $names );
			$city   = implode( ' - ', $names );

			$options[] = array(
				'value' => $zone,
				/* translators: 1: city, 2: region, for example "Casablanca, Africa". */
				'label' => sprintf( _x( '%1$s, %2$s', 'time zone', 'datelark' ), $city, $region ),
			);
		}
		return $options;
	}

	/**
	 * Loads core's city name translations, as wp_timezone_choice() does.
	 */
	private static function load_city_translations(): void {
		if ( is_textdomain_loaded( 'continents-cities' ) ) {
			return;
		}
		$locale = determine_locale();
		if ( 'en_US' === $locale ) {
			return;
		}
		$file = WP_LANG_DIR . '/continents-cities-' . $locale . '.mo';
		if ( is_readable( $file ) ) {
			load_textdomain( 'continents-cities', $file, $locale );
		}
	}
}
