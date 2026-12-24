<?php
/**
 * "Add to calendar": Google links and one-date .ics files.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Calendar;
use Datelark\Clock;
use Datelark\Details;
use Datelark\Fields;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Series;

/**
 * Checks calendar links and files.
 */
class CalendarTest extends TestCase {

	/**
	 * Redirects captured instead of sent.
	 *
	 * @var string[]
	 */
	private array $redirects = array();

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-03-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->use_permalinks();
		Fields::reset();
		$this->redirects = array();
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		remove_all_filters( 'datelark_show_calendar_links' );
		remove_all_filters( 'datelark_calendar_links' );
		Permalinks::set_current( null );
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Records a redirect and stops it.
	 *
	 * @param string $location Address.
	 */
	public function capture_redirect( $location ) {
		$this->redirects[] = $location;
		return false;
	}

	/**
	 * A published event.
	 *
	 * @param array<string, mixed> $meta Meta.
	 * @param array<string, mixed> $post Post fields.
	 */
	private function event( array $meta = array(), array $post = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => PostTypes::EVENT,
					'post_status' => 'publish',
					'post_title'  => 'Bake sale',
					'post_name'   => 'bake-sale',
					'meta_input'  => array_merge(
						array(
							'_datelark_start'    => '2027-03-10 19:00:00',
							'_datelark_end'      => '2027-03-10 20:30:00',
							'_datelark_timezone' => 'Europe/Paris',
						),
						$meta
					),
				),
				$post
			)
		);
	}

	/**
	 * The event's next date.
	 *
	 * @param int $id Event ID.
	 */
	private function row( int $id ): object {
		return Occurrences::next_or_last( $id );
	}

	/**
	 * Unfolded lines of an .ics file.
	 *
	 * @param string $ics File.
	 * @return string[]
	 */
	private function lines( string $ics ): array {
		return explode( "\r\n", str_replace( "\r\n ", '', rtrim( $ics, "\r\n" ) ) );
	}

	public function test_google_link_uses_utc_times(): void {
		$id  = $this->event();
		$url = Calendar::google_url( $id, $this->row( $id ) );
		// 19:00 in Paris in March (UTC+1) is 18:00 UTC.
		$this->assertStringStartsWith( 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=Bake%20sale&dates=20270310T180000Z%2F20270310T193000Z', $url );
	}

	public function test_all_day_dates_end_on_the_day_after(): void {
		$id  = $this->event(
			array(
				'_datelark_start'   => '2027-03-10 00:00:00',
				'_datelark_end'     => '2027-03-12 00:00:00',
				'_datelark_all_day' => true,
			)
		);
		$row = $this->row( $id );
		$this->assertStringContainsString( 'dates=20270310%2F20270313', Calendar::google_url( $id, $row ) );

		$lines = $this->lines( Calendar::ics( $id, $row ) );
		$this->assertContains( 'DTSTART;VALUE=DATE:20270310', $lines );
		$this->assertContains( 'DTEND;VALUE=DATE:20270313', $lines );
	}

	public function test_ics_file_follows_the_standard(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Café, Hall; 2',
				'meta_input'  => array( '_datelark_city' => 'Rabat' ),
			)
		);
		$id    = $this->event(
			array( '_datelark_venue_id' => $venue ),
			array(
				'post_title'   => 'Cakes, pies; and more',
				'post_excerpt' => str_repeat( 'Lots of cakes and pastries — ', 6 ),
			)
		);
		$ics   = Calendar::ics( $id, $this->row( $id ) );

		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $ics );
		foreach ( explode( "\r\n", rtrim( $ics, "\r\n" ) ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ), $line );
			$this->assertTrue( mb_check_encoding( $line, 'UTF-8' ), 'Never split inside a character.' );
		}

		$lines = $this->lines( $ics );
		$this->assertContains( 'BEGIN:VEVENT', $lines );
		$this->assertContains( 'DTSTAMP:20270301T120000Z', $lines );
		$this->assertContains( 'DTSTART:20270310T180000Z', $lines );
		$this->assertContains( 'DTEND:20270310T193000Z', $lines );
		$this->assertContains( 'SUMMARY:Cakes\, pies\; and more', $lines );
		$this->assertContains( 'LOCATION:Café\, Hall\; 2\, Rabat', $lines );
		$this->assertContains( 'STATUS:CONFIRMED', $lines );
		$this->assertContains( 'UID:datelark-' . $id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ), $lines );
	}

	public function test_text_escaping(): void {
		$this->assertSame( 'a\\\\b\\nc\\, d\\; e', Calendar::text( "a\\b\r\nc, d; e" ) );
	}

	public function test_folding_survives_text_in_another_encoding(): void {
		$line = 'DESCRIPTION:' . str_repeat( "caf\xe9 ", 20 );
		$this->assertStringStartsWith( 'DESCRIPTION:caf', Calendar::fold( $line ) );
	}

	public function test_cancelled_events_say_so_and_offer_no_links(): void {
		$id  = $this->event( array( '_datelark_status' => 'cancelled' ) );
		$row = $this->row( $id );
		$this->assertContains( 'STATUS:CANCELLED', $this->lines( Calendar::ics( $id, $row ) ) );
		$this->assertFalse( Calendar::offers( $id, $row ) );
	}

	/**
	 * Each status, its iCalendar value and its word before the title.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function statuses(): array {
		return array(
			'scheduled'    => array( 'scheduled', 'CONFIRMED', '' ),
			'cancelled'    => array( 'cancelled', 'CANCELLED', 'Cancelled: ' ),
			'postponed'    => array( 'postponed', 'TENTATIVE', 'Postponed: ' ),
			'moved online' => array( 'moved_online', 'CONFIRMED', 'Moved online: ' ),
			'sold out'     => array( 'sold_out', 'CONFIRMED', 'Sold out: ' ),
		);
	}

	/**
	 * @dataProvider statuses
	 *
	 * @param string $status Event status.
	 * @param string $value  iCalendar STATUS.
	 * @param string $prefix Words before the title.
	 */
	public function test_every_status_reaches_calendar_apps( string $status, string $value, string $prefix ): void {
		$id    = $this->event( array( '_datelark_status' => $status ) );
		$lines = $this->lines( Calendar::ics( $id, $this->row( $id ) ) );
		$this->assertContains( 'STATUS:' . $value, $lines );
		$this->assertContains( 'SUMMARY:' . $prefix . 'Bake sale', $lines );
		$this->assertSame( $prefix . 'Bake sale', $this->query( Calendar::google_url( $id, $this->row( $id ) ) )['text'] );
		$this->assertSame( $prefix . 'Bake sale', $this->query( Calendar::outlook_url( $id, $this->row( $id ) ) )['subject'] );
		$this->assertSame( 'Bake sale', Calendar::plain_title( $id ) );
	}

	public function test_links_are_offered_only_for_public_dates_still_to_come(): void {
		$id = $this->event();
		$this->assertTrue( Calendar::offers( $id, $this->row( $id ) ) );

		$draft = $this->event( array(), array( 'post_status' => 'draft' ) );
		$this->assertFalse( Calendar::offers( $draft, $this->row( $draft ) ) );

		Clock::freeze( new \DateTimeImmutable( '2027-04-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->assertFalse( Calendar::offers( $id, $this->row( $id ) ) );
	}

	public function test_series_dates_have_their_own_uid_and_edits_keep_it(): void {
		$series = $this->event( array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) );
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertSame( "datelark-{$series}-20270310@{$host}", Calendar::uid( $series, $this->row( $series ) ) );

		$edit = $this->event(
			array(
				Series::SERIES_ID_META   => $series,
				Series::SERIES_DATE_META => '2027-03-17',
				'_datelark_start'        => '2027-03-17 20:00:00',
				'_datelark_end'          => '2027-03-17 21:00:00',
			),
			array( 'post_name' => 'bake-sale-edit' )
		);
		$this->assertSame( "datelark-{$series}-20270317@{$host}", Calendar::uid( $edit, $this->row( $edit ) ) );
	}

	public function test_details_show_calendar_links_unless_turned_off(): void {
		$id = $this->event();
		$this->assertStringContainsString( 'datelark-details__calendar', Details::html( $id ) );
		$this->assertStringNotContainsString( 'datelark-details__calendar', Details::html( $id, true ), 'Not in the compact layout.' );
		$this->assertStringNotContainsString( 'datelark-details__calendar', Details::html( $id, false, false ), 'Block setting.' );

		add_filter( 'datelark_show_calendar_links', '__return_false' );
		$this->assertStringNotContainsString( 'datelark-details__calendar', Details::html( $id ), 'Filter, for classic themes.' );
	}

	/**
	 * The query arguments of an address.
	 *
	 * @param string $url Address.
	 * @return array<string, string>
	 */
	private function query( string $url ): array {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		return $args;
	}

	public function test_outlook_links_use_utc_times(): void {
		$id   = $this->event();
		$row  = $this->row( $id );
		$work = Calendar::outlook_url( $id, $row, 'outlook_365' );
		$home = Calendar::outlook_url( $id, $row, 'outlook_com' );

		$this->assertStringStartsWith( 'https://outlook.office.com/calendar/0/deeplink/compose?path=%2Fcalendar%2Faction%2Fcompose&rru=addevent&subject=Bake%20sale&startdt=2027-03-10T18%3A00%3A00Z&enddt=2027-03-10T19%3A30%3A00Z&allday=false', $work );
		$this->assertStringStartsWith( 'https://outlook.live.com/calendar/0/deeplink/compose?path=%2Fcalendar%2Faction%2Fcompose&rru=addevent', $home );
		$this->assertSame( $this->query( $work ), $this->query( $home ), 'Same event on both.' );

		$args = $this->query( $work );
		$this->assertSame( '2027-03-10T18:00:00Z', $args['startdt'], '19:00 in Paris in March is 18:00 UTC.' );
		$this->assertStringEndsWith( home_url( '/events/bake-sale/' ), $args['body'] );
	}

	public function test_outlook_all_day_dates_end_on_the_day_after(): void {
		$id   = $this->event(
			array(
				'_datelark_start'   => '2027-03-10 00:00:00',
				'_datelark_end'     => '2027-03-12 00:00:00',
				'_datelark_all_day' => true,
			)
		);
		$args = $this->query( Calendar::outlook_url( $id, $this->row( $id ) ) );
		$this->assertSame( '2027-03-10', $args['startdt'] );
		$this->assertSame( '2027-03-13', $args['enddt'], 'Exclusive end: the day after the last day.' );
		$this->assertSame( 'true', $args['allday'] );
	}

	public function test_outlook_multi_day_timed_event_keeps_both_times(): void {
		$id   = $this->event(
			array(
				'_datelark_start' => '2027-03-10 18:00:00',
				'_datelark_end'   => '2027-03-12 14:00:00',
			)
		);
		$args = $this->query( Calendar::outlook_url( $id, $this->row( $id ) ) );
		$this->assertSame( '2027-03-10T17:00:00Z', $args['startdt'] );
		$this->assertSame( '2027-03-12T13:00:00Z', $args['enddt'] );
		$this->assertSame( 'false', $args['allday'] );
	}

	public function test_outlook_link_of_an_event_in_another_time_zone(): void {
		update_option( 'timezone_string', 'Europe/London' );
		$id   = $this->event(
			array(
				'_datelark_start'    => '2027-03-10 09:00:00',
				'_datelark_end'      => '2027-03-10 10:00:00',
				'_datelark_timezone' => 'America/New_York',
			)
		);
		$args = $this->query( Calendar::outlook_url( $id, $this->row( $id ) ) );
		// 9:00 in New York on 10 March 2027 (EST, UTC-5; summer time starts on the 14th).
		$this->assertSame( '2027-03-10T14:00:00Z', $args['startdt'] );
		$this->assertSame( '2027-03-10T15:00:00Z', $args['enddt'] );
	}

	public function test_outlook_link_carries_special_characters_and_a_cut_body(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::VENUE,
				'post_status' => 'publish',
				'post_title'  => 'Café & Bar',
				'meta_input'  => array( '_datelark_city' => 'Zürich' ),
			)
		);
		$id    = $this->event(
			array(
				'_datelark_venue_id'   => $venue,
				'_datelark_online_url' => 'https://example.com/live?a=1&b=2',
			),
			array(
				'post_title'   => 'Rock & Roll: "Night" #1 <b>?</b>',
				'post_excerpt' => str_repeat( 'Long words ', 300 ),
			)
		);
		$url   = Calendar::outlook_url( $id, $this->row( $id ) );
		$args  = $this->query( $url );

		$this->assertSame( Calendar::plain_title( $id ), $args['subject'] );
		$this->assertStringStartsWith( 'Rock & Roll: ', $args['subject'] );
		$this->assertStringNotContainsString( '<b>', $args['subject'] );
		$this->assertSame( 'Café & Bar, Zürich', $args['location'] );
		$this->assertLessThanOrEqual( Calendar::OUTLOOK_BODY_MAX, mb_strlen( $args['body'] ) );
		$this->assertStringContainsString( '… — https://example.com/live?a=1&b=2 — ' . home_url( '/events/bake-sale/' ), $args['body'], 'Addresses are kept whole.' );
		$this->assertStringNotContainsString( ' ', $url, 'Every space is encoded.' );
	}

	public function test_details_show_four_calendar_links_and_the_filter_changes_them(): void {
		$id   = $this->event();
		$html = Details::html( $id );
		$this->assertMatchesRegularExpression( '#Google Calendar.*Outlook \(Microsoft 365\).*Outlook\.com.*Download \.ics#s', $html );
		$this->assertStringContainsString( 'href="https://outlook.office.com/calendar/0/deeplink/compose?', $html );
		$this->assertStringContainsString( 'href="https://outlook.live.com/calendar/0/deeplink/compose?', $html );
		$this->assertSame( 3, substr_count( $html, 'target="_blank"' ), 'The .ics link downloads in place.' );

		add_filter(
			'datelark_calendar_links',
			static function ( array $links ): array {
				unset( $links['outlook_com'] );
				$links['bad'] = array( 'label' => '' );
				return array( 'ics' => $links['ics'] ) + $links;
			}
		);
		$html = Details::html( $id );
		$this->assertStringNotContainsString( 'outlook.live.com', $html );
		$this->assertMatchesRegularExpression( '#Download \.ics.*Google Calendar.*Outlook \(Microsoft 365\)#s', $html );
	}

	public function test_cancelled_and_past_dates_offer_no_outlook_fields(): void {
		$id = $this->event();
		$this->assertStringStartsWith( 'https://outlook.office.com/', Fields::value( $id, 'outlook_365' ) );
		$this->assertStringStartsWith( 'https://outlook.live.com/', Fields::value( $id, 'outlook_com' ) );

		$gone = $this->event( array( '_datelark_status' => 'cancelled' ) );
		$this->assertSame( '', Fields::value( $gone, 'outlook_365' ) );
		$this->assertSame( '', Fields::value( $gone, 'outlook_com' ) );
	}

	public function test_ics_link_of_a_series_date_points_at_that_date(): void {
		$id  = $this->event( array( '_datelark_rrule' => 'FREQ=WEEKLY;COUNT=3' ) );
		$row = Occurrences::on_day( $id, '2027-03-17' );
		$this->assertSame( home_url( '/events/bake-sale/2027-03-17/?datelark_ics=1' ), Calendar::ics_url( $id, $row ) );
	}

	public function test_protected_events_give_a_404_file(): void {
		$id = $this->event( array(), array( 'post_password' => 'secret' ) );
		$this->go_to( add_query_arg( Calendar::QUERY_VAR, '1', get_permalink( $id ) ) );
		Calendar::serve();
		$this->assertTrue( is_404() );
	}

	public function test_redirects_keep_the_file_request(): void {
		$id = $this->event();
		// A dated address of a one-off event goes to the event's own address.
		$this->go_to( home_url( '/events/bake-sale/2027-03-10/?datelark_ics=1' ) );
		$this->assertSame( array( add_query_arg( Calendar::QUERY_VAR, '1', get_permalink( $id ) ) ), $this->redirects );
	}

	public function test_an_event_without_an_end_has_no_end_in_the_file(): void {
		$id    = $this->event( array( '_datelark_end' => '2027-03-10 19:00:00' ) );
		$lines = $this->lines( Calendar::ics( $id, $this->row( $id ) ) );
		$this->assertContains( 'DTSTART:20270310T180000Z', $lines );
		$this->assertSame( array(), preg_grep( '/^DTEND/', $lines ), 'RFC 5545: an end must be later than the start.' );

		$id = $this->event( array(), array( 'post_name' => 'with-an-end' ) );
		$this->assertContains( 'DTEND:20270310T193000Z', $this->lines( Calendar::ics( $id, $this->row( $id ) ) ) );
	}
}
