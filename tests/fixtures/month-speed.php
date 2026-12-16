<?php
/**
 * Times the month calendar block for one month, with and without its cache.
 *
 * Run it with `npx wp-env run cli wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/month-speed.php [Y-m]` after
 * month-seed.php. The plan's target is under 100 ms of PHP time for a
 * 200-event month.
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a command-line check.
$_GET['datelark_month_speed'] = $args[0] ?? '2027-03'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
// phpcs:enable

$datelark_block = '<!-- wp:datelark/month-calendar {"calendarId":"speed"} /-->';
\Datelark\Occurrences::flush_cache();
wp_cache_flush();

global $wpdb;
$datelark_q    = $wpdb->num_queries;
$datelark_t    = microtime( true );
$datelark_html = do_blocks( $datelark_block );
$datelark_cold = ( microtime( true ) - $datelark_t ) * 1000;
$datelark_cq   = $wpdb->num_queries - $datelark_q;

wp_cache_flush(); // Like a new request on a site without an object cache: transients only.
$datelark_q = $wpdb->num_queries;
$datelark_t = microtime( true );
do_blocks( $datelark_block );
$datelark_warm = ( microtime( true ) - $datelark_t ) * 1000;
$datelark_wq   = $wpdb->num_queries - $datelark_q;

WP_CLI::line( sprintf( 'Events shown: %d', substr_count( $datelark_html, 'datelark-month__item' ) ) );
WP_CLI::line( sprintf( 'Uncached: %.1f ms, %d queries', $datelark_cold, $datelark_cq ) );
WP_CLI::line( sprintf( 'Cached:   %.1f ms, %d queries', $datelark_warm, $datelark_wq ) );
