<?php
/**
 * Activation, deactivation and database schema.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the occurrences table.
 */
final class Installer {

	/**
	 * Bump this whenever the schema in create_tables() changes.
	 */
	public const DB_VERSION = '1';

	/**
	 * Option that stores the installed schema version.
	 */
	public const DB_VERSION_OPTION = 'datelark_db_version';

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		self::create_tables();
		PostTypes::register();
		Occurrences::schedule_cron();
		flush_rewrite_rules();
	}

	/**
	 * Runs on plugin deactivation. Data is kept.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'datelark_extend_occurrences' );
		flush_rewrite_rules();
	}

	/**
	 * Re-runs dbDelta when the stored schema version is older than the code.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Full name of the occurrences table, with the site prefix.
	 */
	public static function occurrences_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'datelark_occurrences';
	}

	/**
	 * Creates or updates the tables with dbDelta.
	 *
	 * One row per dated occurrence of an event. A one-off event has one row,
	 * a recurring series has one row per date inside the rolling window.
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::occurrences_table();
		$charset_collate = $wpdb->get_charset_collate();

		// dbDelta is picky: two spaces after PRIMARY KEY, one field per line, KEY not INDEX.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			start_utc datetime NOT NULL,
			end_utc datetime NOT NULL,
			start_local datetime NOT NULL,
			end_local datetime NOT NULL,
			is_override tinyint(1) unsigned NOT NULL DEFAULT 0,
			override_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY start_utc (start_utc),
			KEY event_start (event_id,start_utc)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}
}
