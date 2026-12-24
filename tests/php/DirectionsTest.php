<?php
/**
 * The directions link, phone and website of a venue in event details.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Details;
use Datelark\Directions;
use Datelark\PostTypes;

/**
 * Renders events with venues of every kind.
 */
class DirectionsTest extends TestCase {

	/**
	 * Creates a venue.
	 *
	 * @param array<string, string> $meta   Meta without the _datelark_ prefix.
	 * @param string                $title  Name.
	 * @param string                $status Post status.
	 */
	private function venue( array $meta, string $title = 'City Hall', string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_title'  => $title,
				'post_status' => $status,
			)
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, '_datelark_' . $key, $value );
		}
		return $id;
	}

	/**
	 * Creates an event at a venue.
	 *
	 * @param int                   $venue Venue ID.
	 * @param array<string, string> $meta  More meta, without the prefix.
	 * @param array<string, string> $post  More post fields.
	 */
	private function event( int $venue, array $meta = array(), array $post = array() ): int {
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
			$post + array(
				'post_type'  => PostTypes::EVENT,
				'post_title' => 'Town meeting',
				'meta_input' => $input,
			)
		);
	}

	/**
	 * The destination in a Google Maps address, decoded.
	 *
	 * @param string $url Address.
	 */
	private function destination( string $url ): string {
		$this->assertStringStartsWith( 'https://www.google.com/maps/dir/?api=1&destination=', $url );
		$this->assertMatchesRegularExpression( '#^[\x21-\x7e]+$#', $url, 'Fully encoded.' );
		$this->assertLessThanOrEqual( 2048, strlen( $url ) );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( array( 'api', 'destination' ), array_keys( $query ) );
		return $query['destination'];
	}

	public function test_link_carries_the_name_and_the_whole_address(): void {
		foreach ( array(
			array( 'City Hall', array( 'address' => '12 Park Lane', 'city' => 'Casablanca', 'region' => 'Casablanca-Settat', 'postcode' => '20250', 'country' => 'Morocco' ), 'City Hall, 12 Park Lane, Casablanca, Casablanca-Settat, 20250, Morocco' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'Café & Théâtre #1', array( 'address' => '5+7 rue de l’Église?x=1&y=2', 'city' => 'Besançon' ), 'Café & Théâtre #1, 5+7 rue de l’Église?x=1&y=2, Besançon' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'المركز الثقافي', array( 'address' => 'شارع محمد الخامس', 'city' => 'الدار البيضاء' ), 'المركز الثقافي, شارع محمد الخامس, الدار البيضاء' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'City Hall', array( 'postcode' => '20250' ), 'City Hall, 20250' ),
			array( '', array( 'city' => 'Fes' ), 'Fes' ),
		) as [ $title, $meta, $expected ] ) {
			$venue = $this->venue( $meta, $title );
			$this->assertSame( $expected, $this->destination( Directions::url( $venue, $this->event( $venue ) ) ) );
		}
	}

	public function test_long_addresses_stay_within_the_limit(): void {
		// Too long with the name: only the address.
		$venue = $this->venue( array( 'address' => str_repeat( 'ش', 150 ) ), str_repeat( 'ق', 250 ) );
		$this->assertSame( str_repeat( 'ش', 150 ), $this->destination( Directions::url( $venue, $this->event( $venue ) ) ) );
		// Too long by itself: no link, never half an address.
		$venue = $this->venue( array( 'address' => str_repeat( 'ش', 400 ) ) );
		$event = $this->event( $venue );
		$this->assertSame( '', Directions::url( $venue, $event ) );
		$this->assertStringNotContainsString( 'Get directions', Details::html( $event ) );
	}

	public function test_no_link_without_a_real_address(): void {
		foreach ( array( array(), array( 'address' => '  ' ), array( 'country' => 'Morocco' ), array( 'region' => 'Fes-Meknes' ), array( 'phone' => '0522000000' ), array( 'lat' => 33.5 ), array( 'lat' => 0, 'lng' => 0 ) ) as $meta ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$venue = $this->venue( $meta );
			$this->assertSame( '', Directions::url( $venue, $this->event( $venue ) ) );
		}
	}

	public function test_a_venue_without_an_address_leads_to_its_map_position(): void {
		$position = array(
			'lat' => 33.5931,
			'lng' => -7.6203,
		);
		foreach ( array( array(), array( 'country' => 'Morocco' ) ) as $meta ) {
			$venue = $this->venue( $meta + $position );
			$this->assertSame( '33.5931,-7.6203', $this->destination( Directions::url( $venue, $this->event( $venue ) ) ) );
			$this->assertSame( '', Directions::url( $venue, $this->event( $venue, array( 'status' => 'moved_online' ) ) ) );
		}
		// An address wins, so links that worked before stay as they were.
		$venue = $this->venue( array( 'city' => 'Fes' ) + $position );
		$this->assertSame( 'City Hall, Fes', $this->destination( Directions::url( $venue, $this->event( $venue ) ) ) );
		// Named by its position when there is nothing else.
		$venue = $this->venue( $position, '' );
		$this->assertStringContainsString( '> to 33.5931,-7.6203 (opens in a new tab)<', Details::html( $this->event( $venue ) ) );
	}

	public function test_nothing_for_hidden_venues_online_and_protected_events(): void {
		$meta  = array(
			'address' => '12 Park Lane',
			'phone'   => '0522000000',
			'website' => 'https://hall.example',
		);
		$venue = $this->venue( $meta );
		foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
			$hidden = $this->venue( $meta, 'Secret place', $status );
			$html   = Details::html( $this->event( $hidden ) );
			$this->assertSame( '', Directions::url( $hidden, $this->event( $hidden ) ) );
			foreach ( array( 'Secret', 'google.com/maps', 'tel:', 'hall.example' ) as $text ) {
				$this->assertStringNotContainsString( $text, $html, $status );
			}
		}

		$moved = Details::html( $this->event( $venue, array( 'status' => 'moved_online' ) ) );
		$this->assertStringNotContainsString( 'google.com/maps', $moved );
		$this->assertStringContainsString( '12 Park Lane', $moved );
		$this->assertStringNotContainsString( 'google.com/maps', Details::html( $this->event( 0, array( 'online_url' => 'https://meet.example/1' ) ) ) );
		// In person and online: people still travel.
		$this->assertStringContainsString( 'google.com/maps', Details::html( $this->event( $venue, array( 'online_url' => 'https://meet.example/1' ) ) ) );

		$this->assertSame( '', Details::html( $this->event( $venue, array(), array( 'post_password' => 'secret' ) ) ) );
		$this->assertSame( '', Details::html( $this->event( $venue, array(), array( 'post_status' => 'private' ) ) ) );
	}

	public function test_link_name_makes_sense_on_its_own(): void {
		$venue = $this->venue( array( 'city' => 'Fes' ), 'Bed & <b>Breakfast</b> "One"' );
		$html  = Details::html( $this->event( $venue ) );
		$this->assertStringContainsString( 'rel="nofollow noopener" target="_blank">Get directions<span class="screen-reader-text"> to Bed &amp; Breakfast', $html );
		$this->assertStringContainsString( '(opens in a new tab)</span></a>', $html );
		$this->assertStringContainsString( '?api=1&#038;destination=', $html );
		$unnamed = Details::html( $this->event( $this->venue( array( 'city' => 'Fes' ), '' ) ) );
		$this->assertStringContainsString( '> to Fes (opens in a new tab)<', $unnamed );
	}

	public function test_filter_changes_or_removes_the_link(): void {
		$venue = $this->venue( array( 'city' => 'Fès' ) );
		$event = $this->event( $venue );
		$seen  = array();
		$value = '';
		add_filter(
			'datelark_directions_url',
			static function ( ...$args ) use ( &$seen, &$value ) {
				$seen = $args;
				return $value;
			},
			10,
			4
		);
		$this->assertStringNotContainsString( 'Get directions', Details::html( $event ) );
		$this->assertSame( array( 'City Hall, Fès', $venue, $event ), array_slice( $seen, 1 ) );

		$value = 'https://www.openstreetmap.org/search?query=a&b="><script>';
		$html  = Details::html( $event );
		$this->assertStringContainsString( 'href="https://www.openstreetmap.org/search?query=a&#038;b=script"', $html );
		$this->assertStringNotContainsString( '<script', $html );

		foreach ( array( 'javascript:alert(1)', 'data:text/html,x', '//maps.example', 'maps.example', null, false, array( 'x' ), 7 ) as $value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
			$this->assertStringNotContainsString( 'Get directions', Details::html( $event ) );
		}
	}

	public function test_phone_is_shown_as_typed_and_dials_one_number(): void {
		foreach ( array(
			'+212 5 22 00 00 00'        => 'tel:+212522000000',
			'05/22/00/00/00'            => 'tel:0522000000',
			'030/1234567'               => 'tel:0301234567',
			'555-1234/555-5678'         => '',
			'555-1234/5678'             => '',
			'+44 (0)20 7946 0000'       => 'tel:+442079460000',
			'(020) 7946 0000'           => 'tel:02079460000',
			'(555) 010-9999 ext. 12'    => 'tel:5550109999;ext=12',
			'555 010 9999 x7'           => 'tel:5550109999;ext=7',
			'٠٥٢٢٠٠٠٠٠٠'                => 'tel:0522000000',
			'0522 000000 / 0522 111111' => '',
			'0522000000, 0522111111'    => '',
			'1-800-FLOWERS'             => '',
			'ask at the desk'           => '',
			'+'                         => '',
			'12'                        => '',
			'1234567890123456'          => '',
		) as $typed => $tel ) {
			$typed = (string) $typed;
			$html  = Details::html( $this->event( $this->venue( array( 'phone' => $typed ) ) ) );
			$this->assertStringContainsString( '' === $tel ? "<dt>Venue phone</dt><dd>{$typed}</dd>" : "<dd><a href=\"{$tel}\" dir=\"ltr\">{$typed}</a></dd>", $html );
		}
	}

	public function test_phone_and_website_are_escaped_and_only_when_filled_in(): void {
		$venue = $this->venue( array( 'city' => 'Fes' ) );
		$html  = Details::html( $this->event( $venue ) );
		$this->assertStringNotContainsString( 'Venue phone', $html );
		$this->assertStringNotContainsString( 'Venue website', $html );

		// Straight into the table, past the checks made when saving.
		global $wpdb;
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $venue, 'meta_key' => '_datelark_phone', 'meta_value' => '<script>1</script>' ) ); // phpcs:ignore
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $venue, 'meta_key' => '_datelark_website', 'meta_value' => 'javascript:alert(1)' ) ); // phpcs:ignore
		wp_cache_flush();
		$html = Details::html( $this->event( $venue ) );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'Venue website', $html );

		$both = Details::html( $this->event( $this->venue( array( 'website' => 'https://www.hall.example/?a=1&b=2' ) ), array( 'url' => 'https://event.example' ) ) );
		$this->assertStringContainsString( '<dt>Venue website</dt><dd><a href="https://www.hall.example/?a=1&#038;b=2">hall.example/?a=1&amp;b=2</a></dd>', $both );
		$this->assertStringContainsString( '<dt>Website</dt><dd><a href="https://event.example">', $both );
	}

	public function test_block_settings_hide_each_part(): void {
		$venue = $this->venue(
			array(
				'address' => '12 Park Lane',
				'phone'   => '0522000000',
				'website' => 'https://hall.example',
				'lat'     => 33.5931,
				'lng'     => -7.6203,
			)
		);
		$event = $this->event( $venue );
		$parts = array(
			'showDirections'   => 'Get directions',
			'showMap'          => 'Show map',
			'showVenuePhone'   => 'tel:0522000000',
			'showVenueWebsite' => 'https://hall.example',
		);
		$block = fn( array $attrs ): string => ( new \WP_Block(
			array(
				'blockName' => 'datelark/event-details',
				'attrs'     => $attrs,
			),
			array( 'postId' => $event )
		) )->render();

		// A block saved before the settings came has none of the settings: everything shows.
		$html = $block( array() );
		foreach ( $parts as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		foreach ( $parts as $setting => $hidden ) {
			$html = $block( array( $setting => false ) );
			foreach ( $parts as $text ) {
				$this->assertSame( $text !== $hidden, str_contains( $html, $text ), "{$setting}: {$text}" );
			}
			$this->assertStringContainsString( '12 Park Lane', $html );
		}
		$html = $block( array( 'layout' => 'compact' ) );
		$this->assertStringContainsString( 'City Hall', $html );
		foreach ( $parts as $text ) {
			$this->assertStringNotContainsString( $text, $html );
		}
	}

	public function test_rows_filter_still_gets_every_row(): void {
		$venue = $this->venue(
			array(
				'phone'   => '0522000000',
				'website' => 'https://hall.example',
			)
		);
		$event = $this->event( $venue, array( 'cost' => 'Free' ) );
		add_filter(
			'datelark_event_details_rows',
			static function ( $items ) {
				$items   = array_filter( $items, static fn( $item ) => 'Venue phone' !== $item[0] );
				$items[] = array( 'Ages', '6+' );
				return $items;
			}
		);
		preg_match_all( '#<dt>([^<]+)</dt>#', Details::html( $event ), $labels );
		$this->assertSame( array( 'Date', 'Time', 'Venue', 'Venue website', 'Cost', 'Add to calendar', 'Ages' ), $labels[1] );
	}
}
