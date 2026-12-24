<?php
/**
 * Seeds a believable month of events for the store screenshots.
 *
 * Run by `npm run screenshots` through `wp-env run cli wp eval-file
 * wp-content/plugins/datelark/tests/fixtures/screenshot-seed.php [Y-m]`
 * (default: next month). Pass `clean` instead of a month to only remove what
 * an earlier run made. It makes three colored categories, two venues, an
 * organizer, events with simple generated images, a weekly series and a
 * multi-day event, plus two pages: "Events calendar" with the month calendar
 * and "Upcoming events" with the list. It prints the IDs the screenshot
 * script needs as JSON on the last line.
 *
 * @package Datelark
 */

use Datelark\MonthView;
use Datelark\Occurrences;
use Datelark\PostTypes;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- WP-CLI passes $args.
$datelark_arg = isset( $args[0] ) ? (string) $args[0] : '';
// phpcs:enable

$datelark_old = get_posts(
	array(
		'post_type'      => array( PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER, 'page', 'attachment' ),
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_key'       => '_datelark_shot', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	)
);
foreach ( $datelark_old as $datelark_id ) {
	if ( 'attachment' === get_post_type( $datelark_id ) ) {
		wp_delete_attachment( $datelark_id, true );
	} else {
		wp_delete_post( $datelark_id, true );
	}
}
foreach ( array( 'Music', 'Workshops', 'Family' ) as $datelark_name ) {
	$datelark_term = get_term_by( 'name', $datelark_name, PostTypes::CATEGORY );
	if ( $datelark_term && get_term_meta( $datelark_term->term_id, '_datelark_shot', true ) ) {
		wp_delete_term( $datelark_term->term_id, PostTypes::CATEGORY );
	}
}
Occurrences::flush_cache();

if ( 'clean' === $datelark_arg ) {
	WP_CLI::success( 'Screenshot content removed.' );
	return;
}

$datelark_month = '' !== $datelark_arg
	? $datelark_arg
	: gmdate( 'Y-m', (int) strtotime( 'first day of next month' ) );

/**
 * Makes a soft two-color picture and adds it to the media library.
 *
 * @param string $title Image title.
 * @param int[]  $from  Top-left RGB.
 * @param int[]  $to    Bottom-right RGB.
 * @return int Attachment ID, or 0.
 */
function datelark_shot_image( string $title, array $from, array $to ): int {
	$width  = 1200;
	$height = 675;
	$image  = imagecreatetruecolor( $width, $height );
	for ( $y = 0; $y < $height; $y += 3 ) {
		$mix   = $y / $height;
		$color = imagecolorallocate(
			$image,
			(int) ( $from[0] + ( $to[0] - $from[0] ) * $mix ),
			(int) ( $from[1] + ( $to[1] - $from[1] ) * $mix ),
			(int) ( $from[2] + ( $to[2] - $from[2] ) * $mix )
		);
		imagefilledrectangle( $image, 0, $y, $width, $y + 2, $color );
	}
	$light = imagecolorallocatealpha( $image, 255, 255, 255, 90 );
	imagefilledellipse( $image, 860, 250, 520, 520, $light );
	imagefilledellipse( $image, 300, 520, 360, 360, $light );

	$upload = wp_upload_dir();
	$file   = trailingslashit( $upload['path'] ) . sanitize_file_name( $title ) . '.jpg';
	imagejpeg( $image, $file, 85 );

	$id = wp_insert_attachment(
		array(
			'post_title'     => $title,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
		),
		$file
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, '_datelark_shot', 1 );
	return (int) $id;
}

$datelark_cats = array();
foreach ( array(
	'Music'     => '#3858e9',
	'Workshops' => '#00a32a',
	'Family'    => '#d63638',
) as $datelark_name => $datelark_color ) {
	$datelark_term = wp_insert_term( $datelark_name, PostTypes::CATEGORY );
	if ( is_wp_error( $datelark_term ) ) {
		// A category of that name was already there: use it, but leave its
		// color alone and never mark it, so `clean` does not delete it.
		$datelark_term = array( 'term_id' => (int) $datelark_term->get_error_data( 'term_exists' ) );
	} else {
		update_term_meta( (int) $datelark_term['term_id'], MonthView::COLOR_META, $datelark_color );
		update_term_meta( (int) $datelark_term['term_id'], '_datelark_shot', 1 );
	}
	$datelark_term_id                = (int) $datelark_term['term_id'];
	$datelark_cats[ $datelark_name ] = $datelark_term_id;
}

$datelark_venues = array(
	'hall' => wp_insert_post(
		array(
			'post_type'   => PostTypes::VENUE,
			'post_status' => 'publish',
			'post_title'  => 'Riverside Hall',
			'meta_input'  => array(
				'_datelark_address'  => '12 Quay Street',
				'_datelark_city'     => 'Bristol',
				'_datelark_postcode' => 'BS1 4DJ',
				'_datelark_country'  => 'United Kingdom',
				'_datelark_phone'    => '+44 117 496 0123',
				'_datelark_website'  => 'https://example.org/riverside-hall',
				'_datelark_lat'      => 51.4497,
				'_datelark_lng'      => -2.5983,
				'_datelark_shot'     => 1,
			),
		)
	),
	'mill' => wp_insert_post(
		array(
			'post_type'   => PostTypes::VENUE,
			'post_status' => 'publish',
			'post_title'  => 'The Old Mill Studio',
			'meta_input'  => array(
				'_datelark_address'  => '3 Mill Lane',
				'_datelark_city'     => 'Bristol',
				'_datelark_postcode' => 'BS3 1AB',
				'_datelark_country'  => 'United Kingdom',
				'_datelark_shot'     => 1,
			),
		)
	),
);

$datelark_organizer = wp_insert_post(
	array(
		'post_type'   => PostTypes::ORGANIZER,
		'post_status' => 'publish',
		'post_title'  => 'Harbourside Arts Club',
		'meta_input'  => array(
			'_datelark_email'   => 'hello@example.org',
			'_datelark_website' => 'https://example.org/',
			'_datelark_shot'    => 1,
		),
	)
);

$datelark_images = array(
	'blue'  => datelark_shot_image( 'Concert', array( 40, 60, 160 ), array( 120, 170, 240 ) ),
	'green' => datelark_shot_image( 'Workshop', array( 20, 110, 80 ), array( 170, 220, 140 ) ),
	'red'   => datelark_shot_image( 'Family day', array( 190, 60, 70 ), array( 250, 190, 120 ) ),
	'dusk'  => datelark_shot_image( 'Jazz night', array( 50, 30, 90 ), array( 230, 120, 110 ) ),
);

/*
 * Day of the month, start, end, title, category, venue, image, cost, rule.
 * Times are site time. Day numbers suit January 2027; other months only
 * shift the week days.
 */
$datelark_events = array(
	array( 2, '19:30', '22:00', 'String Quartet by Candlelight', 'Music', 'hall', 'blue', '£18', '' ),
	array( 3, '18:00', '20:00', 'Thursday Night Jazz', 'Music', 'hall', 'dusk', '£12', 'FREQ=WEEKLY;COUNT=5' ),
	array( 5, '10:00', '12:30', 'Intro to Screen Printing', 'Workshops', 'mill', 'green', '£35', '' ),
	array( 9, '11:00', '15:00', 'Saturday Family Craft Day', 'Family', 'mill', 'red', 'Free', '' ),
	array( 8, '19:00', '21:00', 'Open Mic Evening', 'Music', 'hall', '', 'Free', '' ),
	array( 11, '14:00', '16:00', 'Watercolour for Beginners', 'Workshops', 'mill', 'green', '£28', '' ),
	array( 13, '10:00', '11:30', 'Storytime Under the Trees', 'Family', 'mill', '', 'Free', '' ),
	array( 14, '20:00', '23:00', 'Folk Session', 'Music', 'hall', '', '£8', '' ),
	array( 16, '09:30', '16:30', 'Pottery Wheel Weekend', 'Workshops', 'mill', 'green', '£120', '' ),
	array( 20, '13:00', '17:00', 'Kids Science Fair', 'Family', 'hall', 'red', '£5', '' ),
	array( 21, '19:30', '22:30', 'Brass Band Spring Concert', 'Music', 'hall', 'blue', '£15', '' ),
	array( 23, '18:30', '20:30', 'Bookbinding Basics', 'Workshops', 'mill', '', '£40', '' ),
	array( 30, '12:00', '18:00', 'Riverside Food & Music Fair', 'Family', 'hall', 'red', 'Free', '' ),
	array( 28, '19:00', '21:30', 'Choir Showcase', 'Music', 'hall', '', '£10', '' ),
);

$datelark_ids = array();
foreach ( $datelark_events as $datelark_row ) {
	list( $datelark_day, $datelark_from, $datelark_to, $datelark_title, $datelark_cat, $datelark_venue, $datelark_image, $datelark_cost, $datelark_rule ) = $datelark_row;
	$datelark_date = sprintf( '%s-%02d', $datelark_month, $datelark_day );
	if ( 'FREQ=WEEKLY;COUNT=5' === $datelark_rule ) {
		// The jazz night really is on a Thursday: the month's first one.
		$datelark_date = gmdate( 'Y-m-d', (int) strtotime( 'first thursday of ' . $datelark_month . '-01' ) );
		$datelark_rule = 'FREQ=WEEKLY;COUNT=4';
	}
	$datelark_end  = 'Pottery Wheel Weekend' === $datelark_title
		? gmdate( 'Y-m-d', (int) strtotime( $datelark_date . ' UTC +1 day' ) )
		: $datelark_date;
	$datelark_meta = array(
		'_datelark_start'         => "{$datelark_date} {$datelark_from}:00",
		'_datelark_end'           => "{$datelark_end} {$datelark_to}:00",
		'_datelark_venue_id'      => $datelark_venues[ $datelark_venue ],
		'_datelark_organizer_ids' => array( $datelark_organizer ),
		'_datelark_cost'          => $datelark_cost,
		'_datelark_shot'          => 1,
	);
	if ( '' !== $datelark_rule ) {
		$datelark_meta['_datelark_rrule'] = $datelark_rule;
	}
	$datelark_id = wp_insert_post(
		array(
			'post_type'    => PostTypes::EVENT,
			'post_status'  => 'publish',
			'post_title'   => $datelark_title,
			'post_excerpt' => 'An evening of live music by the river. Doors open thirty minutes before the start.',
			'post_content' => '<!-- wp:paragraph --><p>Join us at the venue for a relaxed event open to everyone. Bring a friend; seats are first come, first served.</p><!-- /wp:paragraph -->',
			'meta_input'   => $datelark_meta,
		)
	);
	if ( 'Music' !== $datelark_cat ) {
		wp_update_post(
			array(
				'ID'           => $datelark_id,
				'post_excerpt' => 'Everything you need is provided. Suitable for complete beginners.',
			)
		);
	}
	if ( '' !== $datelark_image && $datelark_images[ $datelark_image ] ) {
		set_post_thumbnail( $datelark_id, $datelark_images[ $datelark_image ] );
	}
	wp_set_object_terms( $datelark_id, array( $datelark_cats[ $datelark_cat ] ), PostTypes::CATEGORY );
	Occurrences::rebuild( $datelark_id, false );
	$datelark_ids[ $datelark_title ] = $datelark_id;
}
Occurrences::flush_cache();

$datelark_pages = array();
foreach ( array(
	'events-calendar' => array( 'Events calendar', '<!-- wp:datelark/month-calendar {"calendarId":"shots","align":"wide","showSearch":true,"showDateField":true} /-->' ),
	'upcoming-events' => array( 'Upcoming events', '<!-- wp:paragraph --><p>Concerts, workshops and family days by the river.</p><!-- /wp:paragraph --><!-- wp:datelark/upcoming-list {"count":3,"showImage":true,"showAllLink":true,"showSearch":true} /-->' ),
) as $datelark_slug => $datelark_page ) {
	$datelark_pages[ $datelark_slug ] = (string) get_permalink(
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $datelark_slug,
				'post_title'   => $datelark_page[0],
				'post_content' => $datelark_page[1],
				'meta_input'   => array( '_datelark_shot' => 1 ),
			)
		)
	);
}

WP_CLI::log(
	(string) wp_json_encode(
		array(
			'month'    => $datelark_month,
			'calendar' => $datelark_pages['events-calendar'],
			'upcoming' => $datelark_pages['upcoming-events'],
			'series'   => $datelark_ids['Thursday Night Jazz'],
			'event'    => $datelark_ids['String Quartet by Candlelight'],
			'event_on' => "{$datelark_month}-02",
		)
	)
);
