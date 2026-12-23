<?php
/**
 * Reading dates and times without guessing.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\FileDates;

/**
 * Checks FileDates.
 */
class FileDatesTest extends TestCase {

	/**
	 * Cells and the date and time in them.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function dates(): array {
		return array(
			array( '2027-03-04', '', '2027-03-04', '' ),
			array( '2027/3/4', '', '2027-03-04', '' ),
			array( '20270304', '', '2027-03-04', '' ),
			array( '03/04/2027', 'dmy', '2027-04-03', '' ),
			array( '03/04/2027', 'mdy', '2027-03-04', '' ),
			array( '4.3.2027', 'dmy', '2027-03-04', '' ),
			array( '05/05/2027', '', '2027-05-05', '' ),
			array( '4 March 2027', '', '2027-03-04', '' ),
			array( 'Thu, March 4th, 2027', '', '2027-03-04', '' ),
			array( '04-Mar-2027', '', '2027-03-04', '' ),
			array( '2027-03-04 19:30', '', '2027-03-04', '19:30:00' ),
			array( '2027-03-04T19:30:15', '', '2027-03-04', '19:30:15' ),
			array( '3/4/2027 7:30 PM', 'mdy', '2027-03-04', '19:30:00' ),
			array( '2027-03-04 00:00:00', '', '2027-03-04', '' ),
			array( '2028-02-29', '', '2028-02-29', '' ),
		);
	}

	/**
	 * @dataProvider dates
	 *
	 * @param string $cell  Cell.
	 * @param string $order Order.
	 * @param string $date  Expected date.
	 * @param string $time  Expected time.
	 */
	public function test_reads_dates( string $cell, string $order, string $date, string $time ): void {
		$this->assertSame( compact( 'date', 'time' ), FileDates::date( $cell, $order ) );
	}

	public function test_refuses_what_is_impossible_or_unclear(): void {
		foreach ( array( '2027-02-29', '2027-02-30', '31/04/2027', '13/13/2027', '0000-00-00', '1027-01-01', '3/4/27', 'tomorrow', '44561', 'Foo 4, 2027', 'Marble 4, 2027', '2027-03-04T19:30:00Z', '2027-03-04 25:00', '03/04/2027' ) as $cell ) {
			$this->assertIsString( FileDates::date( $cell, '' ), $cell );
		}
		// The order of the file is kept even where the other one would give a date.
		$this->assertIsString( FileDates::date( '03/25/2027', 'dmy' ) );
	}

	public function test_reads_times(): void {
		$times = array(
			'19:30'          => '19:30:00',
			'7:30 PM'        => '19:30:00',
			"7:30\u{202F}PM" => '19:30:00',
			'12:00 am'       => '00:00:00',
			'12:05 p.m.'     => '12:05:00',
			'9pm'            => '21:00:00',
			'19.30'          => '19:30:00',
			'00:50:00'       => '00:50:00',
			'24:00'          => null,
			'13:00 PM'       => null,
			'10:75'          => null,
			'19'             => null,
			'noon'           => null,
		);
		foreach ( $times as $cell => $time ) {
			$this->assertSame( $time, FileDates::time( (string) $cell ), (string) $cell );
		}
	}

	public function test_order_comes_from_the_whole_file(): void {
		$this->assertSame( 'dmy', FileDates::order( array( '03/04/2027', '', '25/04/2027' ) )['order'] );
		$this->assertSame( 'mdy', FileDates::order( array( '03/04/2027 10:00', '04/25/2027' ) )['order'] );

		$unclear = FileDates::order( array( '05/05/2027', '03/04/2027', '01/02/2027' ) );
		$this->assertTrue( $unclear['unclear'] );
		$this->assertSame( '03/04/2027', $unclear['example'] );

		// Both orders in one file say nothing about a date that fits either.
		$this->assertTrue( FileDates::order( array( '25/04/2027', '04/25/2027', '03/04/2027' ) )['unclear'] );
		// No question when no date needs one.
		$this->assertFalse( FileDates::order( array( '05/05/2027', '2027-03-04', '4 May 2027' ) )['unclear'] );
	}
}
