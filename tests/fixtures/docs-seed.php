<?php
/**
 * Sample content for the screenshots in the user guide.
 *
 * Run by docs-site/bin/take-screens.mjs through `wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/docs-seed.php [import|clean]`.
 *
 * - No argument: the store screenshots' month of events (screenshot-seed.php),
 *   plus what the guide shows on top: a featured, a cancelled and an online
 *   event, a series with a skipped, an extra and an edited date, and pages
 *   with the other layouts. Prints IDs and addresses as JSON on the last line.
 * - `import`: rows in the shape The Events Calendar leaves them, so the Import
 *   screen has something to find. Refuses to run on a site with real ones.
 * - `clean`: removes all of it and puts the site's settings back.
 *
 * All names, addresses and phone numbers are made up.
 *
 * @package Datelark
 */

use Datelark\Occurrences;
use Datelark\PostTypes;
use Datelark\Series;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery

global $wpdb;

// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WP-CLI passes $args.
$datelark_task = isset( $args[0] ) ? (string) $args[0] : '';

if ( 'import' === $datelark_task ) {
	$datelark_real = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type LIKE 'tribe\_%'
		AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_datelark_shot' )"
	);
	// Copies of real events count too: the clean-up removes every copy.
	$datelark_real += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_datelark_source' AND meta_value LIKE 'tec:%'" );
	if ( $datelark_real || get_option( 'datelark_import_tec' ) ) {
		WP_CLI::error( 'This site already holds data from The Events Calendar. Use an empty test site.' );
	}
	update_option( '_datelark_shot_import', 1, false );

	$datelark_now    = gmdate( 'Y-m-d H:i:s' );
	$datelark_insert = static function ( string $type, string $title, array $meta, string $content = '' ) use ( $wpdb, $datelark_now ): int {
		// Written straight into the table: the old plugin's post types do not exist here.
		$wpdb->insert(
			$wpdb->posts,
			array(
				'post_author'           => 1,
				'post_title'            => $title,
				'post_name'             => sanitize_title( $title ),
				'post_status'           => 'publish',
				'post_type'             => $type,
				'post_date'             => $datelark_now,
				'post_date_gmt'         => $datelark_now,
				'post_modified'         => $datelark_now,
				'post_modified_gmt'     => $datelark_now,
				'post_content'          => $content ? $content : '<!-- wp:paragraph --><p>Everyone is welcome.</p><!-- /wp:paragraph -->',
				'post_excerpt'          => '',
				'to_ping'               => '',
				'pinged'                => '',
				'post_content_filtered' => '',
			)
		);
		$id = (int) $wpdb->insert_id;
		foreach ( array_merge( $meta, array( '_datelark_shot' => '1' ) ) as $key => $value ) {
			$wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $id,
					'meta_key'   => $key,
					'meta_value' => (string) $value,
				)
			);
		}
		return $id;
	};

	$datelark_places = array(
		$datelark_insert( 'tribe_venue', 'Lantern Theatre', array( '_VenueCity' => 'Bristol' ) ),
		$datelark_insert( 'tribe_venue', 'Garden Pavilion', array( '_VenueCity' => 'Bristol' ) ),
	);
	$datelark_people = $datelark_insert( 'tribe_organizer', 'Quayside Events Team', array( '_OrganizerEmail' => 'events@example.org' ) );
	$datelark_insert( 'page', 'What is on', array(), '<!-- wp:shortcode -->[tribe_events]<!-- /wp:shortcode -->' );

	$datelark_day = new DateTimeImmutable( '+70 days', new DateTimeZone( 'UTC' ) );
	foreach ( array( 'Spring Plant Swap', 'Poetry Night', 'Ceramics Open Studio', 'Community Choir', 'Local History Walk', 'Film Club: Silent Classics' ) as $datelark_index => $datelark_title ) {
		$datelark_from = $datelark_day->modify( '+' . ( 3 * $datelark_index ) . ' days' )->setTime( 18, 30 );
		$datelark_to   = $datelark_from->modify( '+2 hours' );
		$datelark_insert(
			'tribe_events',
			$datelark_title,
			array(
				'_EventStartDate'      => $datelark_from->format( 'Y-m-d H:i:s' ),
				'_EventEndDate'        => $datelark_to->format( 'Y-m-d H:i:s' ),
				'_EventStartDateUTC'   => $datelark_from->format( 'Y-m-d H:i:s' ),
				'_EventEndDateUTC'     => $datelark_to->format( 'Y-m-d H:i:s' ),
				// One plain offset, so the "Worth a look" column has a note.
				'_EventTimezone'       => 2 === $datelark_index ? 'UTC+0' : 'Europe/London',
				'_EventVenueID'        => $datelark_places[ $datelark_index % 2 ],
				'_EventOrganizerID'    => $datelark_people,
				'_EventCost'           => '8',
				'_EventCurrencySymbol' => '£',
			)
		);
	}
	WP_CLI::success( 'Added sample events in the old plugin\'s shape.' );
	return;
}

