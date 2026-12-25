<?php
/**
 * WP-CLI commands.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the importers from the command line.
 */
final class Cli {

	/**
	 * Registers the commands.
	 */
	public static function register(): void {
		\WP_CLI::add_command( 'datelark import-tec', array( self::class, 'import_tec' ) );
		\WP_CLI::add_command( 'datelark import-file', array( self::class, 'import_file' ) );
		\WP_CLI::add_command( 'datelark tec-report', array( self::class, 'tec_report' ) );
	}

	/**
	 * Describes the shape of the site's data in The Events Calendar.
	 *
	 * Read-only. The output holds counts, versions, time zone names and
	 * repeat-rule shapes, never titles, addresses of events, people, content
	 * or dates, so it is safe to share with Datelark's developer.
	 *
	 * ## EXAMPLES
	 *
	 *     wp datelark tec-report
	 */
	public static function tec_report(): void {
		foreach ( TecReport::build() as $section => $rows ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( '## ' . ucfirst( $section ) );
			if ( ! $rows ) {
				\WP_CLI::log( '(none)' );
			}
			foreach ( $rows as $label => $value ) {
				\WP_CLI::log( sprintf( '%s: %s', $label, $value ) );
			}
		}
		\WP_CLI::success( 'Report done. Nothing was changed.' );
	}

