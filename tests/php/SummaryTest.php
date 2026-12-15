<?php
/**
 * The repeat summary on the server matches the editor's, word for word.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Summary;

/**
 * Reads the examples shared with tests/js/rrule.test.js.
 */
class SummaryTest extends TestCase {

	/**
	 * The shared fixture.
	 *
	 * @return array<string, mixed>
	 */
	private static function fixture(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test fixture.
		return json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/summaries.json' ), true );
	}

	/**
	 * Rules and their English summaries.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public function data_described(): array {
		return self::fixture()['described'];
	}

	/**
	 * Rules the summary calls a custom repeat.
	 *
	 * @return array<int, array{0: string}>
	 */
	public function data_custom(): array {
		return array_map( static fn( $rule ) => array( $rule ), self::fixture()['custom'] );
	}

	/**
	 * Same words as the JavaScript summary.
	 *
	 * @dataProvider data_described
	 *
	 * @param string $rule Rule.
	 * @param string $text Expected summary.
	 */
	public function test_describes_like_the_editor( string $rule, string $text ): void {
		update_option( 'date_format', 'F j, Y' );
		$this->assertSame( $text, Summary::describe( $rule, self::fixture()['start'] ) );
	}

	/**
	 * Never leaves a part out.
	 *
	 * @dataProvider data_custom
	 *
	 * @param string $rule Rule.
	 */
	public function test_calls_other_rules_a_custom_repeat( string $rule ): void {
		$this->assertSame( 'Custom repeat', Summary::describe( $rule, self::fixture()['start'] ) );
	}

	public function test_no_rule_has_no_summary(): void {
		$this->assertSame( '', Summary::describe( '', '2027-01-05 19:00:00' ) );
		$this->assertSame( '', Summary::describe( 'FREQ=HOURLY', '2027-01-05 19:00:00' ) );
	}
}
