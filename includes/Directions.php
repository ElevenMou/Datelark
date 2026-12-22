<?php
/**
 * The "Get directions" link of a venue.
 *
 * It is a plain link: nothing is sent to the map service, or loaded from it,
 * until a visitor clicks.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the address of the directions link.
 */
final class Directions {

	/**
	 * Google Maps URLs, which need no key:
	 * https://developers.google.com/maps/documentation/urls/get-started
	 */
	private const BASE = 'https://www.google.com/maps/dir/?api=1&destination=';

	/**
	 * Longest address Google Maps accepts.
	 */
	private const MAX_LENGTH = 2048;

	/**
	 * The address of the directions link, or '' for no link: the venue is not
	 * published or has no real address, or the event has moved online.
	 *
	 * @param int $venue_id Venue post ID.
	 * @param int $event_id Event post ID.
	 */
	public static function url( int $venue_id, int $event_id ): string {
		if ( 'publish' !== get_post_status( $venue_id ) || 'moved_online' === get_post_meta( $event_id, '_datelark_status', true ) ) {
			return '';
		}
		// A region or a country alone is not a place to go to.
		$place = '';
		foreach ( array( '_datelark_address', '_datelark_city', '_datelark_postcode' ) as $key ) {
			$place .= trim( (string) get_post_meta( $venue_id, $key, true ) );
		}
		if ( '' === $place ) {
			return '';
		}

		$address     = Fields::venue_address( $venue_id );
		$destination = trim( Calendar::plain_title( $venue_id ) . ', ' . $address, ', ' );
		if ( strlen( self::BASE . rawurlencode( $destination ) ) > self::MAX_LENGTH ) {
			$destination = $address;
		}
		$url = self::BASE . rawurlencode( $destination );
		if ( strlen( $url ) > self::MAX_LENGTH ) {
			$url = ''; // Part of an address could lead to the wrong place.
		}

		/**
		 * Filters the address of a venue's "Get directions" link, to use
		 * another map service. Return '' for no link.
		 *
		 * @param string $url         Address on Google Maps; '' when the venue's address is too long for it.
		 * @param string $destination Venue name and address, as plain text (not encoded).
		 * @param int    $venue_id    Venue post ID.
		 * @param int    $event_id    Event post ID.
		 */
		$url = apply_filters( 'datelark_directions_url', $url, $destination, $venue_id, $event_id );
		return is_string( $url ) && preg_match( '#^https?://#i', $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
	}
}