	/**
	 * Copies events, venues, organizers, categories and event series from The Events Calendar.
	 *
	 * The old plugin's data is only read, never changed. Running it again
	 * updates untouched copies, adds new events and keeps copies you edited.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show what would be copied, without writing anything.
	 *
	 * [--undo]
	 * : Delete the copies made by the importer.
	 *
	 * [--also-edited]
	 * : With --undo, also delete copies edited since the import.
	 *
	 * ## EXAMPLES
	 *
	 *     wp datelark import-tec --dry-run
	 *     wp datelark import-tec
	 *     wp datelark import-tec --undo
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public static function import_tec( array $args, array $assoc_args ): void {
		$dry_run = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$undo    = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'undo', false );

		if ( $undo ) {
			self::undo( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'also-edited', false ) );
			return;
		}

		$counts = TecSource::counts();
		\WP_CLI::log( sprintf( 'Found %d events (%d upcoming, %d past, %d series), %d venues, %d organizers, %d categories, %d event series pages.', $counts['events'], $counts['upcoming'], $counts['past'], $counts['series'], $counts['venues'], $counts['organizers'], $counts['categories'], $counts['event_series'] ) );
		if ( $counts['two_venues'] ) {
			\WP_CLI::warning( sprintf( '%d events have more than one venue. The first is linked, and the event text names the others.', $counts['two_venues'] ) );
		}
		if ( $counts['tickets'] ) {
			\WP_CLI::warning( sprintf( '%d tickets and RSVPs were found. They are not copied.', $counts['tickets'] ) );
		}

		if ( $dry_run ) {
			$cursor = array();
			$totals = array();
			$seo    = array();
			$no_map = 0;
			do {
				$result = Importer::preview( $cursor );
				foreach ( $result['items'] as $item ) {
					foreach ( $item['seo'] as $plugin ) {
						$seo[ $plugin ] = ( $seo[ $plugin ] ?? 0 ) + 1;
					}
					$no_map                                    += (int) $item['no_position'];
					$totals[ $item['type'] ][ $item['action'] ] = ( $totals[ $item['type'] ][ $item['action'] ] ?? 0 ) + 1;
					self::print_warnings( $item );
				}
				$cursor = $result['cursor'];
			} while ( ! $result['done'] );
			self::print_totals( $totals );
			self::print_seo( $seo );
			self::print_no_position( $no_map );
			\WP_CLI::success( 'Dry run done. Nothing was written.' );
			return;
		}

		$state = Importer::batch( true );
		while ( ! is_wp_error( $state ) && 'running' === $state['status'] ) {
			\WP_CLI::log( sprintf( '%d of %d', $state['processed'], $state['total'] ) );
			$state = Importer::batch();
		}
		if ( is_wp_error( $state ) ) {
			\WP_CLI::error( $state->get_error_message() );
		}
		foreach ( $state['items'] as $item ) {
			self::print_warnings( $item );
		}
		self::print_totals( $state['counts'] );
		self::print_seo( $state['seo'] );
		self::print_no_position( (int) $state['no_position'] );
		\WP_CLI::success( sprintf( 'Import done (run %s).', $state['run'] ) );
	}

	/**
	 * Adds events from a CSV file or a calendar file (.ics).
	 *
	 * Running it again with the same file updates events you have not edited
	 * and adds new ones. Up to 5 MB and 5,000 events per file.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Path to the CSV or .ics file. Not needed with --undo.
	 *
	 * [--dry-run]
	 * : Show what would be added, without writing any event.
	 *
	 * [--status=<status>]
	 * : Status of new events.
	 * ---
	 * default: publish
	 * options:
	 *   - publish
	 *   - draft
	 * ---
	 *
	 * [--include-past]
	 * : Also add events that are over.
	 *
	 * [--date-order=<order>]
	 * : For dates such as 03/04/2027: "dmy" when the day comes first, "mdy" when the month does. Only used when the file does not make it clear. For CSV files only.
	 * ---
	 * options:
	 *   - dmy
	 *   - mdy
	 * ---
	 *
	 * [--map=<map>]
	 * : Columns to use instead of the matched ones, as "field=Column name" pairs separated by semicolons. For CSV files only.
	 *
	 * [--undo=<run>]
	 * : Remove what one import added. The run is printed at the end of each import.
	 *
	 * [--also-edited]
	 * : With --undo, also remove events edited or commented on since.
	 *
	 * ## EXAMPLES
	 *
	 *     wp datelark import-file events.csv --dry-run
	 *     wp datelark import-file events.csv --status=draft --date-order=dmy
	 *     wp datelark import-file events.csv --map="title=Name of show;start_date=Day"
	 *     wp datelark import-file calendar.ics --dry-run
	 *     wp datelark import-file --undo=file-20270304190000-ab12cd
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public static function import_file( array $args, array $assoc_args ): void {
		$undo = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'undo', '' );
		if ( '' !== $undo ) {
			$also_edited = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'also-edited', false );
			do {
				$run = self::must( FileImport::undo( $undo, $also_edited ) );
			} while ( 'undoing' === $run['status'] );
			self::print_undo( $run['undo'] );
			return;
		}

		$file = (string) ( $args[0] ?? '' );
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			\WP_CLI::error( '' === $file ? 'Give the path of a CSV file or an .ics file.' : sprintf( 'This file cannot be read: %s', $file ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$bytes = (string) file_get_contents( $file, false, null, 0, CsvReader::MAX_BYTES + 1 );
		$job   = self::must( FileImport::upload( $bytes, basename( $file ), 'cli' ) );
		$ics   = 'ics' === $job['format'];
		foreach ( $ics ? array( 'map', 'date-order' ) : array() as $option ) {
			if ( isset( $assoc_args[ $option ] ) ) {
				FileImport::cancel( 'cli' );
				\WP_CLI::error( sprintf( '--%s is only for CSV files. A calendar file (.ics) needs no columns and no date order.', $option ) );
			}
		}
		$place = $ics ? 'Line' : 'Row';
		$map   = self::file_map( (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'map', '' ), $job );

		\WP_CLI::log( $ics ? sprintf( '%d events in the calendar file, with changed dates.', $job['rows'] ) : sprintf( '%d rows, read as %s.', $job['rows'], $job['encoding'] ) );
		foreach ( $map as $field => $column ) {
			\WP_CLI::log( sprintf( '  %s: %s', $field, $job['headers'][ $column ] ) );
		}
		if ( ! $ics && ! isset( $map['timezone'] ) ) {
			\WP_CLI::log( sprintf( "No time zone column: times are read in the site's zone, %s.", wp_timezone_string() ) );
		}

		$settings = array(
			'map'          => $map,
			'order'        => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'date-order', '' ),
			'publish'      => 'draft' !== \WP_CLI\Utils\get_flag_value( $assoc_args, 'status', 'publish' ),
			'include_past' => (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'include-past', false ),
		);
		$dry_run  = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$totals   = array();
		$next     = 0;
		do {
			$result = self::must( FileImport::check( 'cli', $job['id'], $next, $settings ) );
			if ( null !== $result['question'] ) {
				FileImport::cancel( 'cli' );
				\WP_CLI::error( sprintf( 'It is not clear whether "%s" starts with the day or the month. Run this again with --date-order=dmy (day first) or --date-order=mdy (month first).', $result['question']['example'] ) );
			}
			foreach ( $result['refused'] as $refused ) {
				\WP_CLI::warning( sprintf( '%s %d "%s" refused: %s', $place, $refused['row'], $refused['title'], $refused['reason'] ) );
			}
			foreach ( $result['items'] as $item ) {
				$totals[ $item['action'] ] = ( $totals[ $item['action'] ] ?? 0 ) + 1;
				if ( $dry_run ) {
					\WP_CLI::log( sprintf( '%s %d: %s, %s (%s)%s', $place, $item['row'], $item['title'], $item['when'], $item['action'], $item['notes'] ? '. ' . implode( ' ', $item['notes'] ) : '' ) );
				}
			}
			$next = $result['next'];
			$job  = $result['job'];
			wp_cache_flush_runtime();
		} while ( 'checked' !== $job['step'] );

		if ( $job['floating'] ) {
			\WP_CLI::log( sprintf( 'Times without a time zone are read in: %s.', implode( ', ', $job['floating'] ) ) );
		}
		if ( $job['past'] ) {
			\WP_CLI::log( sprintf( '%d events are over and left out. Use --include-past to add them.', $job['past'] ) );
		}
		if ( $dry_run ) {
			FileImport::cancel( 'cli' );
			self::print_totals( array( 'event' => $totals ) );
			\WP_CLI::success( sprintf( 'Dry run done, %d %s refused. Nothing was written.', $job['refused_all'], $ics ? 'events' : 'rows' ) );
			return;
		}

		$id   = $job['id'];
		$next = 0;
		do {
			$result = self::must( FileImport::batch( 'cli', $id, $next ) );
			foreach ( $result['items'] as $item ) {
				if ( in_array( $item['action'], array( 'kept', 'trashed', 'denied', 'error' ), true ) ) {
					\WP_CLI::warning( sprintf( '%s %d "%s": %s', $place, $item['row'], $item['title'], implode( ' ', $item['notes'] ) ) );
				}
			}
			$next = $result['job']['next'] ?? 0;
			wp_cache_flush_runtime();
		} while ( null !== $result['job'] );
		self::print_totals( array( 'event' => $result['run']['counts'] ) );
		\WP_CLI::success( sprintf( 'Import done, %d %s refused (run %s).', $result['run']['refused_all'], $ics ? 'events' : 'rows', $result['run']['id'] ) );
	}

	/**
	 * The column match, with the pairs from --map put over the guessed ones.
	 *
	 * @param string               $pairs "field=Column name;…".
	 * @param array<string, mixed> $job   Job.
	 * @return array<string, int>
	 */
	private static function file_map( string $pairs, array $job ): array {
		$map = $job['map'];
		foreach ( array_filter( array_map( 'trim', explode( ';', $pairs ) ), 'strlen' ) as $pair ) {
			list( $field, $name ) = array_map( 'trim', explode( '=', $pair, 2 ) + array( '', '' ) );
			$column               = array_search( strtolower( $name ), array_map( 'strtolower', $job['headers'] ), true );
			if ( ! isset( FileColumns::labels()[ $field ] ) ) {
				\WP_CLI::error( sprintf( 'Unknown field "%s". Fields: %s.', $field, implode( ', ', array_keys( FileColumns::labels() ) ) ) );
			}
			if ( false === $column ) {
				\WP_CLI::error( sprintf( 'The file has no column named "%s". Columns: %s.', $name, implode( ', ', $job['headers'] ) ) );
			}
			// A column fills one field.
			$map           = array_diff( $map, array( $column ) );
			$map[ $field ] = $column;
		}
		return $map;
	}