// Remove an earlier run's import: the old rows, and the copies made from them.
if ( get_option( '_datelark_shot_import' ) ) {
	$datelark_rows = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_datelark_source' AND meta_value LIKE 'tec:%'" );
	foreach ( $datelark_rows as $datelark_id ) {
		wp_delete_post( (int) $datelark_id, true );
	}
	$datelark_rows = $wpdb->get_col(
		"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
		WHERE p.post_type LIKE 'tribe\_%' AND m.meta_key = '_datelark_shot'"
	);
	foreach ( $datelark_rows as $datelark_id ) {
		$wpdb->delete( $wpdb->posts, array( 'ID' => (int) $datelark_id ) );
		$wpdb->delete( $wpdb->postmeta, array( 'post_id' => (int) $datelark_id ) );
	}
	delete_option( 'datelark_import_tec' );
	delete_option( 'datelark_tec_redirects' );
	delete_option( '_datelark_shot_import' );
}

// The same settings every time, so dates and names look alike in every picture.
$datelark_settings = array(
	'blogname'        => 'Riverside Arts',
	'timezone_string' => 'Europe/London',
	'date_format'     => 'F j, Y',
	'time_format'     => 'g:i a',
	'start_of_week'   => 1,
);
$datelark_before   = get_option( '_datelark_shot_settings' );
if ( 'clean' === $datelark_task ) {
	if ( is_array( $datelark_before ) ) {
		foreach ( $datelark_before as $datelark_name => $datelark_value ) {
			update_option( $datelark_name, $datelark_value );
		}
		delete_option( '_datelark_shot_settings' );
	}
} else {
	if ( ! is_array( $datelark_before ) ) {
		$datelark_before = array();
		foreach ( array_keys( $datelark_settings ) as $datelark_name ) {
			$datelark_before[ $datelark_name ] = get_option( $datelark_name );
		}
		add_option( '_datelark_shot_settings', $datelark_before, '', false );
	}
	foreach ( $datelark_settings as $datelark_name => $datelark_value ) {
		update_option( $datelark_name, $datelark_value );
	}
}

// Everything below carries the same mark, so this also removes an earlier run.
require __DIR__ . '/screenshot-seed.php';

if ( 'clean' === $datelark_task ) {
	return;
}

/**
 * Adds an event with the marks the clean-up looks for.
 *
 * @param string $title    Title.
 * @param array  $meta     Event meta.
 * @param int    $category Category term ID.
 * @param string $content  Content.
 * @return int Post ID.
 */
function datelark_docs_event( string $title, array $meta, int $category, string $content = '' ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'    => PostTypes::EVENT,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_excerpt' => 'Suitable for all levels. No booking needed.',
			'post_content' => $content ? $content : '<!-- wp:paragraph --><p>Suitable for all levels. Come as you are, no booking needed.</p><!-- /wp:paragraph -->',
			'meta_input'   => $meta + array( '_datelark_shot' => 1 ),
		)
	);
	wp_set_object_terms( $id, array( $category ), PostTypes::CATEGORY );
	Occurrences::rebuild( $id, false );
	return $id;
}

update_post_meta( $datelark_venues['hall'], '_datelark_region', 'England' );
update_post_meta( $datelark_organizer, '_datelark_phone', '+44 117 496 0456' );
$datelark_second = (int) wp_insert_post(
	array(
		'post_type'   => PostTypes::ORGANIZER,
		'post_status' => 'publish',
		'post_title'  => 'Friends of Riverside Hall',
		'meta_input'  => array( '_datelark_shot' => 1 ),
	)
);

foreach ( array( 'Riverside Food & Music Fair', 'String Quartet by Candlelight', 'Kids Science Fair' ) as $datelark_title ) {
	update_post_meta( $datelark_ids[ $datelark_title ], '_datelark_featured', true );
}
update_post_meta( $datelark_ids['Open Mic Evening'], '_datelark_status', 'cancelled' );

$datelark_fair = $datelark_ids['Riverside Food & Music Fair'];
update_post_meta( $datelark_fair, '_datelark_organizer_ids', array( $datelark_organizer, $datelark_second ) );
update_post_meta( $datelark_fair, '_datelark_url', 'https://example.org/food-fair' );
update_post_meta( $datelark_fair, '_datelark_cost', 'Free' );

$datelark_online = datelark_docs_event(
	'Online Talk: Printmaking Today',
	array(
		'_datelark_start'         => "{$datelark_month}-19 09:00:00",
		'_datelark_end'           => "{$datelark_month}-19 10:30:00",
		'_datelark_timezone'      => 'America/New_York',
		'_datelark_online_url'    => 'https://example.org/live/printmaking',
		'_datelark_organizer_ids' => array( $datelark_organizer ),
		'_datelark_cost'          => 'Free',
	),
	$datelark_cats['Workshops']
);

