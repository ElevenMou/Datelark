<?php
/**
 * Database lock tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Continuation;
use Datelark\ImportCopies;
use Datelark\Importer;
use Datelark\Lock;
use Datelark\Occurrences;
use Datelark\Series;

/**
 * Uses a second database connection as "another request" or "another site",
 * because one connection can take its own lock again.
 */
class LockTest extends TestCase {

	/**
	 * The other request's connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $other;

	public function set_up(): void {
		parent::set_up();
		$this->other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	}

	public function tear_down(): void {
		$this->other->close();
		parent::tear_down();
	}

	/**
	 * Takes a lock by its name on the server, from the other connection.
	 *
	 * @param string $name Lock name.
	 */
	private function other_takes( string $name ): bool {
		return '1' === $this->other->get_var( $this->other->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );
	}

	/**
	 * The name a lock of this site has.
	 *
	 * @param string $what Which work.
	 */
	private function lock_name( string $what ): string {
		global $wpdb;
		return 'datelark_' . md5( DB_NAME . '|' . $wpdb->prefix . '|' . $what );
	}

	/**
	 * A weekly event.
	 */
	private function series(): int {
		return self::factory()->post->create(
			array(
				'post_type'  => 'datelark_event',
				'meta_input' => array(
					'_datelark_start'    => '2027-03-02 10:00:00',
					'_datelark_end'      => '2027-03-02 11:00:00',
					'_datelark_timezone' => 'UTC',
					'_datelark_rrule'    => 'FREQ=WEEKLY;COUNT=4',
				),
			)
		);
	}

	public function test_a_site_with_the_same_table_prefix_blocks_nothing(): void {
		global $wpdb;
		$event = $this->series();
		$group = Continuation::group_of( $event );
		// Locks were once named by the table prefix alone, which another site can share.
		foreach ( array( 'import', 'rebuild_' . $event, 'detach_' . $group ) as $what ) {
			$this->assertTrue( $this->other_takes( $wpdb->prefix . 'datelark_' . $what ) );
		}

		$started = microtime( true );
		$this->assertTrue( ImportCopies::lock() );
		ImportCopies::unlock();
		$this->assertSame( 4, Occurrences::rebuild( $event ) );
		$this->assertSame( 7, Series::locked( $group, static fn() => 7 ) );
		$this->assertLessThan( 5, microtime( true ) - $started, 'A lock of another site was waited for.' );
	}

	public function test_another_request_of_this_site_blocks_an_import(): void {
		$this->assertTrue( $this->other_takes( $this->lock_name( 'import' ) ) );
		$this->assertFalse( ImportCopies::lock() );
		$result = Importer::batch();
		$this->assertWPError( $result );
		$this->assertSame( 'datelark_import_busy', $result->get_error_code() );
	}

	public function test_release_frees_the_lock(): void {
		foreach ( array( 'import', 'rebuild_5', 'detach_5' ) as $what ) {
			$this->assertTrue( Lock::take( $what ) );
			$this->assertFalse( $this->other_takes( $this->lock_name( $what ) ), $what );
			Lock::release( $what );
			$this->assertTrue( $this->other_takes( $this->lock_name( $what ) ), $what );
		}
	}

	public function test_the_callers_release_their_lock(): void {
		$event = $this->series();
		$group = Continuation::group_of( $event );
		Occurrences::rebuild( $event );
		Series::locked( $group, static fn() => 1 );
		ImportCopies::lock();
		ImportCopies::unlock();
		foreach ( array( 'import', 'rebuild_' . $event, 'detach_' . $group ) as $what ) {
			$this->assertTrue( $this->other_takes( $this->lock_name( $what ) ), $what );
		}
	}

	public function test_the_sites_of_a_network_have_their_own_locks(): void {
		global $wpdb;
		$this->assertTrue( $this->other_takes( $this->lock_name( 'import' ) ) );
		$prefix       = $wpdb->prefix;
		$wpdb->prefix = $prefix . '2_';
		try {
			$this->assertTrue( Lock::take( 'import' ) );
			Lock::release( 'import' );
		} finally {
			$wpdb->prefix = $prefix;
		}
	}

	public function test_a_long_name_fits(): void {
		// MySQL refuses names over 64 characters.
		$this->assertTrue( Lock::take( 'rebuild_' . PHP_INT_MAX . str_repeat( 'x', 80 ) ) );
		Lock::release( 'rebuild_' . PHP_INT_MAX . str_repeat( 'x', 80 ) );
		$this->assertLessThanOrEqual( 64, strlen( $this->lock_name( 'import' ) ) );
	}
}
