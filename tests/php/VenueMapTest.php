<?php
/**
 * The map of a venue: its position, its addresses, when there is none, and
 * the column on the Venues screen.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Details;
use Datelark\PostTypes;
use Datelark\VenueList;
use Datelark\VenueMap;

/**
 * Renders events with venues on every side of the globe.
 */
class VenueMapTest extends TestCase {

	private const FRAME = '<iframe';

	public function tear_down(): void {
		unset( $_SERVER['HTTPS'] );
		wp_dequeue_script_module( VenueMap::MODULE );
		parent::tear_down();
	}

	/**
	 * Creates a venue.
	 *
	 * @param mixed  $lat    Latitude; null for none.
	 * @param mixed  $lng    Longitude; null for none.
	 * @param string $status Post status.
	 * @param string $title  Name.
	 */
	private function venue( $lat = 33.5931, $lng = -7.6203, string $status = 'publish', string $title = 'City Hall' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_title'  => $title,
				'post_status' => $status,
				'meta_input'  => array_filter(
					array(
						'_datelark_lat' => $lat,
						'_datelark_lng' => $lng,
					),
					static fn( $value ) => null !== $value
				),
			)
		);
	}

	/**
	 * Creates an event at a venue.
	 *
	 * @param int                   $venue Venue ID.
	 * @param array<string, string> $meta  More meta, without the prefix.
	 */
	private function event( int $venue, array $meta = array() ): int {
		$input = array();
		foreach ( $meta + array(
			'start'    => '2027-02-20 10:00:00',
			'end'      => '2027-02-20 11:00:00',
			'timezone' => 'UTC',
			'venue_id' => $venue,
		) as $key => $value ) {
			$input[ '_datelark_' . $key ] = $value;
		}
		return self::factory()->post->create(
			array(
				'post_type'  => PostTypes::EVENT,
				'post_title' => 'Town meeting',
				'meta_input' => $input,
			)
		);
	}

	/**
	 * Whether the map's script is enqueued.
	 */
	private function script_loads(): bool {
		ob_start();
		wp_script_modules()->print_enqueued_script_modules();
		return str_contains( (string) ob_get_clean(), 'build/shared/map.js' );
	}

	public function test_link_and_frame_hold_the_position(): void {
		foreach ( array(
			array( 33.5931, -7.6203, '33.5931', '-7.6203' ),
			array( '-33.8567844', '151.2152967', '-33.856784', '151.215297' ),
			array( 0, 32.58, '0', '32.58' ),
			array( -0.0000001, 100, '0', '100' ),
			array( 90, -180, '90', '-180' ),
			array( -90, 180, '-90', '180' ),
		) as list( $lat, $lng, $shown_lat, $shown_lng ) ) {
			$venue = $this->venue( $lat, $lng );
			$map   = VenueMap::get( $venue, $this->event( $venue ) );
			$this->assertIsArray( $map );
			$this->assertSame( "https://www.openstreetmap.org/?mlat={$shown_lat}&mlon={$shown_lng}#map=16/{$shown_lat}/{$shown_lng}", $map['link'] );
			$this->assertStringStartsWith( 'https://www.openstreetmap.org/export/embed.html?bbox=', $map['embed'] );
			parse_str( (string) wp_parse_url( $map['embed'], PHP_URL_QUERY ), $query );
			$this->assertSame( "{$shown_lat},{$shown_lng}", $query['marker'] );

			// West, south, east, north, around the marker and on the globe.
			list( $west, $south, $east, $north ) = array_map( 'floatval', explode( ',', $query['bbox'] ) );
			$this->assertLessThan( $east, $west );
			$this->assertLessThan( $north, $south );
			$this->assertTrue( $west >= -180 && $east <= 180 && $south >= -90 && $north <= 90 );
			$this->assertTrue( $west <= (float) $shown_lng && $east >= (float) $shown_lng );
			$this->assertTrue( $south <= (float) $shown_lat && $north >= (float) $shown_lat );
		}
	}

	public function test_page_holds_a_link_and_a_frame_without_an_address(): void {
		$html = Details::html( $this->event( $this->venue() ) );
		$this->assertStringContainsString( 'href="https://www.openstreetmap.org/?mlat=33.5931&#038;mlon=-7.6203#map=16/33.5931/-7.6203" rel="nofollow noopener" target="_blank"', $html );
		$this->assertStringContainsString( 'The map comes from OpenStreetMap and loads when you click.', $html );
		$this->assertStringContainsString( 'title="Map of City Hall" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox" hidden', $html );
		$this->assertDoesNotMatchRegularExpression( '/<iframe[^>]*\ssrc=/', $html );
		$this->assertTrue( $this->script_loads() );

		// Reads well on its own, and an awkward name breaks nothing.
		$text = preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) );
		$this->assertStringContainsString( 'Show map of City Hall (opens in a new tab)', $text );
		$html = Details::html( $this->event( $this->venue( 1, 2, 'publish', 'The "Old" \'Barn\' & <b>Co</b>' ) ) );
		$this->assertStringContainsString( 'title="Map of The “Old” ‘Barn’ &amp; Co"', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'title="Map of 1,2"', Details::html( $this->event( $this->venue( 1, 2, 'publish', '' ) ) ) );
	}

	public function test_frame_has_no_origin_of_its_own_on_the_map_services_site(): void {
		add_filter( 'home_url', static fn() => 'https://WWW.openstreetmap.org/blog' );
		$html = Details::html( $this->event( $this->venue() ) );
		$this->assertStringContainsString( ' sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox" hidden', $html );
	}

	public function test_no_map_and_no_script_when_there_is_nothing_to_show(): void {
		foreach ( array(
			array( null, null ),
			array( 33.5, null ),
			array( null, -7.6 ),
			array( 0, 0 ),
			array( '', '' ),
			array( 90.1, 5 ),
			array( 5, -180.1 ),
			array( 'north', 'west' ),
		) as list( $lat, $lng ) ) {
			$venue = $this->venue( $lat, $lng );
			$this->assertNull( VenueMap::position( $venue ) );
			$this->assertStringNotContainsString( 'openstreetmap', Details::html( $this->event( $venue ) ) );
		}
		foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
			$this->assertStringNotContainsString( 'openstreetmap', Details::html( $this->event( $this->venue( 33.5, -7.6, $status ) ) ), $status );
		}
		$venue = $this->venue();
		$this->assertStringNotContainsString( 'openstreetmap', Details::html( $this->event( $venue, array( 'status' => 'moved_online' ) ) ) );
		$this->assertStringNotContainsString( 'openstreetmap', Details::html( $this->event( $venue ), true ) );
		$this->assertStringNotContainsString( 'openstreetmap', Details::html( $this->event( $venue ), false, true, array( 'map' ) ) );
		$this->assertFalse( $this->script_loads() );
	}

	public function test_filter_changes_or_removes_the_map(): void {
		$venue = $this->venue();
		$event = $this->event( $venue );
		$seen  = array();
		$value = '';
		add_filter(
			'datelark_venue_map',
			static function ( ...$args ) use ( &$seen, &$value ) {
				$seen = $args;
				return $value;
			},
			10,
			4
		);
		$this->assertStringNotContainsString( 'Show map', Details::html( $event ) );
		$this->assertSame( array( 'link', 'embed', 'service' ), array_keys( $seen[0] ) );
		$this->assertSame( array( array( 'lat' => 33.5931, 'lng' => -7.6203 ), $venue, $event ), array_slice( $seen, 1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		foreach ( array( null, false, 'https://maps.example', array(), array( 'embed' => 'https://maps.example/e' ), array( 'link' => 'javascript:alert(1)' ), array( 'link' => array( 'x' ) ), array( 'link' => '//maps.example' ) ) as $value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
			$this->assertStringNotContainsString( 'Show map', Details::html( $event ) );
		}

		// Another service: named, and its frame is not locked down.
		$value = array(
			'link'    => 'https://maps.example/?at=1',
			'embed'   => 'https://maps.example/embed',
			'service' => 'Maps <b>&</b> Co',
		);
		$html  = Details::html( $event );
		$this->assertStringContainsString( 'The map comes from Maps &amp; Co and loads', $html );
		$this->assertStringContainsString( self::FRAME, $html );
		$this->assertStringNotContainsString( 'sandbox=', $html );

		// No usable frame: a plain link to the map.
		foreach ( array( '', 'javascript:alert(1)', 'data:text/html,x', 'maps.example/embed' ) as $embed ) {
			$value = array(
				'link'  => 'https://maps.example/?at=1',
				'embed' => $embed,
			);
			$html  = Details::html( $event );
			$this->assertStringContainsString( 'href="https://maps.example/?at=1"', $html );
			$this->assertStringNotContainsString( self::FRAME, $html );
			$this->assertStringNotContainsString( 'The map comes from', $html );
		}

		// Browsers block an http frame in an https page.
		$value = array(
			'link'  => 'http://maps.example/',
			'embed' => 'http://maps.example/embed',
		);
		$this->assertStringContainsString( self::FRAME, Details::html( $event ) );
		$_SERVER['HTTPS'] = 'on';
		$this->assertStringNotContainsString( self::FRAME, Details::html( $event ) );
	}

	/**
	 * Creates a venue with an address and no map position.
	 *
	 * @param array<string, string> $meta   Meta without the prefix.
	 * @param string                $title  Name.
	 * @param string                $status Post status.
	 */
	private function addressed( array $meta, string $title = 'City Hall', string $status = 'publish' ): int {
		$venue = $this->venue( null, null, $status, $title );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $venue, '_datelark_' . $key, $value );
		}
		return $venue;
	}

	/**
	 * What a Google Maps link looks for, decoded.
	 *
	 * @param string $url Address.
	 */
	private function query( string $url ): string {
		$this->assertStringStartsWith( 'https://www.google.com/maps/search/?api=1&query=', $url );
		$this->assertMatchesRegularExpression( '#^[\x21-\x7e]+$#', $url, 'Fully encoded.' );
		$this->assertLessThanOrEqual( 2048, strlen( $url ) );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( array( 'api', 'query' ), array_keys( $query ) );
		return $query['query'];
	}

	public function test_an_address_without_a_position_links_to_google_maps(): void {
		$venue = $this->addressed(
			array(
				'address'  => '12 Rue d\'Été & Co #3',
				'city'     => 'Reims',
				'postcode' => '51100',
				'country'  => 'France',
			),
			'Salle Élan'
		);
		$event = $this->event( $venue );
		$map   = VenueMap::get( $venue, $event );
		$this->assertSame( "Salle Élan, 12 Rue d'Été & Co #3, Reims, 51100, France", $this->query( $map['link'] ) );
		$this->assertSame( '', $map['embed'] );

		$html = Details::html( $event );
		$text = preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) );
		$this->assertStringContainsString( 'Show map of Salle Élan (opens in a new tab)', $text );
		$this->assertStringContainsString( 'Google Maps opens in a new tab.', $text );
		$this->assertStringNotContainsString( 'loads when you click', $text );
		$this->assertStringContainsString( 'rel="nofollow noopener" target="_blank"', $html );
		$this->assertStringNotContainsString( self::FRAME, $html );
		$this->assertFalse( $this->script_loads() );

		// The same setting hides it, and the short form never has it.
		$this->assertStringNotContainsString( 'maps/search', Details::html( $event, false, true, array( 'map' ) ) );
		$this->assertStringNotContainsString( 'maps/search', Details::html( $event, true ) );

		// A venue with no name is named by its address.
		$text = wp_strip_all_tags( Details::html( $this->event( $this->addressed( array( 'city' => 'Reims' ), '' ) ) ) );
		$this->assertStringContainsString( 'Show map of Reims (opens', $text );
	}

	public function test_a_position_goes_before_the_address(): void {
		$venue = $this->venue();
		update_post_meta( $venue, '_datelark_city', 'Casablanca' );
		$html = Details::html( $this->event( $venue ) );
		$this->assertStringContainsString( 'www.openstreetmap.org', $html );
		$this->assertStringNotContainsString( 'maps/search', $html );
	}

	public function test_no_address_link_when_it_would_lead_nowhere(): void {
		foreach ( array( array(), array( 'region' => 'Marne' ), array( 'country' => 'France' ), array( 'city' => '  ' ) ) as $meta ) {
			$this->assertStringNotContainsString( 'maps/search', Details::html( $this->event( $this->addressed( $meta ) ) ) );
		}
		$city = array( 'city' => 'Reims' );
		foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
			$this->assertStringNotContainsString( 'maps/search', Details::html( $this->event( $this->addressed( $city, 'City Hall', $status ) ) ), $status );
		}
		$this->assertStringNotContainsString( 'maps/search', Details::html( $this->event( $this->addressed( $city ), array( 'status' => 'moved_online' ) ) ) );
	}

	public function test_long_addresses_are_never_cut(): void {
		// Too long with the name: the address alone.
		$street = str_repeat( 'é', 330 );
		$venue  = $this->addressed( array( 'address' => $street ), 'The long name of a hall' );
		$this->assertSame( $street, $this->query( VenueMap::get( $venue, $this->event( $venue ) )['link'] ) );

		// Too long by itself: no link, unless a filter has one.
		$venue = $this->addressed( array( 'address' => str_repeat( 'é', 400 ) ) );
		$event = $this->event( $venue );
		$this->assertNull( VenueMap::get( $venue, $event ) );
		add_filter(
			'datelark_venue_map',
			static fn( $map, $position, $venue_id, $event_id, $address ) => array(
				'link'    => 'https://maps.example/' . strlen( $address ),
				'address' => $address,
			),
			10,
			5
		);
		$this->assertStringStartsWith( 'https://maps.example/', VenueMap::get( $venue, $event )['link'] );
	}

	public function test_callbacks_made_for_positions_do_not_lead_into_the_sea(): void {
		$venue = $this->addressed( array( 'city' => 'Reims' ) );
		$event = $this->event( $venue );
		// As in the documentation of 1.5, with its two arguments and strict types.
		$old = static fn( $map, array $position ) => array( 'link' => 'https://maps.example/?at=' . $position['lat'] . ',' . $position['lng'] );
		add_filter( 'datelark_venue_map', $old, 10, 2 );
		$this->assertSame( 'City Hall, Reims', $this->query( VenueMap::get( $venue, $event )['link'] ) );
		$placed = $this->venue();
		$this->assertSame( 'https://maps.example/?at=33.5931,-7.6203', VenueMap::get( $placed, $this->event( $placed ) )['link'] );
		remove_filter( 'datelark_venue_map', $old );

		// One that changes only part of the map.
		$old = static function ( $map, $position ) {
			$map['link'] = 'https://maps.example/?at=' . $position['lat'];
			return $map;
		};
		add_filter( 'datelark_venue_map', $old, 10, 2 );
		$this->assertSame( 'City Hall, Reims', $this->query( VenueMap::get( $venue, $event )['link'] ) );
		remove_filter( 'datelark_venue_map', $old );

		// Taking the map away still does.
		foreach ( array( '__return_empty_string', '__return_empty_array', '__return_null', '__return_false' ) as $none ) {
			add_filter( 'datelark_venue_map', $none );
			$this->assertNull( VenueMap::get( $venue, $event ), $none );
			remove_filter( 'datelark_venue_map', $none );
		}
	}

	public function test_a_callback_may_map_an_address(): void {
		$venue = $this->addressed( array( 'city' => 'Reims' ) );
		$event = $this->event( $venue );
		$seen  = array();
		add_filter(
			'datelark_venue_map',
			static function ( ...$args ) use ( &$seen ) {
				$seen = $args;
				return array(
					'link'    => 'https://maps.example/?q=' . rawurlencode( $args[4] ),
					'embed'   => 'https://maps.example/embed',
					'service' => 'Example Maps',
					'address' => $args[4],
				);
			},
			10,
			5
		);
		$html = Details::html( $event );
		$this->assertStringContainsString( 'https://maps.example/?q=City%20Hall%2C%20Reims', $html );
		$this->assertStringContainsString( 'The map comes from Example Maps and loads when you click.', $html );
		$this->assertStringContainsString( self::FRAME, $html );
		$this->assertSame( array( 'lat' => 0.0, 'lng' => 0.0 ), $seen[1] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array( $venue, $event, 'City Hall, Reims' ), array_slice( $seen, 2 ) );
	}

	public function test_venues_screen_shows_which_venues_have_a_position(): void {
		$columns = VenueList::columns(
			array(
				'cb'    => '',
				'title' => 'Title',
				'date'  => 'Date',
			)
		);
		$this->assertSame( array( 'cb', 'title', VenueList::COLUMN, 'date' ), array_keys( $columns ) );
		$this->assertSame( $columns, apply_filters( 'manage_' . PostTypes::VENUE . '_posts_columns', array_diff_key( $columns, array( VenueList::COLUMN => 1 ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		foreach ( array( 'Yes' => $this->venue(), 'No map position' => $this->venue( null, null ) ) as $text => $venue ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			ob_start();
			do_action( 'manage_' . PostTypes::VENUE . '_posts_custom_column', VenueList::COLUMN, $venue ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$this->assertStringContainsString( $text, (string) ob_get_clean() );
		}
	}
}
