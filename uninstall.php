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

if ( ! get_option( 'datelark_remove_data_on_uninstall' ) ) {
	return;
}

global $wpdb;

$datelark_post_types = array( 'datelark_event', 'datelark_venue', 'datelark_organizer' );
foreach ( $datelark_post_types as $datelark_post_type ) {
	$datelark_ids = get_posts(
		array(
			'post_type'      => $datelark_post_type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $datelark_ids as $datelark_id ) {
		wp_delete_post( $datelark_id, true );
	}
}

$datelark_terms = get_terms(
	array(
		'taxonomy'   => 'datelark_event_cat',
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);
if ( is_array( $datelark_terms ) ) {
	foreach ( $datelark_terms as $datelark_term ) {
		wp_delete_term( $datelark_term, 'datelark_event_cat' );
	}
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}datelark_occurrences" );

delete_option( 'datelark_db_version' );
// The importer's run log (with the "keep" choice) and redirect switch go
// only with the copies: while those stay, old addresses keep working and a
// kept import stays kept after a reinstall.
delete_option( 'datelark_import_tec' );
delete_option( 'datelark_tec_redirects' );
delete_option( 'datelark_tec_shortcodes' );
delete_option( 'datelark_remove_data_on_uninstall' );
