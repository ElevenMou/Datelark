<?php
/**
 * Block registration and shared rendering helpers.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the blocks built into build/blocks/.
 */
final class Blocks {

	/**
	 * Registers every block in one call from the manifest that
	 * `wp-scripts build --blocks-manifest` generates (WordPress 6.8+).
	 */
	public static function register(): void {
		$manifest = DATELARK_DIR . 'build/blocks-manifest.php';
		if ( ! file_exists( $manifest ) ) {
			return; // Not built yet: run `npm run build`.
		}
		wp_register_block_types_from_metadata_collection( DATELARK_DIR . 'build/blocks', $manifest );
	}

	/**
	 * Formats a stored local wall time (Y-m-d H:i:s) for display, without shifting it.
	 *
	 * @param string $local  Local wall time.
	 * @param string $format PHP date format; defaults to the site's time format.
	 */
	public static function format_local( string $local, string $format = '' ): string {
		$utc  = new \DateTimeZone( 'UTC' );
		$date = \DateTimeImmutable::createFromFormat( Meta::DATETIME_FORMAT, $local, $utc );
		if ( ! $date ) {
			return '';
		}
		// Treat the wall time as UTC and print it in UTC, so wp_date() only translates names.
		return (string) wp_date( '' !== $format ? $format : (string) get_option( 'time_format' ), $date->getTimestamp(), $utc );
	}

	/**
	 * Reads a category list from block attributes.
	 *
	 * @param mixed $value Attribute value.
	 * @return int[]
	 */
	public static function category_ids( $value ): array {
		return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
	}
}
