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
	 * Whether visitors are led to the venue: it is published, and the event
	 * has not moved online. The map follows the same rule.
	 *
	 * @param int $venue_id Venue post ID.
	 * @param int $event_id Event post ID.
	 */
	public static function applies( int $venue_id, int $event_id ): bool {
		return 'publish' === get_post_status( $venue_id ) && 'moved_online' !== get_post_meta( $event_id, '_datelark_status', true );
	}

	/**
	 * A Google Maps address for a venue's name and address, and those as plain
	 * text. Both are '' when the venue has no real address: a region or a
	 * country alone is not a place to go to. Only the first is '' when the
	 * venue's address is too long for Google Maps, because part of an address
	 * could lead to the wrong place.
	 *
	 * @param string $base     Address up to the place.
	 * @param int    $venue_id Venue post ID.
	 * @return array{0: string, 1: string}
	 */
	public static function to_address( string $base, int $venue_id ): array {
		$real = '';
		foreach ( array( '_datelark_address', '_datelark_city', '_datelark_postcode' ) as $key ) {
			$real .= trim( (string) get_post_meta( $venue_id, $key, true ) );
		}
		if ( '' === $real ) {
			return array( '', '' );
		}
		$address = Fields::venue_address( $venue_id );
		$place   = trim( Calendar::plain_title( $venue_id ) . ', ' . $address, ', ' );
		if ( strlen( $base . rawurlencode( $place ) ) > self::MAX_LENGTH ) {
			$place = $address;
		}
		$url = $base . rawurlencode( $place );
		return array( strlen( $url ) > self::MAX_LENGTH ? '' : $url, $place );
	}

	/**
	 * The address of the directions link, or '' for no link: the venue is not
	 * published or has neither a real address nor a map position, or the event
	 * has moved online.
	 *
	 * @param int $venue_id Venue post ID.
	 * @param int $event_id Event post ID.
	 */
	public static function url( int $venue_id, int $event_id ): string {
		if ( ! self::applies( $venue_id, $event_id ) ) {
			return '';
		}
		list( $url, $destination ) = self::to_address( self::BASE, $venue_id );
		if ( '' === $destination ) {
			$position = VenueMap::position( $venue_id );
			if ( ! $position ) {
				return '';
			}
			$destination = VenueMap::text( $position );
			$url         = self::BASE . rawurlencode( $destination );
		}

		/**
		 * Filters the address of a venue's "Get directions" link, to use
		 * another map service. Return '' for no link.
		 *
		 * @param string $url         Address on Google Maps; '' when the venue's address is too long for it.
		 * @param string $destination Venue name and address, as plain text (not encoded); "latitude,longitude" when it has no address.
		 * @param int    $venue_id    Venue post ID.
		 * @param int    $event_id    Event post ID.
		 */
		$url = apply_filters( 'datelark_directions_url', $url, $destination, $venue_id, $event_id );
		return is_string( $url ) && preg_match( '#^https?://#i', $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
	}
}
