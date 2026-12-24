<?php
/**
 * Mapping tests: one test (or more) for each row of the plan's mapping table.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\PostTypes;
use Datelark\Recurrence;
use Datelark\TecMapper;
use Datelark\TecRepeat;

/**
 * Checks TecMapper, which needs no database.
 */
class TecMapperTest extends TestCase {

	/**
	 * An old event row.
	 *
	 * @param array<string, mixed> $fields Fields to change.
	 */
	private function post( array $fields = array() ): object {
		return (object) array_merge(
			array(
				'ID'             => 10,
				'post_title'     => 'Summer fair',
				'post_content'   => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
				'post_excerpt'   => 'Short',
				'post_author'    => '3',
				'post_name'      => 'summer-fair',
				'post_status'    => 'publish',
				'post_date'      => '2026-11-01 09:00:00',
				'post_date_gmt'  => '2026-11-01 08:00:00',
				'post_password'  => '',
				'comment_status' => 'open',
				'ping_status'    => 'closed',
				'menu_order'     => '0',
				'post_parent'    => '0',
			),
			$fields
		);
	}

	/**
	 * Old event meta, one value per key.
	 *
	 * @param array<string, string> $meta Keys to change; null leaves a key out.
	 * @return array<string, string[]>
	 */
	private function meta( array $meta = array() ): array {
		$meta = array_merge(
			array(
				'_EventStartDate' => '2027-03-14 19:00:00',
				'_EventEndDate'   => '2027-03-14 21:00:00',
				'_EventTimezone'  => 'Africa/Casablanca',
			),
			$meta
		);
		$rows = array();
		foreach ( $meta as $key => $value ) {
			if ( null !== $value ) {
				$rows[ $key ] = (array) $value;
			}
		}
		return $rows;
	}

	/**
	 * Maps an event with no links.
	 *
	 * @param array<string, mixed> $meta  Meta to change.
	 * @param array<string, mixed> $post  Post fields to change.
	 * @param array<string, mixed> $links Links.
	 * @return array<string, mixed>
	 */
	private function event( array $meta = array(), array $post = array(), array $links = array() ): array {
		return TecMapper::event( $this->post( $post ), $this->meta( $meta ), array(), $links + array( 'now' => '2027-01-01 00:00:00' ) );
	}

	/**
	 * Warning codes.
	 *
	 * @param array<string, mixed> $mapped Mapped event.
	 * @return string[]
	 */
	private function codes( array $mapped ): array {
		return wp_list_pluck( $mapped['warnings'], 'code' );
	}

	public function test_post_fields_are_copied(): void {
		$mapped = $this->event();
		$post   = $mapped['post'];
		$this->assertSame( PostTypes::EVENT, $post['post_type'] );
		$this->assertSame( 'Summer fair', $post['post_title'] );
		$this->assertSame( 'Short', $post['post_excerpt'] );
		$this->assertSame( 3, $post['post_author'] );
		$this->assertSame( 'summer-fair', $post['post_name'] );
		$this->assertSame( '2026-11-01 09:00:00', $post['post_date'] );
		$this->assertSame( '2026-11-01 08:00:00', $post['post_date_gmt'] );
		$this->assertSame( 'open', $post['comment_status'] );
		$this->assertArrayNotHasKey( 'ID', $post );
		$this->assertArrayNotHasKey( 'post_parent', $post );
	}

	/**
	 * @dataProvider statuses
	 *
	 * @param string $status Post status.
	 */
	public function test_post_status_is_kept( string $status ): void {
		$this->assertSame( $status, $this->event( array(), array( 'post_status' => $status ) )['post']['post_status'] );
	}