	/**
	 * Stops with the message of an error.
	 *
	 * @param array<string, mixed>|\WP_Error $result Result.
	 * @return array<string, mixed>
	 */
	private static function must( $result ): array {
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
		return $result;
	}

	/**
	 * Runs undo to the end.
	 *
	 * @param bool $also_edited Also delete edited copies.
	 */
	private static function undo( bool $also_edited ): void {
		do {
			$state = Importer::undo( $also_edited );
			if ( is_wp_error( $state ) ) {
				\WP_CLI::error( $state->get_error_message() );
			}
		} while ( 'undoing' === $state['status'] );

		self::print_undo( $state['undo'] ?? array() );
	}

	/**
	 * Prints what an undo kept, and why.
	 *
	 * @param array<string, mixed> $undo Undo progress.
	 */
	private static function print_undo( array $undo ): void {
		foreach ( $undo['kept'] ?? array() as $kept ) {
			$why = array(
				'edited'       => 'edited since the import',
				'new_comments' => 'has new comments',
				'in_use'       => 'still used',
			);
			\WP_CLI::log( sprintf( 'Kept %s %d (%s).', $kept['type'], $kept['new_id'], $why[ $kept['reason'] ] ?? $kept['reason'] ) );
		}
		\WP_CLI::success( sprintf( 'Undo done: %d items removed, %d kept.', $undo['removed'] ?? 0, $undo['kept_all'] ?? count( $undo['kept'] ?? array() ) ) );
	}

