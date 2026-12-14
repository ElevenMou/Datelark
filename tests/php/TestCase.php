<?php
/**
 * Base class for Datelark PHP tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Meta;
use Datelark\PostTypes;

/**
 * Restores Datelark's registered meta before each test.
 *
 * Before WordPress 7.0 the test suite unregisters every meta key after each
 * test, so meta registered on `init` is gone from the second test on.
 */
abstract class TestCase extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! registered_meta_key_exists( 'post', '_datelark_start', PostTypes::EVENT ) ) {
			Meta::register();
		}
	}
}