	/**
	 * Copied statuses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function statuses(): array {
		return array(
			'publish' => array( 'publish' ),
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'private' => array( 'private' ),
			'future'  => array( 'future' ),
		);
	}

	public function test_password_is_kept(): void {
		$this->assertSame( 'secret', $this->event( array(), array( 'post_password' => 'secret' ) )['post']['post_password'] );
	}

	public function test_dates_and_named_time_zone_are_kept_as_local_wall_time(): void {
		$meta = $this->event()['meta'];
		$this->assertSame( '2027-03-14 19:00:00', $meta['_datelark_start'] );
		$this->assertSame( '2027-03-14 21:00:00', $meta['_datelark_end'] );
		$this->assertSame( 'Africa/Casablanca', $meta['_datelark_timezone'] );
		$this->assertFalse( $meta['_datelark_all_day'] );
	}

	public function test_new_york_zone_is_kept(): void {
		$this->assertSame( 'America/New_York', $this->event( array( '_EventTimezone' => 'America/New_York' ) )['meta']['_datelark_timezone'] );
	}

	public function test_utc_offset_zone_falls_back_to_site_zone_with_a_warning(): void {
		$mapped = $this->event( array( '_EventTimezone' => 'UTC+1' ) );
		$this->assertSame( '', $mapped['meta']['_datelark_timezone'] );
		$this->assertContains( 'timezone', $this->codes( $mapped ) );
		$this->assertStringContainsString( 'UTC+1', $mapped['warnings'][0]['message'] );
	}

	public function test_missing_zone_falls_back_to_site_zone_with_a_warning(): void {
		$mapped = $this->event( array( '_EventTimezone' => null ) );
		$this->assertSame( '', $mapped['meta']['_datelark_timezone'] );
		$this->assertContains( 'timezone', $this->codes( $mapped ) );
	}

	public function test_plain_utc_is_a_named_zone(): void {
		$mapped = $this->event( array( '_EventTimezone' => 'UTC' ) );
		$this->assertSame( 'UTC', $mapped['meta']['_datelark_timezone'] );
		$this->assertNotContains( 'timezone', $this->codes( $mapped ) );
	}

	public function test_all_day_keeps_the_days(): void {
		$meta = $this->event(
			array(
				'_EventAllDay'    => 'yes',
				'_EventStartDate' => '2027-04-03 00:00:00',
				'_EventEndDate'   => '2027-04-05 23:59:59',
			)
		)['meta'];
		$this->assertTrue( $meta['_datelark_all_day'] );
		$this->assertSame( '2027-04-03 00:00:00', $meta['_datelark_start'] );
		$this->assertSame( '2027-04-05 23:59:59', $meta['_datelark_end'] );
	}

	public function test_overnight_event_keeps_the_next_day_end(): void {
		$meta = $this->event(
			array(
				'_EventStartDate' => '2027-05-01 22:00:00',
				'_EventEndDate'   => '2027-05-02 03:00:00',
			)
		)['meta'];
		$this->assertSame( '2027-05-01 22:00:00', $meta['_datelark_start'] );
		$this->assertSame( '2027-05-02 03:00:00', $meta['_datelark_end'] );
	}

	public function test_end_before_start_becomes_the_start(): void {
		$meta = $this->event( array( '_EventEndDate' => '2027-03-13 10:00:00' ) )['meta'];
		$this->assertSame( '2027-03-14 19:00:00', $meta['_datelark_end'] );
	}

	/**
	 * @dataProvider costs
	 *
	 * @param string $cost     Saved cost.
	 * @param string $symbol   Currency symbol.
	 * @param string $position prefix or suffix.
	 * @param string $expected Datelark cost.
	 */
	public function test_cost_with_currency( string $cost, string $symbol, string $position, string $expected ): void {
		$this->assertSame( $expected, TecMapper::cost( $cost, $symbol, $position ) );
	}