	/**
	 * Prints how many events got their SEO texts copied, per SEO plugin.
	 *
	 * @param array<string, int> $seo Plugin => events.
	 */
	private static function print_seo( array $seo ): void {
		$names = array(
			'yoast'     => 'Yoast SEO',
			'rank_math' => 'Rank Math',
		);
		foreach ( $seo as $plugin => $count ) {
			\WP_CLI::log( sprintf( 'Events with search titles and descriptions from %s: %d.', $names[ $plugin ] ?? $plugin, $count ) );
		}
	}

	/**
	 * Prints how many venues have no map position, so no map inside event pages.
	 *
	 * @param int $count Venues.
	 */
	private static function print_no_position( int $count ): void {
		if ( $count ) {
			\WP_CLI::log( sprintf( 'Venues without a map position: %d. Event pages link to Google Maps for those with an address. To show the map in the page, add a position in the venue editor.', $count ) );
		}
	}

	/**
	 * Prints what happened to a series' repeat rule, and an item's warnings.
	 *
	 * @param array<string, mixed> $item Report item.
	 */
	private static function print_warnings( array $item ): void {
		if ( $item['repeat'] ) {
			\WP_CLI::log( sprintf( '  %s %d "%s": %s', $item['type'], $item['old_id'], $item['title'], $item['repeat']['message'] ) );
		}
		foreach ( $item['warnings'] as $warning ) {
			\WP_CLI::log( sprintf( '  %s %d "%s": %s', $item['type'], $item['old_id'], $item['title'], $warning['message'] ) );
		}
	}

	/**
	 * Prints counts per type and action.
	 *
	 * @param array<string, array<string, int>> $totals Type => action => count.
	 */
	private static function print_totals( array $totals ): void {
		$rows = array();
		foreach ( $totals as $type => $actions ) {
			foreach ( $actions as $action => $count ) {
				$rows[] = array(
					'type'   => $type,
					'action' => $action,
					'count'  => $count,
				);
			}
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'type', 'action', 'count' ) );
	}
}
