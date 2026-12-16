<?php
/**
 * Seeds a month of events for checking the month calendar by hand and for
 * the speed check.
 *
 * Run it with `npx wp-env run cli wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/month-seed.php [count] [Y-m]`.
 * It makes `count` events (default 200) spread over the month (default: this
 * month), a few multi-day and all-day ones, two colored categories, and a
 * "Calendar check" page with the month calendar block. Rerunning removes the
 * events it made before.
 *
 * @package Datelark
 */

use Datelark\MonthView;
use Datelark\PostTypes;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- WP-CLI passes $args.
$datelark_count = isset( $args[0] ) ? max( 1, (int) $args[0] ) : 200;
$datelark_month = isset( $args[1] ) ? (string) $args[1] : wp_date( 'Y-m' );
// phpcs:enable

$datelark_old = get_posts(
	array(
		'post_type'      => PostTypes::EVENT,
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_key'       => '_datelark_seed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	)
);
foreach ( $datelark_old as $datelark_id ) {
	wp_delete_post( $datelark_id, true );
}

$datelark_cats = array();
foreach ( array(
	'Music'  => '#1e73be',
	'Sports' => '#ffcc00',
	'Talks'  => '',
) as $datelark_name => $datelark_color ) {
	$datelark_term = term_exists( $datelark_name, PostTypes::CATEGORY );
	if ( ! $datelark_term ) {
		$datelark_term = wp_insert_term( $datelark_name, PostTypes::CATEGORY );
	}
	$datelark_term_id = (int) $datelark_term['term_id'];
	if ( '' !== $datelark_color ) {
		update_term_meta( $datelark_term_id, MonthView::COLOR_META, $datelark_color );
	}
	$datelark_cats[] = $datelark_term_id;
}

$datelark_days = (int) gmdate( 't', (int) strtotime( $datelark_month . '-01' ) );
for ( $datelark_i = 0; $datelark_i < $datelark_count; $datelark_i++ ) {
	$datelark_day   = 1 + ( $datelark_i % $datelark_days );
	$datelark_hour  = 8 + ( $datelark_i % 12 );
	$datelark_start = sprintf( '%s-%02d %02d:00:00', $datelark_month, $datelark_day, $datelark_hour );
	$datelark_long  = 0 === $datelark_i % 25;
	$datelark_end   = $datelark_long
		? gmdate( 'Y-m-d 23:59:00', (int) strtotime( $datelark_start . ' UTC +2 days' ) )
		: gmdate( 'Y-m-d H:i:s', (int) strtotime( $datelark_start . ' UTC +90 minutes' ) );

	$datelark_id = wp_insert_post(
		array(
			'post_type'   => PostTypes::EVENT,
			'post_status' => 'publish',
			'post_title'  => sprintf( 'Seed event %d', $datelark_i + 1 ),
			'meta_input'  => array(
				'_datelark_start'   => $datelark_start,
				'_datelark_end'     => $datelark_end,
				'_datelark_all_day' => $datelark_long && 0 === $datelark_i % 50,
				'_datelark_seed'    => 1,
			),
		)
	);
	wp_set_object_terms( $datelark_id, array( $datelark_cats[ $datelark_i % 3 ] ), PostTypes::CATEGORY );
	// Saving the terms after the post: rebuild so the dates follow the final post.
	\Datelark\Occurrences::rebuild( $datelark_id );
}

$datelark_page = get_page_by_path( 'calendar-check' );
if ( ! $datelark_page ) {
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => 'calendar-check',
			'post_title'   => 'Calendar check',
			'post_content' => '<!-- wp:datelark/month-calendar {"calendarId":"check"} /-->',
		)
	);
}

WP_CLI::success( sprintf( '%d events in %s.', $datelark_count, $datelark_month ) );
