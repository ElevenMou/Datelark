<?php
/**
 * Plugin bootstrap tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Blocks;
use Datelark\Editor;
use Datelark\Rest;

/**
 * Checks that Datelark loads and wires itself to WordPress.
 */
class PluginTest extends \WP_UnitTestCase {

	public function test_constants_are_defined(): void {
		$this->assertTrue( defined( 'DATELARK_VERSION' ) );
		$this->assertTrue( defined( 'DATELARK_FILE' ) );
		$this->assertSame( 'datelark.php', basename( DATELARK_FILE ) );
	}

	public function test_classes_autoload(): void {
		$this->assertTrue( class_exists( \Datelark\Plugin::class ) );
		$this->assertTrue( class_exists( \Datelark\Occurrences::class ) );
	}

	public function test_hooks_are_registered(): void {
		$this->assertNotFalse( has_action( 'init', array( Blocks::class, 'register' ) ) );
		$this->assertNotFalse( has_action( 'enqueue_block_editor_assets', array( Editor::class, 'enqueue' ) ) );
		$this->assertNotFalse( has_action( 'rest_api_init', array( Rest::class, 'register_routes' ) ) );
	}

	public function test_header_minimums_match_readme(): void {
		$plugin = get_file_data(
			DATELARK_FILE,
			array(
				'wp'  => 'Requires at least',
				'php' => 'Requires PHP',
			)
		);
		$readme = get_file_data(
			dirname( DATELARK_FILE ) . '/readme.txt',
			array(
				'wp'  => 'Requires at least',
				'php' => 'Requires PHP',
			)
		);
		$this->assertSame( $plugin, $readme );
	}
}
