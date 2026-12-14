<?php
/**
 * Post types and taxonomy.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers events, venues, organizers and event categories.
 */
final class PostTypes {

	public const EVENT     = 'datelark_event';
	public const VENUE     = 'datelark_venue';
	public const ORGANIZER = 'datelark_organizer';
	public const CATEGORY  = 'datelark_event_cat';

	/**
	 * Registers everything. Safe to call more than once.
	 */
	public static function register(): void {
		if ( post_type_exists( self::EVENT ) ) {
			return;
		}

		register_post_type(
			self::EVENT,
			array(
				'labels'        => array(
					'name'               => __( 'Events', 'datelark' ),
					'singular_name'      => __( 'Event', 'datelark' ),
					'add_new_item'       => __( 'Add New Event', 'datelark' ),
					'edit_item'          => __( 'Edit Event', 'datelark' ),
					'new_item'           => __( 'New Event', 'datelark' ),
					'view_item'          => __( 'View Event', 'datelark' ),
					'search_items'       => __( 'Search Events', 'datelark' ),
					'not_found'          => __( 'No events found.', 'datelark' ),
					'not_found_in_trash' => __( 'No events found in Trash.', 'datelark' ),
					'all_items'          => __( 'All Events', 'datelark' ),
					'menu_name'          => __( 'Datelark', 'datelark' ),
				),
				'public'        => true,
				'show_in_rest'  => true,
				'has_archive'   => true,
				'menu_icon'     => 'dashicons-calendar-alt',
				'menu_position' => 26,
				'rewrite'       => array(
					'slug'       => _x( 'events', 'URL slug', 'datelark' ),
					'with_front' => false,
				),
				'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields', 'revisions', 'comments' ),
				'taxonomies'    => array( self::CATEGORY, 'post_tag' ),
			)
		);

		register_post_type(
			self::VENUE,
			array(
				'labels'       => array(
					'name'          => __( 'Venues', 'datelark' ),
					'singular_name' => __( 'Venue', 'datelark' ),
					'add_new_item'  => __( 'Add New Venue', 'datelark' ),
					'edit_item'     => __( 'Edit Venue', 'datelark' ),
					'all_items'     => __( 'Venues', 'datelark' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'edit.php?post_type=' . self::EVENT,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
			)
		);

		register_post_type(
			self::ORGANIZER,
			array(
				'labels'       => array(
					'name'          => __( 'Organizers', 'datelark' ),
					'singular_name' => __( 'Organizer', 'datelark' ),
					'add_new_item'  => __( 'Add New Organizer', 'datelark' ),
					'edit_item'     => __( 'Edit Organizer', 'datelark' ),
					'all_items'     => __( 'Organizers', 'datelark' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'edit.php?post_type=' . self::EVENT,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
			)
		);

		register_taxonomy(
			self::CATEGORY,
			array( self::EVENT ),
			array(
				'labels'            => array(
					'name'          => __( 'Event Categories', 'datelark' ),
					'singular_name' => __( 'Event Category', 'datelark' ),
					'add_new_item'  => __( 'Add New Event Category', 'datelark' ),
					'edit_item'     => __( 'Edit Event Category', 'datelark' ),
					'search_items'  => __( 'Search Event Categories', 'datelark' ),
					'all_items'     => __( 'All Event Categories', 'datelark' ),
					'menu_name'     => __( 'Categories', 'datelark' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'       => _x( 'event-category', 'URL slug', 'datelark' ),
					'with_front' => false,
				),
			)
		);
	}
}