// Tuesdays: the third is skipped, the fourth edited, plus one extra Saturday.
$datelark_first  = new DateTimeImmutable( 'first tuesday of ' . $datelark_month . '-01', new DateTimeZone( 'UTC' ) );
$datelark_series = datelark_docs_event(
	'Tuesday Yoga',
	array(
		'_datelark_start'         => $datelark_first->format( 'Y-m-d' ) . ' 18:00:00',
		'_datelark_end'           => $datelark_first->format( 'Y-m-d' ) . ' 19:00:00',
		'_datelark_rrule'         => 'FREQ=WEEKLY;BYDAY=TU;COUNT=8',
		'_datelark_exdates'       => array( $datelark_first->modify( '+14 days' )->format( 'Y-m-d' ) ),
		'_datelark_rdates'        => array( $datelark_first->modify( '+18 days' )->format( 'Y-m-d' ) . ' 18:00:00' ),
		'_datelark_venue_id'      => $datelark_venues['mill'],
		'_datelark_organizer_ids' => array( $datelark_organizer ),
		'_datelark_cost'          => '£6',
	),
	$datelark_cats['Workshops']
);
$datelark_edit   = Series::detach( $datelark_series, $datelark_first->modify( '+21 days' )->format( 'Y-m-d' ) );
if ( is_wp_error( $datelark_edit ) ) {
	WP_CLI::error( $datelark_edit );
}
update_post_meta( $datelark_edit, '_datelark_shot', 1 );
wp_update_post(
	array(
		'ID'          => $datelark_edit,
		'post_status' => 'publish',
	)
);
Occurrences::rebuild( $datelark_series, false );
Occurrences::flush_cache();

// An event whose content starts with the "Event summary" pattern.
$datelark_pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'datelark/event-summary' );
$datelark_summary = datelark_docs_event(
	'Printing Press Demo',
	array(
		'_datelark_start'    => "{$datelark_month}-25 14:00:00",
		'_datelark_end'      => "{$datelark_month}-25 15:00:00",
		'_datelark_venue_id' => $datelark_venues['mill'],
		'_datelark_cost'     => '£4',
	),
	$datelark_cats['Workshops'],
	(string) ( $datelark_pattern['content'] ?? '' )
);

// One family event in the following month, so a list of them has two month headings.
$datelark_next = new DateTimeImmutable( $datelark_month . '-01 +1 month', new DateTimeZone( 'UTC' ) );
datelark_docs_event(
	'Half-Term Puppet Show',
	array(
		'_datelark_start'    => $datelark_next->format( 'Y-m' ) . '-17 14:00:00',
		'_datelark_end'      => $datelark_next->format( 'Y-m' ) . '-17 15:00:00',
		'_datelark_venue_id' => $datelark_venues['hall'],
		'_datelark_cost'     => '£4',
	),
	$datelark_cats['Family']
);

$datelark_extra = array();
foreach ( array(
	'compact-list'     => array( 'Coming up', '{"count":5,"layout":"compact","showSubscribe":false}' ),
	'summary-list'     => array( 'This month in short', '{"count":10,"layout":"summary","showSubscribe":false}' ),
	'featured-list'    => array( 'Highlights', '{"count":3,"layout":"compact","onlyFeatured":true,"showSubscribe":false}' ),
	'day-numbers-list' => array( 'Family events', sprintf( '{"count":5,"categories":[%d],"showDayNumbers":true,"showExcerpt":false,"showSubscribe":false}', $datelark_cats['Family'] ) ),
	'cancelled-events' => array( 'All events', '{"count":8,"showSubscribe":false}' ),
) as $datelark_slug => $datelark_page ) {
	$datelark_extra[ $datelark_slug ] = (int) wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => $datelark_slug,
			'post_title'   => $datelark_page[0],
			'post_content' => '<!-- wp:datelark/upcoming-list ' . $datelark_page[1] . ' /-->',
			'meta_input'   => array( '_datelark_shot' => 1 ),
		)
	);
}

WP_CLI::log(
	(string) wp_json_encode(
		array(
			'month'        => $datelark_month,
			'calendar'     => $datelark_pages['events-calendar'],
			'calendarPage' => url_to_postid( $datelark_pages['events-calendar'] ),
			'upcoming'     => $datelark_pages['upcoming-events'],
			'upcomingPage' => url_to_postid( $datelark_pages['upcoming-events'] ),
			'archive'      => get_post_type_archive_link( PostTypes::EVENT ),
			'compact'      => get_permalink( $datelark_extra['compact-list'] ),
			'summary'      => get_permalink( $datelark_extra['summary-list'] ),
			'featured'     => get_permalink( $datelark_extra['featured-list'] ),
			'dayNumbers'   => get_permalink( $datelark_extra['day-numbers-list'] ),
			'list'         => get_permalink( $datelark_extra['cancelled-events'] ),
			'fair'         => $datelark_fair,
			'fairUrl'      => get_permalink( $datelark_fair ),
			'cancelledUrl' => get_permalink( $datelark_ids['Open Mic Evening'] ),
			'online'       => $datelark_online,
			'onlineUrl'    => get_permalink( $datelark_online ),
			'series'       => $datelark_series,
			'seriesUrl'    => get_permalink( $datelark_series ),
			'edit'         => $datelark_edit,
			'summaryUrl'   => get_permalink( $datelark_summary ),
			'venue'        => $datelark_venues['hall'],
			'organizer'    => $datelark_organizer,
			'category'     => $datelark_cats['Music'],
		)
	)
);
