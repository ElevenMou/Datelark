<?php
/**
 * Seeds a busy site for the speed check: 950 one-off events spread over a
 * year, 50 weekly series, three categories, ten venues, and pages with the
 * month calendar and the upcoming list.
 *
 * Run it with `npx wp-env run cli wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/site-seed.php [year]` (default:
 * next year). Rerunning removes the events and venues it made before.
 * Then run site-speed.php.
 *
 * @package Datelark
 */

use Datelark\Occurrences;
use Datelark\PostTypes;

defined( 'ABSPATH' ) || exit;

$datelark_year = isset( $args[0] ) ? (int) $args[0] : (int) wp_date( 'Y' ) + 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

foreach ( array( PostTypes::EVENT, PostTypes::VENUE ) as $datelark_type ) {
	$datelark_old = get_posts(
		array(
			'post_type'      => $datelark_type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_datelark_seed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);
	foreach ( $datelark_old as $datelark_id ) {
		wp_delete_post( $datelark_id, true );
	}
}

$datelark_cats = array();
foreach ( array( 'Music', 'Sports', 'Talks' ) as $datelark_name ) {
	$datelark_term   = term_exists( $datelark_name, PostTypes::CATEGORY );
	$datelark_term   = $datelark_term ? $datelark_term : wp_insert_term( $datelark_name, PostTypes::CATEGORY );
	$datelark_cats[] = (int) $datelark_term['term_id'];
}

$datelark_venues = array();
for ( $datelark_i = 1; $datelark_i <= 10; $datelark_i++ ) {
	$datelark_venues[] = wp_insert_post(
		array(
			'post_type'   => PostTypes::VENUE,
			'post_status' => 'publish',
			'post_title'  => sprintf( 'Seed venue %d', $datelark_i ),
			'meta_input'  => array( '_datelark_seed' => 1 ),
		)
	);
}

wp_defer_term_counting( true );
for ( $datelark_i = 0; $datelark_i < 1000; $datelark_i++ ) {
	$datelark_series = $datelark_i >= 950;
	$datelark_day    = (int) floor( $datelark_i * 365 / 950 ) % 365;
	$datelark_start  = gmdate( 'Y-m-d', (int) strtotime( "{$datelark_year}-01-01 UTC +{$datelark_day} days" ) ) . sprintf( ' %02d:00:00', 8 + ( $datelark_i % 12 ) );
	if ( $datelark_series ) {
		$datelark_start = sprintf( '%d-01-%02d 18:00:00', $datelark_year, 1 + ( $datelark_i % 28 ) );
	}
	$datelark_meta = array(
		'_datelark_start'    => $datelark_start,
		'_datelark_end'      => gmdate( 'Y-m-d H:i:s', (int) strtotime( $datelark_start . ' UTC +90 minutes' ) ),
		'_datelark_venue_id' => $datelark_venues[ $datelark_i % 10 ],
		'_datelark_seed'     => 1,
	);
	if ( $datelark_series ) {
		$datelark_meta['_datelark_rrule'] = 'FREQ=WEEKLY;UNTIL=' . $datelark_year . '1231';
	}
	$datelark_id = wp_insert_post(
		array(
			'post_type'    => PostTypes::EVENT,
			'post_status'  => 'publish',
			'post_title'   => sprintf( $datelark_series ? 'Seed series %d' : 'Seed event %d', $datelark_i + 1 ),
			'post_content' => '<!-- wp:paragraph --><p>Seed event.</p><!-- /wp:paragraph -->',
			'meta_input'   => $datelark_meta,
		)
	);
	wp_set_object_terms( $datelark_id, array( $datelark_cats[ $datelark_i % 3 ] ), PostTypes::CATEGORY );
	Occurrences::rebuild( $datelark_id, false );
}
wp_defer_term_counting( false );
Occurrences::flush_cache();

foreach ( array(
	'speed-month' => '<!-- wp:datelark/month-calendar {"calendarId":"speed"} /-->',
	'speed-list'  => '<!-- wp:datelark/upcoming-list /-->',
	'speed-plain' => '<!-- wp:paragraph --><p>No calendar here.</p><!-- /wp:paragraph -->',
) as $datelark_slug => $datelark_content ) {
	if ( ! get_page_by_path( $datelark_slug ) ) {
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $datelark_slug,
				'post_title'   => $datelark_slug,
				'post_content' => $datelark_content,
			)
		);
	}
}

WP_CLI::success( sprintf( '950 events and 50 weekly series in %d.', $datelark_year ) );
