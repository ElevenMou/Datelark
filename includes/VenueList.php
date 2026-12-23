<?php
/**
 * The Venues screen in wp-admin: a column that shows which venues have a map
 * position.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the "Map position" column to the venues list.
 */
final class VenueList {

	/**
	 * Column key.
	 */
	public const COLUMN = 'datelark_map';

	/**
	 * Registers the hooks.
	 */
	public static function hooks(): void {
		add_filter( 'manage_' . PostTypes::VENUE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . PostTypes::VENUE . '_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
	}

	/**
	 * Adds the column after the title.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$ours   = array( self::COLUMN => __( 'Map position', 'datelark' ) );
		$result = array();
		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'title' === $key ) {
				$result += $ours;
			}
		}
		return $result + $ours;
	}

	/**
	 * Prints the cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Venue ID.
	 */
	public static function render_column( string $column, int $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		if ( VenueMap::position( $post_id ) ) {
			echo esc_html__( 'Yes', 'datelark' );
			return;
		}
		echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No map position', 'datelark' ) . '</span>';
	}
}
