<?php
/**
 * Release version tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

/**
 * Checks that every place that names the plugin's version agrees.
 */
class VersionTest extends TestCase {

	/**
	 * The Version line of the plugin header.
	 */
	private function header_version(): string {
		$data = get_file_data( DATELARK_FILE, array( 'version' => 'Version' ) );
		return $data['version'];
	}

	public function test_header_version_matches_constant(): void {
		$this->assertNotSame( '', $this->header_version() );
		$this->assertSame( $this->header_version(), DATELARK_VERSION );
	}

	public function test_readme_stable_tag_matches_header(): void {
		$readme = get_file_data( dirname( DATELARK_FILE ) . '/readme.txt', array( 'stable' => 'Stable tag' ) );
		$this->assertSame( $this->header_version(), $readme['stable'] );
	}

	public function test_package_json_version_matches_header(): void {
		$package = wp_json_file_decode( dirname( DATELARK_FILE ) . '/package.json', array( 'associative' => true ) );
		$this->assertIsArray( $package );
		$this->assertSame( $this->header_version(), $package['version'] );
	}

	public function test_block_versions_match_header(): void {
		$files = glob( dirname( DATELARK_FILE ) . '/src/blocks/*/block.json' );
		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$block = wp_json_file_decode( $file, array( 'associative' => true ) );
			$this->assertSame( $this->header_version(), $block['version'] ?? '', basename( dirname( $file ) ) );
		}
	}
}
