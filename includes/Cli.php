<?php
/**
 * WP-CLI commands.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the importer from the command line.
 */
final class Cli {

	/**
	 * Registers the commands.
	 */
	public static function register(): void {
		\WP_CLI::add_command( 'datelark import-tec', array( self::class, 'import_tec' ) );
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
	 * Copies events, venues, organizers and categories from The Events Calendar.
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
		\WP_CLI::log( sprintf( 'Found %d events (%d upcoming, %d past, %d series), %d venues, %d organizers, %d categories.', $counts['events'], $counts['upcoming'], $counts['past'], $counts['series'], $counts['venues'], $counts['organizers'], $counts['categories'] ) );
		if ( $counts['tickets'] ) {
			\WP_CLI::warning( sprintf( '%d tickets and RSVPs were found. They are not copied.', $counts['tickets'] ) );
		}

		if ( $dry_run ) {
			$cursor = array();
			$totals = array();
			$seo    = array();
			do {
				$result = Importer::preview( $cursor );
				foreach ( $result['items'] as $item ) {
					foreach ( $item['seo'] as $plugin ) {
						$seo[ $plugin ] = ( $seo[ $plugin ] ?? 0 ) + 1;
					}
					$totals[ $item['type'] ][ $item['action'] ] = ( $totals[ $item['type'] ][ $item['action'] ] ?? 0 ) + 1;
					self::print_warnings( $item );
				}
				$cursor = $result['cursor'];
			} while ( ! $result['done'] );
			self::print_totals( $totals );
			self::print_seo( $seo );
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
		\WP_CLI::success( sprintf( 'Import done (run %s).', $state['run'] ) );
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

		foreach ( $state['undo']['kept'] ?? array() as $kept ) {
			$why = array(
				'edited'       => 'edited since the import',
				'new_comments' => 'has new comments',
				'in_use'       => 'still used',
			);
			\WP_CLI::log( sprintf( 'Kept %s %d (%s).', $kept['type'], $kept['new_id'], $why[ $kept['reason'] ] ?? $kept['reason'] ) );
		}
		\WP_CLI::success( sprintf( 'Undo done: %d items removed, %d kept.', $state['undo']['removed'] ?? 0, count( $state['undo']['kept'] ?? array() ) ) );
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
