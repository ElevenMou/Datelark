<?php
/**
 * Block editor assets for the event, venue and organizer screens.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the event, venue and organizer sidebar panels.
 */
final class Editor {

	/**
	 * Enqueues the sidebar of the post type being edited.
	 */
	public static function enqueue(): void {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = $screen ? $screen->post_type : '';

		if ( PostTypes::VENUE === $post_type || PostTypes::ORGANIZER === $post_type ) {
			self::enqueue_sidebar( 'contact-sidebar' );
			return;
		}
		if ( PostTypes::EVENT !== $post_type || ! self::enqueue_sidebar( 'event-sidebar' ) ) {
			return;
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
					// Whether a venue or organizer added from the panel can be published at once.
					'canPublishVenues'     => self::can_publish( PostTypes::VENUE ),
					'canPublishOrganizers' => self::can_publish( PostTypes::ORGANIZER ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Enqueues one built sidebar script with its styles and translations.
	 *
	 * @param string $name File name in build/editor, without extension.
	 * @return bool False when it is not built.
	 */
	private static function enqueue_sidebar( string $name ): bool {
		$asset_file = DATELARK_DIR . 'build/editor/' . $name . '.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return false; // Not built yet: run `npm run build`.
		}
		$asset  = require $asset_file;
		$handle = 'datelark-' . $name;

		wp_enqueue_script(
			$handle,
			DATELARK_URL . 'build/editor/' . $name . '.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( $handle, 'datelark' );

		if ( file_exists( DATELARK_DIR . 'build/editor/style-' . $name . '.css' ) ) {
			wp_enqueue_style(
				$handle,
				DATELARK_URL . 'build/editor/style-' . $name . '.css',
				array( 'wp-components' ),
				$asset['version']
			);
			wp_style_add_data( $handle, 'rtl', 'replace' );
		}
		return true;
	}

	/**
	 * Whether the current user may publish posts of a type.
	 *
	 * @param string $post_type Post type.
	 */
	private static function can_publish( string $post_type ): bool {
		$type = get_post_type_object( $post_type );
		return $type && current_user_can( $type->cap->publish_posts );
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
