<?php
/**
 * Block patterns: an events page, a single event page and an event summary.
 *
 * Plugins do not get a patterns/ folder read for them as themes do, so the
 * files are registered here, with their text translated when they load.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the patterns and their category.
 */
final class Patterns {

	public const CATEGORY = 'datelark';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	/**
	 * Pattern settings by file name in patterns/.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		return array(
			'single-event'  => array(
				'title'         => __( 'Single event', 'datelark' ),
				'description'   => __( 'A whole event page: title, date, image, content, details with calendar links, categories and comments.', 'datelark' ),
				'templateTypes' => array( 'single-' . PostTypes::EVENT ),
				'postTypes'     => array( 'wp_template' ),
			),
			'event-summary' => array(
				'title'       => __( 'Event summary', 'datelark' ),
				'description' => __( 'The date, venue and cost of an event, with buttons to add it to a calendar.', 'datelark' ),
				'postTypes'   => array( PostTypes::EVENT, 'wp_template', 'wp_template_part' ),
			),
			'events-page'   => array(
				'title'       => __( 'Events page', 'datelark' ),
				'description' => __( 'An introduction and the list of upcoming events, with pages.', 'datelark' ),
				'postTypes'   => array( 'page', 'wp_template' ),
			),
		);
	}

	/**
	 * Registers the category and every pattern.
	 */
	public static function register(): void {
		register_block_pattern_category( self::CATEGORY, array( 'label' => __( 'Events', 'datelark' ) ) );

		foreach ( self::definitions() as $name => $settings ) {
			$content = self::content( $name );
			if ( '' === $content ) {
				continue;
			}
			register_block_pattern(
				self::CATEGORY . '/' . $name,
				array_merge(
					$settings,
					array(
						'content'    => $content,
						'categories' => array( self::CATEGORY ),
						'keywords'   => array( __( 'event', 'datelark' ), __( 'calendar', 'datelark' ) ),
					)
				)
			);
		}
	}

	/**
	 * Text for inside a block comment's JSON, such as a block name: JSON
	 * escaped, so a translation with quotes or an apostrophe stays valid and
	 * shows as typed in the List View.
	 *
	 * @param string $text Text.
	 */
	public static function json_text( string $text ): string {
		return substr( (string) wp_json_encode( $text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 1, -1 );
	}

	/**
	 * A pattern file's markup, with its text translated.
	 *
	 * @param string $name File name without .php.
	 */
	public static function content( string $name ): string {
		$file = DATELARK_DIR . 'patterns/' . $name . '.php';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		ob_start();
		include $file;
		return trim( (string) ob_get_clean() );
	}
}
