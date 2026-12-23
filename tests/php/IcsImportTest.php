<?php
/**
 * Importing a calendar file: series, changed dates, imports of the same file again, undo.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Calendar;
use Datelark\Clock;
use Datelark\Continuation;
use Datelark\Feed;
use Datelark\FileImport;
use Datelark\ImportCopies;
use Datelark\Occurrences;
use Datelark\PostTypes;
use Datelark\Series;

/**
 * Checks FileImport with calendar files.
 */
class IcsImportTest extends TestCase {

	/**
	 * User who imports.
	 *
	 * @var string
	 */
	private string $owner;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'Europe/Paris' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-10 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->owner = (string) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( (int) $this->owner );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		remove_all_filters( 'datelark_file_import_event' );
		remove_all_actions( 'datelark_file_imported_event' );
		parent::tear_down();
	}

	/**
	 * Uploads and checks a file.
	 *
	 * @param string               $ics      File.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed> Items, refused and job.
	 */
	private function check( string $ics, array $settings = array() ): array {
		$job = FileImport::upload( $ics, 'calendar.ics', $this->owner );
		$this->assertIsArray( $job );
		$all  = array(
			'items'   => array(),
			'refused' => array(),
		);
		$next = 0;
		do {
			$result = FileImport::check( $this->owner, $job['id'], $next, $settings + array( 'publish' => true ) );
			$this->assertIsArray( $result );
			$this->assertNull( $result['question'] );
			$all['items']   = array_merge( $all['items'], $result['items'] );
			$all['refused'] = array_merge( $all['refused'], $result['refused'] );
			$next           = $result['next'];
		} while ( 'checked' !== $result['job']['step'] );
		$all['job'] = $result['job'];
		return $all;
	}

	/**
	 * Uploads, checks and imports a file. The dry run and the import must agree.
	 *
	 * @param string               $ics      File.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed> Run and items.
	 */
	private function import( string $ics, array $settings = array() ): array {
		$checked = $this->check( $ics, $settings );
		$done    = $this->run_job( $checked['job'] );
		$this->assertSame( array_column( $checked['items'], 'action' ), array_column( $done['items'], 'action' ) );
		$this->assertSame( array_column( $checked['items'], 'row' ), array_column( $done['items'], 'row' ) );
		return $done;
	}

	/**
	 * Imports every chunk that is left.
	 *
	 * @param array<string, mixed>|null $job Job.
	 * @return array<string, mixed> Run and items.
	 */
	private function run_job( ?array $job ): array {
		$id    = $job['id'];
		$items = array();
		while ( $job ) {
			$result = FileImport::batch( $this->owner, $id, $job['next'] );
			$this->assertIsArray( $result );
			$items = array_merge( $items, $result['items'] );
			$job   = $result['job'];
		}
		return array(
			'run'   => $result['run'],
			'items' => $items,
		);
	}

	/**
	 * Undoes one import.
	 *
	 * @param string $run Run ID.
	 * @return array<string, mixed>
	 */
	private function undo( string $run ): array {
		do {
			$result = FileImport::undo( $run );
			$this->assertIsArray( $result );
		} while ( 'undoing' === $result['status'] );
		return $result;
	}

	/**
	 * A calendar file.
	 *
	 * @param string[] ...$events Lines of each event.
	 */
	private function calendar( array ...$events ): string {
		$text = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n";
		foreach ( $events as $lines ) {
			$text .= "BEGIN:VEVENT\r\n" . implode( "\r\n", $lines ) . "\r\nEND:VEVENT\r\n";
		}
		return $text . "END:VCALENDAR\r\n";
	}

	/**
	 * A weekly choir on eight Tuesdays from 2 March 2027.
	 *
	 * @param string ...$more More lines.
	 * @return string[]
	 */
	private function series( string ...$more ): array {
		return array_merge( array( 'UID:choir', 'SUMMARY:Choir', 'DTSTART;TZID=Europe/Paris:20270302T190000', 'DTEND;TZID=Europe/Paris:20270302T200000', 'RRULE:FREQ=WEEKLY;COUNT=8' ), $more );
	}

	/**
	 * A change of one date of the choir, or of it and the later ones.
	 *
	 * @param string $day     Day it was, Ymd.
	 * @param string $start   New start, Ymd and His.
	 * @param string $title   New title.
	 * @param bool   $later   Also the later dates.
	 * @param string ...$more More lines.
	 * @return string[]
	 */
	private function change( string $day, string $start, string $title, bool $later = false, string ...$more ): array {
		return array_merge( array( 'UID:choir', "SUMMARY:$title", 'RECURRENCE-ID' . ( $later ? ';RANGE=THISANDFUTURE' : '' ) . ";TZID=Europe/Paris:{$day}T190000", "DTSTART;TZID=Europe/Paris:$start", 'DURATION:PT1H' ), $more );
	}

	/**
	 * What visitors see: "start title", in order.
	 *
	 * @return string[]
	 */
	private function shown(): array {
		global $wpdb;
		$table = \Datelark\Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test.
		$rows = $wpdb->get_results( "SELECT o.start_utc, o.start_local, p.post_title FROM $table o INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id AND p.post_status = 'publish' ORDER BY o.start_utc, p.post_title" );
		return array_map( static fn( $row ) => substr( $row->start_local, 5, 11 ) . ' ' . $row->post_title, $rows );
	}

	/**
	 * The event with a title.
	 *
	 * @param string $title Title.
	 */
	private function find( string $title ): ?\WP_Post {
		return get_posts(
			array(
				'post_type'   => PostTypes::EVENT,
				'title'       => $title,
				'post_status' => 'any',
			)
		)[0] ?? null;
	}

	/**
	 * Marks an event as saved by a person, a minute after the import.
	 *
	 * @param int                  $id     Event.
	 * @param array<string, mixed> $fields Post fields.
	 */
	private function edit( int $id, array $fields ): void {
		wp_update_post( array( 'ID' => $id ) + $fields );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- test.
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ), array( 'ID' => $id ) );
		clean_post_cache( $id );
	}

	/**
	 * How many events there are, in any state.
	 */
	private function count_events(): int {
		return count(
			get_posts(
				array(
					'post_type'   => PostTypes::EVENT,
					'post_status' => array_keys( get_post_stati() ),
					'numberposts' => -1,
				)
			)
		);
	}

	public function test_fixtures_are_imported(): void {
		foreach ( array(
			'google'  => 4,
			'outlook' => 2,
			'apple'   => 3,
		) as $name => $count ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
			$done = $this->import( (string) file_get_contents( dirname( __DIR__ ) . "/fixtures/ics/$name.ics" ), array( 'include_past' => true ) );
			$this->assertSame( array_fill( 0, $count, 'create' ), array_column( $done['items'], 'action' ), $name );
		}
		$this->assertSame( 'draft', $this->find( 'Board meeting' )->post_status );
		$this->assertContains( '04-07 19:30 Choir practice (moved)', $this->shown() );
		$this->assertNotContains( '04-06 19:00 Choir practice', $this->shown() );
	}

	public function test_a_series_and_its_changes(): void {
		$file = $this->calendar(
			$this->series(),
			$this->change( '20270309', '20270310T200000', 'Moved' ),
			$this->change( '20270316', '20270316T190000', 'x', false, 'STATUS:CANCELLED' ),
			$this->change( '20270406', '20270406T210000', 'Late choir', true ),
			$this->change( '20270413', '20270413T100000', 'Morning' )
		);
		$done = $this->import( $file );
		$want = array( '03-02 19:00 Choir', '03-10 20:00 Moved', '03-23 19:00 Choir', '03-30 19:00 Choir', '04-06 21:00 Late choir', '04-13 10:00 Morning', '04-20 21:00 Late choir' );
		$this->assertSame( $want, $this->shown() );
		$this->assertSame( array( 'create' => 4 ), array_filter( $done['run']['counts'] ) );

		$series = $this->find( 'Choir' )->ID;
		$this->assertSame( $series, Series::series_of( $this->find( 'Moved' )->ID ) );
		$this->assertSame( $series, Continuation::group_of( $this->find( 'Late choir' )->ID ) );
		$this->assertSame( $this->find( 'Late choir' )->ID, Series::series_of( $this->find( 'Morning' )->ID ) );
		$this->assertSame( '', get_post_meta( $series, ImportCopies::WAITING_META, true ) );

		// The same file again changes nothing.
		$again = $this->import( $file );
		$this->assertSame( array_fill( 0, 4, 'unchanged' ), array_column( $again['items'], 'action' ) );
		$this->assertSame( $want, $this->shown() );
		$this->assertSame( 4, $this->count_events() );

		// Undoing the second import touches nothing, undoing the first removes everything.
		$this->undo( $again['run']['id'] );
		$this->assertSame( 4, $this->count_events() );
		$this->assertSame( array(), $this->undo( $done['run']['id'] )['kept'] ?? array() );
		$this->assertSame( 0, $this->count_events() );
		$this->assertSame( array(), $this->shown() );
	}

	public function test_a_newer_file_updates_only_what_changed(): void {
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270323', '20270323T200000', 'Mine' ) ) );
		$moved = $this->find( 'Moved' )->ID;
		$mine  = $this->find( 'Mine' )->ID;
		$this->edit( $mine, array( 'post_title' => 'Edited by me' ) );

		$again = $this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270311T200000', 'Moved again' ), $this->change( '20270323', '20270323T220000', 'Not mine' ) ) );
		$this->assertSame( array( 'unchanged', 'update', 'kept' ), array_column( $again['items'], 'action' ) );
		$this->assertSame( 'Moved again', get_the_title( $moved ) );
		$this->assertSame( 'Edited by me', get_the_title( $mine ) );
		$this->assertContains( '03-23 20:00 Edited by me', $this->shown() );
		$this->assertSame( 3, $this->count_events() );
	}

	public function test_changes_gone_from_the_file_go_back_to_normal(): void {
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270316', '20270317T200000', 'Mine' ), $this->change( '20270406', '20270406T210000', 'Late', true ) ) );
		$this->edit( $this->find( 'Mine' )->ID, array( 'post_title' => 'Edited by me' ) );

		$again = $this->import( $this->calendar( $this->series() ) );
		$this->assertSame( array( 'update' ), array_column( $again['items'], 'action' ) );
		$notes = implode( ' ', $again['items'][0]['notes'] );
		$this->assertStringContainsString( '2 changed dates are no longer changed in the file', $notes );
		$this->assertStringContainsString( 'edited here', $notes );
		$this->assertSame( array( '03-02 19:00 Choir', '03-09 19:00 Choir', '03-17 20:00 Edited by me', '03-23 19:00 Choir', '03-30 19:00 Choir', '04-06 19:00 Choir', '04-13 19:00 Choir', '04-20 19:00 Choir' ), $this->shown() );
		$this->assertSame( array( 'unchanged' ), array_column( $this->import( $this->calendar( $this->series() ) )['items'], 'action' ) );
	}

	public function test_a_changed_date_that_is_cancelled_later_is_skipped(): void {
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) ) );
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved', false, 'STATUS:CANCELLED' ) ) );
		$this->assertCount( 7, $this->shown() );
		$this->assertSame( 1, $this->count_events() );
	}

	public function test_a_refused_change_does_not_remove_the_one_on_the_site(): void {
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) ) );
		$bad     = array( 'UID:choir', 'SUMMARY:Moved', 'RECURRENCE-ID;TZID=Europe/Paris:20270309T190000', 'DTSTART;TZID=Mars:20270310T200000' );
		$checked = $this->check( $this->calendar( $this->series(), $bad ) );
		$this->assertCount( 1, $checked['refused'] );
		$this->run_job( $checked['job'] );
		$this->assertContains( '03-10 20:00 Moved', $this->shown() );
	}

	public function test_a_change_that_is_over_stays(): void {
		$file = $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) );
		$this->import( $file );
		Clock::freeze( new \DateTimeImmutable( '2027-03-20 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$this->import( $this->calendar( $this->series() ) );
		$this->assertContains( '03-10 20:00 Moved', $this->shown() );
	}

	public function test_a_date_changed_by_hand_is_never_changed_twice(): void {
		$this->import( $this->calendar( $this->series() ) );
		$series = $this->find( 'Choir' )->ID;
		$own    = Series::detach( $series, '2027-03-09' );
		$this->assertIsInt( $own );
		$this->edit(
			$own,
			array(
				'post_title'  => 'By hand',
				'post_status' => 'publish',
			)
		);
		$part = Continuation::start_part( $series, '2027-04-06' );
		$this->assertIsInt( $part );
		$this->edit(
			$part,
			array(
				'post_title'  => 'Part by hand',
				'post_status' => 'publish',
			)
		);

		$again = $this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270406', '20270406T210000', 'Late', true ) ) );
		$this->assertSame( array( 'unchanged', 'kept', 'kept' ), array_column( $again['items'], 'action' ) );
		$this->assertStringContainsString( 'You changed this date yourself', implode( $again['items'][1]['notes'] ) );
		$this->assertSame( 3, $this->count_events() );
		$this->assertContains( '03-09 19:00 By hand', $this->shown() );
		$this->assertContains( '04-06 19:00 Part by hand', $this->shown() );
	}

	public function test_undo_keeps_what_a_person_made(): void {
		$done   = $this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270413', '20270413T210000', 'Late', true ) ) );
		$series = $this->find( 'Choir' )->ID;
		$own    = Series::detach( $series, '2027-03-16' );
		$this->edit(
			$own,
			array(
				'post_title'  => 'By hand',
				'post_status' => 'publish',
			)
		);
		$part = Continuation::start_part( $series, '2027-03-30' );
		$this->edit(
			$part,
			array(
				'post_title'  => 'Part by hand',
				'post_status' => 'publish',
			)
		);

		$this->undo( $done['run']['id'] );
		$this->assertSame( 'publish', get_post_status( $own ) );
		$this->assertSame( 'publish', get_post_status( $part ) );
		$this->assertSame( 2, $this->count_events() );
		$this->assertContains( '03-16 19:00 By hand', $this->shown() );
		$this->assertContains( '03-30 19:00 Part by hand', $this->shown() );
	}

	public function test_an_edited_series_keeps_its_dates(): void {
		$file = $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) );
		$this->import( $this->calendar( $this->series() ) );
		$series = $this->find( 'Choir' )->ID;
		update_post_meta( $series, '_datelark_exdates', array( '2027-03-09' ) );
		$this->edit( $series, array( 'post_title' => 'My choir' ) );
		$again = $this->import( $file );
		$this->assertSame( array( 'kept', 'kept' ), array_column( $again['items'], 'action' ) );
		$this->assertStringContainsString( 'no longer has this date', implode( $again['items'][1]['notes'] ) );
		$this->assertSame( 1, $this->count_events() );
	}

	public function test_a_series_in_the_trash_stays_there(): void {
		$file = $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) );
		$this->import( $file );
		wp_trash_post( $this->find( 'Choir' )->ID );
		$again = $this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270316', '20270316T200000', 'New' ) ) );
		$this->assertSame( array( 'trashed', 'trashed', 'trashed' ), array_column( $again['items'], 'action' ) );
		$this->assertSame( array(), $this->shown() );
	}

	public function test_a_series_deleted_for_good_gets_its_changes_back(): void {
		$file = $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) );
		$this->import( $file );
		wp_delete_post( $this->find( 'Choir' )->ID, true );
		$this->assertSame( array( '03-10 20:00 Moved' ), $this->shown() );
		$checked = $this->check( $file );
		$this->run_job( $checked['job'] );
		$this->assertSame( 2, $this->count_events() );
		$this->assertCount( 8, $this->shown() );
		$this->assertSame( $this->find( 'Choir' )->ID, Series::series_of( $this->find( 'Moved' )->ID ) );
	}

	/**
	 * Where a request can die: after the nth event was saved.
	 *
	 * @return array<int, array{0: int, 1: bool}>
	 */
	public static function cuts(): array {
		return array(
			array( 1, false ),
			array( 2, false ),
			array( 3, false ),
			array( 1, true ),
			array( 2, true ),
			array( 3, true ),
		);
	}

	/**
	 * A batch that dies between a series and its changes is finished by the next one.
	 *
	 * @dataProvider cuts
	 * @param int  $after  Saved events before it dies.
	 * @param bool $update Whether the series is already on the site.
	 */
	public function test_a_batch_that_was_cut_off( int $after, bool $update ): void {
		$file = $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270406', '20270406T210000', 'Late', true ) );
		if ( $update ) {
			$this->import( $this->calendar( $this->series( 'DESCRIPTION:Old' ), $this->change( '20270309', '20270309T080000', 'Moved' ), $this->change( '20270406', '20270406T080000', 'Late', true ) ) );
		}
		$job   = $this->check( $file )['job'];
		$saved = 0;
		$die   = static function ( $id, $post ) use ( &$saved, $after ): void {
			if ( PostTypes::EVENT === $post->post_type && ++$saved === $after ) {
				throw new \RuntimeException( 'cut off' );
			}
		};
		add_action( 'wp_after_insert_post', $die, 10, 2 );
		try {
			FileImport::batch( $this->owner, $job['id'], 0 );
			$this->fail( 'The batch was not cut off.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'cut off', $e->getMessage() );
		}
		remove_action( 'wp_after_insert_post', $die, 10 );
		if ( ! $update ) {
			// Nothing half done is shown.
			$this->assertSame( array(), $this->shown() );
		}

		ImportCopies::reset();
		$job  = FileImport::public_job( $this->owner );
		$done = $this->run_job( $job );
		$this->assertSame( array_fill( 0, 3, $update ? 'update' : 'create' ), array_map( static fn( $action ) => 'unchanged' === $action ? 'update' : $action, array_column( $done['items'], 'action' ) ) );
		$this->assertSame( array( '03-02 19:00 Choir', '03-10 20:00 Moved', '03-16 19:00 Choir', '03-23 19:00 Choir', '03-30 19:00 Choir', '04-06 21:00 Late', '04-13 21:00 Late', '04-20 21:00 Late' ), $this->shown() );
		$this->assertSame( 3, $this->count_events() );
		$this->assertSame( array( 'unchanged', 'unchanged', 'unchanged' ), array_column( $this->import( $file )['items'], 'action' ) );
	}

	public function test_drafts_wait_for_their_series(): void {
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ), $this->change( '20270316', '20270316T200000', 'Secret', false, 'CLASS:PRIVATE' ), $this->change( '20270406', '20270406T210000', 'Late', true ) ), array( 'publish' => false ) );
		$this->assertSame( array(), $this->shown() );
		wp_publish_post( $this->find( 'Choir' )->ID );
		$this->assertContains( '03-10 20:00 Moved', $this->shown() );
		$this->assertContains( '04-13 21:00 Late', $this->shown() );
		$this->assertSame( 'draft', $this->find( 'Secret' )->post_status );
		$this->assertFalse( ImportCopies::is_edited( $this->find( 'Moved' )->ID ) );
	}

	public function test_private_events_arrive_as_drafts(): void {
		$this->import( $this->calendar( $this->series( 'CLASS:CONFIDENTIAL' ), $this->change( '20270309', '20270310T200000', 'Moved' ) ) );
		$this->assertSame( array( 'draft', 'draft' ), array( $this->find( 'Choir' )->post_status, $this->find( 'Moved' )->post_status ) );
	}

	public function test_a_change_without_its_series_is_tied_to_it_later(): void {
		$change = $this->change( '20270309', '20270310T200000', 'Moved' );
		$done   = $this->import( $this->calendar( $change ) );
		$this->assertStringContainsString( 'not in this file', implode( ' ', $done['items'][0]['notes'] ) );
		$this->assertSame( array( '03-10 20:00 Moved' ), $this->shown() );
		$checked = $this->check( $this->calendar( $this->series(), $change ) );
		$this->run_job( $checked['job'] );
		$this->assertSame( 2, $this->count_events() );
		$this->assertCount( 8, $this->shown() );
		$this->assertSame( $this->find( 'Choir' )->ID, Series::series_of( $this->find( 'Moved' )->ID ) );
	}

	public function test_past_events_are_skipped_only_when_every_date_is_over(): void {
		$old     = static fn( string $uid, string ...$more ): array => array_merge( array( "UID:$uid", "SUMMARY:$uid", 'DTSTART;TZID=Europe/Paris:20260106T190000' ), $more );
		$checked = $this->check(
			$this->calendar(
				$old( 'over' ),
				$old( 'series over', 'RRULE:FREQ=WEEKLY;COUNT=3' ),
				$old( 'still running', 'RRULE:FREQ=WEEKLY' ),
				$old( 'extra date', 'RDATE;TZID=Europe/Paris:20270301T190000' ),
				$old( 'one moved', 'RRULE:FREQ=WEEKLY;COUNT=3' ),
				array( 'UID:one moved', 'SUMMARY:x', 'RECURRENCE-ID;TZID=Europe/Paris:20260113T190000', 'DTSTART;TZID=Europe/Paris:20270113T190000' )
			)
		);
		$this->assertSame( array( 'still running', 'extra date', 'one moved', 'x' ), array_column( $checked['items'], 'title' ) );
		$this->assertSame( 2, $checked['job']['past'] );
	}

	public function test_the_screen_is_told_about_times_without_a_zone(): void {
		$checked = $this->check( $this->calendar( array( 'UID:a', 'SUMMARY:A', 'DTSTART:20270301T100000' ) ) );
		$this->assertSame( array( 'ics', array( 'Europe/Paris' ) ), array( $checked['job']['format'], $checked['job']['floating'] ) );
	}

	public function test_refused_events_name_their_line(): void {
		$checked = $this->check( $this->calendar( array( 'UID:a', 'SUMMARY:A', 'DTSTART;TZID=Mars:20270301T100000' ), array( 'UID:b', 'SUMMARY:B', 'DTSTART:20270301T100000Z' ) ) );
		$this->assertSame( array( 3, 'A' ), array( $checked['refused'][0]['row'], $checked['refused'][0]['title'] ) );
		$this->assertCount( 1, $checked['items'] );
	}

	public function test_scripts_and_guests_never_reach_the_site(): void {
		$this->import( $this->calendar( array( 'UID:a', 'SUMMARY:Party <script>alert(1)</script>', 'DTSTART:20270301T100000Z', 'DESCRIPTION:<p onclick="x()">Hi</p><script>alert(2)</script>', 'URL:javascript:alert(3)', 'ATTENDEE:mailto:guest@example.com' ) ) );
		$post = get_posts(
			array(
				'post_type' => PostTypes::EVENT,
			)
		)[0];
		$all  = $post->post_title . $post->post_content . wp_json_encode( get_post_meta( $post->ID ) );
		$this->assertDoesNotMatchRegularExpression( '/<script|onclick|javascript:|guest@/i', $all );
	}

	public function test_add_ons_see_the_format_and_every_event(): void {
		$formats = array();
		$written = array();
		add_filter(
			'datelark_file_import_event',
			static function ( $event, $context ) use ( &$formats ) {
				$formats[] = $context['format'];
				if ( $event ) {
					$event['changes'][0]['title'] = 'Renamed';
				}
				return $event;
			},
			10,
			2
		);
		add_action(
			'datelark_file_imported_event',
			static function ( $id, $event, $action ) use ( &$written ): void {
				$written[] = $action . ' ' . $event['title'];
			},
			10,
			3
		);
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) ) );
		$this->assertSame( array( 'ics' ), $formats );
		$this->assertSame( array( 'create Renamed', 'create Choir' ), $written );
		$this->assertContains( '03-10 20:00 Renamed', $this->shown() );
	}

	public function test_every_event_gets_its_own_address(): void {
		$file = $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Choir' ), $this->change( '20270406', '20270406T210000', 'Choir', true ) );
		$this->import( $file );
		$names = wp_list_pluck(
			get_posts(
				array(
					'post_type'   => PostTypes::EVENT,
					'numberposts' => -1,
				)
			),
			'post_name'
		);
		sort( $names );
		$this->assertSame( array( 'choir', 'choir-2', 'choir-3' ), $names );
		$this->assertSame( array( 'unchanged', 'unchanged', 'unchanged' ), array_column( $this->check( $file )['items'], 'action' ) );
	}

	public function test_another_persons_event_is_left_alone(): void {
		$this->import( $this->calendar( $this->series(), $this->change( '20270309', '20270310T200000', 'Moved' ) ) );
		$author      = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->owner = (string) $author;
		wp_set_current_user( $author );
		$checked = $this->check( $this->calendar( $this->series( 'DESCRIPTION:New' ), $this->change( '20270309', '20270312T200000', 'Taken' ), $this->change( '20270316', '20270316T210000', 'Added' ) ) );
		$this->assertSame( array( 'denied', 'denied', 'denied' ), array_column( $checked['items'], 'action' ) );
		$this->run_job( $checked['job'] );
		$this->assertSame( 2, $this->count_events() );
		$this->assertContains( '03-10 20:00 Moved', $this->shown() );
	}

	public function test_many_events_go_in_whole_chunks(): void {
		$events = array();
		for ( $i = 0; $i < 40; $i++ ) {
			$lines    = $this->series();
			$lines[0] = "UID:s$i";
			$events[] = $lines;
			foreach ( array( '20270309', '20270316' ) as $day ) {
				$lines    = $this->change( $day, $day . 'T210000', "C$i" );
				$lines[0] = "UID:s$i";
				$events[] = $lines;
			}
		}
		$checked = $this->check( $this->calendar( ...$events ) );
		$this->assertSame( array( 120, 120, 5 ), array( $checked['job']['rows'], $checked['job']['events'], $checked['job']['chunks'] ) );
		$this->run_job( $checked['job'] );
		$this->assertSame( 120, $this->count_events() );
		$this->assertCount( 320, $this->shown() );
	}

	public function test_datelarks_own_files_give_the_same_dates(): void {
		$this->import(
			$this->calendar(
				$this->series(),
				$this->change( '20270309', '20270310T200000', 'Moved' ),
				$this->change( '20270406', '20270406T210000', 'Late', true ),
				array( 'UID:fair', 'SUMMARY:Fair', 'DTSTART;VALUE=DATE:20270501', 'DTEND;VALUE=DATE:20270503' ),
				array( 'UID:night', 'SUMMARY:Night', 'DTSTART;TZID=Europe/Paris:20270327T220000', 'DTEND;TZID=Europe/Paris:20270328T040000' )
			)
		);
		$before = $this->times();
		$this->assertCount( 10, $before );
		$feed   = Feed::build();
		$choir  = $this->find( 'Choir' )->ID;
		$single = Calendar::ics( $choir, Occurrences::on_day( $choir, '2027-03-30' ) );
		foreach ( get_posts(
			array(
				'post_type'   => PostTypes::EVENT,
				'numberposts' => -1,
			)
		) as $post ) {
			wp_delete_post( $post->ID, true );
		}
		$this->assertSame( array(), $this->times() );

		$this->import( $feed );
		$this->assertSame( $before, $this->times() );
		// The download of one date is the same event as in the feed.
		$this->import( $single );
		$this->assertSame( $before, $this->times() );
	}

	public function test_datelarks_own_files_keep_the_status_and_the_plain_title(): void {
		$words = array(
			'cancelled'    => 'Cancelled: ',
			'postponed'    => 'Postponed: ',
			'moved_online' => 'Moved online: ',
			'sold_out'     => 'Sold out: ',
		);
		$this->import( $this->calendar( ...array_map( static fn( $status ) => array( 'UID:' . $status, 'SUMMARY:Night ' . $status, 'DTSTART:20270501T180000Z', 'DTEND:20270501T190000Z' ), array_keys( $words ) ) ) );
		foreach ( array_keys( $words ) as $status ) {
			update_post_meta( $this->find( 'Night ' . $status )->ID, '_datelark_status', $status );
		}
		$feed = Feed::build();
		foreach ( $words as $status => $word ) {
			$this->assertStringContainsString( 'SUMMARY:' . $word . 'Night ' . $status, $feed );
			wp_delete_post( $this->find( 'Night ' . $status )->ID, true );
		}

		// Another program renamed one and cancelled another.
		$feed   = str_replace( 'SUMMARY:Sold out: Night sold_out', 'SUMMARY:Gala', $feed );
		$feed   = str_replace( "STATUS:TENTATIVE\r\n", "STATUS:CANCELLED\r\n", $feed );
		$titles = array(
			'Night cancelled'            => 'cancelled',
			'Postponed: Night postponed' => 'cancelled',
			'Night moved_online'         => 'moved_online',
			'Gala'                       => 'sold_out',
		);
		$this->import( $feed );
		foreach ( $titles as $title => $status ) {
			$post = $this->find( $title );
			$this->assertNotNull( $post, $title );
			$this->assertSame( $status, get_post_meta( $post->ID, '_datelark_status', true ), $title );
		}
	}

	/**
	 * Start, end and title of everything visitors see.
	 *
	 * @return string[]
	 */
	private function times(): array {
		global $wpdb;
		$table = \Datelark\Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test.
		return $wpdb->get_col( "SELECT CONCAT( o.start_utc, ' ', o.end_utc, ' ', o.all_day, ' ', p.post_title ) FROM $table o INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id ORDER BY o.start_utc, p.post_title" );
	}
}
