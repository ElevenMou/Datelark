<?php
/**
 * Google event data (schema.org Event as JSON-LD).
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Schema;

/**
 * Checks the Event data and where it goes.
 */
class SchemaTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'Yoast\\WP\\SEO\\Generators\\Schema\\Abstract_Schema_Piece' ) ) {
			require_once __DIR__ . '/stubs/YoastSchemaPiece.php';
			class_alias( Stubs\YoastSchemaPiece::class, 'Yoast\\WP\\SEO\\Generators\\Schema\\Abstract_Schema_Piece' );
		}
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		Clock::freeze( new \DateTimeImmutable( '2027-03-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		Permalinks::set_current( null );
		Schema::reset();
		parent::tear_down();
	}

	/**
	 * A published event in Paris.
	 *
	 * @param array<string, mixed> $meta Meta.
	 * @param array<string, mixed> $post Post fields.
	 */
	private function event( array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'    => PostTypes::EVENT,
				'post_status'  => 'publish',
				'post_title'   => 'Jazz & Wine',
				'post_name'    => 'jazz',
				'post_excerpt' => 'An evening of <b>jazz</b>.',
				'meta_input'   => $meta + array(
					'_datelark_start'    => '2027-03-10 19:00:00',
					'_datelark_end'      => '2027-03-10 22:30:00',
					'_datelark_timezone' => 'Europe/Paris',
				),
			)
		);
	}

	/**
	 * The data printed on an event's page.
	 *
	 * @param string $url Page address.
	 * @return array<string, mixed>
	 */
	private function data_on( string $url ): array {
		$this->go_to( $url );
		$out = get_echo( array( Schema::class, 'print' ) );
		$this->assertSame( 1, preg_match( '#<script[^>]*type="application/ld\+json"[^>]*>(.+)</script>#s', $out, $match ), $out );
		return json_decode( trim( $match[1] ), true );
	}

	public function test_event_page_describes_the_event(): void {
		$venue     = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Le Caveau',
				'meta_input'  => array(
					'_datelark_address'  => '5 rue de la Huchette',
					'_datelark_city'     => 'Paris',
					'_datelark_postcode' => '75005',
					'_datelark_country'  => 'FR',
				),
			)
		);
		$organizer = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::ORGANIZER,
				'post_status' => 'publish',
				'post_title'  => 'Jazz Club',
				'meta_input'  => array( '_datelark_website' => 'https://jazz.example' ),
			)
		);
		$id        = $this->event(
			array(
				'_datelark_venue_id'      => $venue,
				'_datelark_organizer_ids' => array( $organizer ),
				'_datelark_cost'          => '€15',
				'_datelark_url'           => 'https://tickets.example/jazz',
			)
		);

		$data = $this->data_on( get_permalink( $id ) );
		$this->assertSame( 'https://schema.org', $data['@context'] );
		$this->assertSame( 'Event', $data['@type'] );
		$this->assertSame( 'Jazz & Wine', $data['name'] );
		$this->assertSame( '2027-03-10T19:00:00+01:00', $data['startDate'] );
		$this->assertSame( '2027-03-10T22:30:00+01:00', $data['endDate'] );
		$this->assertSame( 'https://schema.org/EventScheduled', $data['eventStatus'] );
		$this->assertSame( 'https://schema.org/OfflineEventAttendanceMode', $data['eventAttendanceMode'] );
		$this->assertSame( 'An evening of jazz.', $data['description'] );
		$this->assertSame( 'Le Caveau', $data['location']['name'] );
		$this->assertSame( 'Paris', $data['location']['address']['addressLocality'] );
		$this->assertSame( 'FR', $data['location']['address']['addressCountry'] );
		$this->assertSame( 'Jazz Club', $data['organizer']['name'] );
		$this->assertSame( 'https://jazz.example', $data['organizer']['sameAs'] );
		$this->assertEquals( 15, $data['offers']['price'] );
		$this->assertSame( 'EUR', $data['offers']['priceCurrency'] );
		$this->assertSame( 'https://tickets.example/jazz', $data['offers']['url'] );
		$this->assertSame( 'https://schema.org/InStock', $data['offers']['availability'] );
	}

	public function test_script_cannot_be_closed_by_event_text(): void {
		$id = $this->event(
			array(),
			array(
				'post_excerpt' => 'Hi',
				'post_title'   => 'A </script><script>alert(1)</script>',
			)
		);
		$this->go_to( get_permalink( $id ) );
		$out = get_echo( array( Schema::class, 'print' ) );
		$this->assertSame( 1, substr_count( $out, '</script>' ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function data_statuses(): array {
		return array(
			'cancelled'    => array( 'cancelled', 'EventCancelled' ),
			'postponed'    => array( 'postponed', 'EventPostponed' ),
			'moved online' => array( 'moved_online', 'EventMovedOnline' ),
			'sold out'     => array( 'sold_out', 'EventScheduled' ),
		);
	}

	/**
	 * @dataProvider data_statuses
	 *
	 * @param string $status Datelark status.
	 * @param string $type   schema.org type.
	 */
	public function test_status_is_mapped( string $status, string $type ): void {
		$id   = $this->event(
			array(
				'_datelark_status'     => $status,
				'_datelark_online_url' => 'https://meet.example/jazz',
			)
		);
		$data = $this->data_on( get_permalink( $id ) );
		$this->assertSame( 'https://schema.org/' . $type, $data['eventStatus'] );
		$this->assertSame( 'https://schema.org/OnlineEventAttendanceMode', $data['eventAttendanceMode'] );
		$this->assertSame( 'VirtualLocation', $data['location']['@type'] );
		if ( 'sold_out' === $status ) {
			$this->assertSame( 'https://schema.org/SoldOut', $data['offers']['availability'] );
		}
	}

	public function test_all_day_dates_are_plain_days(): void {
		$id   = $this->event(
			array(
				'_datelark_start'   => '2027-03-10 00:00:00',
				'_datelark_end'     => '2027-03-12 00:00:00',
				'_datelark_all_day' => true,
			)
		);
		$data = $this->data_on( get_permalink( $id ) );
		$this->assertSame( '2027-03-10', $data['startDate'] );
		$this->assertMatchesRegularExpression( '/^2027-03-1[12]$/', $data['endDate'] );
	}

	public function test_the_description_holds_no_tags_written_as_text(): void {
		$id   = $this->event(
			array(),
			array(
				'post_excerpt' => '',
				'post_content' => '<p>Bring a friend.</p><p>&lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;Doors open early.</p>',
			)
		);
		$data = $this->data_on( get_permalink( $id ) );
		$this->assertStringStartsWith( 'Bring a friend.', $data['description'] );
		$this->assertStringNotContainsString( '<', $data['description'] );
	}

	public function test_series_is_described_on_dated_pages_only(): void {
		$id = $this->event( array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) );

		$this->go_to( get_permalink( $id ) );
		$this->assertSame( '', get_echo( array( Schema::class, 'print' ) ) );

		$url  = Permalinks::occurrence_url( $id, '2027-03-17 19:00:00' );
		$data = $this->data_on( $url );
		$this->assertSame( $url, $data['url'] );
		$this->assertSame( '2027-03-17T19:00:00+01:00', $data['startDate'] );
	}

	/**
	 * @return array<string, array{string, float|null, string}>
	 */
	public function data_prices(): array {
		return array(
			'symbol'        => array( '€15', 15.0, 'EUR' ),
			'code'          => array( '12.50 GBP', 12.5, 'GBP' ),
			'comma decimal' => array( '12,50 €', 12.5, 'EUR' ),
			'thousands'     => array( '$1,200', 1200.0, 'USD' ),
			'range'         => array( '$10 – $20', 10.0, 'USD' ),
			'free'          => array( 'Free', 0.0, '' ),
			'stray word'    => array( '€15 incl. VAT', 15.0, 'EUR' ),
			'VIP'           => array( 'VIP £80', 80.0, 'GBP' ),
			'zero'          => array( '0', 0.0, '' ),
			'no number'     => array( 'Pay what you can', null, '' ),
		);
	}

	/**
	 * @dataProvider data_prices
	 *
	 * @param string     $cost     Cost as typed.
	 * @param float|null $price    Price read.
	 * @param string     $currency Currency read.
	 */
	public function test_price_is_read_from_the_cost( string $cost, ?float $price, string $currency ): void {
		$read = Schema::price( $cost );
		if ( null === $price ) {
			$this->assertNull( $read );
			return;
		}
		$this->assertSame( $price, $read['price'] );
		$this->assertSame( $currency, $read['currency'] );
	}

	public function test_yoast_gets_a_graph_piece_and_nothing_is_printed_twice(): void {
		$id = $this->event();
		$this->go_to( get_permalink( $id ) );

		$context = (object) array(
			'main_schema_id' => get_permalink( $id ),
			'canonical'      => get_permalink( $id ),
		);
		$pieces  = Schema::yoast_pieces( array(), $context );
		$this->assertCount( 1, $pieces );
		$this->assertTrue( $pieces[0]->is_needed() );
		$data = $pieces[0]->generate();
		$this->assertSame( 'Event', $data['@type'] );
		$this->assertSame( array( '@id' => get_permalink( $id ) ), $data['mainEntityOfPage'] );

		$this->assertSame( '', get_echo( array( Schema::class, 'print' ) ) );
	}

	public function test_encoded_tags_never_reach_seo_plugins(): void {
		$id = $this->event( array(), array( 'post_title' => '&lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;Jazz' ) );
		$this->go_to( get_permalink( $id ) );
		$data = Schema::rank_math( array() );
		$this->assertStringNotContainsString( '<', (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
		$this->assertStringContainsString( 'Jazz', $data['DatelarkEvent']['name'] );
	}

	public function test_rank_math_gets_the_event_unless_it_has_one(): void {
		$id = $this->event();
		$this->go_to( get_permalink( $id ) );

		$data = Schema::rank_math( array( 'WebPage' => array( '@type' => 'WebPage' ) ) );
		$this->assertSame( 'Event', $data['DatelarkEvent']['@type'] );
		$this->assertSame( '', get_echo( array( Schema::class, 'print' ) ) );

		$own = array( 'richSnippet' => array( '@type' => 'MusicEvent' ) );
		$this->assertSame( $own, Schema::rank_math( $own ) );
	}
}
