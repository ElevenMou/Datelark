<?php
/**
 * The columns an events file can have, and which header means which.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Fields, header matching and the template.
 */
final class FileColumns {

	/**
	 * Headers that mean each field, in lower case with single spaces. The first
	 * one of each is the template's. The others come from Google Calendar's and
	 * The Events Calendar's files, and from what people commonly write.
	 */
	private const HEADERS = array(
		'title'             => array( 'title', 'subject', 'event name', 'event title', 'event', 'name', 'summary' ),
		'start_date'        => array( 'start date', 'event start date', 'date', 'event date', 'start' ),
		'start_time'        => array( 'start time', 'event start time', 'time' ),
		'end_date'          => array( 'end date', 'event end date', 'end' ),
		'end_time'          => array( 'end time', 'event end time' ),
		'all_day'           => array( 'all day', 'all day event', 'event all day' ),
		'timezone'          => array( 'time zone', 'timezone', 'event time zone', 'event timezone' ),
		'description'       => array( 'description', 'event description', 'details' ),
		'excerpt'           => array( 'excerpt', 'event excerpt', 'short description' ),
		'venue'             => array( 'venue', 'location', 'event venue name', 'venue name', 'event venue', 'place', 'where' ),
		'venue_address'     => array( 'venue address', 'address', 'street' ),
		'venue_city'        => array( 'venue city', 'city', 'town' ),
		'venue_region'      => array( 'venue region', 'venue state province', 'venue state', 'venue province', 'region', 'state', 'county' ),
		'venue_postcode'    => array( 'venue postcode', 'venue zip', 'venue postal code', 'postcode', 'zip', 'zip code', 'postal code' ),
		'venue_country'     => array( 'venue country', 'country' ),
		'organizers'        => array( 'organizers', 'organizer', 'organisers', 'organiser', 'event organizers', 'event organizer', 'event organizer name', 'event organizer name s', 'organizer name', 'organizer names' ),
		'categories'        => array( 'categories', 'category', 'event category', 'event categories' ),
		'tags'              => array( 'tags', 'tag', 'event tags' ),
		'cost'              => array( 'cost', 'price', 'event cost' ),
		'currency'          => array( 'currency symbol', 'event currency symbol' ),
		'currency_position' => array( 'currency position', 'event currency position' ),
		'url'               => array( 'website', 'event website', 'url', 'link', 'event url' ),
		'online_url'        => array( 'online link', 'online url', 'meeting link', 'virtual link' ),
		'status'            => array( 'status', 'event status' ),
		'status_reason'     => array( 'status reason', 'event status reason' ),
		'featured'          => array( 'featured', 'featured event', 'event featured' ),
		'hidden'            => array( 'hidden from lists', 'hide from event listings', 'hide from lists', 'hide event from listings', 'hidden' ),
		'rrule'             => array( 'repeat rule', 'rrule', 'recurrence rule' ),
		'private'           => array( 'private' ),
		'id'                => array( 'id', 'event id', 'uid' ),
	);

	/**
	 * Fields a file must have.
	 */
	public const REQUIRED = array( 'title', 'start_date' );

	/**
	 * Every field and its name on the screen.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'title'             => __( 'Title', 'datelark' ),
			'start_date'        => __( 'Start date', 'datelark' ),
			'start_time'        => __( 'Start time', 'datelark' ),
			'end_date'          => __( 'End date', 'datelark' ),
			'end_time'          => __( 'End time', 'datelark' ),
			'all_day'           => __( 'All day (yes or no)', 'datelark' ),
			'timezone'          => __( 'Time zone', 'datelark' ),
			'description'       => __( 'Description', 'datelark' ),
			'excerpt'           => __( 'Excerpt', 'datelark' ),
			'venue'             => __( 'Venue name', 'datelark' ),
			'venue_address'     => __( 'Venue address', 'datelark' ),
			'venue_city'        => __( 'Venue city', 'datelark' ),
			'venue_region'      => __( 'Venue region', 'datelark' ),
			'venue_postcode'    => __( 'Venue postcode', 'datelark' ),
			'venue_country'     => __( 'Venue country', 'datelark' ),
			'organizers'        => __( 'Organizers', 'datelark' ),
			'categories'        => __( 'Categories', 'datelark' ),
			'tags'              => __( 'Tags', 'datelark' ),
			'cost'              => __( 'Cost', 'datelark' ),
			'currency'          => __( 'Currency symbol', 'datelark' ),
			'currency_position' => __( 'Currency position (prefix or suffix)', 'datelark' ),
			'url'               => __( 'Website', 'datelark' ),
			'online_url'        => __( 'Online link', 'datelark' ),
			'status'            => __( 'Status', 'datelark' ),
			'status_reason'     => __( 'Status reason', 'datelark' ),
			'featured'          => __( 'Featured (yes or no)', 'datelark' ),
			'hidden'            => __( 'Hidden from lists (yes or no)', 'datelark' ),
			'rrule'             => __( 'Repeat rule', 'datelark' ),
			'private'           => __( 'Private (yes or no)', 'datelark' ),
			'id'                => __( 'ID', 'datelark' ),
		);
	}

	/**
	 * Matches a file's headers to fields. The first column of each kind wins.
	 *
	 * @param string[] $headers Header row.
	 * @return array<string, int> Field => column number, from 0.
	 */
	public static function guess( array $headers ): array {
		$map = array();
		foreach ( self::HEADERS as $field => $names ) {
			foreach ( $names as $name ) {
				foreach ( $headers as $column => $header ) {
					if ( self::plain( (string) $header ) === $name && ! in_array( $column, $map, true ) ) {
						$map[ $field ] = (int) $column;
						continue 3;
					}
				}
			}
		}
		return $map;
	}

