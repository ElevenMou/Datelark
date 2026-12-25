<?php
/**
 * Activation, deactivation and database schema.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the tables: occurrences, and the organizers of events.
 */
final class Installer {

	/**
	 * Bump this whenever the schema in create_tables() changes.
	 */
	public const DB_VERSION = '4';

	/**
	 * Option that stores the installed schema version.
	 */
	public const DB_VERSION_OPTION = 'datelark_db_version';

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		self::create_tables();
		// The feed name must be known before the events archive writes its rules.
		Feed::register();
		PostTypes::register();
		Permalinks::add_rules();
		// The plugin's hooks are not loaded yet during activation.
		add_filter( 'rewrite_rules_array', array( Permalinks::class, 'put_rules_first' ) );
		Occurrences::schedule_cron();
		flush_rewrite_rules();
		// The rules just written are the current ones; no second flush on the next request.
		update_option( Permalinks::RULES_OPTION, Permalinks::rules_fingerprint(), true );
	}

	/**
	 * Runs on plugin deactivation. Data is kept.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Occurrences::CRON_HOOK );
		wp_clear_scheduled_hook( Occurrences::CRON_MORE_HOOK );
		// The daily job is gone, so nothing would delete an uploaded events file later.
		FileImport::clean_up( true );
		// Take our addresses out of the rules; the next activation writes them again.
		remove_filter( 'rewrite_rules_array', array( Permalinks::class, 'put_rules_first' ) );
		unregister_post_type( PostTypes::EVENT );
		unregister_post_type( PostTypes::VENUE );
		unregister_post_type( PostTypes::ORGANIZER );
		unregister_taxonomy( PostTypes::CATEGORY );
		unregister_taxonomy( PostTypes::EVENT_SERIES );
		delete_option( Permalinks::RULES_OPTION );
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
	 *
	 * Version 2 adds all_day, and a unique key so the same event can never
	 * hold the same local start twice. Version 3 adds the second table, the
	 * organizers of each event (see OrganizerIndex). Version 4 has the same tables,
	 * and marks texts that visitors never saw (see HiddenText).
	 *
	 * is_override is 1 on the rows of a one-date edit ("Edit only this date"),
	 * and override_post_id then holds the series it was detached from.
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::occurrences_table();
		$charset_collate = $wpdb->get_charset_collate();
		$old_version     = (string) get_option( self::DB_VERSION_OPTION, '' );

		/*
		 * Upgrading from version 1: its rows hold only first dates (no repeat
		 * rules were expanded) and may hold duplicates that would stop the new
		 * unique key from being added. Empty the table first; every event is
		 * rebuilt by the background job below.
		 */
		$from_v1 = '' !== $old_version && version_compare( $old_version, '2', '<' );
		if ( $from_v1 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own table.
			$wpdb->query( "DELETE FROM {$table}" );
		}

		// dbDelta is picky: two spaces after PRIMARY KEY, one field per line, KEY not INDEX.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL,
			start_utc datetime NOT NULL,
			end_utc datetime NOT NULL,
			start_local datetime NOT NULL,
			end_local datetime NOT NULL,
			all_day tinyint(1) unsigned NOT NULL DEFAULT 0,
			is_override tinyint(1) unsigned NOT NULL DEFAULT 0,
			override_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY event_start_local (event_id,start_local),
			KEY start_utc (start_utc),
			KEY event_start (event_id,start_utc)
		) {$charset_collate};";

		dbDelta( $sql );

		$organizers = OrganizerIndex::table();
		dbDelta(
			"CREATE TABLE {$organizers} (
			organizer_id bigint(20) unsigned NOT NULL,
			event_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (organizer_id,event_id),
			KEY event_id (event_id)
		) {$charset_collate};"
		);
		// Before the version is saved, so a request that stops halfway is made up for by the next.
		OrganizerIndex::backfill();
		if ( self::DB_VERSION !== $old_version ) {
			HiddenText::mark_existing();
		}

		// Autoloaded: checked on every request.
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );

		if ( $from_v1 ) {
			Occurrences::queue_full_rebuild();
		}
	}
}
