<?php
/**
 * Times the month calendar, the upcoming list and the calendar feed on the
 * site made by site-seed.php, without and with their caches.
 *
 * Run it with `npx wp-env run cli wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/site-speed.php [Y-m]`. Targets
 * (docs/testing.md): month under 100 ms uncached and 20 ms cached, feed under
 * 300 ms uncached. Times on Windows Docker run slower than on a host.
 *
 * @package Datelark
 */

defined( 'ABSPATH' ) || exit;

$_GET['datelark_month_speed'] = $args[0] ?? ( (int) wp_date( 'Y' ) + 1 ) . '-03'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.NonceVerification.Recommended

/**
 * Runs a callback twice, flushing every cache before the first run and the
 * in-memory cache before the second (like a new request with transients).
 *
 * @param string   $label Name.
 * @param callable $work  Work.
 */
$datelark_time = static function ( string $label, callable $work ): void {
	global $wpdb;
	\Datelark\Occurrences::flush_cache();
	wp_cache_flush();
	$runs = array();
	for ( $i = 0; $i < 2; $i++ ) {
		$q = $wpdb->num_queries;
		$t = microtime( true );
		$work();
		$runs[] = sprintf( '%.1f ms, %d queries', ( microtime( true ) - $t ) * 1000, $wpdb->num_queries - $q );
		wp_cache_flush();
	}
	WP_CLI::line( sprintf( '%-14s uncached %-24s cached %s', $label, $runs[0], $runs[1] ) );
};

$datelark_time(
	'Month',
	static function () {
		do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"speed"} /-->' );
	}
);
$datelark_time(
	'Upcoming list',
	static function () {
		do_blocks( '<!-- wp:datelark/upcoming-list /-->' );
	}
);
$datelark_time(
	'Feed',
	static function () {
		\Datelark\Feed::build();
	}
);