	/**
	 * Cost cases.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function costs(): array {
		return array(
			'prefix'         => array( '10', '$', '', '$10' ),
			'suffix'         => array( '10', '€', 'suffix', '10 €' ),
			'decimal'        => array( '25.50', '$', 'prefix', '$25.50' ),
			'range'          => array( '5 - 15', '$', 'prefix', '$5 - $15' ),
			'range suffix'   => array( '5 - 15', '€', 'suffix', '5 € - 15 €' ),
			'zero'           => array( '0', '$', 'prefix', 'Free' ),
			'words'          => array( 'Donation', '$', 'prefix', 'Donation' ),
			'symbol already' => array( '$10', '$', 'prefix', '$10' ),
			'no symbol'      => array( '10', '', 'prefix', '10' ),
			'empty'          => array( '', '$', 'prefix', '' ),
		);
	}

	public function test_cost_meta_is_mapped(): void {
		$meta = $this->event(
			array(
				'_EventCost'             => '12',
				'_EventCurrencySymbol'   => '€',
				'_EventCurrencyPosition' => 'suffix',
			)
		)['meta'];
		$this->assertSame( '12 €', $meta['_datelark_cost'] );
	}

	public function test_website_is_mapped(): void {
		$this->assertSame( 'https://example.com/fair', $this->event( array( '_EventURL' => 'https://example.com/fair' ) )['meta']['_datelark_url'] );
	}

	public function test_canceled_status_and_reason(): void {
		$mapped = $this->event(
			array(
				'_tribe_events_status'        => 'canceled',
				'_tribe_events_status_reason' => ' The <b>hall</b> flooded ',
			)
		);
		$this->assertSame( 'cancelled', $mapped['meta']['_datelark_status'] );
		$this->assertSame( 'The hall flooded', $mapped['meta']['_datelark_status_reason'] );
		$this->assertSame( array(), $this->codes( $mapped ) );
		$this->assertArrayNotHasKey( '_datelark_status_reason', $this->event( array( '_tribe_events_status' => 'canceled' ) )['meta'], 'No reason: nothing written.' );
		$this->assertArrayNotHasKey( '_datelark_status_reason', $this->event( array( '_tribe_events_status_reason' => 'Left over' ) )['meta'], 'Not for an event that goes ahead.' );
	}

	public function test_postponed_status(): void {
		$this->assertSame( 'postponed', $this->event( array( '_tribe_events_status' => 'postponed' ) )['meta']['_datelark_status'] );
		$this->assertSame( 'scheduled', $this->event( array( '_tribe_events_status' => 'scheduled' ) )['meta']['_datelark_status'] );
	}

	public function test_venue_and_organizers_come_from_the_links(): void {
		$meta = $this->event(
			array(),
			array(),
			array(
				'venue'      => 55,
				'organizers' => array( 9, 7 ),
			)
		)['meta'];
		$this->assertSame( 55, $meta['_datelark_venue_id'] );
		$this->assertSame( array( 9, 7 ), $meta['_datelark_organizer_ids'] );
	}

	public function test_deleted_venue_warns(): void {
		$mapped = $this->event( array(), array(), array( 'venue' => null ) );
		$this->assertSame( 0, $mapped['meta']['_datelark_venue_id'] );
		$this->assertContains( 'venue_missing', $this->codes( $mapped ) );
	}

	public function test_hidden_and_featured_flags_are_copied(): void {
		$mapped = $this->event(
			array(
				'_EventHideFromUpcoming' => 'yes',
				'_tribe_featured'        => '1',
			)
		);
		$this->assertSame( array(), $this->codes( $mapped ) );
		$this->assertTrue( $mapped['meta']['_datelark_hidden'] );
		$this->assertArrayNotHasKey( '_datelark_hidden', $this->event()['meta'], 'Not hidden: nothing written.' );
		$this->assertTrue( $mapped['meta']['_datelark_featured'] );
		$this->assertArrayNotHasKey( '_datelark_featured', $this->event()['meta'], 'Not featured: nothing written.' );
	}

	public function test_featured_image_keeps_the_same_attachment(): void {
		$this->assertSame( 321, $this->event( array( '_thumbnail_id' => '321' ) )['meta']['_thumbnail_id'] );
	}

	public function test_venue_fields(): void {
		$mapped = TecMapper::venue(
			$this->post( array( 'post_title' => 'Main Hall' ) ),
			array(
				'_VenueAddress'       => array( '1 Main St' ),
				'_VenueCity'          => array( 'Casablanca' ),
				'_VenueStateProvince' => array( 'Grand Casablanca' ),
				'_VenueZip'           => array( '20000' ),
				'_VenueCountry'       => array( 'Morocco' ),
				'_VenuePhone'         => array( '+212 5 22 00 00 00' ),
				'_VenueURL'           => array( 'https://example.com/hall' ),
				'_VenueLat'           => array( '33.5731' ),
				'_VenueLng'           => array( '-7.5898' ),
			)
		);
		$this->assertSame( PostTypes::VENUE, $mapped['post']['post_type'] );
		$this->assertSame(
			array(
				'_datelark_address'  => '1 Main St',
				'_datelark_city'     => 'Casablanca',
				'_datelark_region'   => 'Grand Casablanca',
				'_datelark_postcode' => '20000',
				'_datelark_country'  => 'Morocco',
				'_datelark_phone'    => '+212 5 22 00 00 00',
				'_datelark_website'  => 'https://example.com/hall',
				'_datelark_lat'      => 33.5731,
				'_datelark_lng'      => -7.5898,
			),
			$mapped['meta']
		);
	}
	public function test_venue_position_is_copied_only_as_a_valid_pair(): void {
		foreach ( array(
			array( '33.5731', '' ),
			array( '', '-7.5898' ),
			array( '0', '0' ),
			array( '95', '10' ),
			array( 'north', 'west' ),
		) as list( $lat, $lng ) ) {
			$mapped = TecMapper::venue(
				$this->post(),
				array(
					'_VenueLat' => array( $lat ),
					'_VenueLng' => array( $lng ),
				)
			);
			$this->assertArrayNotHasKey( '_datelark_lat', $mapped['meta'] );
			$this->assertArrayNotHasKey( '_datelark_lng', $mapped['meta'] );
		}
	}

	public function test_venue_region_from_older_state_or_province(): void {
		$state    = TecMapper::venue( $this->post(), array( '_VenueState' => array( 'NY' ) ) );
		$province = TecMapper::venue( $this->post(), array( '_VenueProvince' => array( 'Ontario' ) ) );
		$this->assertSame( 'NY', $state['meta']['_datelark_region'] );
		$this->assertSame( 'Ontario', $province['meta']['_datelark_region'] );
	}

	public function test_organizer_fields(): void {
		$mapped = TecMapper::organizer(
			$this->post( array( 'post_title' => 'Jane' ) ),
			array(
				'_OrganizerEmail'   => array( 'jane@example.com' ),
				'_OrganizerPhone'   => array( '555' ),
				'_OrganizerWebsite' => array( 'https://example.com/jane' ),
			)
		);
		$this->assertSame( PostTypes::ORGANIZER, $mapped['post']['post_type'] );
		$this->assertSame( 'jane@example.com', $mapped['meta']['_datelark_email'] );
		$this->assertSame( '555', $mapped['meta']['_datelark_phone'] );
		$this->assertSame( 'https://example.com/jane', $mapped['meta']['_datelark_website'] );
	}

	public function test_detail_blocks_are_dropped_and_others_kept(): void {
		$content = "<!-- wp:tribe/event-datetime /-->\n<!-- wp:paragraph -->\n<p>Bring snacks.</p>\n<!-- /wp:paragraph -->\n<!-- wp:tribe/event-venue /-->\n<!-- wp:tribe/event-price {\"cost\":\"10\"} /-->\n<!-- wp:tribe/event-tickets /-->";
		$result  = TecMapper::strip_detail_blocks( $content );
		$this->assertStringNotContainsString( 'tribe/event-datetime', $result );
		$this->assertStringNotContainsString( 'tribe/event-venue', $result );
		$this->assertStringNotContainsString( 'tribe/event-price', $result );
		$this->assertStringContainsString( '<p>Bring snacks.</p>', $result );
		$this->assertStringContainsString( 'tribe/event-tickets', $result );
	}

	public function test_nested_detail_blocks_are_dropped(): void {
		$content = '<!-- wp:group --><div class="wp-block-group"><!-- wp:tribe/event-links /--><!-- wp:paragraph --><p>Inside</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$result  = TecMapper::strip_detail_blocks( $content );
		$this->assertStringNotContainsString( 'tribe/event-links', $result );
		$this->assertStringContainsString( '<p>Inside</p>', $result );
		$this->assertCount( 1, parse_blocks( $result )[0]['innerBlocks'] );
	}

	public function test_content_without_old_blocks_is_byte_for_byte_the_same(): void {
		$content = "<p>Classic   content</p>\r\n<!-- wp:tribe/event-tickets /-->";
		$this->assertSame( $content, TecMapper::strip_detail_blocks( $content ) );
	}

	public function test_series_becomes_first_date_plus_extra_dates(): void {
		$dates  = array(
			array(
				'start'     => '2027-03-01 18:00:00',
				'end'       => '2027-03-01 19:00:00',
				'start_utc' => '2027-03-01 18:00:00',
			),
			array(
				'start'     => '2027-03-08 18:00:00',
				'end'       => '2027-03-08 19:00:00',
				'start_utc' => '2027-03-08 18:00:00',
			),
		);
		$mapped = TecMapper::event( $this->post(), $this->meta(), $dates, array( 'now' => '2027-01-01 00:00:00' ) );
		$this->assertSame( '2027-03-01 18:00:00', $mapped['meta']['_datelark_start'] );
		$this->assertSame( '2027-03-01 19:00:00', $mapped['meta']['_datelark_end'] );
		$this->assertSame( array( '2027-03-08 18:00:00' ), $mapped['meta']['_datelark_rdates'] );
		$this->assertSame( array(), $mapped['warnings'] );
	}

	public function test_series_dates_with_other_lengths_are_listed(): void {
		$dates  = array(
			array(
				'start'     => '2027-03-01 18:00:00',
				'end'       => '2027-03-01 19:00:00',
				'start_utc' => '2027-03-01 18:00:00',
			),
			array(
				'start'     => '2027-03-08 18:00:00',
				'end'       => '2027-03-08 20:30:00',
				'start_utc' => '2027-03-08 18:00:00',
			),
		);
		$result = TecMapper::series( $dates, false, '2027-01-01 00:00:00' );
		$this->assertSame( 'lengths', $result['warnings'][0]['code'] );
		$this->assertStringContainsString( '2027-03-08', $result['warnings'][0]['message'] );
	}

	public function test_long_series_keeps_upcoming_dates_first_then_recent_past(): void {
		$dates = array();
		$day   = new \DateTimeImmutable( '2025-01-01 10:00:00', new \DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 1200; $i++ ) {
			$start   = $day->modify( "+{$i} days" )->format( 'Y-m-d H:i:s' );
			$dates[] = array(
				'start'     => $start,
				'end'       => $start,
				'start_utc' => $start,
			);
		}
		// 2027-01-01 is day 730: 470 upcoming dates, so the 530 most recent past ones fill the rest.
		$result = TecMapper::series( $dates, false, '2027-01-01 00:00:00' );
		$kept   = array_merge( array( $result['start'] ), $result['rdates'] );
		$this->assertCount( Recurrence::MAX_ROWS, $kept );
		$this->assertSame( '2025-07-20 10:00:00', $result['start'] );
		$this->assertSame( '2028-04-14 10:00:00', end( $kept ) );
		$this->assertSame( 'series_cut', $result['warnings'][0]['code'] );
		$this->assertStringContainsString( '1200', $result['warnings'][0]['message'] );
	}

	public function test_long_future_series_keeps_the_first_upcoming_dates(): void {
		$dates = array();
		$day   = new \DateTimeImmutable( '2027-02-01 10:00:00', new \DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 1200; $i++ ) {
			$start   = $day->modify( "+{$i} days" )->format( 'Y-m-d H:i:s' );
			$dates[] = array(
				'start'     => $start,
				'end'       => $start,
				'start_utc' => $start,
			);
		}
		$result = TecMapper::series( $dates, false, '2027-01-01 00:00:00' );
		$this->assertSame( '2027-02-01 10:00:00', $result['start'] );
		$this->assertCount( Recurrence::MAX_ROWS - 1, $result['rdates'] );
	}

	public function test_long_series_with_a_rule_warns_only_when_dates_are_lost(): void {
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		foreach ( array( '2026-12-01' => array(), '2025-12-01' => array( 'series_cut' ) ) as $first => $expected ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$dates = array();
			for ( $i = 0; $i < 1500; $i++ ) {
				$start   = gmdate( 'Y-m-d', strtotime( "{$first} +{$i} days UTC" ) ) . ' 10:00:00';
				$dates[] = array(
					'start'     => $start,
					'end'       => $start,
					'start_utc' => $start,
				);
			}
			$mapped = TecMapper::event(
				$this->post(),
				$this->meta( array( '_EventTimezone' => 'UTC' ) ),
				$dates,
				array(
					'now'      => '2027-01-01 00:00:00',
					'rule_set' => 'DTSTART:' . str_replace( '-', '', $first ) . "T100000\nRRULE:FREQ=DAILY",
				)
			);
			$this->assertTrue( $mapped['repeat']['kept'] );
			$this->assertSame( $expected, wp_list_pluck( $mapped['warnings'], 'code' ) );
		}
		Clock::freeze( null );
	}

	public function test_open_ended_series_is_noticed(): void {
		$this->assertTrue( TecRepeat::is_open_ended( "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY", '' ) );
		$this->assertFalse( TecRepeat::is_open_ended( "DTSTART:20270301T180000\nRRULE:FREQ=WEEKLY;COUNT=10", '' ) );
		$this->assertTrue( TecRepeat::is_open_ended( '', serialize( array( 'rules' => array( array( 'end-type' => 'Never' ) ) ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$this->assertFalse( TecRepeat::is_open_ended( '', serialize( array( 'rules' => array( array( 'end-type' => 'On' ) ) ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	public function test_all_day_series_dates_start_at_midnight(): void {
		$dates  = array(
			array(
				'start'     => '2027-03-01 00:00:00',
				'end'       => '2027-03-01 23:59:59',
				'start_utc' => '2027-03-01 00:00:00',
			),
			array(
				'start'     => '2027-03-08 00:00:00',
				'end'       => '2027-03-08 23:59:59',
				'start_utc' => '2027-03-08 00:00:00',
			),
		);
		$mapped = TecMapper::event( $this->post(), $this->meta( array( '_EventAllDay' => 'yes' ) ), $dates, array( 'now' => '2027-01-01 00:00:00' ) );
		$this->assertSame( '2027-03-01 00:00:00', $mapped['meta']['_datelark_start'] );
		$this->assertSame( '2027-03-01 23:59:59', $mapped['meta']['_datelark_end'] );
		$this->assertSame( array( '2027-03-08 00:00:00' ), $mapped['meta']['_datelark_rdates'] );
	}

	public function test_other_venues_are_named_in_the_text_and_reported(): void {
		$links  = array(
			'venue'       => 5,
			'more_venues' => array(
				array(
					'name'   => 'Online & more',
					'public' => true,
				),
				array(
					'name'   => 'Secret flat',
					'public' => false,
				),
			),
		);
		$mapped = $this->event( array(), array( 'post_content' => 'Plain text.' ), $links );
		$this->assertSame( "Plain text.\n\nAlso at: Online &amp; more", $mapped['post']['post_content'] );
		$this->assertSame( 5, $mapped['meta']['_datelark_venue_id'] );
		$this->assertSame( array( 'more_venues' ), $this->codes( $mapped ) );
		$this->assertStringContainsString( 'Online & more and Secret flat', $mapped['warnings'][0]['message'] );

		$mapped = $this->event( array(), array( 'post_content' => "<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->" ), $links );
		$this->assertCount( 2, array_filter( wp_list_pluck( parse_blocks( $mapped['post']['post_content'] ), 'blockName' ) ) );

		$mapped = $this->event( array(), array( 'post_content' => '' ), $links );
		$this->assertSame( 'Also at: Online &amp; more', $mapped['post']['post_content'] );
	}
}
