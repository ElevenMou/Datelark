<?php
/**
 * Import, rerun and undo tests on the 300-event sample and on odd cases.
 *
 * The old plugin is never loaded: its rows sit in the database as it left
 * them, which is also what a site looks like once it is deactivated.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Importer;
use Datelark\Installer;
use Datelark\Occurrences;
use Datelark\PostTypes;
use Datelark\Recurrence;
use Datelark\Series;
use Datelark\TecSeo;
use Datelark\TecSource;
use Datelark\Tests\Support\TecData;

/**
 * Checks Importer and TecSource against the database.
 */
class ImporterTest extends TestCase {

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
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Runs a full import.
	 *
	 * @return array<string, mixed> Run log.
	 */
	private function import(): array {
		$state = Importer::batch( true );
		$this->assertIsArray( $state );
		$guard = 0;
		while ( 'running' === $state['status'] && ++$guard < 1000 ) {
			$state = Importer::batch();
			$this->assertIsArray( $state );
		}
		$this->assertSame( 'done', $state['status'] );
		return $state;
	}

	/**
	 * Runs a full undo.
	 *
	 * @param bool $also_edited Also remove edited copies.
	 * @return array<string, mixed> Run log.
	 */
	private function undo( bool $also_edited = false ): array {
		$guard = 0;
		do {
			$state = Importer::undo( $also_edited );
			$this->assertIsArray( $state );
		} while ( 'undoing' === $state['status'] && ++$guard < 1000 );
		$this->assertSame( 'undone', $state['status'] );
		return $state;
	}

	/**
	 * Runs a full dry run.
	 *
	 * @return array<int, array<string, mixed>> Items.
	 */
	private function preview(): array {
		$items  = array();
		$cursor = array();
		do {
			$result = Importer::preview( $cursor );
			$items  = array_merge( $items, $result['items'] );
			$cursor = $result['cursor'];
		} while ( ! $result['done'] );
		return $items;
	}

