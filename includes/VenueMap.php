<?php
/**
 * The map of a venue on event pages, loaded only when a visitor asks for it.
 *
 * The page holds a plain link to the venue on OpenStreetMap and an empty,
 * hidden frame. Nothing is requested from the map service until the visitor
 * clicks: the shared/map script module then gives the frame its address.
 * Without JavaScript the link opens the map in a new tab.
 *
 * A venue with an address but no map position gets a plain link that looks its
 * address up on Google Maps. Datelark itself never looks an address up.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a venue's map position and builds its map.
 */
final class VenueMap {

	/**
	 * Script module that puts the map in the page.
	 */
	public const MODULE = '@datelark/map';

	/**
	 * Google Maps URLs, which need no key:
	 * https://developers.google.com/maps/documentation/urls/get-started
	 */
	private const SEARCH = 'https://www.google.com/maps/search/?api=1&query=';

	/**
	 * Zoom of the map opened by the link: streets with their names.
	 */
	private const ZOOM = 16;

	/**
	 * Half the height of the framed map, in degrees of latitude (about 330 m).
	 */
	private const HALF_HEIGHT = 0.003;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register_module' ) );
	}

	/**
	 * Registers the script module; html() enqueues it, so only pages with a
	 * map load it.
	 */
	public static function register_module(): void {
		$asset_file = DATELARK_DIR . 'build/shared/map.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;
		wp_register_script_module(
			self::MODULE,
			DATELARK_URL . 'build/shared/map.js',
			is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array( '@wordpress/interactivity' ),
			(string) ( $asset['version'] ?? DATELARK_VERSION )
		);
	}

	/**
	 * A latitude and a longitude as a position, or null when they are not one.
	 *
	 * 0, 0 is a point in the sea. It counts as "not set", because the REST API
	 * gives 0 for a number that was never saved.
	 *
	 * @param mixed $lat Latitude.
	 * @param mixed $lng Longitude.
	 * @return array{lat: float, lng: float}|null
	 */
	public static function pair( $lat, $lng ): ?array {
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( abs( $lat ) > 90 || abs( $lng ) > 180 || ( 0.0 === $lat && 0.0 === $lng ) ) {
			return null;
		}
		return array(
			'lat' => $lat,
			'lng' => $lng,
		);
	}

	/**
	 * The map position saved for a venue, or null.
	 *
	 * @param int $venue_id Venue post ID.
	 * @return array{lat: float, lng: float}|null
	 */
	public static function position( int $venue_id ): ?array {
		return self::pair( get_post_meta( $venue_id, '_datelark_lat', true ), get_post_meta( $venue_id, '_datelark_lng', true ) );
	}

	/**
	 * A position as "latitude,longitude", with a point for decimals in every language.
	 *
	 * @param array{lat: float, lng: float} $position Position.
	 */
	public static function text( array $position ): string {
		return self::number( $position['lat'] ) . ',' . self::number( $position['lng'] );
	}

	/**
	 * A coordinate with up to 6 decimals (about 10 cm).
	 *
	 * @param float $value Degrees.
	 */
	private static function number( float $value ): string {
		$text = number_format( $value, 6, '.', '' );
		$text = rtrim( rtrim( $text, '0' ), '.' );
		return '-0' === $text ? '0' : $text;
	}

	/**
	 * The map of an event's venue, or null for no map: the venue is not
	 * published or has neither a position nor a real address, or the event has
	 * moved online.
	 *
	 * @param int $venue_id Venue post ID.
	 * @param int $event_id Event post ID.
	 * @return array{link: string, embed: string, service: string}|null
	 */
	public static function get( int $venue_id, int $event_id ): ?array {
		if ( ! Directions::applies( $venue_id, $event_id ) ) {
			return null;
		}
		$position = self::position( $venue_id );
		$address  = '';
		if ( $position ) {
			$own = self::openstreetmap( $position );
		} else {
			list( $link, $address ) = Directions::to_address( self::SEARCH, $venue_id );
			if ( '' === $address ) {
				return null;
			}
			$own = array(
				'link'    => $link,
				'embed'   => '',
				'service' => 'Google Maps',
			);
		}

		/**
		 * Filters the map of a venue on event pages, to use another map
		 * service. Return '' for no map.
		 *
		 * From 1.8 it also runs for a venue that has an address but no map
		 * position: $address is then set, and `lat` and `lng` are both 0. A map
		 * for such a venue must hold 'address' => $address, or Datelark's own
		 * link is used: a callback that only knows positions would lead
		 * visitors to 0, 0, a point in the sea.
		 *
		 * @param array  $map      {
		 *     @type string $link    Address opened in a new tab.
		 *     @type string $embed   Address shown in the page after a click; '' to only link.
		 *     @type string $service Name of the map service, shown to visitors.
		 * }
		 * @param array  $position `lat` and `lng`, in degrees.
		 * @param int    $venue_id Venue post ID.
		 * @param int    $event_id Event post ID.
		 * @param string $address  Venue name and address, as plain text; '' when the venue has a map position.
		 */
		$map = apply_filters(
			'datelark_venue_map',
			$own,
			$position ?? array(
				'lat' => 0.0,
				'lng' => 0.0,
			),
			$venue_id,
			$event_id,
			$address
		);
		if ( ! is_array( $map ) || ! $map ) {
			return null;
		}
		if ( '' !== $address && ( $map['address'] ?? '' ) !== $address ) {
			$map = $own;
		}
		$link = self::address( $map['link'] ?? '' );
		if ( '' === $link ) {
			return null;
		}
		$embed = self::address( $map['embed'] ?? '' );
		if ( is_ssl() && 0 !== stripos( $embed, 'https://' ) ) {
			$embed = ''; // Browsers block an http frame in an https page.
		}
		return array(
			'link'    => $link,
			'embed'   => $embed,
			'service' => is_scalar( $map['service'] ?? '' ) ? trim( wp_strip_all_tags( (string) ( $map['service'] ?? '' ) ) ) : '',
		);
	}

	/**
	 * A full http(s) address, or ''.
	 *
	 * @param mixed $url Address.
	 */
	private static function address( $url ): string {
		return is_string( $url ) && Meta::is_web_address( $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
	}

	/**
	 * A position on OpenStreetMap. The frame's address is the one its "Share"
	 * panel gives: an area (west, south, east, north) and a marker.
	 *
	 * @param array{lat: float, lng: float} $position Position.
	 * @return array{link: string, embed: string, service: string}
	 */
	private static function openstreetmap( array $position ): array {
		$lat = $position['lat'];
		$lng = $position['lng'];
		// Degrees of longitude get shorter towards the poles; the frame is about twice as wide as high.
		$half = 2 * self::HALF_HEIGHT / max( 0.05, cos( deg2rad( $lat ) ) );
		$area = array(
			max( -180, $lng - $half ),
			max( -90, $lat - self::HALF_HEIGHT ),
			min( 180, $lng + $half ),
			min( 90, $lat + self::HALF_HEIGHT ),
		);

		$lat = self::number( $lat );
		$lng = self::number( $lng );
		return array(
			'link'    => "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lng}#map=" . self::ZOOM . "/{$lat}/{$lng}",
			'embed'   => 'https://www.openstreetmap.org/export/embed.html?bbox=' . implode( '%2C', array_map( array( self::class, 'number' ), $area ) ) . "&layer=mapnik&marker={$lat}%2C{$lng}",
			'service' => 'OpenStreetMap',
		);
	}

	/**
	 * The "Show map" link, the line that names the map service, and the empty
	 * frame the map loads in.
	 *
	 * @param int $venue_id Venue post ID.
	 * @param int $event_id Event post ID.
	 * @return string HTML, escaped; '' for no map.
	 */
	public static function html( int $venue_id, int $event_id ): string {
		$map = self::get( $venue_id, $event_id );
		if ( ! $map ) {
			return '';
		}
		$name = Calendar::plain_title( $venue_id );
		if ( '' === $name ) {
			$position = self::position( $venue_id );
			$name     = $position ? self::text( $position ) : Fields::venue_address( $venue_id );
		}

		/* translators: Accessibility text, read after "Show map" or "Open larger map". %s: venue name. */
		$new_tab = sprintf( __( 'of %s (opens in a new tab)', 'datelark' ), $name );
		$link    = '<a class="datelark-details__map-link" href="' . esc_url( $map['link'] ) . '" rel="nofollow noopener" target="_blank"';
		$note    = '';

		if ( '' === $map['embed'] ) {
			if ( '' !== $map['service'] ) {
				/* translators: %s: name of a map service, such as Google Maps. */
				$note = '<small><br />' . esc_html( sprintf( __( '%s opens in a new tab.', 'datelark' ), $map['service'] ) ) . '</small>';
			}
			return '<span class="datelark-details__map">' . $link . '>' . esc_html__( 'Show map', 'datelark' ) . '<span class="screen-reader-text"> ' . esc_html( $new_tab ) . '</span></a>' . $note . '</span>';
		}

		if ( '' !== $map['service'] ) {
			/* translators: %s: name of a map service, such as OpenStreetMap. */
			$note = '<small data-wp-bind--hidden="context.src"><br />' . esc_html( sprintf( __( 'The map comes from %s and loads when you click.', 'datelark' ), $map['service'] ) ) . '</small>';
		}
		wp_enqueue_script_module( self::MODULE );
		$context = array(
			'src'     => false,
			'embed'   => $map['embed'],
			'label'   => __( 'Show map', 'datelark' ),
			'hint'    => ' ' . $new_tab,
			/* translators: Accessibility text, read after "Show map" or "Open larger map". %s: venue name. */
			'here'    => ' ' . sprintf( __( 'of %s', 'datelark' ), $name ),
			'larger'  => __( 'Open larger map', 'datelark' ),
			'message' => '',
			'shown'   => __( 'The map is shown below.', 'datelark' ),
		);
		// The frame has no address yet, so the browser asks for nothing. Other
		// services may need more rights than OpenStreetMap does, so only its
		// frame is locked down.
		$sandbox = self::sandbox( $map['embed'] );
		$sandbox = '' !== $sandbox ? ' sandbox="' . $sandbox . '"' : '';
		/* translators: %s: venue name. */
		$title = sprintf( __( 'Map of %s', 'datelark' ), $name );

		return '<span class="datelark-details__map" data-wp-interactive="datelark/map" ' . wp_interactivity_data_wp_context( $context ) . ' data-wp-init="callbacks.ready">'
			. $link . ' data-wp-on--click="actions.show">'
			. '<span data-wp-text="context.label">' . esc_html( $context['label'] ) . '</span>'
			. '<span class="screen-reader-text" data-wp-text="context.hint">' . esc_html( $context['hint'] ) . '</span></a>'
			. $note
			. '<span class="screen-reader-text" role="status" data-wp-text="context.message"></span>'
			. '<iframe title="' . esc_attr( $title ) . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"' . $sandbox . ' hidden data-wp-bind--hidden="!context.src" data-wp-bind--src="context.src"></iframe>'
			. '</span>';
	}

	/**
	 * What the frame of OpenStreetMap may do; '' for other services, whose
	 * frame is not locked down.
	 *
	 * It keeps its own origin (allow-same-origin): without one, browsers do not
	 * say which page asks for the map images, and OpenStreetMap refuses them.
	 * On a site at the same address as the map that would undo the lock, so
	 * there the right is left out.
	 *
	 * @param string $embed Address of the frame.
	 */
	private static function sandbox( string $embed ): string {
		$host = strtolower( (string) wp_parse_url( $embed, PHP_URL_HOST ) );
		if ( 'www.openstreetmap.org' !== $host ) {
			return '';
		}
		$own = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return 'allow-scripts ' . ( $own !== $host ? 'allow-same-origin ' : '' ) . 'allow-popups allow-popups-to-escape-sandbox';
	}
}
