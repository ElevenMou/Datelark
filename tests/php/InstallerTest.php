<?php
/**
 * Database schema tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Installer;

/**
 * Checks the occurrences table created on activation.
 */
class InstallerTest extends TestCase {

	public function test_table_name_uses_site_prefix(): void {
		global $wpdb;
		$this->assertSame( $wpdb->prefix . 'datelark_occurrences', Installer::occurrences_table() );
	}

	public function test_occurrences_table_exists(): void {
		global $wpdb;
		$table = Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		$this->assertSame( $table, $found );
	}

	public function test_occurrences_table_has_expected_columns_and_indexes(): void {
		global $wpdb;
		$table = Installer::occurrences_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
		// Sorted: a table upgraded from version 1 has all_day last, a new one has it after end_local.
		sort( $columns );
		$this->assertSame(
			array( 'all_day', 'end_local', 'end_utc', 'event_id', 'id', 'is_override', 'override_post_id', 'start_local', 'start_utc' ),
			$columns
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$indexes = array_unique( $wpdb->get_col( "SHOW INDEX FROM {$table}", 2 ) );
		sort( $indexes );
		$this->assertSame( array( 'PRIMARY', 'event_start', 'event_start_local', 'start_utc' ), $indexes );

		// event_start_local is unique over (event_id, start_local), so a date is never stored twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$unique = $wpdb->get_col( "SHOW INDEX FROM {$table} WHERE Key_name = 'event_start_local' AND Non_unique = 0", 4 );
		$this->assertSame( array( 'event_id', 'start_local' ), $unique );
	}

	public function test_schema_version_is_stored(): void {
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::DB_VERSION_OPTION ) );
	}

	/**
	 * Options read on every request are autoloaded, so they cost no query of
	 * their own; the redirect settings, read only on "not found" pages, are not.
	 */
	public function test_hot_options_are_autoloaded(): void {
		Installer::create_tables();
		\Datelark\Occurrences::flush_cache();
		\Datelark\Importer::set_redirects( true );

		$autoload = wp_autoload_values_to_autoload();
		$this->assertContains( $this->autoload_of( Installer::DB_VERSION_OPTION ), $autoload );
		$this->assertContains( $this->autoload_of( 'datelark_cache_version' ), $autoload );
		$this->assertNotContains( $this->autoload_of( \Datelark\Importer::REDIRECTS_OPTION ), $autoload );
	}

	/**
	 * The autoload value stored for an option.
	 *
	 * @param string $name Option name.
	 */
	private function autoload_of( string $name ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}
}
