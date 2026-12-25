<?php
/**
 * The abilities for AI agents: who may run them, and a whole move through them.
 *
 * Every call goes through WP_Ability::execute(), so the input and output
 * schemas are checked against what really goes in and comes out.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Importer;
use Datelark\PostTypes;
use Datelark\Redirects;
use Datelark\TecSource;
use Datelark\Tests\Support\TecData;

/**
 * Checks Abilities.
 */
class AbilitiesTest extends TestCase {

	private const NAMES = array( 'check-old-calendar', 'import-old-calendar', 'import-calendar-file', 'undo-import', 'finish-switch' );

	private const CSV = "Title,Start date,Start time,Venue\nJazz night,2027-04-03,19:30,Town Hall\nTea,2027-04-04,15:00,Library\nBroken,someday,,\nOld,2020-01-01,10:00,Library\n";

	public static function wpSetUpBeforeClass(): void {
		TecData::create_tables();
	}

	public static function wpTearDownAfterClass(): void {
		TecData::drop_tables();
	}

	public function set_up(): void {
		parent::set_up();
		TecSource::reset();
		update_option( 'timezone_string', 'UTC' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Runs an ability.
	 *
	 * @param string                    $name  Name, without the namespace.
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function run_ability( string $name, ?array $input = null ) {
		$ability = wp_get_ability( 'datelark/' . $name );
		$this->assertInstanceOf( \WP_Ability::class, $ability );
		return $ability->execute( $input );
	}

	/**
	 * Runs an ability until it no longer answers with this status.
	 *
	 * @param string               $name   Name.
	 * @param array<string, mixed> $input  Input.
	 * @param string               $status Status that means "run it again".
	 * @return array<string, mixed>
	 */
	private function run_until( string $name, array $input, string $status ): array {
		$guard = 0;
		do {
			$result = $this->run_ability( $name, $input );
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		} while ( $status === $result['status'] && ++$guard < 200 );
		return $result;
	}

	/**
	 * Events in any status.
	 */
	private function events(): int {
		return count(
			get_posts(
				array(
					'post_type'   => PostTypes::EVENT,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	public function test_all_are_listed_for_clients_with_honest_hints(): void {
		foreach ( self::NAMES as $name ) {
			$ability = wp_get_ability( 'datelark/' . $name );
			$this->assertInstanceOf( \WP_Ability::class, $ability, $name );
			$meta = $ability->get_meta();
			$this->assertTrue( $meta['public'], $name );
			$this->assertTrue( $meta['show_in_rest'], $name );
			$this->assertSame( 'check-old-calendar' === $name, $meta['annotations']['readonly'], $name );
			$this->assertSame( 'undo-import' === $name, $meta['annotations']['destructive'], $name );
		}
	}

	public function test_only_who_may_import_can_run_them(): void {
		// WordPress also logs a refused call for developers.
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ), self::factory()->user->create( array( 'role' => 'editor' ) ) ) as $user ) {
			wp_set_current_user( $user );
			foreach ( self::NAMES as $name ) {
				$this->assertWPError( $this->run_ability( $name, array() ), $name );
				$this->assertNotTrue( wp_get_ability( 'datelark/' . $name )->check_permissions( array() ), $name );
			}
		}
	}

	public function test_undoing_a_file_needs_the_right_to_delete_events_of_others(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( 'import' );
		wp_set_current_user( $user->ID );
		$ability = wp_get_ability( 'datelark/undo-import' );
		$this->assertTrue( $ability->check_permissions( array() ) );
		$this->assertWPError( $ability->check_permissions( array( 'import_id' => 'file-1' ) ) );
	}

	public function test_unknown_input_is_refused(): void {
		$this->assertWPError( $this->run_ability( 'undo-import', array( 'also_edited' => true ) ) );
		$this->assertWPError( $this->run_ability( 'check-old-calendar', array( 'from' => 'posts:1' ) ) );
	}

	public function test_a_site_without_an_old_calendar(): void {
		$check = $this->run_ability( 'check-old-calendar' );
		$this->assertFalse( $check['found'] );
		$this->assertNull( $check['next'] );
		$error = $this->run_ability( 'import-old-calendar' );
		$this->assertWPError( $error );
		$this->assertSame( 'datelark_import_nothing', $error->get_error_code() );
		$this->assertSame( 'none', Importer::state()['status'] );
		$this->assertWPError( $this->run_ability( 'finish-switch', array( 'redirects' => true ) ) );
		$this->assertFalse( Importer::redirects_enabled() );
		$this->assertWPError( $this->run_ability( 'undo-import' ) );
	}

	public function test_a_whole_move_and_its_undo(): void {
		$this->use_permalinks();
		TecData::load_sample();

		$check = $this->run_ability( 'check-old-calendar' );
		$this->assertIsArray( $check );
		$this->assertTrue( $check['found'] );
		$this->assertSame( 300, $check['on_site']['events'] );
		$this->assertSame( 0, $this->events(), 'The check wrote events.' );
		$this->assertArrayHasKey( 'repeating_events', $check['on_site'] );
		$this->assertArrayHasKey( 'event_series', $check['on_site'] );
		$this->assertArrayNotHasKey( 'series', $check['on_site'] );

		// The parts of a dry run add up, wherever it was cut.
		$rest = $this->run_ability( 'check-old-calendar', array( 'from' => 'events:0' ) );
		$this->assertArrayNotHasKey( 'venue', (array) $rest['dry_run'] );

		$done = $this->run_until( 'import-old-calendar', array(), 'running' );
		$this->assertSame( 'done', $done['status'] );
		$this->assertSame( 300, $this->events() );

		// Once done, asking again does nothing unless a new import is asked for.
		$run = Importer::state()['run'];
		$this->assertSame( 'done', $this->run_ability( 'import-old-calendar' )['status'] );
		$this->assertSame( $run, Importer::state()['run'] );
		$again = $this->run_until( 'import-old-calendar', array( 'again' => true ), 'running' );
		$this->assertSame( array( 'unchanged' => 300 ), $again['counts']['event'] );

		$finish = $this->run_ability(
			'finish-switch',
			array(
				'create_page' => true,
				'redirects'   => false,
			)
		);
		$this->assertIsArray( $finish );
		$this->assertFalse( $finish['redirects'] );
		$this->assertFalse( $finish['calendar_page']['published'] );
		$this->assertCount( 3, $finish['compare'] );
		$this->assertNotContains( true, array_column( $finish['compare'], 'repeats' ), 'The sample has no repeating event.' );
		$this->assertCount( 3, array_unique( array_column( $finish['compare'], 'new' ) ) );
		foreach ( $finish['compare'] as $pair ) {
			$old = (string) wp_parse_url( $pair['old'], PHP_URL_PATH );
			$this->assertStringStartsWith( '/event/', $old );
			$this->assertSame( $pair['new'], Redirects::target( $old ), 'The old address leads elsewhere.' );
		}
		$this->assertTrue( $this->run_ability( 'finish-switch', array( 'redirects' => true ) )['redirects'] );

		// An edited copy stays.
		$copies = get_posts( array( 'post_type' => PostTypes::EVENT ) );
		wp_update_post(
			array(
				'ID'                => $copies[0]->ID,
				'post_title'        => 'Mine now',
				'post_modified_gmt' => '2030-01-01 00:00:00',
			)
		);
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2030-01-01 00:00:00' ), array( 'ID' => $copies[0]->ID ) );
		clean_post_cache( $copies[0]->ID );

		$undone = $this->run_until( 'undo-import', array(), 'undoing' );
		$this->assertSame( 'undone', $undone['status'] );
		$this->assertSame( 1, $this->events() );
		$this->assertContains( 'Mine now', array_column( $undone['kept'], 'title' ) );
		$this->assertSame( 'undone', $this->run_ability( 'undo-import' )['status'] );
	}

	public function test_event_series_have_one_name_everywhere(): void {
		$event = TecData::add_event();
		TecData::add_pro_series( 'course', array( $event ) );
		$check = $this->run_ability( 'check-old-calendar' );
		$this->assertSame( 1, $check['on_site']['event_series'] );
		$this->assertSame( array( 'create' => 1 ), $check['dry_run']['event_series'] );
		$done = $this->run_until( 'import-old-calendar', array(), 'running' );
		$this->assertSame( array( 'create' => 1 ), $done['counts']['event_series'] );
	}

	public function test_a_repeating_event_is_among_those_to_compare(): void {
		$this->use_permalinks();
		TecData::add_event();
		$weekly = TecData::add_event( array( 'post_name' => 'weekly' ) );
		TecData::add_occurrences( $weekly, array( array( '2027-02-01 10:00:00', '2027-02-01 11:00:00' ), array( '2027-02-08 10:00:00', '2027-02-08 11:00:00' ), array( '2027-02-15 10:00:00', '2027-02-15 11:00:00' ) ) );
		$check = $this->run_ability( 'check-old-calendar' );
		$this->assertSame( 1, $check['on_site']['repeating_events'] );
		$this->run_until( 'import-old-calendar', array(), 'running' );
		$compare = $this->run_ability( 'finish-switch' )['compare'];
		$this->assertCount( 2, $compare );
		$this->assertTrue( $compare[0]['repeats'] );
		$this->assertStringEndsWith( '/event/weekly/', $compare[0]['old'] );
	}

	public function test_an_import_does_not_start_over_a_half_undone_one(): void {
		update_option( Importer::STATE_OPTION, array( 'status' => 'undoing' ) );
		$error = $this->run_ability( 'import-old-calendar' );
		$this->assertWPError( $error );
		$this->assertSame( 'datelark_import_undoing', $error->get_error_code() );
	}

	public function test_a_file_is_checked_first_and_added_as_drafts(): void {
		$check = $this->run_until(
			'import-calendar-file',
			array(
				'content'   => self::CSV,
				'file_name' => 'club.csv',
			),
			'checking'
		);
		$this->assertSame( 'checked', $check['status'] );
		$this->assertSame( 2, $check['events'] );
		$this->assertSame( 1, $check['past'] );
		$this->assertSame( 1, $check['refused_total'] );
		$this->assertFalse( $check['publish'] );
		$this->assertSame( 0, $this->events() );

		$done = $this->run_until( 'import-calendar-file', array( 'import' => true ), 'importing' );
		$this->assertSame( 'done', $done['status'] );
		$this->assertSame( array( 'create' => 2 ), $done['counts'] );
		$drafts = get_posts(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'draft',
			)
		);
		$this->assertCount( 2, $drafts );

		$undone = $this->run_until( 'undo-import', array( 'import_id' => $done['import_id'] ), 'undoing' );
		$this->assertSame( 'undone', $undone['status'] );
		$this->assertSame( 0, $this->events() );
	}

	public function test_a_file_is_published_only_when_asked(): void {
		$this->run_ability(
			'import-calendar-file',
			array(
				'content'   => self::CSV,
				'file_name' => 'club.csv',
				'publish'   => true,
			)
		);
		$this->run_until( 'import-calendar-file', array( 'import' => true ), 'importing' );
		$this->assertSame( 2, (int) wp_count_posts( PostTypes::EVENT )->publish );
	}

	public function test_other_headings_and_unclear_dates_are_asked_about(): void {
		$file = array(
			'content'   => "Name of show,Day\nJazz,03/04/2027\n",
			'file_name' => 'a.csv',
		);
		$ask  = $this->run_ability( 'import-calendar-file', $file );
		$this->assertSame( 'columns', $ask['status'] );
		$this->assertSame( array( 'Name of show', 'Day' ), $ask['headings'] );
		$this->assertContains( 'start_date', $ask['fields'] );

		$columns = array(
			'title'      => 'Name of show',
			'start_date' => 'Day',
		);
		$ask     = $this->run_ability( 'import-calendar-file', array( 'columns' => $columns ) );
		$this->assertSame( 'question', $ask['status'] );
		$this->assertSame( '03/04/2027', $ask['question'] );

		$check = $this->run_ability(
			'import-calendar-file',
			array(
				'columns'    => $columns,
				'date_order' => 'dmy',
			)
		);
		$this->assertSame( 'checked', $check['status'] );
		$this->assertStringContainsString( 'Apr', $check['items'][0]['when'] );
		$this->assertWPError( $this->run_ability( 'import-calendar-file', array( 'columns' => array( 'title' => 'Nope' ) ) ) );
	}

	public function test_a_calendar_file_works_too(): void {
		$check = $this->run_ability(
			'import-calendar-file',
			array(
				'content'   => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//x//EN\r\nBEGIN:VEVENT\r\nUID:1@x\r\nDTSTAMP:20270101T000000Z\r\nDTSTART:20270501T100000Z\r\nDTEND:20270501T110000Z\r\nSUMMARY:Fair\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n",
				'file_name' => 'club.ics',
			)
		);
		$this->assertIsArray( $check );
		$this->assertSame( 'checked', $check['status'] );
		$this->assertSame( 1, $check['events'] );
	}

	public function test_a_file_is_never_added_unchecked(): void {
		$this->assertWPError( $this->run_ability( 'import-calendar-file', array( 'import' => true ) ) );
		$this->assertWPError(
			$this->run_ability(
				'import-calendar-file',
				array(
					'content'   => self::CSV,
					'file_name' => 'club.csv',
					'import'    => true,
				)
			)
		);
		$this->assertWPError(
			$this->run_ability(
				'import-calendar-file',
				array(
					'content'   => self::CSV,
					'file_name' => 'club.php',
				)
			)
		);
		$this->assertSame( 0, $this->events() );
	}
}
