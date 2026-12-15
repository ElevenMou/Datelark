<?php
/**
 * Block patterns.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Patterns;

/**
 * Checks the patterns are registered and well formed.
 */
class PatternsTest extends TestCase {

	/**
	 * Every block name in parsed blocks, nested ones too.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return string[]
	 */
	private function names( array $blocks ): array {
		$names = array();
		foreach ( $blocks as $block ) {
			if ( $block['blockName'] ) {
				$names[] = $block['blockName'];
			}
			$names = array_merge( $names, $this->names( $block['innerBlocks'] ) );
		}
		return $names;
	}

	public function test_patterns_are_registered_in_the_events_category(): void {
		$registry = \WP_Block_Patterns_Registry::get_instance();
		foreach ( array_keys( Patterns::definitions() ) as $name ) {
			$pattern = $registry->get_registered( 'datelark/' . $name );
			$this->assertIsArray( $pattern, $name );
			$this->assertSame( array( 'datelark' ), $pattern['categories'] );
			$this->assertNotSame( array(), parse_blocks( $pattern['content'] ), $name );
		}
		$this->assertTrue( \WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( 'datelark' ) );
	}

	public function test_single_event_pattern_fills_the_template(): void {
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'datelark/single-event' );
		$this->assertSame( array( 'single-datelark_event' ), $pattern['templateTypes'] );
		$names = $this->names( parse_blocks( $pattern['content'] ) );
		$this->assertContains( 'core/post-title', $names );
		$this->assertContains( 'core/post-content', $names );
		$this->assertContains( 'datelark/event-details', $names );
	}

	public function test_event_summary_pattern_is_safe_inside_event_content(): void {
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'datelark/event-summary' );
		$names   = $this->names( parse_blocks( $pattern['content'] ) );
		$this->assertNotContains( 'core/post-content', $names, 'Would render inside itself.' );
		$this->assertNotContains( 'core/post-title', $names, 'The title would show twice.' );
		$this->assertStringContainsString( '"source":"datelark/event"', $pattern['content'] );
	}
}
