<?php
/**
 * The shareable report of a site's old calendar data.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\TecReport;
use Datelark\TecSource;
use Datelark\Tests\Support\TecData;

/**
 * Checks TecReport: useful shapes, nothing personal.
 */
class TecReportTest extends TestCase {

	public static function wpSetUpBeforeClass(): void {
		TecData::create_tables();
	}

	public static function wpTearDownAfterClass(): void {
		TecData::drop_tables();
	}

	public function set_up(): void {
		parent::set_up();
		TecSource::reset();
		update_option( 'timezone_string', 'Europe/Paris' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		update_option( 'timezone_string', 'UTC' );
		parent::tear_down();
	}

	/**
	 * The report as one block of text, as the command prints it.
	 */
	private function text(): string {
		$out = '';
		foreach ( TecReport::build() as $section => $rows ) {
			$out .= "## {$section}\n";
			foreach ( $rows as $label => $value ) {
				$out .= "{$label}: {$value}\n";
			}
		}
		return $out;
	}

	public function test_report_holds_shapes_but_nothing_personal(): void {
		$venue = TecData::add_place( 'tribe_venue', 'Jardin de Mme Secret', array( '_VenueAddress' => '12 rue Privee' ) );
		$id    = TecData::add_event(
			array(
				'post_title'   => 'Anniversaire de Lina Secret',
				'post_name'    => 'anniversaire-lina-secret',
				'post_content' => 'Call 0612345678',
			),
			array(
				'_EventTimezone' => 'Europe/Paris',
				'_EventVenueID'  => $venue,
			)
		);
		TecData::add_occurrences(
			$id,
			array(
				array( '2027-03-14 19:00:00', '2027-03-14 21:00:00' ),
				array( '2027-03-21 19:00:00', '2027-03-21 21:00:00' ),
				array( '2027-03-28 20:00:00', '2027-03-28 22:00:00' ),
			),
			'Europe/Paris',
			"DTSTART;TZID=Europe/Paris:20270314T190000\nRRULE:FREQ=WEEKLY;BYDAY=SU;UNTIL=20270328T220000Z\nEXDATE;TZID=Europe/Paris:20270321T190000\nRDATE;TZID=Europe/Paris:20270328T200000"
		);

		$text = $this->text();

		$this->assertStringContainsString( 'Site time zone: Europe/Paris', $text );
		$this->assertStringContainsString( 'Series: 1', $text );
		$this->assertStringContainsString( 'RRULE FREQ=WEEKLY;BYDAY=SU;UNTIL: 1', $text );
		$this->assertStringContainsString( 'skipped dates: 1', $text );
		$this->assertStringContainsString( 'extra dates: 1', $text );
		$this->assertStringContainsString( 'Series with a date at another time: 1', $text );
		$this->assertStringContainsString( 'Europe/Paris: 1', $text );

		foreach ( array( 'Secret', 'secret', 'Privee', '0612345678', '2027', 'T190000' ) as $private ) {
			$this->assertStringNotContainsString( $private, $text, "The report leaks: {$private}" );
		}
	}

	public function test_open_ended_and_old_style_rules(): void {
		$this->assertSame( array( 'RRULE FREQ=DAILY;INTERVAL=2;no end' ), TecReport::rule_shapes( "RRULE:FREQ=DAILY;INTERVAL=2\n", '' ) );
		$this->assertSame( array( 'RRULE FREQ=MONTHLY;BYDAY=2TU;COUNT' ), TecReport::rule_shapes( 'RRULE:FREQ=MONTHLY;BYDAY=2TU;COUNT=12', '' ) );

		$old = serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the old plugin's format.
			array(
				'rules'      => array(
					array(
						'type'     => 'Custom',
						'end-type' => 'After',
						'end'      => '2027-06-01',
						'custom'   => array(
							'type'     => 'Weekly',
							'interval' => 2,
						),
					),
				),
				'exclusions' => array(
					array(
						'type'     => 'Date',
						'end-type' => 'On',
					),
				),
			)
		);
		$this->assertSame( array( 'old rule type=custom end=after every=weekly/2', 'old exclusion type=date end=on' ), TecReport::rule_shapes( '', $old ) );
	}

	public function test_free_text_time_zones_are_not_printed(): void {
		TecData::add_event( array(), array( '_EventTimezone' => 'Lina Secret' ) );
		$this->assertStringNotContainsString( 'Secret', $this->text() );
	}
}