	/**
	 * Counts of Datelark posts, terms and occurrence rows.
	 *
	 * @return array<string, int>
	 */
	private function totals(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		return array(
			'posts'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('datelark_event', 'datelark_venue', 'datelark_organizer', 'revision')" ),
			'terms'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'datelark_event_cat'" ),
			// Rows of events that exist: the shared test database may hold rows from other runs.
			'occurrences' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i o INNER JOIN %i p ON p.ID = o.event_id', Installer::occurrences_table(), $wpdb->posts ) ),
			'comments'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments}" ),
		);
		// phpcs:enable
	}

	/**
	 * Occurrence rows of one event.
	 *
	 * @param int $event_id Event.
	 */
	private function rows( int $event_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', Installer::occurrences_table(), $event_id ) );
	}

	/**
	 * The copy of an old item.
	 *
	 * @param string $type   event, venue or organizer.
	 * @param int    $old_id Old ID.
	 */
	private function copy_of( string $type, int $old_id ): int {
		return Importer::post_copy( 'tec:' . $type . ':' . $old_id );
	}

	/**
	 * Makes a post look edited after the import, as the block editor would.
	 *
	 * @param int $post_id Copy.
	 */
	private function edit( int $post_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_title'        => 'Edited by hand',
				'post_modified_gmt' => '2030-01-01 00:00:00',
			),
			array( 'ID' => $post_id )
		);
		clean_post_cache( $post_id );
	}

	public function test_scan_counts_the_sample(): void {
		$loaded = TecData::load_sample();
		$counts = TecSource::counts();
		$this->assertSame( 300, $loaded['events'] );
		$this->assertSame( 300, $counts['events'] );
		$this->assertSame( 300, $counts['upcoming'] + $counts['past'] );
		$this->assertGreaterThan( 0, $counts['upcoming'] );
		$this->assertGreaterThan( 0, $counts['past'] );
		$this->assertSame( 20, $counts['venues'] );
		$this->assertSame( 10, $counts['organizers'] );
		$this->assertSame( count( $loaded['categories'] ), $counts['categories'] );
		$this->assertSame( 0, $counts['series'] );
		$this->assertSame( 0, $counts['tickets'] );
	}

	public function test_dry_run_writes_nothing(): void {
		TecData::load_sample();
		$before = $this->totals();
		$print  = TecData::fingerprint();

		$items = $this->preview();

		$this->assertSame( $before, $this->totals() );
		$this->assertSame( $print, TecData::fingerprint() );
		$this->assertFalse( get_option( Importer::STATE_OPTION ) );
		$this->assertCount( 300, wp_list_filter( $items, array( 'type' => 'event' ) ) );
		$this->assertSame( array( 'create' ), array_values( array_unique( wp_list_pluck( $items, 'action' ) ) ) );
	}

	public function test_sample_import_three_runs_same_totals_and_old_data_untouched(): void {
		TecData::load_sample();
		$print  = TecData::fingerprint();
		$before = $this->totals();

		$first = $this->import();
		$after = $this->totals();
		$this->assertSame( $before['posts'] + 330, $after['posts'] );
		$this->assertSame( $before['occurrences'] + 300, $after['occurrences'] );
		$this->assertSame( 300, $first['counts']['event']['create'] );
		$this->assertSame( $print, TecData::fingerprint() );

		$second = $this->import();
		$this->assertSame( $after, $this->totals() );
		$this->assertSame( 300, $second['counts']['event']['unchanged'] );

		$this->import();
		$this->assertSame( $after, $this->totals() );
		$this->assertSame( $print, TecData::fingerprint() );

		// And a dry run after the import sees every copy.
		$this->assertSame( array( 'unchanged' ), array_values( array_unique( wp_list_pluck( $this->preview(), 'action' ) ) ) );

		$this->undo();
		$this->assertSame( $before, $this->totals() );
		$this->assertSame( $print, TecData::fingerprint() );
	}

	public function test_imported_event_action_fires_for_each_written_event(): void {
		$loaded = TecData::load_sample();
		$calls  = array();
		add_action(
			'datelark_imported_event',
			static function ( $new_id, $old_id, $action ) use ( &$calls ) {
				$calls[] = array( $new_id, $old_id, $action );
			},
			10,
			3
		);

		$this->import();
		$this->assertCount( 300, $calls, 'Events only, not venues or organizers.' );
		$this->assertSame( array( 'create' ), array_values( array_unique( array_column( $calls, 2 ) ) ) );
		$old = 35 + $loaded['offset'];
		$this->assertContains( array( $this->copy_of( 'event', $old ), $old, 'create' ), $calls );
		$this->assertSame( PostTypes::EVENT, get_post_type( $calls[0][0] ) );

		// Meta added from the action is not an edit, and unchanged events do not fire again.
		update_post_meta( $calls[0][0], '_my_addon_field', 'x' );
		$this->assertFalse( Importer::is_edited( $calls[0][0] ) );
		$calls = array();
		$this->import();
		$this->assertSame( array(), $calls );
	}

	public function test_copied_sample_event_has_its_links(): void {
		$loaded = TecData::load_sample();
		$this->import();

		// Sample event 002 is an all-day event; its venue and organizer were copied first.
		$old  = 35 + $loaded['offset'];
		$copy = $this->copy_of( 'event', $old );
		$meta = TecSource::meta( array( $old ) )[ $old ];
		$this->assertSame( 'sample-event-002-all-day', get_post_field( 'post_name', $copy ) );
		$this->assertSame( $this->copy_of( 'venue', (int) $meta['_EventVenueID'][0] ), (int) get_post_meta( $copy, '_datelark_venue_id', true ) );
		$this->assertSame( array( $this->copy_of( 'organizer', (int) $meta['_EventOrganizerID'][0] ) ), get_post_meta( $copy, '_datelark_organizer_ids', true ) );
		$this->assertTrue( (bool) get_post_meta( $copy, '_datelark_all_day', true ) );
		$this->assertNotEmpty( wp_get_object_terms( $copy, PostTypes::CATEGORY ) );
		$this->assertNotEmpty( wp_get_object_terms( $copy, 'post_tag' ) );
		$this->assertSame( 'tec:event:' . $old, get_post_meta( $copy, Importer::SOURCE_META, true ) );
	}

	public function test_drafts_keep_their_status(): void {
		TecData::load_sample();
		$this->import();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$drafts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'tribe_events' AND post_status = 'draft'" );
		$this->assertGreaterThan( 0, $drafts );
		$this->assertCount( $drafts, get_posts( array( 'post_type' => PostTypes::EVENT, 'post_status' => 'draft', 'posts_per_page' => -1, 'fields' => 'ids' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_casablanca_and_new_york_rows_are_in_utc(): void {
		$casa = TecData::add_event(
			array(),
			array(
				'_EventStartDate' => '2027-06-14 19:00:00',
				'_EventEndDate'   => '2027-06-14 21:00:00',
				'_EventTimezone'  => 'Africa/Casablanca',
			)
		);
		$ny   = TecData::add_event(
			array(),
			array(
				'_EventStartDate' => '2027-07-04 20:00:00',
				'_EventEndDate'   => '2027-07-04 22:00:00',
				'_EventTimezone'  => 'America/New_York',
			)
		);
		$this->import();

		$casa_row = Occurrences::next_or_last( $this->copy_of( 'event', $casa ) );
		$ny_row   = Occurrences::next_or_last( $this->copy_of( 'event', $ny ) );
		// Morocco's offset has changed more than once, so it comes from the
		// time zone database; New York is on daylight time (UTC-4) in July.
		$casa_utc = ( new \DateTimeImmutable( '2027-06-14 19:00:00', new \DateTimeZone( 'Africa/Casablanca' ) ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$this->assertSame( 'Africa/Casablanca', get_post_meta( $this->copy_of( 'event', $casa ), '_datelark_timezone', true ) );
		$this->assertSame( $casa_utc, $casa_row->start_utc );
		$this->assertSame( '2027-06-14 19:00:00', $casa_row->start_local );
		$this->assertSame( '2027-07-05 00:00:00', $ny_row->start_utc );
		$this->assertSame( '2027-07-04 20:00:00', $ny_row->start_local );
	}

	public function test_version_6_series_becomes_one_event_with_every_date(): void {
		$old = TecData::add_event( array( 'post_name' => 'yoga-class' ) );
		TecData::add_occurrences(
			$old,
			array(
				array( '2027-03-01 18:00:00', '2027-03-01 19:00:00' ),
				array( '2027-03-08 18:00:00', '2027-03-08 19:00:00' ),
				array( '2027-03-15 18:00:00', '2027-03-15 19:30:00' ),
			),
			'UTC',
			"DTSTART:20270301T180000Z\nRRULE:FREQ=WEEKLY;COUNT=3"
		);
		$this->assertSame( 1, TecSource::counts()['series'] );

		$state = $this->import();
		$copy  = $this->copy_of( 'event', $old );
		$this->assertSame( '2027-03-01 18:00:00', get_post_meta( $copy, '_datelark_start', true ) );
		$this->assertSame( 'FREQ=WEEKLY;COUNT=3', get_post_meta( $copy, '_datelark_rrule', true ) );
		$this->assertSame( array(), get_post_meta( $copy, '_datelark_rdates', true ) );
		$this->assertCount( 3, Recurrence::expand( $copy ) );
		$this->assertSame( 3, $this->rows( $copy ) );
		$this->assertSame( array( 'lengths' ), wp_list_pluck( $state['items'][0]['warnings'], 'code' ) );
	}

	public function test_open_ended_series_that_keeps_only_its_dates_gets_a_note(): void {
		$old = TecData::add_event();
		TecData::add_occurrences(
			$old,
			array(
				array( '2027-03-01 18:00:00', '2027-03-01 19:00:00' ),
				array( '2027-03-11 18:00:00', '2027-03-11 19:00:00' ),
			),
			'UTC',
			"DTSTART:20270301T180000Z\nRRULE:FREQ=WEEKLY"
		);
		$state = $this->import();
		$this->assertSame( 'mismatch', $state['items'][0]['repeat']['code'] );
		$this->assertContains( 'open_series', wp_list_pluck( $state['items'][0]['warnings'], 'code' ) );
	}

	/**
	 * Adds an old weekly series: Mondays at 18:00 from 1 March 2027.
	 *
	 * @param string                $rule  Rule after "RRULE:", or '' for none.
	 * @param array<string, string> $meta  More meta.
	 * @param int                   $count Stored dates.
	 */
	private function weekly( string $rule = 'FREQ=WEEKLY', array $meta = array(), int $count = 10 ): int {
		$old   = TecData::add_event( array( 'post_name' => 'yoga-class' ), $meta );
		$dates = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$day     = gmdate( 'Y-m-d', strtotime( "2027-03-01 +{$i} weeks UTC" ) );
			$dates[] = array( $day . ' 18:00:00', $day . ' 19:00:00' );
		}
		TecData::add_occurrences( $old, $dates, 'UTC', '' !== $rule ? "DTSTART:20270301T180000Z\nRRULE:{$rule}" : '' );
		return $old;
	}

	/**
	 * Turns a copy into what version 1.2 made of a series: a first date and extra dates.
	 *
	 * @param int $copy Copy's ID.
	 */
	private function make_like_1_2( int $copy ): void {
		$dates = array_column( array_slice( Recurrence::expand( $copy ), 1, 9 ), 'start_local' );
		delete_post_meta( $copy, '_datelark_rrule' );
		delete_post_meta( $copy, '_datelark_exdates' );
		update_post_meta( $copy, '_datelark_rdates', $dates );
		update_post_meta( $copy, Importer::HASH_META, 'from-1.2' );
		Occurrences::rebuild( $copy );
	}

	public function test_open_ended_rule_is_kept_and_has_no_warning(): void {
		$old = $this->weekly();
		$dry = $this->preview();
		$this->assertTrue( $dry[0]['repeat']['kept'] );

		$state = $this->import();
		$copy  = $this->copy_of( 'event', $old );
		$this->assertSame( 'FREQ=WEEKLY', get_post_meta( $copy, '_datelark_rrule', true ) );
		$this->assertGreaterThan( 90, $this->rows( $copy ) );
		$this->assertSame( array(), $state['items'][0]['warnings'] );
		$this->assertTrue( $state['items'][0]['repeat']['kept'] );
		$this->assertStringContainsString( 'no end', $state['items'][0]['repeat']['message'] );
		$this->assertSame( $state['items'][0]['repeat'], Importer::report()[0]['repeat'] );
	}

	public function test_series_with_no_rule_is_copied_as_before(): void {
		$old   = $this->weekly( '' );
		$state = $this->import();
		$copy  = $this->copy_of( 'event', $old );
		$this->assertFalse( metadata_exists( 'post', $copy, '_datelark_rrule' ) );
		$this->assertCount( 9, get_post_meta( $copy, '_datelark_rdates', true ) );
		$this->assertSame( 'no_rule', $state['items'][0]['repeat']['code'] );
	}

	public function test_rerun_upgrades_an_untouched_copy_from_1_2_to_a_rule(): void {
		$old = $this->weekly();
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		$this->make_like_1_2( $copy );
		$this->assertSame( 10, $this->rows( $copy ) );

		$state = $this->import();
		$this->assertSame( array( 'update' => 1 ), $state['counts']['event'] );
		$this->assertSame( $copy, $this->copy_of( 'event', $old ) );
		$this->assertSame( 'FREQ=WEEKLY', get_post_meta( $copy, '_datelark_rrule', true ) );
		$this->assertSame( array(), get_post_meta( $copy, '_datelark_rdates', true ) );
		$this->assertGreaterThan( 90, $this->rows( $copy ) );

		$this->assertSame( array( 'unchanged' => 1 ), $this->import()['counts']['event'] );
		$this->undo();
		$this->assertSame( 0, $this->copy_of( 'event', $old ) );
		$this->assertSame( 0, $this->rows( $copy ) );
	}

	public function test_rerun_keeps_an_edited_copy_from_1_2(): void {
		$old = $this->weekly();
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		$this->make_like_1_2( $copy );
		$this->edit( $copy );

		$state = $this->import();
		$this->assertSame( array( 'kept' => 1 ), $state['counts']['event'] );
		$this->assertNull( $state['items'][0]['repeat'] );
		$this->assertFalse( metadata_exists( 'post', $copy, '_datelark_rrule' ) );
		$this->assertCount( 9, get_post_meta( $copy, '_datelark_rdates', true ) );
	}

	public function test_dates_edited_in_datelark_survive_a_rerun(): void {
		global $wpdb;
		$old = $this->weekly();
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		$edit = Series::detach( $copy, '2027-03-15' );
		$this->assertIsInt( $edit );
		wp_update_post( array( 'ID' => $edit, 'post_title' => 'Yoga in the park', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// The old event changes, first in its text, then in its dates.
		foreach ( array( "UPDATE {$wpdb->posts} SET post_title = 'New name' WHERE ID = {$old}", "UPDATE {$wpdb->prefix}tec_events SET rset = '' WHERE post_id = {$old}" ) as $sql ) {
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB
			$this->assertSame( array( 'update' => 1 ), $this->import()['counts']['event'] );
			$this->assertSame( 'Yoga in the park', get_the_title( $edit ) );
			$this->assertNotContains( '2027-03-15 18:00:00', array_column( Recurrence::expand( $copy ), 'start_local' ) );
		}
		// The rule is gone from the old plugin, so it is gone from the copy.
		$this->assertFalse( metadata_exists( 'post', $copy, '_datelark_rrule' ) );
	}

	public function test_no_past_date_is_lost_when_a_rule_is_kept(): void {
		Clock::freeze( new \DateTimeImmutable( '2027-04-20 00:00:00', new \DateTimeZone( 'UTC' ) ) );
		$old = $this->weekly();
		$this->import();
		$rows = array_column( Recurrence::expand( $this->copy_of( 'event', $old ) ), 'start_local' );
		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertSame( gmdate( 'Y-m-d', strtotime( "2027-03-01 +{$i} weeks UTC" ) ) . ' 18:00:00', $rows[ $i ] );
		}
	}

	public function test_seo_texts_of_both_plugins_are_copied_as_written(): void {
		$title  = 'Fair %%sep%% %%sitename%% "C:\\new" é';
		$old    = TecData::add_event(
			array(),
			array(
				'_yoast_wpseo_title'               => $title,
				'_yoast_wpseo_metadesc'            => 'Come to the fair.',
				'_yoast_wpseo_opengraph-title'     => 'Fair on Facebook',
				'_yoast_wpseo_twitter-description' => 'Fair on X',
				'_yoast_wpseo_meta-robots-noindex' => '1',
				'_yoast_wpseo_canonical'           => 'https://example.com/old/',
				'_yoast_wpseo_linkdex'             => '70',
				'rank_math_title'                  => '%title% %sep% Fair',
				'rank_math_description'            => 'Fair text',
				'rank_math_facebook_title'         => 'Fair FB',
				'rank_math_twitter_use_facebook'   => 'off',
				'rank_math_robots'                 => serialize( array( 'noindex', 'nofollow' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				'rank_math_canonical_url'          => 'https://example.com/old/',
				'rank_math_seo_score'              => '80',
			)
		);
		$before = TecData::fingerprint();
		$dry    = $this->preview();
		$this->assertSame( array( 'yoast', 'rank_math' ), $dry[0]['seo'] );

		$state = $this->import();
		$copy  = $this->copy_of( 'event', $old );
		$meta  = array_map( static fn( $values ) => maybe_unserialize( $values[0] ), get_post_meta( $copy ) );
		$this->assertSame( $title, $meta['_yoast_wpseo_title'] );
		$this->assertSame( 'Come to the fair.', $meta['_yoast_wpseo_metadesc'] );
		$this->assertSame( 'Fair on Facebook', $meta['_yoast_wpseo_opengraph-title'] );
		$this->assertSame( 'Fair on X', $meta['_yoast_wpseo_twitter-description'] );
		$this->assertSame( '1', $meta['_yoast_wpseo_meta-robots-noindex'] );
		$this->assertSame( '%title% %sep% Fair', $meta['rank_math_title'] );
		$this->assertSame( 'Fair text', $meta['rank_math_description'] );
		$this->assertSame( 'Fair FB', $meta['rank_math_facebook_title'] );
		$this->assertSame( 'off', $meta['rank_math_twitter_use_facebook'] );
		$this->assertSame( array( 'noindex' ), $meta['rank_math_robots'] );
		foreach ( array( '_yoast_wpseo_canonical', '_yoast_wpseo_linkdex', 'rank_math_canonical_url', 'rank_math_seo_score' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $meta );
		}
		$this->assertSame( array( 'yoast' => 1, 'rank_math' => 1 ), $state['seo'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( $before, TecData::fingerprint() );
		$this->assertSame( array( 'unchanged' => 1 ), $this->import()['counts']['event'] );
	}

	public function test_index_choices_that_are_not_noindex_are_left_out(): void {
		$old = TecData::add_event(
			array(),
			array(
				'_yoast_wpseo_meta-robots-noindex' => '2',
				'_yoast_wpseo_title'               => ' ',
				'rank_math_robots'                 => serialize( array( 'index' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			)
		);
		$this->assertSame( array(), $this->import()['seo'] );
		$copy = $this->copy_of( 'event', $old );
		foreach ( array( '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_title', 'rank_math_robots', TecSeo::META ) as $key ) {
			$this->assertFalse( metadata_exists( 'post', $copy, $key ) );
		}
	}

	public function test_seo_placeholders_of_the_old_plugin_are_reported(): void {
		TecData::add_event(
			array(),
			array(
				'_yoast_wpseo_title' => '%%title%% %%ct_tribe_events_cat%% %%cf__EventStartDate%% %%cf_price%%',
				'rank_math_title'    => '%title% %customterm(tribe_events_cat)% %customfield(price)%',
			)
		);
		$warning = $this->import()['items'][0]['warnings'][0];
		$this->assertSame( 'seo_placeholder', $warning['code'] );
		$this->assertStringContainsString( '%%ct_tribe_events_cat%%, %%cf__EventStartDate%%, %customterm(tribe_events_cat)%.', $warning['message'] );
	}

	public function test_a_changed_seo_text_updates_an_untouched_copy(): void {
		$old = TecData::add_event(
			array(),
			array(
				'_yoast_wpseo_title'    => 'First',
				'_yoast_wpseo_metadesc' => 'Text',
			)
		);
		$this->import();
		$copy = $this->copy_of( 'event', $old );

		update_post_meta( $old, '_yoast_wpseo_title', 'Second' );
		delete_post_meta( $old, '_yoast_wpseo_metadesc' );
		$state = $this->import();
		$this->assertSame( array( 'update' => 1 ), $state['counts']['event'] );
		$this->assertSame( array( 'yoast' => 1 ), $state['seo'] );
		$this->assertSame( 'Second', get_post_meta( $copy, '_yoast_wpseo_title', true ) );
		$this->assertFalse( metadata_exists( 'post', $copy, '_yoast_wpseo_metadesc' ) );
	}

	public function test_seo_texts_changed_in_a_bulk_editor_are_kept(): void {
		$old = TecData::add_event( array(), array( '_yoast_wpseo_title' => 'First', '_yoast_wpseo_metadesc' => 'Text' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		// The SEO plugin's bulk editor does not touch the modified date.
		update_post_meta( $copy, '_yoast_wpseo_title', 'Mine' );
		update_post_meta( $copy, 'rank_math_title', 'Mine too' );

		foreach ( array( 'Second', 'Third' ) as $index => $title ) {
			update_post_meta( $old, '_yoast_wpseo_title', $title );
			update_post_meta( $old, '_yoast_wpseo_metadesc', "Text {$index}" );
			update_post_meta( $old, 'rank_math_title', $title );
			$this->assertSame( array( 'update' => 1 ), $this->import()['counts']['event'] );
			$this->assertSame( 'Mine', get_post_meta( $copy, '_yoast_wpseo_title', true ) );
			$this->assertSame( 'Mine too', get_post_meta( $copy, 'rank_math_title', true ) );
			$this->assertSame( "Text {$index}", get_post_meta( $copy, '_yoast_wpseo_metadesc', true ) );
		}
	}

	public function test_a_copy_from_1_2_gets_its_seo_texts_on_a_rerun(): void {
		$old = TecData::add_event();
		$this->import();
		TecData::add_meta( $old, array( '_yoast_wpseo_title' => 'Fair' ) );
		wp_cache_flush();
		$this->assertSame( array( 'update' => 1 ), $this->import()['counts']['event'] );
		$this->assertSame( 'Fair', get_post_meta( $this->copy_of( 'event', $old ), '_yoast_wpseo_title', true ) );
	}

	public function test_old_style_series_from_child_events(): void {
		$parent = TecData::add_event( array( 'post_name' => 'book-club' ), array( '_EventStartDate' => '2027-02-01 18:00:00', '_EventEndDate' => '2027-02-01 20:00:00', '_EventStartDateUTC' => '2027-02-01 18:00:00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		foreach ( array( '2027-02-08', '2027-02-15' ) as $index => $day ) {
			TecData::add_event(
				array(
					'post_parent' => $parent,
					'post_name'   => 'book-club-' . ( $index + 2 ),
				),
				array(
					'_EventStartDate'    => $day . ' 18:00:00',
					'_EventEndDate'      => $day . ' 20:00:00',
					'_EventStartDateUTC' => $day . ' 18:00:00',
				)
			);
		}
		$this->assertSame( 1, TecSource::count_events() );
		$this->assertSame( array( $parent ), TecSource::series_ids() );

		$this->import();
		$this->assertSame( 1, count( get_posts( array( 'post_type' => PostTypes::EVENT, 'fields' => 'ids' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array( '2027-02-08 18:00:00', '2027-02-15 18:00:00' ), get_post_meta( $this->copy_of( 'event', $parent ), '_datelark_rdates', true ) );
	}

	public function test_series_of_1200_dates_keeps_1000(): void {
		$old   = TecData::add_event();
		$dates = array();
		$day   = new \DateTimeImmutable( '2026-06-01 09:00:00', new \DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 1200; $i++ ) {
			$start   = $day->modify( "+{$i} days" );
			$dates[] = array( $start->format( 'Y-m-d H:i:s' ), $start->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ) );
		}
		TecData::add_occurrences( $old, $dates );

		$state = $this->import();
		$this->assertSame( Recurrence::MAX_ROWS, $this->rows( $this->copy_of( 'event', $old ) ) );
		$this->assertContains( 'series_cut', wp_list_pluck( $state['items'][0]['warnings'], 'code' ) );
	}

	public function test_odd_cases_are_reported(): void {
		$venue = TecData::add_place( 'tribe_venue', 'Gone Hall' );
		wp_delete_post( $venue, true );
		$no_zone   = TecData::add_event( array(), array( '_EventTimezone' => null ) );
		$offset    = TecData::add_event( array(), array( '_EventTimezone' => 'UTC+1' ) );
		$deleted   = TecData::add_event( array(), array( '_EventVenueID' => $venue ) );
		$cancelled = TecData::add_event(
			array(),
			array(
				'_tribe_events_status'        => 'canceled',
				'_tribe_events_status_reason' => 'Storm',
			)
		);
		$postponed = TecData::add_event( array(), array( '_tribe_events_status' => 'postponed' ) );
		$blocks    = TecData::add_event( array( 'post_content' => "<!-- wp:tribe/event-datetime /-->\n<!-- wp:paragraph -->\n<p>Keep me</p>\n<!-- /wp:paragraph -->" ) );

		$state = $this->import();
		$codes = array();
		foreach ( $state['items'] as $item ) {
			$codes[ $item['old_id'] ] = wp_list_pluck( $item['warnings'], 'code' );
		}
		$this->assertContains( 'timezone', $codes[ $no_zone ] );
		$this->assertContains( 'timezone', $codes[ $offset ] );
		$this->assertContains( 'venue_missing', $codes[ $deleted ] );
		$this->assertArrayNotHasKey( $cancelled, $codes, 'Nothing to report: the reason has a field of its own.' );
		$this->assertSame( 'Storm', get_post_meta( $this->copy_of( 'event', $cancelled ), '_datelark_status_reason', true ) );
		$this->assertSame( 'cancelled', get_post_meta( $this->copy_of( 'event', $cancelled ), '_datelark_status', true ) );
		$this->assertSame( 'postponed', get_post_meta( $this->copy_of( 'event', $postponed ), '_datelark_status', true ) );
		$content = get_post_field( 'post_content', $this->copy_of( 'event', $blocks ) );
		$this->assertStringNotContainsString( 'tribe/event-datetime', $content );
		$this->assertStringContainsString( '<p>Keep me</p>', $content );
	}

	public function test_trashed_events_are_skipped(): void {
		TecData::add_event( array( 'post_status' => 'trash' ) );
		$kept = TecData::add_event();
		$this->import();
		$this->assertSame( 1, count( get_posts( array( 'post_type' => PostTypes::EVENT, 'fields' => 'ids', 'post_status' => 'any' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertGreaterThan( 0, $this->copy_of( 'event', $kept ) );
	}

	public function test_categories_keep_hierarchy_and_reuse_existing_slug(): void {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => PostTypes::CATEGORY,
				'name'     => 'Music',
				'slug'     => 'music',
			)
		);
		$music    = TecData::add_category( 'Music' );
		$jazz     = TecData::add_category( 'Jazz', $music );
		$old      = TecData::add_event();
		TecData::link_term( $old, 'tribe_events_cat', 'jazz' );

		$this->import();
		$jazz_copy = get_term_by( 'slug', 'jazz', PostTypes::CATEGORY );
		$this->assertSame( $existing, $jazz_copy->parent );
		$this->assertSame( array( $jazz_copy->term_id ), wp_get_object_terms( $this->copy_of( 'event', $old ), PostTypes::CATEGORY, array( 'fields' => 'ids' ) ) );
		$this->assertSame( 'tec:category:' . $jazz, get_term_meta( $jazz_copy->term_id, Importer::SOURCE_META, true ) );

		$this->undo();
		$this->assertInstanceOf( \WP_Term::class, get_term( $existing, PostTypes::CATEGORY ) );
		$this->assertSame( '', get_term_meta( $existing, Importer::LINKED_META, true ) );
		$this->assertFalse( get_term_by( 'slug', 'jazz', PostTypes::CATEGORY ) );
	}

	public function test_comments_are_copied_once(): void {
		$old = TecData::add_event();
		$c1  = self::factory()->comment->create(
			array(
				'comment_post_ID' => $old,
				'comment_content' => 'Great event',
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID' => $old,
				'comment_parent'  => $c1,
				'comment_content' => 'Agreed',
			)
		);
		$this->import();
		$this->import();
		$comments = get_comments(
			array(
				'post_id' => $this->copy_of( 'event', $old ),
				'orderby' => 'comment_ID',
				'order'   => 'ASC',
			)
		);
		$this->assertCount( 2, $comments );
		$this->assertSame( (int) $comments[0]->comment_ID, (int) $comments[1]->comment_parent );
	}

	public function test_rerun_keeps_edited_copies_updates_untouched_and_adds_new(): void {
		$edited    = TecData::add_event( array( 'post_title' => 'One' ) );
		$untouched = TecData::add_event( array( 'post_title' => 'Two' ) );
		$this->import();

		$this->edit( $this->copy_of( 'event', $edited ) );
		// The old plugin changes both events (this test writes the old rows itself).
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_title = CONCAT(post_title, ' (moved)') WHERE ID IN (%d, %d)", $edited, $untouched ) );
		$new = TecData::add_event( array( 'post_title' => 'Three' ) );

		$state   = $this->import();
		$actions = array();
		foreach ( $state['items'] as $item ) {
			$actions[ $item['old_id'] ] = $item['action'];
		}
		$this->assertSame( 'kept', $actions[ $edited ] );
		$this->assertSame( 'Edited by hand', get_the_title( $this->copy_of( 'event', $edited ) ) );
		$this->assertSame( 'Two (moved)', get_the_title( $this->copy_of( 'event', $untouched ) ) );
		$this->assertSame( 1, $state['counts']['event']['update'] );
		$this->assertSame( 1, $state['counts']['event']['create'] );
		$this->assertGreaterThan( 0, $this->copy_of( 'event', $new ) );
	}

	public function test_featured_flag_is_copied_and_follows_the_source(): void {
		$old = TecData::add_event( array( 'post_title' => 'Gala' ), array( '_tribe_featured' => '1' ) );
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		$this->assertTrue( \Datelark\Featured::is( $copy ) );

		delete_post_meta( $old, '_tribe_featured' );
		$this->import();
		$this->assertFalse( \Datelark\Featured::is( $copy ), 'Cleared at the source, cleared here.' );
	}

	public function test_reason_and_hidden_flag_follow_the_source_on_a_rerun(): void {
		$old  = TecData::add_event( array( 'post_title' => 'Gala' ) );
		$mine = TecData::add_event( array( 'post_title' => 'Mine' ) );
		$this->import();
		$copy   = $this->copy_of( 'event', $old );
		$edited = $this->copy_of( 'event', $mine );
		$this->edit( $edited );
		$this->assertFalse( metadata_exists( 'post', $copy, \Datelark\Hidden::META ) );
		$this->assertFalse( metadata_exists( 'post', $copy, '_datelark_status_reason' ) );

		foreach ( array( $old, $mine ) as $id ) {
			update_post_meta( $id, '_tribe_events_status', 'canceled' );
			update_post_meta( $id, '_tribe_events_status_reason', 'Storm' );
			update_post_meta( $id, '_EventHideFromUpcoming', 'yes' );
		}
		$before = array( get_post_meta( $old ), get_post_meta( $mine ) );
		$this->import();
		$this->assertTrue( \Datelark\Hidden::is( $copy ) );
		$this->assertSame( 'Storm', get_post_meta( $copy, '_datelark_status_reason', true ) );
		$this->assertFalse( \Datelark\Hidden::is( $edited ), 'An edited copy is never touched.' );
		$this->assertSame( '', get_post_meta( $edited, '_datelark_status_reason', true ) );
		$this->assertSame( $before, array( get_post_meta( $old ), get_post_meta( $mine ) ), 'The old data is only read.' );

		delete_post_meta( $old, '_tribe_events_status_reason' );
		delete_post_meta( $old, '_EventHideFromUpcoming' );
		$this->import();
		$this->assertFalse( \Datelark\Hidden::is( $copy ), 'Cleared at the source, cleared here.' );
		$this->assertSame( '', get_post_meta( $copy, '_datelark_status_reason', true ) );
		$this->assertSame( 'cancelled', get_post_meta( $copy, '_datelark_status', true ) );
	}

	public function test_a_rerun_leaves_a_split_series_alone(): void {
		$old = $this->weekly();
		$this->import();
		$copy   = $this->copy_of( 'event', $old );
		$before = $this->rows( $copy );
		$days   = \Datelark\Recurrence::expand( $copy );
		$from   = substr( $days[4]['start_local'], 0, 10 );
		$part   = \Datelark\Continuation::start_part( $copy, $from );
		$this->assertIsInt( $part );
		wp_publish_post( $part );
		$this->edit( $part );
		$this->assertSame( array( 4, $before - 4 ), array( $this->rows( $copy ), $this->rows( $part ) ) );

		$this->import();
		$this->assertSame( array( 4, $before - 4 ), array( $this->rows( $copy ), $this->rows( $part ) ), 'Nothing changed at the source.' );

		// The first event is still an untouched copy, so a change at the source reaches it, up to its last day.
		wp_update_post(
			array(
				'ID'         => $old,
				'post_title' => 'New title',
			)
		);
		$this->import();
		$this->assertSame( 'New title', get_the_title( $copy ) );
		$this->assertSame( array( 4, $before - 4 ), array( $this->rows( $copy ), $this->rows( $part ) ) );
		$this->assertNotSame( 'New title', get_the_title( $part ) );
	}

	public function test_venues_without_a_map_position_are_counted(): void {
		TecData::add_place( 'tribe_venue', 'Mapped Hall', array( '_VenueLat' => '33.5931', '_VenueLng' => '-7.6203' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$plain = TecData::add_place( 'tribe_venue', 'Plain Hall' );
		TecData::add_place( 'tribe_venue', 'Half Hall', array( '_VenueLat' => '33.5931' ) );
		TecData::add_place( 'tribe_organizer', 'Someone' );

		$count = static fn( array $items ): array => array_column( array_filter( $items, static fn( $item ) => $item['no_position'] ), 'title' );
		$this->assertSame( array( 'Plain Hall', 'Half Hall' ), $count( $this->preview() ) );
		$this->assertSame( 2, $this->import()['no_position'] );
		// Counted afresh each time, unchanged copies too.
		$this->assertSame( 2, $this->import()['no_position'] );

		// The owner adds one by hand: that copy is kept, and has a position.
		$copy = $this->copy_of( 'venue', $plain );
		update_post_meta( $copy, '_datelark_lat', 34.02 );
		update_post_meta( $copy, '_datelark_lng', -6.84 );
		$this->edit( $copy );
		$this->assertSame( array( 'Half Hall' ), $count( $this->preview() ) );
		$this->assertSame( 1, $this->import()['no_position'] );

		// A copy in the trash is nobody's to fix.
		wp_trash_post( $copy );
		$this->assertSame( array( 'Half Hall' ), $count( $this->preview() ) );
	}

	public function test_undo_keeps_venue_used_by_hand_made_event_and_edited_events(): void {
		$venue = TecData::add_place( 'tribe_venue', 'Main Hall' );
		$old   = TecData::add_event( array(), array( '_EventVenueID' => $venue ) );
		$other = TecData::add_event();
		$this->import();
		$venue_copy = $this->copy_of( 'venue', $venue );
		$edited     = $this->copy_of( 'event', $other );
		$this->edit( $edited );

		$own = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'meta_input'  => array(
					'_datelark_start'    => '2027-05-01 10:00:00',
					'_datelark_end'      => '2027-05-01 11:00:00',
					'_datelark_venue_id' => $venue_copy,
				),
			)
		);

		$state = $this->undo();
		$this->assertNull( get_post( $this->copy_of( 'event', $old ) ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $own ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $venue_copy ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $edited ) );
		$this->assertEqualSets( array( 'in_use', 'edited' ), wp_list_pluck( $state['undo']['kept'], 'reason' ) );
		$this->assertFalse( Importer::redirects_enabled() );

		// Undo again with the box ticked: the edited event goes, the shared venue stays.
		update_option( Importer::STATE_OPTION, array_merge( get_option( Importer::STATE_OPTION ), array( 'status' => 'done' ) ), false );
		$this->undo( true );
		$this->assertNull( get_post( $edited ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $venue_copy ) );
	}

	public function test_undo_never_deletes_images(): void {
		$image = self::factory()->attachment->create_object(
			array(
				'file'           => 'poster.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$old   = TecData::add_event( array(), array( '_thumbnail_id' => $image ) );
		$this->import();
		$this->assertSame( $image, (int) get_post_thumbnail_id( $this->copy_of( 'event', $old ) ) );
		$this->undo();
		$this->assertInstanceOf( \WP_Post::class, get_post( $image ) );
	}

	public function test_undo_keeps_organizer_and_category_used_by_hand_made_event(): void {
		$organizer = TecData::add_place( 'tribe_organizer', 'Jane' );
		TecData::add_category( 'Talks' );
		$old = TecData::add_event( array(), array( '_EventOrganizerID' => $organizer ) );
		TecData::link_term( $old, 'tribe_events_cat', 'talks' );
		$this->import();
		$organizer_copy = $this->copy_of( 'organizer', $organizer );
		$talks          = get_term_by( 'slug', 'talks', PostTypes::CATEGORY );

		$own = self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'meta_input'  => array( '_datelark_organizer_ids' => array( $organizer_copy ) ),
			)
		);
		wp_set_object_terms( $own, array( $talks->term_id ), PostTypes::CATEGORY );

		$state = $this->undo();
		$this->assertInstanceOf( \WP_Post::class, get_post( $organizer_copy ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $talks->term_id, PostTypes::CATEGORY ) );
		$this->assertSame( array( 'in_use', 'in_use' ), wp_list_pluck( $state['undo']['kept'], 'reason' ) );
	}

	public function test_undo_keeps_events_with_new_visitor_comments(): void {
		$old = TecData::add_event();
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		self::factory()->comment->create( array( 'comment_post_ID' => $copy ) );

		$state = $this->undo();
		$this->assertInstanceOf( \WP_Post::class, get_post( $copy ) );
		$this->assertSame( 'new_comments', $state['undo']['kept'][0]['reason'] );
	}

	public function test_rerun_leaves_a_trashed_copy_in_the_trash(): void {
		$old = TecData::add_event();
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		wp_trash_post( $copy );

		$state = $this->import();
		$this->assertSame( 'skip', $state['items'][0]['action'] );
		$this->assertSame( 'trashed', $state['items'][0]['warnings'][0]['code'] );
		$this->assertSame( 'trash', get_post_status( $copy ) );
	}

	public function test_import_after_undo_turns_redirects_back_on(): void {
		TecData::add_event();
		$this->import();
		$this->undo();
		$this->assertFalse( Importer::redirects_enabled() );
		$state = $this->import();
		$this->assertTrue( Importer::redirects_enabled() );
		$this->assertFalse( $state['kept'] );
		$this->assertTrue( $state['redirects'] );
	}

	public function test_half_written_copy_is_rewritten_not_skipped(): void {
		$old = TecData::add_event();
		TecData::link_term( $old, 'post_tag', 'free' );
		$this->import();
		$copy = $this->copy_of( 'event', $old );
		// As if the batch had died after saving the post but before its tags and fingerprint.
		wp_set_object_terms( $copy, array(), 'post_tag' );
		delete_post_meta( $copy, Importer::HASH_META );
		delete_post_meta( $copy, Importer::AT_META );

		$state = $this->import();
		$this->assertSame( 1, $state['counts']['event']['update'] );
		$this->assertSame( array( 'free' ), wp_get_object_terms( $copy, 'post_tag', array( 'fields' => 'slugs' ) ) );
	}

	public function test_undo_needs_an_import(): void {
		$result = Importer::undo();
		$this->assertWPError( $result );
		$this->assertSame( 'datelark_import_none', $result->get_error_code() );
	}

	public function test_only_a_finished_import_can_be_kept(): void {
		$this->assertWPError( Importer::keep() );
		TecData::add_event();
		$this->import();
		$this->assertTrue( Importer::keep()['kept'] );
	}

	public function test_kept_import_cannot_be_undone(): void {
		TecData::add_event();
		$this->import();
		Importer::keep();
		$result = Importer::undo();
		$this->assertWPError( $result );
		$this->assertSame( 'datelark_import_kept', $result->get_error_code() );
	}

	public function test_redirects_come_on_with_the_import(): void {
		TecData::add_event();
		$this->assertFalse( Importer::redirects_enabled() );
		$this->import();
		$this->assertTrue( Importer::redirects_enabled() );
		Importer::set_redirects( false );
		$this->import();
		$this->assertFalse( Importer::redirects_enabled(), 'A rerun keeps the owner’s choice.' );
	}

	public function test_batches_resume_after_a_closed_tab(): void {
		for ( $i = 0; $i < Importer::BATCH + 5; $i++ ) {
			TecData::add_event();
		}
		$state = Importer::batch( true );
		while ( 'events' !== get_option( Importer::STATE_OPTION )['cursor']['phase'] ) {
			$state = Importer::batch();
		}
		$state = Importer::batch();
		$this->assertSame( 'running', $state['status'] );
		$this->assertSame( Importer::BATCH, $state['counts']['event']['create'] );

		// The tab closes; a later visit goes on without a restart.
		$state = Importer::batch();
		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( Importer::BATCH + 5, $state['counts']['event']['create'] );
	}

	public function test_old_slugs_come_from_saved_settings(): void {
		$this->assertSame( 'event', TecSource::slugs()['single'] );
		update_option(
			'tribe_events_calendar_options',
			array(
				'singleEventSlug' => 'evenement',
				'eventsSlug'      => 'evenements',
			)
		);
		$this->assertSame( 'evenement', TecSource::slugs()['single'] );
		$this->assertSame( 'evenements', TecSource::slugs()['events'] );
	}

	public function test_pages_with_old_blocks_or_shortcodes_are_listed(): void {
		$block = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:tribe/events-list /-->',
			)
		);
		$code  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[tribe_events view="month"]',
			)
		);
		self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertEqualSets( array( $block, $code ), wp_list_pluck( TecSource::pages_with_old_content(), 'id' ) );
	}

	public function test_tickets_are_counted(): void {
		self::factory()->post->create( array( 'post_type' => 'tribe_rsvp_tickets' ) );
		self::factory()->post->create( array( 'post_type' => 'tec_tc_ticket' ) );
		$this->assertSame( 2, TecSource::counts()['tickets'] );
	}

	public function test_the_first_venue_that_exists_is_linked_and_the_others_named(): void {
		$gone = TecData::add_place( 'tribe_venue', 'Gone Hall' );
		$room = TecData::add_place( 'tribe_venue', 'Room 218' );
		$zoom = TecData::add_place( 'tribe_venue', 'Online via Zoom' );
		wp_delete_post( $gone, true );
		$two   = TecData::add_event( array( 'post_content' => 'Join us.' ), array( '_EventVenueID' => array( $room, $zoom ) ) );
		$first = TecData::add_event( array( 'post_content' => 'Join us.' ), array( '_EventVenueID' => array( $gone, $zoom ) ) );
		$same  = TecData::add_event( array( 'post_content' => 'Join us.' ), array( '_EventVenueID' => array( $room, $room ) ) );
		$this->assertSame( 1, TecSource::counts()['two_venues'] );

		$codes = array();
		foreach ( $this->import()['items'] as $item ) {
			$codes[ $item['old_id'] ] = wp_list_pluck( $item['warnings'], 'code' );
		}
		$this->assertSame( array( $two => array( 'more_venues' ) ), $codes );
		$copy = $this->copy_of( 'event', $two );
		$this->assertSame( $this->copy_of( 'venue', $room ), (int) get_post_meta( $copy, '_datelark_venue_id', true ) );
		$this->assertSame( "Join us.\n\nAlso at: Online via Zoom", get_post_field( 'post_content', $copy ) );
		$this->assertSame( $this->copy_of( 'venue', $zoom ), (int) get_post_meta( $this->copy_of( 'event', $first ), '_datelark_venue_id', true ) );
		$this->assertSame( 'Join us.', get_post_field( 'post_content', $this->copy_of( 'event', $first ) ) );
		$this->assertSame( 'Join us.', get_post_field( 'post_content', $this->copy_of( 'event', $same ) ) );

		// A second run changes nothing, and an edited copy stays as the owner left it.
		$this->import();
		$this->assertSame( "Join us.\n\nAlso at: Online via Zoom", get_post_field( 'post_content', $copy ) );
		wp_update_post(
			array(
				'ID'           => $copy,
				'post_content' => 'My own words.',
			)
		);
		$this->edit( $copy );
		$this->import();
		$this->assertSame( 'My own words.', get_post_field( 'post_content', $copy ) );
	}

	public function test_a_series_with_a_date_ahead_counts_as_upcoming(): void {
		$past = array(
			'_EventStartDateUTC' => '2020-01-06 18:00:00',
			'_EventEndDateUTC'   => '2020-01-06 19:00:00',
		);
		$new  = TecData::add_event( array(), $past );
		$over = TecData::add_event( array(), $past );
		$old  = TecData::add_event( array(), $past );
		TecData::add_event(
			array( 'post_parent' => $old ),
			array(
				'_EventStartDateUTC' => '2099-01-06 18:00:00',
				'_EventEndDateUTC'   => '2099-01-06 19:00:00',
			)
		);
		TecData::add_occurrences( $new, array( array( '2020-01-06 18:00:00', '2020-01-06 19:00:00' ), array( '2099-01-06 18:00:00', '2099-01-06 19:00:00' ) ) );
		TecData::add_occurrences( $over, array( array( '2020-01-06 18:00:00', '2020-01-06 19:00:00' ), array( '2020-01-13 18:00:00', '2020-01-13 19:00:00' ) ) );
		$counts = TecSource::counts();
		$this->assertSame( array( 3, 2, 1 ), array( $counts['events'], $counts['upcoming'], $counts['past'] ) );
	}
}
