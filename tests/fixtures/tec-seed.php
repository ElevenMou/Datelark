<?php
/**
 * Creates 300 sample events in The Events Calendar, for importer tests.
 *
 * Run on the TEC sample site (see docs/testing.md):
 *     npm run tec:seed
 *
 * Uses only TEC's public functions (tribe_create_event, tribe_create_venue,
 * tribe_create_organizer). The random generator is seeded, so every run
 * creates the same 300 events.
 *
 * @package Datelark
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! function_exists( 'tribe_create_event' ) ) {
	WP_CLI::error( 'The Events Calendar is not active on this site.' );
}

if ( get_option( 'datelark_tec_seeded' ) ) {
	WP_CLI::success( 'Sample events already exist. Run `npm run tec:reset` to start again.' );
	return;
}

mt_srand( 2027 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- Same data every run.

$datelark_cities = array(
	array( 'New York', 'NY', '10001', 'United States', 'America/New_York' ),
	array( 'London', '', 'SW1A 1AA', 'United Kingdom', 'Europe/London' ),
	array( 'Casablanca', '', '20000', 'Morocco', 'Africa/Casablanca' ),
	array( 'Paris', '', '75001', 'France', 'Europe/Paris' ),
);

// 20 venues, 5 per city.
$datelark_venues = array();
for ( $datelark_i = 1; $datelark_i <= 20; $datelark_i++ ) {
	$datelark_city     = $datelark_cities[ ( $datelark_i - 1 ) % 4 ];
	$datelark_venues[] = array(
		'id'       => tribe_create_venue(
			array(
				'Venue'       => sprintf( 'Sample Hall %02d', $datelark_i ),
				'Address'     => sprintf( '%d Sample Street', $datelark_i * 10 ),
				'City'        => $datelark_city[0],
				'State'       => $datelark_city[1],
				'Zip'         => $datelark_city[2],
				'Country'     => $datelark_city[3],
				'Phone'       => sprintf( '+1 555 01%02d', $datelark_i ),
				'URL'         => sprintf( 'https://example.com/venue-%02d', $datelark_i ),
				'ShowMap'     => 'true',
				'ShowMapLink' => 'true',
			)
		),
		'timezone' => $datelark_city[4],
	);
}

// 10 organizers.
$datelark_organizers = array();
for ( $datelark_i = 1; $datelark_i <= 10; $datelark_i++ ) {
	$datelark_organizers[] = tribe_create_organizer(
		array(
			'Organizer' => sprintf( 'Sample Organizer %02d', $datelark_i ),
			'Email'     => sprintf( 'organizer%02d@example.com', $datelark_i ),
			'Phone'     => sprintf( '+1 555 02%02d', $datelark_i ),
			'Website'   => sprintf( 'https://example.com/organizer-%02d', $datelark_i ),
		)
	);
}

// 6 categories, two of them nested.
$datelark_categories = array();
foreach ( array( 'Music', 'Talks', 'Workshops', 'Sport', 'Family', 'Online' ) as $datelark_name ) {
	$datelark_term                         = wp_insert_term( $datelark_name, 'tribe_events_cat' );
	$datelark_categories[ $datelark_name ] = is_wp_error( $datelark_term ) ? 0 : (int) $datelark_term['term_id'];
}
foreach ( array(
	'Jazz' => 'Music',
	'Kids' => 'Family',
) as $datelark_name => $datelark_parent ) {
	$datelark_term                         = wp_insert_term( $datelark_name, 'tribe_events_cat', array( 'parent' => $datelark_categories[ $datelark_parent ] ) );
	$datelark_categories[ $datelark_name ] = is_wp_error( $datelark_term ) ? 0 : (int) $datelark_term['term_id'];
}
$datelark_category_ids = array_values( array_filter( $datelark_categories ) );
$datelark_tags         = array( 'free', 'outdoor', 'beginner', 'evening', 'weekend' );

// 300 events from 1 September 2026 to 31 August 2027, so some are past and some upcoming.
$datelark_base  = new DateTimeImmutable( '2026-09-01 00:00:00' );
$datelark_kinds = array( 'timed', 'timed', 'timed', 'all_day', 'multi_day', 'overnight' );
$datelark_made  = 0;

for ( $datelark_i = 1; $datelark_i <= 300; $datelark_i++ ) {
	$datelark_venue = $datelark_venues[ mt_rand( 0, 19 ) ];
	$datelark_kind  = $datelark_kinds[ mt_rand( 0, count( $datelark_kinds ) - 1 ) ];
	$datelark_day   = $datelark_base->modify( '+' . mt_rand( 0, 364 ) . ' days' );
	$datelark_hour  = mt_rand( 8, 20 );
	$datelark_min   = array( 0, 15, 30, 45 )[ mt_rand( 0, 3 ) ];

	$datelark_start = $datelark_day->setTime( $datelark_hour, $datelark_min );
	switch ( $datelark_kind ) {
		case 'all_day':
			$datelark_end = $datelark_start;
			break;
		case 'multi_day':
			$datelark_end = $datelark_start->modify( '+' . mt_rand( 1, 4 ) . ' days' )->setTime( 17, 0 );
			break;
		case 'overnight':
			$datelark_start = $datelark_day->setTime( 22, 0 );
			$datelark_end   = $datelark_start->modify( '+5 hours' );
			break;
		default:
			$datelark_end = $datelark_start->modify( '+' . ( 60 * mt_rand( 1, 3 ) ) . ' minutes' );
	}

	$datelark_args = array(
		'post_title'          => sprintf( 'Sample event %03d (%s)', $datelark_i, str_replace( '_', ' ', $datelark_kind ) ),
		'post_content'        => sprintf( "<!-- wp:paragraph -->\n<p>Sample event %03d, created for Datelark importer tests.</p>\n<!-- /wp:paragraph -->", $datelark_i ),
		'post_excerpt'        => sprintf( 'Short description of sample event %03d.', $datelark_i ),
		'post_status'         => 0 === $datelark_i % 25 ? 'draft' : 'publish',
		'EventStartDate'      => $datelark_start->format( 'Y-m-d' ),
		'EventEndDate'        => $datelark_end->format( 'Y-m-d' ),
		'EventStartHour'      => $datelark_start->format( 'H' ),
		'EventStartMinute'    => $datelark_start->format( 'i' ),
		'EventEndHour'        => $datelark_end->format( 'H' ),
		'EventEndMinute'      => $datelark_end->format( 'i' ),
		'EventTimezone'       => $datelark_venue['timezone'],
		'Venue'               => array( 'VenueID' => $datelark_venue['id'] ),
		'Organizer'           => array( 'OrganizerID' => array( $datelark_organizers[ mt_rand( 0, 9 ) ] ) ),
		'EventURL'            => 0 === $datelark_i % 3 ? sprintf( 'https://example.com/event-%03d', $datelark_i ) : '',
		'EventCost'           => array( '', '0', '10', '25.50', '5 - 15' )[ mt_rand( 0, 4 ) ],
		'EventCurrencySymbol' => '$',
	);
	if ( 'all_day' === $datelark_kind ) {
		$datelark_args['EventAllDay'] = 'yes';
	}

	$datelark_event_id = tribe_create_event( $datelark_args );
	if ( ! $datelark_event_id || is_wp_error( $datelark_event_id ) ) {
		WP_CLI::warning( "Could not create sample event {$datelark_i}." );
		continue;
	}

	wp_set_object_terms( $datelark_event_id, array( $datelark_category_ids[ mt_rand( 0, count( $datelark_category_ids ) - 1 ) ] ), 'tribe_events_cat' );
	wp_set_object_terms( $datelark_event_id, array( $datelark_tags[ mt_rand( 0, 4 ) ] ), 'post_tag' );
	++$datelark_made;
}

update_option( 'datelark_tec_seeded', gmdate( 'c' ), false );
WP_CLI::success( "Created {$datelark_made} sample events, 20 venues and 10 organizers." );
