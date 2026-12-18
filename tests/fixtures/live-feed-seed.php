<?php
/**
 * Events for the live subscribe test (docs/testing.md, "Live feed test"):
 * every kind of date a calendar app can get wrong, in a "Live test" category
 * so the category feed holds only these.
 *
 * Run it with `npx wp-env run cli wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/live-feed-seed.php`. Rerunning
 * replaces the events it made before. Prints the expected times.
 *
 * @package Datelark
 */

use Datelark\Feed;
use Datelark\Occurrences;
use Datelark\PostTypes;

defined( 'ABSPATH' ) || exit;

$datelark_old = get_posts(
	array(
		'post_type'      => PostTypes::EVENT,
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_key'       => '_datelark_live_test', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	)
);
foreach ( $datelark_old as $datelark_id ) {
	wp_delete_post( $datelark_id, true );
}

$datelark_term = term_exists( 'Live test', PostTypes::CATEGORY );
$datelark_term = $datelark_term ? $datelark_term : wp_insert_term( 'Live test', PostTypes::CATEGORY );
$datelark_cat  = (int) $datelark_term['term_id'];

// Title => meta. An empty time zone follows the site's.
$datelark_events = array(
	'LT1 One-off, follows site'          => array( '2027-03-10 19:00:00', '2027-03-10 21:00:00', '', array() ),
	'LT2 One-off, New York'              => array( '2027-03-11 19:00:00', '2027-03-11 21:00:00', 'America/New_York', array() ),
	'LT3 All day'                        => array( '2027-03-12 00:00:00', '2027-03-12 23:59:00', '', array( '_datelark_all_day' => true ) ),
	'LT4 Three days, all day'            => array( '2027-03-19 00:00:00', '2027-03-21 23:59:00', '', array( '_datelark_all_day' => true ) ),
	'LT5 Overnight'                      => array( '2027-03-13 22:00:00', '2027-03-14 02:00:00', '', array() ),
	'LT6 Weekly across clock changes'    => array(
		'2027-03-02 19:00:00',
		'2027-03-02 20:00:00',
		'',
		array(
			'_datelark_rrule'   => 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20270406',
			'_datelark_exdates' => array( '2027-03-23' ),
			'_datelark_rdates'  => array( '2027-03-25 19:00:00' ),
		),
	),
	'LT7 Password protected (not shown)' => array( '2027-03-15 10:00:00', '2027-03-15 11:00:00', '', array() ),
	'LT8 Draft (not shown)'              => array( '2027-03-16 10:00:00', '2027-03-16 11:00:00', '', array() ),
);

foreach ( $datelark_events as $datelark_title => list( $datelark_start, $datelark_end, $datelark_zone, $datelark_extra ) ) {
	$datelark_id = wp_insert_post(
		array(
			'post_type'     => PostTypes::EVENT,
			'post_status'   => str_starts_with( $datelark_title, 'LT8' ) ? 'draft' : 'publish',
			'post_password' => str_starts_with( $datelark_title, 'LT7' ) ? 'secret' : '',
			'post_title'    => $datelark_title,
			'meta_input'    => array_merge(
				array(
					'_datelark_start'     => $datelark_start,
					'_datelark_end'       => $datelark_end,
					'_datelark_timezone'  => $datelark_zone,
					'_datelark_live_test' => 1,
				),
				$datelark_extra
			),
		)
	);
	wp_set_object_terms( $datelark_id, array( $datelark_cat ), PostTypes::CATEGORY );
	Occurrences::rebuild( $datelark_id );
}

WP_CLI::success( 'Live test events made. Site time zone: ' . wp_timezone_string() );
WP_CLI::line( 'Category feed: ' . Feed::url( $datelark_cat ) );
