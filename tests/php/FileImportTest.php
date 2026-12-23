<?php
/**
 * Importing events from a file: check, batches, imports of the same file again, undo.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\FileColumns;
use Datelark\FileImport;
use Datelark\ImportCopies;
use Datelark\Installer;
use Datelark\Occurrences;
use Datelark\PostTypes;

/**
 * Checks CsvEvents, FileImport and FileImportRest against the database.
 */
class FileImportTest extends TestCase {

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
		parent::tear_down();
	}

	/**
	 * Uploads and checks a file.
	 *
	 * @param string               $csv      File.
	 * @param array<string, mixed> $settings Settings.
	 * @return array{items: array<int, array<string, mixed>>, refused: array<int, array<string, mixed>>, job: array<string, mixed>}
	 */
	private function check( string $csv, array $settings = array() ): array {
		$job = FileImport::upload( $csv, 'events.csv', $this->owner );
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
	 * Uploads, checks and imports a file.
	 *
	 * @param string               $csv      File.
	 * @param array<string, mixed> $settings Settings.
	 * @return array{run: array<string, mixed>, items: array<int, array<string, mixed>>}
	 */
	private function import( string $csv, array $settings = array() ): array {
		$job   = $this->check( $csv, $settings )['job'];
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
	 * @param string $run         Run ID.
	 * @param bool   $also_edited Also edited events.
	 * @return array<string, mixed>
	 */
	private function undo( string $run, bool $also_edited = false ): array {
		do {
			$result = FileImport::undo( $run, $also_edited );
			$this->assertIsArray( $result );
		} while ( 'undoing' === $result['status'] );
		return $result;
	}

	/**
	 * The event with a title.
	 *
	 * @param string $title Title.
	 * @param string $type  Post type.
	 */
	private function find( string $title, string $type = PostTypes::EVENT ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'   => $type,
				'title'       => wp_slash( $title ), // WP_Query strips slashes.
				'post_status' => 'any',
			)
		);
		return $posts[0] ?? null;
	}

	/**
	 * Saves an event the way a person would, a minute after the import.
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

	public function test_template_is_imported_with_every_field(): void {
		$result = $this->import( FileColumns::template() );
		$this->assertSame( array( 'create' => 2 ), $result['run']['counts'] );
		$year = (int) wp_date( 'Y' ) + 1;

		$pottery = $this->find( 'Pottery evening' );
		$this->assertSame( 'publish', $pottery->post_status );
		$this->assertSame( "$year-03-04 19:00:00", get_post_meta( $pottery->ID, '_datelark_start', true ) );
		$this->assertSame( "$year-03-04 21:00:00", get_post_meta( $pottery->ID, '_datelark_end', true ) );
		$this->assertSame( 'FREQ=WEEKLY;COUNT=6', get_post_meta( $pottery->ID, '_datelark_rrule', true ) );
		$this->assertSame( '£15', get_post_meta( $pottery->ID, '_datelark_cost', true ) );
		$this->assertCount( 2, wp_get_object_terms( $pottery->ID, PostTypes::CATEGORY ) );
		$venue = (int) get_post_meta( $pottery->ID, '_datelark_venue_id', true );
		$this->assertSame( 'Harbour Studio', get_the_title( $venue ) );
		$this->assertSame( 'Whitby', get_post_meta( $venue, '_datelark_city', true ) );
		$this->assertCount( 1, get_post_meta( $pottery->ID, '_datelark_organizer_ids', true ) );

		$fair = $this->find( 'Summer fair' );
		$this->assertTrue( (bool) get_post_meta( $fair->ID, '_datelark_all_day', true ) );
		$this->assertSame( "$year-07-19 23:59:59", get_post_meta( $fair->ID, '_datelark_end', true ) );
		$this->assertTrue( (bool) get_post_meta( $fair->ID, '_datelark_featured', true ) );
	}

	public function test_google_calendar_file(): void {
		$csv = "Subject,Start Date,Start Time,End Date,End Time,All Day Event,Description,Location,Private\n"
			. "Final exam,05/30/2027,10:00 AM,05/30/2027,1:00 PM,False,\"50 questions\",\"Columbia, Schermerhorn 614\",True\n"
			. "Night walk,06/01/2027,10:00 PM,,1:00 AM,False,,https://example.com/meet,False\n";
		$this->import( $csv );
		$exam = $this->find( 'Final exam' );
		$this->assertSame( 'draft', $exam->post_status );
		$this->assertSame( '2027-05-30 13:00:00', get_post_meta( $exam->ID, '_datelark_end', true ) );
		$venue = $this->find( 'Columbia, Schermerhorn 614', PostTypes::VENUE );
		$this->assertSame( 'draft', $venue->post_status, 'The place of a private event is not made public.' );

		$walk = $this->find( 'Night walk' );
		$this->assertSame( '2027-06-02 01:00:00', get_post_meta( $walk->ID, '_datelark_end', true ) );
		$this->assertSame( 'https://example.com/meet', get_post_meta( $walk->ID, '_datelark_online_url', true ) );
		$this->assertSame( 0, (int) get_post_meta( $walk->ID, '_datelark_venue_id', true ) );
	}

	public function test_file_of_the_old_plugin(): void {
		$csv = "Event Name,Event Start Date,Event Start Time,Event End Date,Event End Time,Timezone,Hide from Event Listings,Event Cost,Event Currency Symbol,Event Currency Position,Event Tags\n"
			. "Fitting,2027-12-31,21:30:00,2028-01-01,00:50:00,America/New_York,TRUE,500,€,suffix,\"Valet, PPK\"\n";
		$this->import( $csv );
		$event = $this->find( 'Fitting' );
		$this->assertSame( 'America/New_York', get_post_meta( $event->ID, '_datelark_timezone', true ) );
		$this->assertTrue( (bool) get_post_meta( $event->ID, '_datelark_hidden', true ) );
		$this->assertSame( '500 €', get_post_meta( $event->ID, '_datelark_cost', true ) );
		$this->assertCount( 2, wp_get_object_terms( $event->ID, 'post_tag' ) );
		$this->assertSame( '2028-01-01 02:30:00', Occurrences::next_or_last( $event->ID )->start_utc );
	}

	public function test_refused_rows_have_a_number_and_a_reason(): void {
		$csv     = "Title,Start date,Start time,End date,End time,All day,Time zone,Status,Repeat rule,Private\n"
			. ",2027-03-01,,,,,,,,\n"
			. "No date,,,,,,,,,\n"
			. "Bad date,2027-02-30,10:00,,,,,,,\n"
			. "Bad time,2027-03-01,25:00,,,,,,,\n"
			. "Backwards,2027-03-02,10:00,2027-03-01,11:00,,,,,\n"
			. "Bad zone,2027-03-01,10:00,,11:00,,Mars/Base,,,\n"
			. "Bad status,2027-03-01,10:00,,11:00,,,maybe,,\n"
			. "Bad rule,2027-03-01,10:00,,11:00,,,,FREQ=SOMETIMES,\n"
			. "Bad answer,2027-03-01,10:00,,11:00,,,,,perhaps\n"
			. "No time,2027-03-01,,,,no,,,,\n"
			. "End only,2027-03-01,,,11:00,,,,,\n"
			. "Open end,2027-03-01,10:00,2027-03-04,,,,,,\n"
			. "Fine,2027-03-01,10:00,,,,,,,\n";
		$checked = $this->check( $csv );
		$this->assertSame( range( 2, 13 ), array_column( $checked['refused'], 'row' ) );
		$this->assertNotContains( '', array_column( $checked['refused'], 'reason' ) );
		$this->assertSame( array( 'Fine' ), array_column( $checked['items'], 'title' ) );
		$this->assertNull( $this->find( 'Fine' ), 'A check writes nothing.' );
		$this->assertSame( array(), FileImport::public_runs() );
	}

	public function test_unclear_dates_ask_and_never_guess(): void {
		$csv    = "Title,Start date\nA,03/04/2027\nB,05/06/2027\n";
		$job    = FileImport::upload( $csv, 'e.csv', $this->owner );
		$result = FileImport::check( $this->owner, $job['id'], 0 );
		$this->assertSame( array( 'question' => array( 'example' => '03/04/2027' ) ), $result );

		$this->assertSame( '3 Apr 2027, all day', $this->check( $csv, array( 'order' => 'dmy' ) )['items'][0]['when'] );
		$this->assertSame( '4 Mar 2027, all day', $this->check( $csv, array( 'order' => 'mdy' ) )['items'][0]['when'] );
		// A file that is clear wins over a wrong answer.
		$clear = "Title,Start date\nA,03/04/2027\nB,25/06/2027\n";
		$this->assertSame( '3 Apr 2027, all day', $this->check( $clear, array( 'order' => 'mdy' ) )['items'][0]['when'] );
	}

	public function test_past_events_are_left_out_unless_wanted(): void {
		$csv     = "Title,Start date,Start time,End time,Repeat rule\n"
			. "Old,2026-12-01,10:00,11:00,\n"
			. "Old series,2026-12-01,10:00,11:00,FREQ=DAILY;COUNT=3\n"
			. "Long series,2026-01-01,10:00,11:00,FREQ=WEEKLY\n"
			. "Series into spring,2026-12-01,10:00,11:00,FREQ=MONTHLY;COUNT=5\n"
			. "New,2027-02-01,10:00,11:00,\n";
		$checked = $this->check( $csv );
		$this->assertSame( array( 'Long series', 'Series into spring', 'New' ), array_column( $checked['items'], 'title' ) );
		$this->assertSame( 2, $checked['job']['past'] );
		$this->assertCount( 5, $this->check( $csv, array( 'include_past' => true ) )['items'] );
	}

	public function test_untrusted_cells_cannot_run_anything(): void {
		$csv = "Title,Start date,Description,Website,Venue,Categories\n"
			. '"<b>Party</b><script>alert(1)</script>",2027-03-01,'
			. '"<p onclick=""x()"">Hi</p><script>alert(1)</script><!-- wp:shortcode -->[gallery]<!-- /wp:shortcode --><!<!-- -->-- wp:html -->",'
			. "javascript:alert(1),\"<img src=x onerror=alert(1)>Hall\",\"<i>Arts</i>\"\n";
		$this->assertTrue( current_user_can( 'unfiltered_html' ) );
		$items = $this->import( $csv )['items'];
		$post  = get_post( $items[0]['id'] );
		$this->assertStringNotContainsString( '<', $post->post_title );
		$this->assertStringNotContainsString( '<script', $post->post_content );
		$this->assertStringNotContainsString( 'onclick', $post->post_content );
		$this->assertStringNotContainsString( '<!--', $post->post_content );
		$this->assertFalse( has_shortcode( $post->post_content, 'gallery' ) );
		$this->assertStringContainsString( '<p>Hi</p>', $post->post_content );
		$this->assertSame( '', get_post_meta( $post->ID, '_datelark_url', true ) );
		$this->assertStringContainsString( 'javascript:alert(1)', implode( ' ', $items[0]['notes'] ), 'The address left out is reported.' );
		$this->assertNotNull( $this->find( 'Hall', PostTypes::VENUE ) );
	}

	public function test_backslashes_and_ampersands_survive(): void {
		$csv = "Title,Start date,Description,Venue\nA\\B & \"C\",2027-03-01,C:\\new,Tom & Jerry's\n";
		$this->import( $csv );
		$this->import( str_replace( '2027-03-01', '2027-03-02', $csv ) );
		$this->assertSame( 'A\\B & "C"', html_entity_decode( $this->find( 'A\\B & "C"' )->post_title ) );
		$this->assertCount( 1, get_posts( array( 'post_type' => PostTypes::VENUE ) ), 'The venue is found again.' );
	}

	public function test_same_file_again_changes_nothing_then_updates_untouched_events(): void {
		$csv = "ID,Title,Start date,Start time,End time,Cost\n1,Yoga,2027-03-01,10:00,11:00,5\n2,Judo,2027-03-02,10:00,11:00,5\n";
		$this->import( $csv );
		$yoga = $this->find( 'Yoga' );
		$judo = $this->find( 'Judo' );
		$this->assertSame( array( 'unchanged' => 2 ), $this->import( $csv )['run']['counts'] );

		$this->edit( $judo->ID, array( 'post_title' => 'My judo' ) );
		$result = $this->import( str_replace( array( '03-01', '03-02', ',5' ), array( '03-08', '03-09', ',7' ), $csv ) );
		$this->assertSame(
			array(
				'update' => 1,
				'kept'   => 1,
			),
			$result['run']['counts']
		);
		$this->assertSame( '2027-03-08 10:00:00', get_post_meta( $yoga->ID, '_datelark_start', true ) );
		$this->assertSame( '7', get_post_meta( $yoga->ID, '_datelark_cost', true ) );
		$this->assertSame( 'My judo', get_the_title( $judo->ID ) );
		$this->assertSame( '2027-03-02 10:00:00', get_post_meta( $judo->ID, '_datelark_start', true ) );
		$this->assertSame( 2, (int) wp_count_posts( PostTypes::EVENT )->publish );
	}

	public function test_columns_missing_from_a_later_file_are_left_alone(): void {
		$this->import( "ID,Title,Start date,Description,Featured,Repeat rule,Venue\n1,Yoga,2027-03-01,Text,yes,FREQ=DAILY;COUNT=3,Hall\n" );
		$this->import( "ID,Title,Start date\n1,Yoga for all,2027-03-01\n" );
		$event = $this->find( 'Yoga for all' );
		$this->assertSame( 'Text', $event->post_content );
		$this->assertTrue( (bool) get_post_meta( $event->ID, '_datelark_featured', true ) );
		$this->assertSame( 'FREQ=DAILY;COUNT=3', get_post_meta( $event->ID, '_datelark_rrule', true ) );
		$this->assertGreaterThan( 0, (int) get_post_meta( $event->ID, '_datelark_venue_id', true ) );

		// An empty cell in a column that is there does empty the field.
		$this->import( "ID,Title,Start date,Featured\n1,Yoga for all,2027-03-01,\n" );
		$this->assertFalse( (bool) get_post_meta( $event->ID, '_datelark_featured', true ) );
	}

	public function test_an_event_keeps_its_status_unless_it_became_private(): void {
		$csv = "Title,Start date,Cost,Private\nTalk,2027-03-01,%s,%s\n";
		$this->import( sprintf( $csv, '1', '' ), array( 'publish' => false ) );
		$this->assertSame( 'draft', $this->find( 'Talk' )->post_status );
		$this->import( sprintf( $csv, '2', '' ) );
		$this->assertSame( 'draft', $this->find( 'Talk' )->post_status );

		$this->import( str_replace( 'Talk', 'Show', sprintf( $csv, '1', '' ) ) );
		$this->import( str_replace( 'Talk', 'Show', sprintf( $csv, '1', 'yes' ) ) );
		$this->assertSame( 'draft', $this->find( 'Show' )->post_status );
	}

	public function test_two_rows_with_one_identity(): void {
		$checked = $this->check( "ID,Title,Start date\n1,A,2027-03-01\n1,B,2027-03-02\n,C,2027-03-03\n,c,2027-03-03\n" );
		$this->assertSame( array( 'A', 'C' ), array_column( $checked['items'], 'title' ) );
		$this->assertStringContainsString( 'Row 2', $checked['refused'][0]['reason'] );
		$this->assertStringContainsString( 'Row 4', $checked['refused'][1]['reason'] );
	}

	public function test_batches_resume_and_a_repeated_one_does_nothing(): void {
		$csv = "Title,Start date\n";
		for ( $i = 1; $i <= 120; $i++ ) {
			$csv .= "Event $i,2027-03-01\n";
		}
		$job   = $this->check( $csv )['job'];
		$first = FileImport::batch( $this->owner, $job['id'], 0 );
		$this->assertCount( 50, $first['items'] );

		$again = FileImport::batch( $this->owner, $job['id'], 0 );
		$this->assertSame( array(), $again['items'] );
		$this->assertSame( 50, (int) wp_count_posts( PostTypes::EVENT )->publish );

		// A new page load finds the job and goes on.
		$open = FileImport::public_job( $this->owner );
		$this->assertSame( 'importing', $open['step'] );
		$this->assertSame( 1, $open['next'] );
		FileImport::batch( $this->owner, $open['id'], 1 );
		$last = FileImport::batch( $this->owner, $open['id'], 2 );
		$this->assertNull( $last['job'] );
		$this->assertSame( 'done', $last['run']['status'] );
		$this->assertSame( array( 'create' => 120 ), $last['run']['counts'] );
		$this->assertCount( 1, FileImport::public_runs() );
		$this->assertSame( 120, (int) wp_count_posts( PostTypes::EVENT )->publish );
		$this->assertSame( array(), $this->stored() );
	}

	/**
	 * Names of the options that hold uploaded files.
	 *
	 * @return string[]
	 */
	private function stored(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test.
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'datelark\\_file\\_tmp\\_%' OR option_name LIKE 'datelark\\_file\\_job\\_%'" );
	}

	public function test_undo_removes_one_import_and_keeps_what_was_there(): void {
		$venue = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::VENUE,
				'post_title' => 'Town Hall',
			)
		);
		update_post_meta( $venue, '_datelark_city', 'Leeds' );
		$term  = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'name'     => 'Music',
			)
		);
		$first = $this->import( "Title,Start date,Venue,Venue city,Categories,Organizers\nA,2027-03-01,town hall,York,\"music, New\",Ann\nB,2027-03-02,Barn,,,\n" );
		$this->assertSame( 'Leeds', get_post_meta( $venue, '_datelark_city', true ) );
		$this->assertSame( $venue, (int) get_post_meta( $this->find( 'A' )->ID, '_datelark_venue_id', true ) );
		$second = $this->import( "Title,Start date,Venue\nC,2027-03-03,Barn\n" );

		$run = $this->undo( $first['run']['id'] );
		$this->assertSame( 'undone', $run['status'] );
		$this->assertNull( $this->find( 'A' ) );
		$this->assertNull( $this->find( 'B' ) );
		$this->assertNotNull( $this->find( 'C' ) );
		$this->assertNotNull( get_post( $venue ) );
		$this->assertNotNull( $this->find( 'Barn', PostTypes::VENUE ), 'Still used by the second import.' );
		$this->assertNull( $this->find( 'Ann', PostTypes::ORGANIZER ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $term ) );
		$this->assertFalse( get_term_by( 'name', 'New', PostTypes::CATEGORY ) );

		$this->undo( $second['run']['id'] );
		$this->assertNull( $this->find( 'C' ) );
		// Free to go now that nothing uses it.
		$this->undo( $first['run']['id'] );
		$this->assertNull( $this->find( 'Barn', PostTypes::VENUE ) );
	}

	public function test_an_event_belongs_to_the_import_that_created_it(): void {
		$csv    = "ID,Title,Start date,Cost\n1,A,2027-03-01,%s\n%s";
		$first  = $this->import( sprintf( $csv, '1', '' ) );
		$second = $this->import( sprintf( $csv, '2', "2,B,2027-03-02,2\n" ) );
		$this->assertSame(
			array(
				'update' => 1,
				'create' => 1,
			),
			$second['run']['counts']
		);

		$this->undo( $second['run']['id'] );
		$this->assertNull( $this->find( 'B' ) );
		$this->assertSame( '2', get_post_meta( $this->find( 'A' )->ID, '_datelark_cost', true ), 'It stays, as the second file left it.' );
		$this->undo( $first['run']['id'] );
		$this->assertNull( $this->find( 'A' ) );
	}

	public function test_undo_keeps_edited_and_commented_events_unless_asked(): void {
		$run = $this->import( "Title,Start date\nA,2027-03-01\nB,2027-03-02\nC,2027-03-03\n" )['run'];
		$this->edit( $this->find( 'A' )->ID, array( 'post_content' => 'Mine' ) );
		self::factory()->comment->create( array( 'comment_post_ID' => $this->find( 'B' )->ID ) );

		$undone = $this->undo( $run['id'] );
		$this->assertSame( array( 'edited', 'new_comments' ), array_column( $undone['undo']['kept'], 'reason' ) );
		$this->assertNull( $this->find( 'C' ) );
		$this->undo( $run['id'], true );
		$this->assertNull( $this->find( 'A' ) );
		$this->assertNull( $this->find( 'B' ) );
	}

	public function test_undo_never_touches_the_other_importer(): void {
		$run = $this->import( "Title,Start date\nFrom file,2027-03-01\n" )['run'];
		$tec = self::factory()->post->create(
			array(
				'post_type'  => PostTypes::EVENT,
				'post_title' => 'From old plugin',
				'meta_input' => array(
					ImportCopies::SOURCE_META => 'tec:event:7',
					// Even with the same run, the mark decides.
					ImportCopies::RUN_META    => $run['id'],
				),
			)
		);
		$this->assertSame( 1, ImportCopies::count( 'tec:' ) );
		$this->assertSame( 1, ImportCopies::count( FileImport::PREFIX ) );
		$this->undo( $run['id'] );
		$this->assertNotNull( get_post( $tec ) );

		$this->import( "Title,Start date\nFrom file,2027-03-01\n" );
		$state           = \Datelark\Importer::state();
		$state['status'] = 'done';
		update_option( \Datelark\Importer::STATE_OPTION, $state );
		do {
			$state = \Datelark\Importer::undo();
		} while ( 'undoing' === $state['status'] );
		$this->assertNull( get_post( $tec ) );
		$this->assertNotNull( $this->find( 'From file' ) );
	}

	public function test_undo_of_an_unfinished_import_stops_it(): void {
		$csv = "Title,Start date\n";
		for ( $i = 1; $i <= 60; $i++ ) {
			$csv .= "Event $i,2027-03-01\n";
		}
		$job   = $this->check( $csv )['job'];
		$batch = FileImport::batch( $this->owner, $job['id'], 0 );
		$this->undo( $batch['run']['id'] );
		$this->assertNull( FileImport::public_job( $this->owner ) );
		$this->assertSame( 0, (int) wp_count_posts( PostTypes::EVENT )->publish );
	}

	public function test_files_go_after_a_day_and_on_deactivation(): void {
		$this->check( "Title,Start date\nA,2027-03-01\n" );
		$this->assertNotEmpty( $this->stored() );
		FileImport::clean_up();
		$this->assertNotEmpty( $this->stored(), 'A new file stays.' );

		$name           = FileImport::JOB_PREFIX . $this->owner;
		$job            = get_option( $name );
		$job['touched'] = time() - DAY_IN_SECONDS - 1;
		update_option( $name, $job );
		update_option( FileImport::TEMP_PREFIX . 'lost_rows_0', '[]' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the plugin's own hook.
		do_action( Occurrences::CRON_HOOK );
		$this->assertSame( array(), $this->stored() );

		$this->check( "Title,Start date\nA,2027-03-01\n" );
		Installer::deactivate();
		$this->assertSame( array(), $this->stored() );
		PostTypes::register();
	}

	public function test_stored_rows_are_not_autoloaded(): void {
		$this->check( "Title,Start date\nA,2027-03-01\n" );
		$this->assertSame( array(), array_intersect( $this->stored(), array_keys( wp_load_alloptions( true ) ) ) );
	}

	public function test_filter_and_action(): void {
		$change = static function ( $event, $context ) {
			if ( 'Drop' === $event['title'] ) {
				return null;
			}
			$event['cost'] = $context['format'] . $context['row'];
			return $event;
		};
		$fired  = array();
		$listen = static function ( $id, $event, $action, $run ) use ( &$fired ) {
			$fired[] = array( $event['title'], $action, '' !== $run, get_post_type( $id ) );
		};
		add_filter( 'datelark_file_import_event', $change, 10, 2 );
		add_action( 'datelark_file_imported_event', $listen, 10, 4 );
		$old = did_action( 'datelark_imported_event' );
		$csv = "Title,Start date\nKeep,2027-03-01\nDrop,2027-03-02\n";
		$this->assertCount( 1, $this->check( $csv )['refused'] );
		$this->import( $csv );
		$this->assertSame( 'csv2', get_post_meta( $this->find( 'Keep' )->ID, '_datelark_cost', true ) );
		$this->assertSame( array( array( 'Keep', 'create', true, PostTypes::EVENT ) ), $fired );
		$this->assertSame( $old, did_action( 'datelark_imported_event' ), 'That one is for The Events Calendar only.' );
	}

	public function test_same_venue_name_with_another_address_is_pointed_out(): void {
		$items = $this->check( "Title,Start date,Venue,Venue city\nA,2027-03-01,Hall,Leeds\nB,2027-03-02,Hall,York\nC,2027-03-03,Hall,\n" )['items'];
		$this->assertSame( array(), array_values( array_filter( $items[0]['notes'], static fn( $n ) => str_contains( $n, 'Hall' ) ) ) );
		$this->assertStringContainsString( 'Hall', implode( ' ', $items[1]['notes'] ) );
		$this->assertStringNotContainsString( 'Hall', implode( ' ', $items[2]['notes'] ) );
	}

	/**
	 * Sends a request to a file import route.
	 *
	 * @param string               $path   Path after /import/file.
	 * @param array<string, mixed> $params Body.
	 */
	private function post( string $path, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/datelark/v1/import/file' . $path );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	public function test_routes_need_the_import_capability(): void {
		$paths = array(
			''        => array(),
			'/check'  => array(
				'job'   => 'x',
				'chunk' => 0,
			),
			'/batch'  => array(
				'job'   => 'x',
				'chunk' => 0,
			),
			'/cancel' => array(),
			'/undo'   => array( 'run' => 'x' ),
		);
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'editor' ) ) ) as $user ) {
			wp_set_current_user( $user );
			foreach ( $paths as $path => $params ) {
				$this->assertContains( $this->post( $path, $params )->get_status(), array( 401, 403 ), $path );
			}
			$this->assertContains( rest_do_request( '/datelark/v1/import/file' )->get_status(), array( 401, 403 ) );
		}
	}

	public function test_upload_refuses_a_path_that_php_did_not_receive(): void {
		$request = new \WP_REST_Request( 'POST', '/datelark/v1/import/file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'events.csv',
					'tmp_name' => ABSPATH . 'wp-config.php',
					'error'    => UPLOAD_ERR_OK,
				),
			)
		);
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
		$this->assertSame( 400, $this->post( '' )->get_status() );
	}

	public function test_importer_without_publish_right_gets_drafts(): void {
		$user = self::factory()->user->create( array( 'role' => 'contributor' ) );
		get_user_by( 'id', $user )->add_cap( 'import' );
		wp_set_current_user( $user );
		$this->owner = (string) $user;
		$job         = FileImport::upload( "Title,Start date\nA,2027-03-01\n", 'e.csv', $this->owner );
		$checked     = $this->post(
			'/check',
			array(
				'job'     => $job['id'],
				'chunk'   => 0,
				'publish' => true,
				'map'     => array(
					'title'      => 0,
					'start_date' => 1,
				),
			)
		)->get_data();
		$this->assertFalse( $checked['job']['publish'] );
		$this->post(
			'/batch',
			array(
				'job'   => $job['id'],
				'chunk' => 0,
			)
		);
		$this->assertSame( 'draft', $this->find( 'A' )->post_status );
	}

	public function test_importer_cannot_change_or_undo_events_of_others(): void {
		$csv = "ID,Title,Start date\n1,A,2027-03-01\n";
		$run = $this->import( $csv )['run'];

		$user = self::factory()->user->create( array( 'role' => 'contributor' ) );
		get_user_by( 'id', $user )->add_cap( 'import' );
		wp_set_current_user( $user );
		$this->owner = (string) $user;
		$items       = $this->import( str_replace( ',A,', ',Taken over,', $csv ) )['items'];
		$this->assertSame( 'denied', $items[0]['action'] );
		$this->assertNotNull( $this->find( 'A' ) );
		$this->assertSame( 403, $this->post( '/undo', array( 'run' => $run['id'] ) )->get_status() );
		$this->assertNotNull( $this->find( 'A' ) );
	}

	public function test_venue_of_a_draft_is_published_with_its_event(): void {
		$run   = $this->import( "Title,Start date,Venue,Organizers\nA,2027-03-01,Hall,Ann\nB,2027-03-02,Barn,Bob\n", array( 'publish' => false ) )['run'];
		$venue = $this->find( 'Hall', PostTypes::VENUE );
		$this->assertSame( 'draft', $venue->post_status );
		wp_publish_post( $this->find( 'A' )->ID );
		$this->assertSame( 'publish', get_post_status( $venue->ID ) );
		$this->assertSame( 'publish', $this->find( 'Ann', PostTypes::ORGANIZER )->post_status );
		$this->assertSame( 'draft', $this->find( 'Barn', PostTypes::VENUE )->post_status );

		$this->undo( $run['id'], true );
		$this->assertNull( $this->find( 'Hall', PostTypes::VENUE ), 'Publishing it was not an edit.' );
	}

	public function test_venue_of_a_draft_is_published_for_a_later_public_row(): void {
		$this->import( "Title,Start date,Venue,Private\nA,2027-03-01,Hall,yes\nB,2027-03-02,Hall,\n" );
		$this->assertSame( 'publish', $this->find( 'Hall', PostTypes::VENUE )->post_status );
	}

	public function test_batch_that_was_cut_off_counts_its_events_as_added(): void {
		$csv = "Title,Start date,Cost\nA,2027-03-01,1\nB,2027-03-02,1\n";
		$job = $this->check( $csv )['job'];
		$die = static function ( $id, $event ) {
			if ( 'A' === $event['title'] ) {
				throw new \RuntimeException( 'cut off' );
			}
		};
		add_action( 'datelark_file_imported_event', $die, 10, 2 );
		try {
			FileImport::batch( $this->owner, $job['id'], 0 );
			$this->fail( 'The batch should have stopped.' );
		} catch ( \RuntimeException $e ) {
			remove_action( 'datelark_file_imported_event', $die );
		}
		$last = FileImport::batch( $this->owner, $job['id'], 0 );
		$this->assertSame( array( 'create' => 2 ), $last['run']['counts'] );
		$this->assertSame( 2, (int) wp_count_posts( PostTypes::EVENT )->publish );
	}

	public function test_one_person_cannot_use_the_file_of_another(): void {
		$job = $this->check( "Title,Start date\nA,2027-03-01\n" )['job'];
		$this->assertWPError( FileImport::batch( '999', $job['id'], 0 ) );
		$this->assertNull( FileImport::public_job( '999' ) );
	}

	public function test_missing_required_column(): void {
		$job = FileImport::upload( "Foo,Bar\nA,2027-03-01\n", 'e.csv', $this->owner );
		$this->assertWPError( FileImport::check( $this->owner, $job['id'], 0 ) );
		$result = FileImport::check(
			$this->owner,
			$job['id'],
			0,
			array(
				'map' => array(
					'title'      => 0,
					'start_date' => 1,
				),
			)
		);
		$this->assertCount( 1, $result['items'] );
	}
}
