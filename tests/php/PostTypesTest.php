<?php
/**
 * Post type and taxonomy tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\PostTypes;

/**
 * Checks events, venues, organizers and categories.
 */
class PostTypesTest extends TestCase {

	/**
	 * Post types that must exist and show in the REST API.
	 *
	 * @return array<string, array{string}>
	 */
	public function data_post_types(): array {
		return array(
			'event'     => array( PostTypes::EVENT ),
			'venue'     => array( PostTypes::VENUE ),
			'organizer' => array( PostTypes::ORGANIZER ),
		);
	}

	/**
	 * @dataProvider data_post_types
	 *
	 * @param string $post_type Post type name.
	 */
	public function test_post_type_is_registered_in_rest( string $post_type ): void {
		$this->assertTrue( post_type_exists( $post_type ) );
		$this->assertTrue( get_post_type_object( $post_type )->show_in_rest );
	}

	public function test_venues_and_organizers_have_pages_but_no_list_or_search(): void {
		$this->assertTrue( get_post_type_object( PostTypes::EVENT )->public );
		foreach ( array( PostTypes::VENUE, PostTypes::ORGANIZER ) as $name ) {
			$type = get_post_type_object( $name );
			$this->assertTrue( is_post_type_viewable( $type ) );
			$this->assertTrue( $type->exclude_from_search );
			$this->assertFalse( $type->has_archive );
			$this->assertFalse( $type->rewrite['with_front'] );
		}
	}

	public function test_category_taxonomy_is_registered_for_events(): void {
		$this->assertTrue( taxonomy_exists( PostTypes::CATEGORY ) );
		$this->assertTrue( is_object_in_taxonomy( PostTypes::EVENT, PostTypes::CATEGORY ) );
		$this->assertTrue( is_object_in_taxonomy( PostTypes::EVENT, 'post_tag' ) );
		$this->assertTrue( get_taxonomy( PostTypes::CATEGORY )->show_in_rest );
	}

	public function test_register_can_run_twice(): void {
		PostTypes::register();
		$this->assertTrue( post_type_exists( PostTypes::EVENT ) );
	}
}
