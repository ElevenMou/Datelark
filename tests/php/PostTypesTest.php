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
class PostTypesTest extends \WP_UnitTestCase {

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

	public function test_only_events_are_public(): void {
		$this->assertTrue( get_post_type_object( PostTypes::EVENT )->public );
		$this->assertFalse( get_post_type_object( PostTypes::VENUE )->public );
		$this->assertFalse( get_post_type_object( PostTypes::ORGANIZER )->public );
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
