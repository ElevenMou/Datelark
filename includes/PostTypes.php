<?php
/**
 * Post types and taxonomies.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers events, venues, organizers, event categories and event series.
 */
final class PostTypes {

	public const EVENT     = 'datelark_event';
	public const VENUE     = 'datelark_venue';
	public const ORGANIZER = 'datelark_organizer';
	public const CATEGORY  = 'datelark_event_cat';

	/**
	 * A named group of different events, such as a course or a festival, with a
	 * page of its own. Not to be confused with the Series class, which is about
	 * one event that repeats and the dates of it that were changed.
	 */
	public const EVENT_SERIES = 'datelark_event_series';

	/**
	 * The taxonomies that have a list of events as their page.
	 */
	public const LISTED_TAXONOMIES = array( self::CATEGORY, self::EVENT_SERIES );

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
				'taxonomies'    => array( self::CATEGORY, self::EVENT_SERIES, 'post_tag' ),
			)
		);

		register_post_type(
			self::VENUE,
			array(
				'labels'              => array(
					'name'          => __( 'Venues', 'datelark' ),
					'singular_name' => __( 'Venue', 'datelark' ),
					'add_new_item'  => __( 'Add New Venue', 'datelark' ),
					'edit_item'     => __( 'Edit Venue', 'datelark' ),
					'view_item'     => __( 'View Venue', 'datelark' ),
					'all_items'     => __( 'Venues', 'datelark' ),
				),
				'public'              => true,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => array(
					'slug'       => _x( 'venue', 'URL slug', 'datelark' ),
					'with_front' => false,
				),
				'show_in_menu'        => 'edit.php?post_type=' . self::EVENT,
				'show_in_rest'        => true,
				'supports'            => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
			)
		);

		register_post_type(
			self::ORGANIZER,
			array(
				'labels'              => array(
					'name'          => __( 'Organizers', 'datelark' ),
					'singular_name' => __( 'Organizer', 'datelark' ),
					'add_new_item'  => __( 'Add New Organizer', 'datelark' ),
					'edit_item'     => __( 'Edit Organizer', 'datelark' ),
					'view_item'     => __( 'View Organizer', 'datelark' ),
					'all_items'     => __( 'Organizers', 'datelark' ),
				),
				'public'              => true,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => array(
					'slug'       => _x( 'organizer', 'URL slug', 'datelark' ),
					'with_front' => false,
				),
				'show_in_menu'        => 'edit.php?post_type=' . self::EVENT,
				'show_in_rest'        => true,
				'supports'            => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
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

		register_taxonomy(
			self::EVENT_SERIES,
			array( self::EVENT ),
			array(
				'labels'            => array(
					'name'                       => __( 'Event Series', 'datelark' ),
					'singular_name'              => __( 'Event Series', 'datelark' ),
					'add_new_item'               => __( 'Add New Event Series', 'datelark' ),
					'new_item_name'              => __( 'New Event Series Name', 'datelark' ),
					'edit_item'                  => __( 'Edit Event Series', 'datelark' ),
					'view_item'                  => __( 'View Event Series', 'datelark' ),
					'update_item'                => __( 'Update Event Series', 'datelark' ),
					'search_items'               => __( 'Search Event Series', 'datelark' ),
					'popular_items'              => null,
					'all_items'                  => __( 'All Event Series', 'datelark' ),
					'back_to_items'              => __( 'Go to Event Series', 'datelark' ),
					'not_found'                  => __( 'No event series found.', 'datelark' ),
					'no_terms'                   => __( 'No event series', 'datelark' ),
					'separate_items_with_commas' => __( 'Separate event series with commas', 'datelark' ),
					'add_or_remove_items'        => __( 'Add or remove event series', 'datelark' ),
					'choose_from_most_used'      => __( 'Choose from the most used event series', 'datelark' ),
					'menu_name'                  => __( 'Series', 'datelark' ),
				),
				'description'       => __( 'Groups different events that belong together, such as a course or a festival, on a page of their own.', 'datelark' ),
				'hierarchical'      => false,
				'public'            => true,
				'show_tagcloud'     => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					/* translators: the word in the address of an event series page. Do not use "series" alone: old addresses of The Events Calendar begin with it. */
					'slug'       => _x( 'event-series', 'URL slug', 'datelark' ),
					'with_front' => false,
				),
			)
		);
	}
}
