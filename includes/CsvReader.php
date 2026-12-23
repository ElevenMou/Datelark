<?php
/**
 * Turns the bytes of a CSV file into rows of UTF-8 text.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Works out the encoding and the separator, then reads the rows.
 */
final class CsvReader {

	/**
	 * Largest file, in bytes.
	 */
	public const MAX_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Most events in one file.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Most columns in one file.
	 */
	private const MAX_COLUMNS = 100;

	/**
	 * Older Windows encodings by language, for files saved by Excel as plain
	 * "CSV". Any other language uses Windows-1252 (Western Europe).
	 */
	private const LEGACY = array(
		'Windows-1250' => array( 'bs', 'cs', 'hr', 'hu', 'pl', 'ro', 'sk', 'sl', 'sq' ),
		'Windows-1251' => array( 'be', 'bg', 'kk', 'mk', 'ru', 'sr', 'uk' ),
		'Windows-1253' => array( 'el' ),
		'Windows-1254' => array( 'az', 'tr' ),
		'Windows-1255' => array( 'he' ),
		'Windows-1256' => array( 'ar', 'fa', 'ur' ),
		'Windows-1257' => array( 'et', 'lt', 'lv' ),
	);

	/**
	 * Reads a file's contents.
	 *
	 * Rows are keyed by their row number in a spreadsheet, so an error can
	 * name the row the person sees. Empty rows are left out.
	 *
	 * @param string $bytes File contents.
	 * @return array{headers: string[], rows: array<int, string[]>, encoding: string, delimiter: string}|\WP_Error
	 */
	public static function read( string $bytes ) {
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			return self::error(
				sprintf(
					/* translators: %s: size, such as "5 MB". */
					__( 'This file is too big. The limit is %s. Split it into smaller files.', 'datelark' ),
					size_format( self::MAX_BYTES )
				)
			);
		}
		if ( str_starts_with( $bytes, "PK\x03\x04" ) || str_starts_with( $bytes, "\xD0\xCF\x11\xE0" ) ) {
			return self::error( __( 'This is a spreadsheet file, not a CSV file. In your spreadsheet program, save or download it as CSV, then choose that file.', 'datelark' ) );
		}

		$encoding = self::encoding( $bytes );
		$text     = self::to_utf8( $bytes, $encoding );
		if ( null === $text || str_contains( $text, "\0" ) ) {
			return self::error( __( 'This file could not be read as text. Save it again as "CSV UTF-8", then choose that file.', 'datelark' ) );
		}
		// Very old Mac files end their lines with a carriage return alone.
		if ( ! str_contains( $text, "\n" ) ) {
			$text = str_replace( "\r", "\n", $text );
		}
		// Excel's own hint, such as "sep=;". Excel does not show it as a row.
		$hint = '';
		if ( preg_match( '/^"?sep=([,;\t])"?\r?\n/i', $text, $found ) ) {
			$hint = $found[1];
			$text = substr( $text, strlen( $found[0] ) );
		}
		if ( '' === trim( $text ) ) {
			return self::error( __( 'This file is empty.', 'datelark' ) );
		}

