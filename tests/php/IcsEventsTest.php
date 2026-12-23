<?php
/**
 * Reading calendar files: lines, dates, time zones, repeats, changed dates and texts.
 *
 * The files in tests/fixtures/ics were written by hand in the way each
 * program's exports are documented to look. They are not real exports.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\IcsEvents;
use Datelark\IcsReader;
use Datelark\Recurrence;
use Datelark\ZoneNames;

/**
 * Checks IcsReader, IcsEvents, IcsRepeat and ZoneNames.
 */
class IcsEventsTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'Europe/Paris' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-10 00:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Reads a file into results.
	 *
	 * @param string $ics File.
	 * @return array<int, array<string, mixed>>
	 */
	private function read( string $ics ): array {
		$file = IcsReader::read( $ics );
		$this->assertIsArray( $file, is_wp_error( $file ) ? $file->get_error_message() : '' );
		return array_merge( ...array_map( array( IcsEvents::class, 'read' ), $file['units'] ) );
	}

	/**
	 * A calendar around events given as lists of lines.
	 *
	 * @param string[][] $events Lines of each event.
	 * @param string     $head   Lines of the calendar itself.
	 */
	private function calendar( array $events, string $head = '' ): string {
		$text = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n" . ( '' !== $head ? $head . "\r\n" : '' );
		foreach ( $events as $lines ) {
			$text .= "BEGIN:VEVENT\r\n" . implode( "\r\n", $lines ) . "\r\nEND:VEVENT\r\n";
		}
		return $text . "END:VCALENDAR\r\n";
	}

	/**
	 * The results of one event, or of a series with changes, all with the UID "a".
	 *
	 * @param string[] ...$events Lines of each event, without UID and title.
	 * @return array<int, array<string, mixed>>
	 */
	private function events( array ...$events ): array {
		return $this->read( $this->calendar( array_map( static fn( $lines ) => array_merge( array( 'UID:a', 'SUMMARY:Test' ), $lines ), $events ) ) );
	}

	/**
	 * Every start Datelark makes from an event array.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $stop  Day another event takes over.
	 * @return string[]
	 */
	private function starts( array $event, string $stop = '' ): array {
		$rows = Recurrence::expand_fields(
			array(
				'timezone' => '' !== $event['timezone'] ? new \DateTimeZone( $event['timezone'] ) : wp_timezone(),
				'detached' => array(),
				'stop'     => $stop,
			) + $event
		)['rows'];
		return array_column( $rows, 'start_local' );
	}

	/**
	 * A fixture.
	 *
	 * @param string $name File name.
	 */
	private function fixture( string $name ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/ics/' . $name . '.ics' );
	}

	public function test_google_style_file(): void {
		list( $concert, $choir, $fair ) = $this->read( $this->fixture( 'google' ) );

		$this->assertSame( array( '2027-03-10 19:30:00', '2027-03-10 21:00:00', 'Europe/Paris' ), array( $concert['event']['start'], $concert['event']['end'], $concert['event']['timezone'] ) );
		$this->assertSame( 'Village Hall', $concert['event']['venue']['name'] );
		$this->assertSame( '3 Rue du Four, 75006 Paris, France', $concert['event']['venue']['address'] );
		$this->assertStringContainsString( '<b>five</b> countries.</p>', $concert['event']['description'] );
		$this->assertStringContainsString( 'Bring a friend, or two.', $concert['event']['description'] );
		$this->assertStringNotContainsString( 'guest@example.com', (string) wp_json_encode( $concert ) );

		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20270629T215959Z', $choir['event']['rrule'] );
		$this->assertSame( array( '2027-02-16' ), $choir['event']['exdates'] );
		$this->assertCount( 1, $choir['event']['changes'] );
		$change = $choir['event']['changes'][0];
		$this->assertSame( array( '2027-04-06', false, '2027-04-07 19:30:00', 'g2choir@google.com/2027-04-06' ), array( $change['day'], $change['later'], $change['start'], $change['id'] ) );

		$this->assertSame( array( '2027-05-01 00:00:00', '2027-05-02 23:59:59', true, '' ), array( $fair['event']['start'], $fair['event']['end'], $fair['event']['all_day'], $fair['event']['timezone'] ) );
	}

	public function test_outlook_style_file(): void {
		list( $class, $board ) = $this->read( $this->fixture( 'outlook' ) );

		$this->assertSame( 'America/New_York', $class['event']['timezone'] );
		$this->assertSame( '2027-03-10 18:00:00', $class['event']['start'] );
		$this->assertSame( array( 'Workshops', 'Food, drink' ), $class['event']['categories'] );
		$this->assertStringContainsString( '<p>Learn to bake bread.</p>', $class['event']['description'] );
		$this->assertStringContainsString( "Bring an apron.<br />\nJoin online:", $class['event']['description'] );
		$this->assertStringContainsString( 'teams.microsoft.com/l/meetup-join/abc', $class['event']['description'] );
		$this->assertStringContainsString( 'online meeting', implode( ' ', $class['notes'] ) );
		$this->assertFalse( $class['event']['private'] );

		$this->assertTrue( $board['event']['private'] );
		$this->assertSame( array( '2027-01-15 09:00:00', '2027-02-19 09:00:00', '2027-03-19 09:00:00', '2027-04-16 09:00:00', '2027-05-21 09:00:00', '2027-06-18 09:00:00' ), $this->starts( $board['event'] ) );
	}

	public function test_apple_style_file(): void {
		list( $film, $yoga, $coffee ) = $this->read( $this->fixture( 'apple' ) );

		$this->assertSame( 'Asia/Kolkata', $film['event']['timezone'] );
		$this->assertSame( array( 'Club House', '12 Lake Road, Pune' ), array( $film['event']['venue']['name'], $film['event']['venue']['address'] ) );
		$this->assertSame( 'https://example.com/films', $film['event']['url'] );
		$this->assertCount( 7, $this->starts( $yoga['event'] ) );
		$this->assertSame( array( '2027-06-01 10:00:00', 'Asia/Kolkata' ), array( $coffee['event']['start'], $coffee['event']['timezone'] ) );
		$this->assertSame( 'Asia/Kolkata', $coffee['floating'] );
	}

	public function test_lines_are_unfolded_as_bytes(): void {
		// The fold cuts the two bytes of "é", and one line ends with LF alone.
		$title = substr( 'Café concert', 0, 4 ) . "\r\n " . substr( 'Café concert', 4 );
		$read  = $this->read( "\xEF\xBB\xBFBEGIN:VCALENDAR\r\nBEGIN:VEVENT\nUID:a\r\nDTSTART:20270301T\n\t100000Z\nSUMMARY:$title\r\nEND:VEVENT\r\nEND:VCALENDAR" );
		$this->assertSame( 'Café concert', $read[0]['event']['title'] );
		$this->assertSame( 2, $read[0]['row'] );
	}

	public function test_text_escapes(): void {
		$read = $this->events( array( 'DTSTART:20270301T100000Z', 'DESCRIPTION:One\\, two\\; three \\\\n four\\NFive [gallery] <script>alert(1)</script>' ) );
		$html = $read[0]['event']['description'];
		$this->assertStringContainsString( 'One, two; three \\n four', $html );
		$this->assertStringContainsString( 'Five &#91;gallery]', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_other_parts_of_a_calendar_are_ignored(): void {
		$read = $this->read(
			"BEGIN:VCALENDAR\r\nBEGIN:VTODO\r\nUID:t\r\nSUMMARY:Task\r\nDTSTART:20270301T100000Z\r\nEND:VTODO\r\nBEGIN:VJOURNAL\r\nSUMMARY:Diary\r\nEND:VJOURNAL\r\nBEGIN:VFREEBUSY\r\nDTSTART:20270301T100000Z\r\nEND:VFREEBUSY\r\n"
			. "BEGIN:VEVENT\r\nUID:a\r\nDTSTART:20270301T100000Z\r\nSUMMARY:Event\r\nBEGIN:VALARM\r\nSUMMARY:Alarm\r\nDTSTART:20200101T000000Z\r\nEND:VALARM\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
		);
		$this->assertCount( 1, $read );
		$this->assertSame( 'Event', $read[0]['event']['title'] );
		$this->assertStringStartsWith( '2027-03-01', $read[0]['event']['start'] );
	}

	public function test_several_calendars_keep_their_own_zone(): void {
		$one = $this->calendar( array( array( 'UID:a', 'SUMMARY:A', 'DTSTART:20270301T100000' ) ), 'X-WR-TIMEZONE:Asia/Tokyo' );
		// The second calendar names its zone after its event.
		$two  = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:b\nSUMMARY:B\nDTSTART:20270301T100000\nEND:VEVENT\nX-WR-TIMEZONE:America/Lima\nEND:VCALENDAR\n";
		$read = $this->read( $one . $two );
		$this->assertSame( array( 'Asia/Tokyo', 'America/Lima' ), array( $read[0]['event']['timezone'], $read[1]['event']['timezone'] ) );
	}

	public function test_a_damaged_event_is_refused_alone(): void {
		$read = $this->read(
			"BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:a\nSUMMARY:No end\nDTSTART:20270301T100000Z\nBEGIN:VEVENT\nUID:b\nSUMMARY:Good\nDTSTART:20270301T100000Z\nEND:VEVENT\n"
			. "BEGIN:VEVENT\nUID:c\nSUMMARY:Bad line\nDTSTART:20270301T100000Z\nthis is no property\nEND:VEVENT\nBEGIN:VEVENT\nUID:d\nSUMMARY:Cut\nDTSTART:20270301T100000Z\n"
		);
		$this->assertCount( 4, $read );
		$this->assertStringContainsString( 'no proper end', $read[0]['error'] );
		$this->assertSame( 2, $read[0]['row'] );
		$this->assertSame( '', $read[1]['error'] );
		$this->assertStringContainsString( 'Line 15', $read[2]['error'] );
		$this->assertStringContainsString( 'no proper end', $read[3]['error'] );
	}

	public function test_text_that_is_not_utf8_is_refused(): void {
		$read = $this->events( array( 'DTSTART:20270301T100000Z', "DESCRIPTION:Caf\xE9" ) );
		$this->assertStringContainsString( 'UTF-8', $read[0]['error'] );
	}

	/**
	 * Files refused as a whole.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function wrong_files(): array {
		return array(
			'empty'    => array( " \n", 'empty' ),
			'csv'      => array( "Title,Start\nA,2027-01-01", 'not a calendar file' ),
			'zip'      => array( "PK\x03\x04abc", 'Unzip' ),
			'nothing'  => array( "BEGIN:VCALENDAR\nBEGIN:VTODO\nEND:VTODO\nEND:VCALENDAR", 'no events' ),
			'too many' => array( "BEGIN:VCALENDAR\n" . str_repeat( "BEGIN:VEVENT\nEND:VEVENT\n", 5001 ) . 'END:VCALENDAR', '5,000' ),
			'too big'  => array( str_repeat( 'x', 5 * MB_IN_BYTES + 1 ), 'too big' ),
		);
	}

	/**
	 * A file that is no use says why.
	 *
	 * @dataProvider wrong_files
	 * @param string $bytes  File.
	 * @param string $reason Part of the message.
	 */
	public function test_wrong_files( string $bytes, string $reason ): void {
		$read = IcsReader::read( $bytes );
		$this->assertWPError( $read );
		$this->assertStringContainsString( $reason, $read->get_error_message() );
	}

	/**
	 * Start and end lines, and the dates they mean.
	 *
	 * @return array<string, array{0: string[], 1: string, 2: string}>
	 */
	public static function lengths(): array {
		return array(
			'one day, no end'        => array( array( 'DTSTART;VALUE=DATE:20270301' ), '2027-03-01 00:00:00', '2027-03-01 23:59:59' ),
			'end is the day after'   => array( array( 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270304' ), '2027-03-01 00:00:00', '2027-03-03 23:59:59' ),
			'end on the start day'   => array( array( 'DTSTART;VALUE=DATE:20270301', 'DTEND;VALUE=DATE:20270301' ), '2027-03-01 00:00:00', '2027-03-01 23:59:59' ),
			'all day, by length'     => array( array( 'DTSTART;VALUE=DATE:20270301', 'DURATION:P1W' ), '2027-03-01 00:00:00', '2027-03-07 23:59:59' ),
			'time, no end'           => array( array( 'DTSTART;TZID=Europe/Paris:20270301T190000' ), '2027-03-01 19:00:00', '2027-03-01 19:00:00' ),
			'overnight'              => array( array( 'DTSTART;TZID=Europe/Paris:20270301T220000', 'DTEND;TZID=Europe/Paris:20270302T020000' ), '2027-03-01 22:00:00', '2027-03-02 02:00:00' ),
			'end in another zone'    => array( array( 'DTSTART;TZID=Europe/Paris:20270301T190000', 'DTEND;TZID=Europe/London:20270301T190000' ), '2027-03-01 19:00:00', '2027-03-01 20:00:00' ),
			'length'                 => array( array( 'DTSTART;TZID=Europe/Paris:20270301T190000', 'DURATION:PT1H30M' ), '2027-03-01 19:00:00', '2027-03-01 20:30:00' ),
			// The clock goes from 2:00 to 3:00 on 28 March: a day is a day, 24 hours are 24 hours.
			'a day over the change'  => array( array( 'DTSTART;TZID=Europe/Paris:20270327T190000', 'DURATION:P1D' ), '2027-03-27 19:00:00', '2027-03-28 19:00:00' ),
			'24 hours over it'       => array( array( 'DTSTART;TZID=Europe/Paris:20270327T190000', 'DURATION:PT24H' ), '2027-03-27 19:00:00', '2027-03-28 20:00:00' ),
			'a time that is skipped' => array( array( 'DTSTART;TZID=Europe/Paris:20270328T023000', 'DTEND;TZID=Europe/Paris:20270328T043000' ), '2027-03-28 03:30:00', '2027-03-28 04:30:00' ),
			'a leap second'          => array( array( 'DTSTART;TZID=Europe/Paris:20270301T235960' ), '2027-03-01 23:59:59', '2027-03-01 23:59:59' ),
		);
	}

	/**
	 * Start, end and length.
	 *
	 * @dataProvider lengths
	 * @param string[] $lines Lines.
	 * @param string   $start Local start.
	 * @param string   $end   Local end.
	 */
	public function test_start_and_end( array $lines, string $start, string $end ): void {
		$read = $this->events( $lines )[0];
		$this->assertSame( '', $read['error'] );
		$this->assertSame( array( $start, $end ), array( $read['event']['start'], $read['event']['end'] ) );
	}

	/**
	 * Events that break the standard, and part of the reason.
	 *
	 * @return array<string, array{0: string[], 1: string}>
	 */
	public static function wrong_events(): array {
		$paris = 'DTSTART;TZID=Europe/Paris:20270301T190000';
		return array(
			'no start'          => array( array( 'DTEND:20270301T100000Z' ), 'start date is missing' ),
			'two starts'        => array( array( 'DTSTART:20270301T100000Z', 'DTSTART:20270302T100000Z' ), 'more than once' ),
			'end and length'    => array( array( $paris, 'DTEND;TZID=Europe/Paris:20270301T200000', 'DURATION:PT1H' ), 'both an end and a length' ),
			'ends first'        => array( array( $paris, 'DTEND;TZID=Europe/Paris:20270301T180000' ), 'ends before it starts' ),
			'negative length'   => array( array( $paris, 'DURATION:-PT1H' ), 'could not be read' ),
			'empty length'      => array( array( $paris, 'DURATION:P' ), 'could not be read' ),
			'date and time'     => array( array( $paris, 'DTEND;VALUE=DATE:20270302' ), 'its end has none' ),
			'time on a day'     => array( array( 'DTSTART;VALUE=DATE:20270301', 'DTEND:20270301T100000Z' ), 'its start has none' ),
			'hours on a day'    => array( array( 'DTSTART;VALUE=DATE:20270301', 'DURATION:PT5H' ), 'all-day event' ),
			'no such day'       => array( array( 'DTSTART:20270231T100000Z' ), 'could not be read' ),
			'no such hour'      => array( array( 'DTSTART:20270201T250000Z' ), 'could not be read' ),
			'unknown zone'      => array( array( 'DTSTART;TZID=My own zone:20270301T100000' ), '"My own zone" is not known' ),
			'every minute'      => array( array( $paris, 'RRULE:FREQ=MINUTELY' ), 'not supported' ),
			'broken rule'       => array( array( $paris, 'RRULE:FREQ=WEEKLY;BYDAY=XX' ), 'could not be read' ),
			'hourly for ages'   => array( array( 'DTSTART:19900301T100000Z', 'RRULE:FREQ=HOURLY' ), 'too often' ),
			'rule for skipping' => array( array( $paris, 'RRULE:FREQ=DAILY;COUNT=5', 'EXRULE:FREQ=WEEKLY' ), 'EXRULE' ),
			'all dates skipped' => array( array( $paris, 'RRULE:FREQ=DAILY;COUNT=2', 'EXDATE;TZID=Europe/Paris:20270301T190000,20270302T190000' ), 'Every date' ),
			'uneven extra date' => array( array( $paris, 'DURATION:PT1H', 'RDATE;TZID=Europe/Paris;VALUE=PERIOD:20270305T190000/PT3H' ), 'longer or shorter' ),
		);
	}

	/**
	 * Events that cannot be used say why.
	 *
	 * @dataProvider wrong_events
	 * @param string[] $lines  Lines.
	 * @param string   $reason Part of the reason.
	 */
	public function test_wrong_events( array $lines, string $reason ): void {
		$read = $this->events( $lines );
		$this->assertCount( 1, $read );
		$this->assertNull( $read[0]['event'] );
		$this->assertStringContainsString( $reason, $read[0]['error'] );
	}

	/**
	 * Time zone names.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function zones(): array {
		return array(
			array( 'Europe/Paris', 'Europe/Paris' ),
			array( 'europe/paris', 'Europe/Paris' ),
			array( '/mozilla.org/20050126_1/Europe/Paris', 'Europe/Paris' ),
			array( '/citadel.org/20210210_1/America/Argentina/Buenos_Aires', 'America/Argentina/Buenos_Aires' ),
			array( 'W. Europe Standard Time', 'Europe/Berlin' ),
			array( 'India Standard Time', 'Asia/Kolkata' ),
			array( 'UTC-11', 'Pacific/Pago_Pago' ),
			array( 'US/Eastern', 'America/New_York' ),
			array( 'Etc/UTC', 'UTC' ),
			array( 'GMT', 'UTC' ),
			array( 'Dateline Standard Time', '' ),
			array( 'Customized Time Zone', '' ),
			array( '(UTC+01:00) Amsterdam, Berlin', '' ),
			array( '/nowhere/Mars/Olympus', '' ),
			array( '', '' ),
		);
	}

	/**
	 * Names of today, of before, and Microsoft's.
	 *
	 * @dataProvider zones
	 * @param string $name  Name in a file.
	 * @param string $known Name WordPress accepts.
	 */
	public function test_zone_names( string $name, string $known ): void {
		$this->assertSame( $known, ZoneNames::find( $name ) );
	}

	public function test_every_known_zone_name_is_accepted_by_wordpress(): void {
		$class = new \ReflectionClass( ZoneNames::class );
		foreach ( array( 'WINDOWS', 'OLD' ) as $table ) {
			foreach ( array_keys( $class->getConstant( $table ) ) as $name ) {
				$this->assertContains( ZoneNames::find( (string) $name ), timezone_identifiers_list(), (string) $name );
			}
		}
	}

	public function test_times_without_a_zone(): void {
		$read = $this->events( array( 'DTSTART:20270301T100000' ) )[0];
		$this->assertSame( array( '2027-03-01 10:00:00', '', 'Europe/Paris' ), array( $read['event']['start'], $read['event']['timezone'], $read['floating'] ) );

		$read = $this->read( $this->calendar( array( array( 'UID:a', 'SUMMARY:A', 'DTSTART:20270301T100000' ) ), 'X-WR-TIMEZONE:Nowhere' ) )[0];
		$this->assertStringContainsString( '"Nowhere" is not known', $read['error'] );
	}

	public function test_universal_time(): void {
		$single = array( 'UID:a', 'SUMMARY:A', 'DTSTART:20270301T100000Z', 'DTEND:20270301T110000Z' );
		$this->assertSame( array( '2027-03-01 11:00:00', '' ), $this->pick( $this->read( $this->calendar( array( $single ) ) )[0] ) );
		$this->assertSame( array( '2027-03-01 19:00:00', 'Asia/Tokyo' ), $this->pick( $this->read( $this->calendar( array( $single ), 'X-WR-TIMEZONE:Asia/Tokyo' ) )[0] ) );
		// An unknown calendar zone does not matter for a time that is clear without it.
		$this->assertSame( array( '2027-03-01 11:00:00', '' ), $this->pick( $this->read( $this->calendar( array( $single ), 'X-WR-TIMEZONE:Nowhere' ) )[0] ) );

		// A series keeps universal time, or its dates after the clock change would move.
		$series = $this->read( $this->calendar( array( array_merge( $single, array( 'RRULE:FREQ=MONTHLY;COUNT=3' ) ) ), 'X-WR-TIMEZONE:Asia/Tokyo' ) )[0];
		$this->assertSame( array( '2027-03-01 10:00:00', 'UTC' ), $this->pick( $series ) );

		// 0:30 to 1:30 universal time on 31 October is 2:30 to 2:30 in Paris. Only universal time is clear.
		$this->assertSame( array( '2027-10-31 00:30:00', 'UTC' ), $this->pick( $this->events( array( 'DTSTART:20271031T003000Z', 'DTEND:20271031T013000Z' ) )[0] ) );
	}

	/**
	 * Start and zone of a result.
	 *
	 * @param array<string, mixed> $read Result.
	 * @return string[]
	 */
	private function pick( array $read ): array {
		return array( $read['event']['start'], $read['event']['timezone'] );
	}

	/**
	 * Rules Datelark keeps: lines after the start, saved rule, first and last dates.
	 *
	 * @return array<string, array{0: string[], 1: string, 2: string[]}>
	 */
	public static function kept_rules(): array {
		return array(
			'count'              => array( array( 'RRULE:FREQ=WEEKLY;COUNT=3' ), 'FREQ=WEEKLY;COUNT=3', array( '2027-03-01 19:00:00', '2027-03-08 19:00:00', '2027-03-15 19:00:00' ) ),
			'over the change'    => array( array( 'RRULE:FREQ=WEEKLY;INTERVAL=2;COUNT=3' ), 'FREQ=WEEKLY;INTERVAL=2;COUNT=3', array( '2027-03-01 19:00:00', '2027-03-15 19:00:00', '2027-03-29 19:00:00' ) ),
			'end without a zone' => array( array( 'RRULE:FREQ=DAILY;UNTIL=20270302T190000' ), 'FREQ=DAILY;UNTIL=20270302T180000Z', array( '2027-03-01 19:00:00', '2027-03-02 19:00:00' ) ),
			// The start counts as a date even when the rule does not match it.
			'start off the rule' => array( array( 'RRULE:FREQ=WEEKLY;BYDAY=WE;COUNT=3' ), 'FREQ=WEEKLY;BYDAY=WE;COUNT=3', array( '2027-03-01 19:00:00', '2027-03-03 19:00:00', '2027-03-10 19:00:00' ) ),
			'skipped and extra'  => array( array( 'RRULE:FREQ=DAILY;COUNT=3', 'EXDATE:20270302T180000Z', 'RDATE;TZID=Europe/London:20270310T200000' ), 'FREQ=DAILY;COUNT=3', array( '2027-03-01 19:00:00', '2027-03-03 19:00:00', '2027-03-10 21:00:00' ) ),
			'whole day skipped'  => array( array( 'RRULE:FREQ=DAILY;COUNT=3', 'EXDATE;VALUE=DATE:20270301' ), 'FREQ=DAILY;COUNT=3', array( '2027-03-02 19:00:00', '2027-03-03 19:00:00' ) ),
			'calendar scale'     => array( array( 'RRULE:RSCALE=GREGORIAN;FREQ=DAILY;COUNT=1;SKIP=OMIT' ), 'FREQ=DAILY;COUNT=1', array( '2027-03-01 19:00:00' ) ),
		);
	}

	/**
	 * Rules that stay rules.
	 *
	 * @dataProvider kept_rules
	 * @param string[] $lines Lines.
	 * @param string   $rule  Saved rule.
	 * @param string[] $dates Dates.
	 */
	public function test_rules_that_are_kept( array $lines, string $rule, array $dates ): void {
		$read = $this->events( array_merge( array( 'DTSTART;TZID=Europe/Paris:20270301T190000' ), $lines ) )[0];
		$this->assertSame( '', $read['error'] );
		$this->assertSame( $rule, $read['event']['rrule'] );
		$this->assertSame( $dates, $this->starts( $read['event'] ) );
	}

	/**
	 * Rules Datelark cannot keep: lines after the start, first dates, number of dates.
	 *
	 * @return array<string, array{0: string[], 1: string[], 2: int}>
	 */
	public static function listed_rules(): array {
		return array(
			'week numbers'          => array( array( 'RRULE:FREQ=YEARLY;BYWEEKNO=20;BYDAY=MO;COUNT=3' ), array( '2027-03-01 19:00:00', '2027-05-17 19:00:00', '2028-05-15 19:00:00' ), 3 ),
			'two times a day'       => array( array( 'RRULE:FREQ=DAILY;BYHOUR=10,19;COUNT=4' ), array( '2027-03-01 19:00:00', '2027-03-02 10:00:00', '2027-03-02 19:00:00', '2027-03-03 10:00:00' ), 4 ),
			'one of two skipped'    => array( array( 'RRULE:FREQ=DAILY;COUNT=2', 'RDATE;TZID=Europe/Paris:20270302T100000', 'EXDATE;TZID=Europe/Paris:20270302T100000' ), array( '2027-03-01 19:00:00', '2027-03-02 19:00:00' ), 2 ),
			'the 200th day'         => array( array( 'RRULE:FREQ=YEARLY;BYYEARDAY=200' ), array( '2027-03-01 19:00:00', '2027-07-19 19:00:00', '2028-07-18 19:00:00' ), 3 ),
			'two rules'             => array( array( 'RRULE:FREQ=DAILY;COUNT=2', 'RRULE:FREQ=WEEKLY;COUNT=2' ), array( '2027-03-01 19:00:00', '2027-03-02 19:00:00', '2027-03-08 19:00:00' ), 3 ),
			'only extra dates'      => array( array( 'RDATE;TZID=Europe/Paris:20270305T190000,20270304T190000' ), array( '2027-03-01 19:00:00', '2027-03-04 19:00:00', '2027-03-05 19:00:00' ), 3 ),
			'more than it can keep' => array( array( 'RRULE:FREQ=HOURLY' ), array( '2027-03-01 19:00:00', '2027-03-01 20:00:00' ), 1000 ),
			'the first is skipped'  => array( array( 'RRULE:FREQ=YEARLY;BYYEARDAY=200;COUNT=3', 'EXDATE;TZID=Europe/Paris:20270301T190000' ), array( '2027-07-19 19:00:00', '2028-07-18 19:00:00' ), 2 ),
		);
	}

	/**
	 * Rules that become a list of dates.
	 *
	 * @dataProvider listed_rules
	 * @param string[] $lines Lines.
	 * @param string[] $first First dates.
	 * @param int      $count Number of dates.
	 */
	public function test_rules_that_become_dates( array $lines, array $first, int $count ): void {
		$read = $this->events( array_merge( array( 'DTSTART;TZID=Europe/Paris:20270301T190000', 'DURATION:PT1H' ), $lines ) )[0];
		$this->assertSame( '', $read['error'] );
		$dates = $this->starts( $read['event'] );
		$this->assertCount( $count, $dates );
		$this->assertSame( $first, array_slice( $dates, 0, count( $first ) ) );
		if ( ! str_contains( implode( $lines ), 'COUNT=2' ) || str_contains( implode( $lines ), 'WEEKLY' ) ) {
			$this->assertSame( '', $read['event']['rrule'] );
		}
		if ( str_starts_with( $lines[0], 'RRULE:FREQ=YEARLY' ) ) {
			$this->assertStringContainsString( 'saved one by one', implode( ' ', $read['notes'] ) );
		}
		$this->assertSame( substr( $dates[0], 0, 10 ) . ' 20:00:00', $read['event']['end'] );
	}

	public function test_a_long_running_series_keeps_its_rule(): void {
		$read = $this->events( array( 'DTSTART;TZID=Europe/Paris:20100101T080000', 'DURATION:PT1H', 'RRULE:FREQ=DAILY' ) )[0];
		$this->assertSame( 'FREQ=DAILY', $read['event']['rrule'] );

		// Skipped dates far ahead are kept too.
		$read = $this->events( array( 'DTSTART;TZID=Europe/Paris:20270301T190000', 'RRULE:FREQ=WEEKLY', 'EXDATE;TZID=Europe/Paris:20320301T190000,20320302T190000' ) )[0];
		$this->assertSame( array( '2032-03-01' ), $read['event']['exdates'] );
		$this->assertStringContainsString( 'ignored', implode( ' ', $read['notes'] ) );
	}

	public function test_a_rule_that_never_matches_is_not_kept(): void {
		$read = $this->events( array( 'DTSTART:20270301T100000Z', 'RRULE:FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=30' ) )[0];
		$this->assertSame( '', $read['event']['rrule'] );
		$this->assertSame( array( '2027-03-01 10:00:00' ), $this->starts( $read['event'] ) );
	}

	public function test_a_heavy_rule_ends_in_time(): void {
		$from = microtime( true );
		foreach ( array( 'FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=30', 'FREQ=DAILY;BYMONTH=2;BYMONTHDAY=30', 'FREQ=HOURLY;BYMONTH=2;BYMONTHDAY=30', 'FREQ=DAILY;BYHOUR=' . implode( ',', range( 0, 23 ) ), 'FREQ=YEARLY;INTERVAL=9999' ) as $rule ) {
			$this->assertCount( 1, $this->events( array( 'DTSTART:19800101T100000Z', "RRULE:$rule" ) ) );
		}
		$this->assertLessThan( 10, microtime( true ) - $from );
	}

	public function test_changed_dates(): void {
		$series = array( 'DTSTART;TZID=Europe/Paris:20270301T190000', 'DTEND;TZID=Europe/Paris:20270301T200000', 'RRULE:FREQ=WEEKLY;COUNT=8' );
		$read   = $this->events(
			$series,
			// After the clock change, written in universal time.
			array( 'RECURRENCE-ID:20270329T170000Z', 'DTSTART:20270329T180000Z', 'DTEND:20270329T190000Z' ),
			array( 'RECURRENCE-ID;TZID=Europe/Paris:20270308T190000', 'DTSTART;TZID=Europe/Paris:20270308T190000', 'STATUS:CANCELLED' ),
			array( 'RECURRENCE-ID;VALUE=DATE:20270315', 'DTSTART;TZID=Asia/Tokyo:20270316T100000', 'DURATION:PT2H' ),
			array( 'RECURRENCE-ID;TZID=Europe/Paris:20270309T190000', 'DTSTART;TZID=Europe/Paris:20270309T190000' ),
			array( 'RECURRENCE-ID;RANGE=THISANDPRIOR;TZID=Europe/Paris:20270315T190000', 'DTSTART;TZID=Europe/Paris:20270315T190000' )
		);
		$event = $read[0]['event'];
		$this->assertSame( array( '2027-03-08' ), $event['exdates'] );
		$this->assertSame( array( '2027-03-15', '2027-03-29' ), array_column( $event['changes'], 'day' ) );
		$this->assertSame( array( '2027-03-16 10:00:00', '2027-03-29 20:00:00' ), array_column( $event['changes'], 'start' ) );
		$this->assertSame( array( 'Asia/Tokyo', 'Europe/Paris' ), array_column( $event['changes'], 'timezone' ) );
		$this->assertCount( 3, $read );
		$errors = $read[1]['error'] . $read[2]['error'];
		$this->assertStringContainsString( '9 Mar 2027, which is not a date of its series', $errors );
		$this->assertStringContainsString( 'every earlier one', $errors );
	}

	public function test_this_and_later_dates(): void {
		$series = array( 'DTSTART;TZID=Europe/Paris:20270302T190000', 'DTEND;TZID=Europe/Paris:20270302T200000', 'RRULE:FREQ=WEEKLY;BYDAY=TU;COUNT=8', 'EXDATE;TZID=Europe/Paris:20270406T190000' );
		$later  = array( 'RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:20270323T190000', 'DTSTART;TZID=Europe/Paris:20270324T180000', 'DTEND;TZID=Europe/Paris:20270324T193000', 'SUMMARY:Later' );
		$single = array( 'RECURRENCE-ID;TZID=Europe/Paris:20270330T190000', 'DTSTART;TZID=Europe/Paris:20270401T090000' );
		$read   = $this->events( $series, $later, $single );
		$this->assertCount( 1, $read );
		$event = $read[0]['event'];
		$this->assertCount( 2, $event['changes'] );
		list( $part, $change ) = $event['changes'];

		$this->assertSame( array( '2027-03-02 19:00:00', '2027-03-09 19:00:00', '2027-03-16 19:00:00' ), $this->starts( $event, '2027-03-23' ) );
		$this->assertSame( array( '2027-03-23', true, 'FREQ=WEEKLY;BYDAY=WE;COUNT=5' ), array( $part['day'], $part['later'], $part['rrule'] ) );
		// The skipped 6 April moved with the others, to 7 April.
		$this->assertSame( array( '2027-03-24 18:00:00', '2027-03-31 18:00:00', '2027-04-14 18:00:00', '2027-04-21 18:00:00' ), $this->starts( $part ) );
		// So did the date that is changed once more.
		$this->assertSame( array( '2027-03-31', '2027-03-23' ), array( $change['day'], $change['of'] ) );
	}

	public function test_later_changes_that_cannot_be_kept_apart(): void {
		$series = array( 'DTSTART;TZID=Europe/Paris:20270302T190000', 'RRULE:FREQ=WEEKLY;COUNT=8' );
		$first  = array( 'RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:20270302T190000', 'DTSTART;TZID=Europe/Paris:20270302T200000' );
		$read   = $this->events( $series, $first );
		$this->assertStringContainsString( 'from the first one on', $read[1]['error'] );
		$this->assertCount( 8, $this->starts( $read[0]['event'] ) );

		// The dates of the first change move past the day of the second.
		$far  = array( 'RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:20270309T190000', 'DTSTART;TZID=Europe/Paris:20270319T190000' );
		$next = array( 'RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:20270323T190000', 'DTSTART;TZID=Europe/Paris:20270323T210000' );
		$read = $this->events( $series, $far, $next );
		$this->assertStringContainsString( 'run into the next change', $read[1]['error'] );
		$this->assertSame( array( '2027-03-23' ), array_column( $read[0]['event']['changes'], 'day' ) );

		// A series cancelled from a date on ends there.
		$end  = array( 'RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:20270323T190000', 'DTSTART;TZID=Europe/Paris:20270323T190000', 'STATUS:CANCELLED' );
		$read = $this->events( $series, $end );
		$this->assertCount( 1, $read );
		$this->assertSame( array( '2027-03-02 19:00:00', '2027-03-09 19:00:00', '2027-03-16 19:00:00' ), $this->starts( $read[0]['event'] ) );
	}

	public function test_a_moved_part_between_two_others(): void {
		$rid               = static fn( string $day, string $start ): array => array( "RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:{$day}T190000", "DTSTART;TZID=Europe/Paris:$start" );
		$read              = $this->events( array( 'DTSTART;TZID=Europe/Paris:20270302T190000', 'RRULE:FREQ=WEEKLY' ), $rid( '20270316', '20270315T190000' ), $rid( '20270330', '20270330T210000' ) );
		list( $one, $two ) = $read[0]['event']['changes'];
		// Moved a day back, 29 March would show beside 30 March without an end of its own.
		$this->assertSame( array( '2027-03-15 19:00:00', '2027-03-22 19:00:00' ), $this->starts( $one ) );
		$this->assertSame( '2027-03-30 21:00:00', $this->starts( $two )[0] );
		$this->assertSame( 'FREQ=WEEKLY', $two['rrule'] );
	}

	public function test_changes_far_ahead(): void {
		$series = array( 'DTSTART;TZID=Europe/Paris:20270302T190000', 'RRULE:FREQ=WEEKLY' );
		$read   = $this->events( $series, array( 'RECURRENCE-ID;TZID=Europe/Paris:20310304T190000', 'DTSTART;TZID=Europe/Paris:20310305T190000' ) );
		$this->assertCount( 1, $read );
		$this->assertSame( '2031-03-04', $read[0]['event']['changes'][0]['day'] );
		$this->assertSame( 'FREQ=WEEKLY', $read[0]['event']['rrule'] );
		$read = $this->events( $series, array( 'RECURRENCE-ID;RANGE=THISANDFUTURE;TZID=Europe/Paris:20310304T190000', 'DTSTART;TZID=Europe/Paris:20310304T200000' ) );
		$this->assertStringContainsString( 'more than two years', $read[1]['error'] );
	}

	public function test_changes_without_an_id_stay_apart(): void {
		$lines = array( 'SUMMARY:A', 'RECURRENCE-ID:20270308T190000Z', 'DTSTART:20270308T200000Z' );
		$read  = $this->read( $this->calendar( array( $lines, $lines ) ) );
		$this->assertSame( array( '', '' ), array( $read[0]['event']['id'], $read[1]['event']['id'] ) );
	}

	public function test_changes_without_a_usable_series(): void {
		$change = array( 'RECURRENCE-ID;TZID=Europe/Paris:20270308T190000', 'DTSTART;TZID=Europe/Paris:20270308T200000' );
		$read   = $this->events( $change );
		$this->assertSame( 'a/2027-03-08', $read[0]['event']['id'] );
		$this->assertArrayNotHasKey( 'day', $read[0]['event'] );
		$this->assertStringContainsString( 'not in this file', implode( ' ', $read[0]['notes'] ) );

		$read = $this->events( array( 'DTSTART;TZID=Mars:20270301T190000', 'RRULE:FREQ=WEEKLY' ), $change );
		$this->assertCount( 2, $read );
		$this->assertStringContainsString( 'could not be imported', $read[1]['error'] );

		$read = $this->events( array( 'DTSTART;TZID=Europe/Paris:20270301T190000' ), $change );
		$this->assertStringContainsString( 'does not repeat', $read[1]['error'] );

		$read = $this->events( array_merge( $change, array( 'STATUS:CANCELLED' ) ) );
		$this->assertNull( $read[0]['event'] );
	}

	public function test_the_newest_version_wins(): void {
		$line = static fn( int $sequence, string $stamp, string $title ): array => array( 'UID:a', 'DTSTART:20270301T100000Z', "SEQUENCE:$sequence", "DTSTAMP:$stamp", "SUMMARY:$title" );
		$read = $this->read( $this->calendar( array( $line( 10, '20270101T000000Z', 'Newest' ), $line( 9, '20270105T000000Z', 'Old' ) ) ) );
		$this->assertSame( 'Newest', $read[0]['event']['title'] );
		$this->assertSame( 'Old', $read[1]['title'] );
		$this->assertStringContainsString( 'Line 3 has a newer version', $read[1]['error'] );

		$read = $this->read( $this->calendar( array( $line( 1, '20270101T000000Z', 'Old' ), $line( 1, '20270105T000000Z', 'Newest' ) ) ) );
		$this->assertSame( 'Newest', $read[0]['event']['title'] );
	}

	public function test_privacy_status_and_links(): void {
		$with = fn( string ...$lines ): array => $this->events( array_merge( array( 'DTSTART:20270301T100000Z' ), $lines ) )[0];
		$this->assertFalse( $with( 'CLASS:PUBLIC' )['event']['private'] );
		foreach ( array( 'PRIVATE', 'CONFIDENTIAL', 'X-SECRET' ) as $class ) {
			$this->assertTrue( $with( "CLASS:$class" )['event']['private'] );
		}
		$this->assertSame( 'cancelled', $with( 'STATUS:CANCELLED' )['event']['status'] );
		$tentative = $with( 'STATUS:TENTATIVE' );
		$this->assertSame( 'scheduled', $tentative['event']['status'] );
		$this->assertStringContainsString( 'not confirmed', implode( ' ', $tentative['notes'] ) );

		$zoom = $with( 'LOCATION:https://us02web.zoom.us/j/123?pwd=a' );
		$this->assertSame( array( 'https://us02web.zoom.us/j/123?pwd=a', '' ), array( $zoom['event']['online_url'], $zoom['event']['venue']['name'] ) );
		$this->assertStringContainsString( 'online meeting', implode( ' ', $zoom['notes'] ) );
		$this->assertStringNotContainsString( 'online meeting', implode( ' ', $with( 'DESCRIPTION:See https://notzoom.us/ and https://zoom.us.example.com/' )['notes'] ) );

		$link = $with( 'URL:message://abc' );
		$this->assertSame( '', $link['event']['url'] );
		$this->assertStringContainsString( 'message://abc', implode( ' ', $link['notes'] ) );
	}

	public function test_what_never_leaves_the_file(): void {
		$read = $this->events(
			array(
				'DTSTART:20270301T100000Z',
				'ORGANIZER;CN=Jane:mailto:jane@example.com',
				'ATTENDEE:mailto:guest@example.com',
				'CONFERENCE;VALUE=URI:https://meet.google.com/secret',
				'X-GOOGLE-CONFERENCE:https://meet.google.com/secret',
				'ATTACH:https://example.com/secret.pdf',
				'COMMENT:secret',
				'CONTACT:jane@example.com',
			)
		);
		$this->assertSame( '', $read[0]['error'] );
		$this->assertDoesNotMatchRegularExpression( '/jane|guest|secret/i', (string) wp_json_encode( $read ) );
	}

	public function test_a_private_series_makes_its_changes_private(): void {
		$read = $this->events(
			array( 'DTSTART;TZID=Europe/Paris:20270301T190000', 'RRULE:FREQ=WEEKLY;COUNT=3', 'CLASS:PRIVATE' ),
			array( 'RECURRENCE-ID;TZID=Europe/Paris:20270308T190000', 'DTSTART;TZID=Europe/Paris:20270308T200000' )
		);
		$this->assertTrue( $read[0]['event']['changes'][0]['private'] );
	}
}
