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
class InstallerTest extends \WP_UnitTestCase {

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
		$this->assertSame(
			array( 'id', 'event_id', 'start_utc', 'end_utc', 'start_local', 'end_local', 'is_override', 'override_post_id' ),
			$columns
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$indexes = array_unique( $wpdb->get_col( "SHOW INDEX FROM {$table}", 2 ) );
		sort( $indexes );
		$this->assertSame( array( 'PRIMARY', 'event_start', 'start_utc' ), $indexes );
	}

	public function test_schema_version_is_stored(): void {
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::DB_VERSION_OPTION ) );
	}
}
