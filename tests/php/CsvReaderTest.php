<?php
/**
 * Reading CSV files: separators, encodings, limits and broken files.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\CsvReader;
use Datelark\FileColumns;

/**
 * Checks CsvReader and FileColumns.
 */
class CsvReaderTest extends TestCase {

	/**
	 * The same two rows, written in different ways.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function files(): array {
		$text  = "Title;Start date\r\nCafé “Zoë”;2027-03-04\r\n";
		$comma = str_replace( ';', ',', $text );
		return array(
			'comma'          => array( $comma, 'UTF-8', ',' ),
			'semicolon'      => array( $text, 'UTF-8', ';' ),
			'tab'            => array( str_replace( ';', "\t", $text ), 'UTF-8', "\t" ),
			'utf-8 bom'      => array( "\xEF\xBB\xBF" . $comma, 'UTF-8', ',' ),
			'quoted + bom'   => array( "\xEF\xBB\xBF\"Title\",\"Start date\"\n\"Café “Zoë”\",\"2027-03-04\"", 'UTF-8', ',' ),
			'utf-16le bom'   => array( "\xFF\xFE" . mb_convert_encoding( str_replace( ';', "\t", $text ), 'UTF-16LE', 'UTF-8' ), 'UTF-16LE', "\t" ),
			'utf-16be bom'   => array( "\xFE\xFF" . mb_convert_encoding( $comma, 'UTF-16BE', 'UTF-8' ), 'UTF-16BE', ',' ),
			'utf-16le plain' => array( mb_convert_encoding( $comma, 'UTF-16LE', 'UTF-8' ), 'UTF-16LE', ',' ),
			'windows-1252'   => array( mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' ), 'Windows-1252', ';' ),
			'old mac'        => array( str_replace( "\r\n", "\r", $comma ), 'UTF-8', ',' ),
			'excel hint'     => array( "sep=;\r\n" . $text, 'UTF-8', ';' ),
		);
	}

	/**
	 * @dataProvider files
	 *
	 * @param string $bytes     File.
	 * @param string $encoding  Expected encoding.
	 * @param string $delimiter Expected separator.
	 */
	public function test_reads_every_encoding_and_separator( string $bytes, string $encoding, string $delimiter ): void {
		$read = CsvReader::read( $bytes );
		$this->assertIsArray( $read );
		$this->assertSame( array( 'Title', 'Start date' ), $read['headers'] );
		$this->assertSame( array( 2 => array( 'Café “Zoë”', '2027-03-04' ) ), $read['rows'] );
		$this->assertSame( $encoding, $read['encoding'] );
		$this->assertSame( $delimiter, $read['delimiter'] );
	}

	public function test_legacy_encoding_follows_the_site_language(): void {
		$locale = static fn() => 'pl_PL';
		add_filter( 'locale', $locale );
		$read   = CsvReader::read( "Title,Date\n" . iconv( 'UTF-8', 'Windows-1250', 'Święto Łodzi' ) . ",2027-03-04\n" );
		remove_filter( 'locale', $locale );
		$this->assertSame( 'Windows-1250', $read['encoding'] );
		$this->assertSame( 'Święto Łodzi', $read['rows'][2][0] );
	}

	public function test_quoted_line_breaks_blank_rows_and_backslashes_keep_row_numbers(): void {
		$read = CsvReader::read( "Title,Date,Description\n\"One, \"\"two\"\"\",2027-01-01,\"a\nb\"\n,,\nC:\\,2027-01-02,\"x\\\"\n" );
		$this->assertSame( array( 'One, "two"', '2027-01-01', "a\nb" ), $read['rows'][2] );
		$this->assertArrayNotHasKey( 3, $read['rows'] );
		$this->assertSame( array( 'C:\\', '2027-01-02', 'x\\' ), $read['rows'][4] );
	}

	public function test_refuses_files_it_cannot_read(): void {
		$cases = array(
			'too big'      => str_repeat( 'a', CsvReader::MAX_BYTES + 1 ),
			'spreadsheet'  => "PK\x03\x04rest",
			'empty'        => " \n\n",
			'headers only' => "Title,Date\n",
			'binary'       => "Title,Date\nA\0B,2027-01-01\n",
			'open quote'   => "Title,Date\n\"Never closed,2027-01-01\nNext,2027-01-02\n",
		);
		foreach ( $cases as $name => $bytes ) {
			$this->assertWPError( CsvReader::read( $bytes ), $name );
		}
		$this->assertStringContainsString( 'row 2', CsvReader::read( $cases['open quote'] )->get_error_message() );
	}

	public function test_inch_mark_in_a_plain_cell_is_not_an_open_quote(): void {
		$read = CsvReader::read( "Title,Date\n5\" pipe class,2027-01-01\nNext,2027-01-02\n" );
		$this->assertCount( 2, $read['rows'] );
	}

	public function test_row_limit(): void {
		$rows = str_repeat( "A,2027-01-01\n", CsvReader::MAX_ROWS );
		$this->assertCount( CsvReader::MAX_ROWS, CsvReader::read( "Title,Date\n" . $rows )['rows'] );
		$this->assertWPError( CsvReader::read( "Title,Date\n" . $rows . "B,2027-01-01\n" ) );
	}

	public function test_matches_google_and_old_plugin_headers(): void {
		$google = array( 'Subject', 'Start Date', 'Start Time', 'End Date', 'End Time', 'All Day Event', 'Description', 'Location', 'Private' );
		$this->assertSame(
			array( 'title', 'start_date', 'start_time', 'end_date', 'end_time', 'all_day', 'description', 'venue', 'private' ),
			array_keys( FileColumns::guess( $google ) )
		);
		$old = FileColumns::guess( array( 'Event Name', 'Event Description', 'Event Start Date', 'Event Start Time', 'Event End Date', 'Event End Time', 'All Day Event', 'Timezone', 'Hide from Event Listings', 'Sticky in Month View', 'Event Venue Name', 'Event Organizers', 'Event Show Map', 'Event Cost', 'Event Currency Symbol', 'Event Currency Position', 'Event Category', 'Event Tags', 'Event Website' ) );
		$this->assertSame( 8, $old['hidden'] );
		$this->assertSame( 11, $old['organizers'] );
		$this->assertSame( 14, $old['currency'] );
		$this->assertCount( 17, $old );
	}

	public function test_template_is_fully_matched(): void {
		$read = CsvReader::read( FileColumns::template() );
		$this->assertCount( count( $read['headers'] ), FileColumns::guess( $read['headers'] ) );
	}
}
