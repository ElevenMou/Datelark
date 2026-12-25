<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is kept by default so a site owner can reinstall without losing events.
 * It is only removed when the "datelark_remove_data_on_uninstall" option is on.
 *
 * @package Datelark
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Bookkeeping that holds no site data goes in every case.
delete_option( 'datelark_rewrite_rules' );
delete_option( 'datelark_cache_version' );
delete_metadata( 'user', 0, 'datelark_hide_import_notice', '', true );

// Events files that were uploaded but never imported to the end.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$datelark_files = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'datelark_file_job_' ) . '%', $wpdb->esc_like( 'datelark_file_tmp_' ) . '%' ) );
foreach ( $datelark_files as $datelark_file ) {
	delete_option( $datelark_file );
}

if ( ! get_option( 'datelark_remove_data_on_uninstall' ) ) {
	return;
}

// The plugin is not loaded here, and WordPress deletes the terms of known
// taxonomies only.
$datelark_taxonomies = array( 'datelark_event_cat', 'datelark_event_series' );
foreach ( $datelark_taxonomies as $datelark_taxonomy ) {
	register_taxonomy( $datelark_taxonomy, 'datelark_event' );
}

$datelark_post_types = array( 'datelark_event', 'datelark_venue', 'datelark_organizer' );
foreach ( $datelark_post_types as $datelark_post_type ) {
	// Not get_posts(): its status "any" leaves out the Trash.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$datelark_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $datelark_post_type ) );
	foreach ( $datelark_ids as $datelark_id ) {
		wp_delete_post( (int) $datelark_id, true );
	}
}

foreach ( $datelark_taxonomies as $datelark_taxonomy ) {
	$datelark_terms = get_terms(
		array(
			'taxonomy'   => $datelark_taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	foreach ( is_array( $datelark_terms ) ? $datelark_terms : array() as $datelark_term ) {
		wp_delete_term( $datelark_term, $datelark_taxonomy );
	}
}
delete_option( 'datelark_event_cat_children' );

// Calendars kept ready for the next visitor.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_datelark_' ) . '%', $wpdb->esc_like( '_transient_timeout_datelark_' ) . '%' ) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}datelark_occurrences, {$wpdb->prefix}datelark_event_organizers" );

delete_option( 'datelark_db_version' );
// The importers' run logs (with the "keep" choice) and redirect switch go
// only with the copies: while those stay, old addresses keep working and a
// kept import stays kept after a reinstall.
delete_option( 'datelark_import_tec' );
delete_option( 'datelark_file_imports' );
delete_option( 'datelark_tec_redirects' );
delete_option( 'datelark_tec_shortcodes' );
delete_option( 'datelark_remove_data_on_uninstall' );
