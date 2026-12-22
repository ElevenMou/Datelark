<?php
/**
 * Puts a few events in the shape The Events Calendar leaves them, for the
 * importer browser test. The old plugin is not installed on the tests site,
 * so the rows are written straight into the tables.
 *
 * Run by tests/e2e/importer.spec.js:
 *     wp eval-file wp-content/plugins/datelark/tests/fixtures/tec-e2e-seed.php
 *
 * Safe to run again: it first removes what an earlier run left.
 *
 * @package Datelark
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery

// Remove an earlier run: old rows marked for this test, and their copies.
$datelark_old = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_datelark_e2e'" );
foreach ( $datelark_old as $datelark_id ) {
	$wpdb->delete( $wpdb->posts, array( 'ID' => (int) $datelark_id ) );
	$wpdb->delete( $wpdb->postmeta, array( 'post_id' => (int) $datelark_id ) );
}
$datelark_copies = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_datelark_source' AND meta_value LIKE 'tec:%'" );
foreach ( $datelark_copies as $datelark_id ) {
	wp_delete_post( (int) $datelark_id, true );
}
delete_option( 'datelark_import_tec' );
delete_option( 'datelark_tec_redirects' );
delete_option( 'datelark_tec_shortcodes' );

$datelark_now = gmdate( 'Y-m-d H:i:s' );

/**
 * Inserts one old post with its meta.
 *
 * @param string               $type  Old post type.
 * @param string               $title Title.
 * @param array<string, mixed> $meta  Meta.
 * @return int Post ID.
 */
$datelark_insert = static function ( string $type, string $title, array $meta ) use ( $wpdb, $datelark_now ): int {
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
			'post_content'          => '<!-- wp:paragraph --><p>' . $title . '</p><!-- /wp:paragraph -->',
			'post_excerpt'          => '',
			'to_ping'               => '',
			'pinged'                => '',
			'post_content_filtered' => '',
		)
	);
	$id = (int) $wpdb->insert_id;
	foreach ( array_merge( $meta, array( '_datelark_e2e' => '1' ) ) as $key => $value ) {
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

$datelark_venue     = $datelark_insert( 'tribe_venue', 'E2E Old Hall', array( '_VenueCity' => 'Casablanca' ) );
$datelark_organizer = $datelark_insert( 'tribe_organizer', 'E2E Old Organizer', array( '_OrganizerEmail' => 'old@example.com' ) );

$datelark_day = new DateTimeImmutable( '+10 days', new DateTimeZone( 'UTC' ) );
foreach ( array( 'E2E summer fair', 'E2E book club', 'E2E jazz night' ) as $datelark_index => $datelark_title ) {
	$datelark_start = $datelark_day->modify( "+{$datelark_index} days" )->setTime( 19, 0 );
	$datelark_insert(
		'tribe_events',
		$datelark_title,
		array(
			'_EventStartDate'      => $datelark_start->format( 'Y-m-d H:i:s' ),
			'_EventEndDate'        => $datelark_start->modify( '+2 hours' )->format( 'Y-m-d H:i:s' ),
			'_EventStartDateUTC'   => $datelark_start->format( 'Y-m-d H:i:s' ),
			'_EventEndDateUTC'     => $datelark_start->modify( '+2 hours' )->format( 'Y-m-d H:i:s' ),
			'_EventTimezone'       => 0 === $datelark_index ? 'UTC+1' : 'UTC',
			'_EventVenueID'        => $datelark_venue,
			'_EventOrganizerID'    => $datelark_organizer,
			'_EventCost'           => '10',
			'_EventCurrencySymbol' => '$',
		)
	);
}

// A repeating class: 12 weekly dates, one post each, and a rule with no end, as versions before 6 saved it.
$datelark_first  = $datelark_day->modify( '+5 days' )->setTime( 18, 0 );
$datelark_series = $datelark_insert(
	'tribe_events',
	'E2E yoga class',
	array(
		'_EventStartDate'       => $datelark_first->format( 'Y-m-d H:i:s' ),
		'_EventEndDate'         => $datelark_first->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
		'_EventStartDateUTC'    => $datelark_first->format( 'Y-m-d H:i:s' ),
		'_EventEndDateUTC'      => $datelark_first->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
		'_EventTimezone'        => 'UTC',
		'_EventRecurrence'      => serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the old plugin's own format.
			array(
				'rules'       => array(
					array(
						'type'           => 'Custom',
						'custom'         => array(
							'type'     => 'Weekly',
							'interval' => 1,
						),
						'end-type'       => 'Never',
						'EventStartDate' => $datelark_first->format( 'Y-m-d H:i:s' ),
					),
				),
				'exclusions'  => array(),
				'description' => null,
			)
		),
		'_yoast_wpseo_title'    => 'Yoga in Casablanca',
		'_yoast_wpseo_metadesc' => 'A weekly class for everyone.',
	)
);
for ( $datelark_week = 1; $datelark_week < 12; $datelark_week++ ) {
	$datelark_start = $datelark_first->modify( "+{$datelark_week} weeks" );
	$datelark_child = $datelark_insert(
		'tribe_events',
		'E2E yoga class',
		array(
			'_EventStartDate'    => $datelark_start->format( 'Y-m-d H:i:s' ),
			'_EventEndDate'      => $datelark_start->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
			'_EventStartDateUTC' => $datelark_start->format( 'Y-m-d H:i:s' ),
			'_EventEndDateUTC'   => $datelark_start->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
			'_EventTimezone'     => 'UTC',
		)
	);
	$wpdb->update( $wpdb->posts, array( 'post_parent' => $datelark_series ), array( 'ID' => $datelark_child ) );
}

// Two pages with old shortcodes: one Datelark can answer, one it cannot.
foreach ( array(
	'E2E old month page' => '[tribe_events view="month"]',
	'E2E old tag page'   => '[tribe_events tag="outdoor"]',
) as $datelark_title => $datelark_content ) {
	$wpdb->update( $wpdb->posts, array( 'post_content' => $datelark_content ), array( 'ID' => $datelark_insert( 'page', $datelark_title, array() ) ) );
}

// phpcs:enable

WP_CLI::success( 'Added 4 old events, 1 venue, 1 organizer and 2 pages.' );
