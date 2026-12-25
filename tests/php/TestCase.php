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
		// Cached query results (and the options cache) outlive each test's
		// database rollback; start every test from a clean cache.
		wp_cache_flush();
		\Datelark\Blocks::reset_names();
		if ( ! registered_meta_key_exists( 'post', '_datelark_start', PostTypes::EVENT ) ) {
			Meta::register();
		}
	}

	/**
	 * Turns on pretty permalinks with the event and category rules.
	 *
	 * Post types only add their rewrite rules when permalinks are on at
	 * registration, which they are not when the test suite boots.
	 *
	 * @param string $structure Permalink structure; '' for plain links.
	 */
	protected function use_permalinks( string $structure = '/%postname%/' ): void {
		$this->set_permalink_structure( $structure );
		unregister_taxonomy( PostTypes::CATEGORY );
		unregister_taxonomy( PostTypes::EVENT_SERIES );
		foreach ( array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ) as $type ) {
			unregister_post_type( $type );
		}

		/*
		 * WP_Rewrite keeps the rules it generated for post types in
		 * extra_rules_top for the rest of the request. In a long test run they
		 * pile up ahead of the archive rules added below; drop ours.
		 */
		global $wp_rewrite;
		foreach ( array_keys( $wp_rewrite->extra_rules_top ) as $regex ) {
			if ( preg_match( '#^(events|event-category|event-series|venue|organizer|datelark_venue|datelark_organizer)/#', (string) $regex ) ) {
				unset( $wp_rewrite->extra_rules_top[ $regex ] );
			}
		}
		// Setting the structure resets the feed list; the events archive reads it when registered.
		\Datelark\Feed::register();
		PostTypes::register();
		if ( ! registered_meta_key_exists( 'post', '_datelark_start', PostTypes::EVENT ) ) {
			Meta::register();
		}
		\Datelark\Permalinks::add_rules();
		flush_rewrite_rules( false );
	}
}