	/**
	 * Keeps the usable parts of a chosen match.
	 *
	 * @param array<string, mixed> $map     Field => column number.
	 * @param int                  $columns Columns in the file.
	 * @return array<string, int>|\WP_Error
	 */
	public static function check( array $map, int $columns ) {
		$clean = array();
		foreach ( array_keys( self::HEADERS ) as $field ) {
			if ( isset( $map[ $field ] ) && is_numeric( $map[ $field ] ) && $map[ $field ] >= 0 && $map[ $field ] < $columns ) {
				$clean[ $field ] = (int) $map[ $field ];
			}
		}
		foreach ( self::REQUIRED as $field ) {
			if ( ! isset( $clean[ $field ] ) ) {
				return new \WP_Error(
					'datelark_file_columns',
					/* translators: %s: name of a field, such as "Start date". */
					sprintf( __( 'Choose the column that holds this: %s.', 'datelark' ), self::labels()[ $field ] ),
					array( 'status' => 400 )
				);
			}
		}
		return $clean;
	}

	/**
	 * A small file to start from: every column, and two example events.
	 */
	public static function template(): string {
		$year    = (int) wp_date( 'Y' ) + 1;
		$headers = array( 'ID', 'Title', 'Start Date', 'Start Time', 'End Date', 'End Time', 'All Day', 'Time Zone', 'Description', 'Excerpt', 'Venue', 'Venue Address', 'Venue City', 'Venue Region', 'Venue Postcode', 'Venue Country', 'Organizers', 'Categories', 'Tags', 'Cost', 'Website', 'Online Link', 'Status', 'Status Reason', 'Featured', 'Hidden from lists', 'Repeat Rule', 'Private' );
		$rows    = array(
			array(
				'ID'             => '1',
				'Title'          => 'Pottery evening',
				'Start Date'     => $year . '-03-04',
				'Start Time'     => '19:00',
				'End Date'       => $year . '-03-04',
				'End Time'       => '21:00',
				'Description'    => 'Bring an apron. Clay is included.',
				'Venue'          => 'Harbour Studio',
				'Venue Address'  => '12 Quay Street',
				'Venue City'     => 'Whitby',
				'Venue Postcode' => 'YO21 3PU',
				'Venue Country'  => 'United Kingdom',
				'Organizers'     => 'Clay Club',
				'Categories'     => 'Workshops, Evenings',
				'Cost'           => '£15',
				'Website'        => 'https://example.com/pottery',
				'Repeat Rule'    => 'FREQ=WEEKLY;COUNT=6',
			),
			array(
				'ID'         => '2',
				'Title'      => 'Summer fair',
				'Start Date' => $year . '-07-18',
				'End Date'   => $year . '-07-19',
				'All Day'    => 'yes',
				'Venue'      => 'Town Green',
				'Categories' => 'Festivals',
				'Cost'       => 'Free',
				'Featured'   => 'yes',
			),
		);

		$lines = array( $headers );
		foreach ( $rows as $row ) {
			$lines[] = array_map( static fn( $header ) => $row[ $header ] ?? '', $headers );
		}
		$text = '';
		foreach ( $lines as $line ) {
			$text .= implode( ',', array_map( static fn( $cell ) => '"' . str_replace( '"', '""', $cell ) . '"', $line ) ) . "\r\n";
		}
		// The mark makes Excel read the file as UTF-8.
		return "\xEF\xBB\xBF" . $text;
	}

	/**
	 * A header in lower case, with anything but letters and numbers as one space.
	 *
	 * @param string $header Header.
	 */
	private static function plain( string $header ): string {
		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', strtolower( $header ) ) );
	}
}