		$delimiter = '' !== $hint ? $hint : self::delimiter( $text );
		$result    = self::rows( $text, $delimiter );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array_merge(
			$result,
			array(
				'encoding'  => $encoding,
				'delimiter' => $delimiter,
			)
		);
	}

	/**
	 * Reads the header row, then every row that is not empty.
	 *
	 * @param string $text      UTF-8 text.
	 * @param string $delimiter Separator.
	 * @return array{headers: string[], rows: array<int, string[]>}|\WP_Error
	 */
	private static function rows( string $text, string $delimiter ) {
		$stream  = self::stream( $text );
		$headers = array();
		$rows    = array();
		$number  = 0;
		$cells   = array();
		// The escape argument is "": backslashes are ordinary text, as in every spreadsheet.
		$row = fgetcsv( $stream, null, $delimiter, '"', '' );
		while ( false !== $row ) {
			++$number;
			$cells = array_map( static fn( $cell ) => trim( (string) $cell ), $row );
			if ( '' !== implode( '', $cells ) ) {
				if ( ! $headers ) {
					$headers = $cells;
				} else {
					$rows[ $number ] = array_slice( $cells, 0, self::MAX_COLUMNS );
				}
			}
			if ( count( $rows ) > self::MAX_ROWS ) {
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in memory.
				return self::error(
					sprintf(
						/* translators: %s: number of events. */
						__( 'This file has more than %s events. Split it into smaller files.', 'datelark' ),
						number_format_i18n( self::MAX_ROWS )
					)
				);
			}
			$row = fgetcsv( $stream, null, $delimiter, '"', '' );
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in memory.

		// A quote that is never closed swallows every row after it. Refuse, or they would vanish unseen.
		if ( substr_count( $text, '"' ) % 2 && str_contains( (string) end( $cells ), "\n" ) ) {
			return self::error(
				sprintf(
					/* translators: %d: row number. */
					__( 'A quotation mark opened in row %d is never closed, so the rows after it cannot be read. Correct it, then choose the file again.', 'datelark' ),
					$number
				)
			);
		}
		if ( count( $headers ) > self::MAX_COLUMNS ) {
			return self::error(
				sprintf(
					/* translators: %d: number of columns. */
					__( 'This file has more than %d columns.', 'datelark' ),
					self::MAX_COLUMNS
				)
			);
		}
		if ( ! $rows ) {
			return self::error( __( 'This file has no events. The first row must hold the column names, and each row after it one event.', 'datelark' ) );
		}
		return array(
			'headers' => $headers,
			'rows'    => $rows,
		);
	}

	/**
	 * The separator that gives the most column names we know, then the most columns.
	 *
	 * @param string $text UTF-8 text.
	 */
	private static function delimiter( string $text ): string {
		$best  = ',';
		$score = -1;
		foreach ( array( ',', ';', "\t" ) as $delimiter ) {
			$stream = self::stream( $text );
			do {
				$row = fgetcsv( $stream, null, $delimiter, '"', '' );
			} while ( is_array( $row ) && '' === trim( implode( '', $row ) ) );
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in memory.
			$row   = is_array( $row ) ? array_map( 'strval', $row ) : array();
			$known = count( FileColumns::guess( $row ) );
			if ( $known * 1000 + count( $row ) > $score ) {
				$score = $known * 1000 + count( $row );
				$best  = $delimiter;
			}
		}
		return $best;
	}

	/**
	 * The file's encoding: from its first bytes, else UTF-8 when it is valid,
	 * else the older Windows encoding of the site's language.
	 *
	 * @param string $bytes File contents.
	 */
	private static function encoding( string $bytes ): string {
		if ( str_starts_with( $bytes, "\xFF\xFE" ) ) {
			return 'UTF-16LE';
		}
		if ( str_starts_with( $bytes, "\xFE\xFF" ) ) {
			return 'UTF-16BE';
		}
		// UTF-16 without its mark: every other byte of plain letters is zero.
		$start = substr( $bytes, 0, 200 );
		if ( substr_count( $start, "\0" ) > strlen( $start ) / 4 ) {
			return "\0" === $start[0] ? 'UTF-16BE' : 'UTF-16LE';
		}
		if ( 1 === preg_match( '//u', $bytes ) ) {
			return 'UTF-8';
		}
		$language = strtolower( substr( get_locale(), 0, 2 ) );
		foreach ( self::LEGACY as $encoding => $languages ) {
			if ( in_array( $language, $languages, true ) ) {
				return $encoding;
			}
		}
		return 'Windows-1252';
	}

	/**
	 * Converts to UTF-8 and drops the byte order mark, or null when it cannot.
	 *
	 * @param string $bytes    File contents.
	 * @param string $encoding Encoding.
	 */
	private static function to_utf8( string $bytes, string $encoding ): ?string {
		$text = $bytes;
		if ( 'UTF-8' !== $encoding ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a letter outside the encoding gives false, handled below.
			$text = function_exists( 'iconv' ) ? @iconv( $encoding, 'UTF-8', $bytes ) : false;
			if ( false === $text && function_exists( 'mb_convert_encoding' ) && in_array( $encoding, mb_list_encodings(), true ) ) {
				$text = mb_convert_encoding( $bytes, 'UTF-8', $encoding );
			}
		}
		if ( ! is_string( $text ) || 1 !== preg_match( '//u', $text ) ) {
			return null;
		}
		return str_starts_with( $text, "\xEF\xBB\xBF" ) ? substr( $text, 3 ) : $text;
	}

	/**
	 * The text as a stream, which fgetcsv() needs for quoted line breaks.
	 *
	 * @param string $text Text.
	 * @return resource
	 */
	private static function stream( string $text ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- in memory, no file is touched.
		$stream = fopen( 'php://memory', 'r+' );
		fwrite( $stream, $text );
		rewind( $stream );
		// phpcs:enable
		return $stream;
	}

	/**
	 * An error about the file.
	 *
	 * @param string $message Message.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'datelark_file', $message, array( 'status' => 400 ) );
	}
}
