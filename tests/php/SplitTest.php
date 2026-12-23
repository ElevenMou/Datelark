<?php
/**
 * "Change this and later dates" tests: splitting a series, undoing it, one-date
 * edits across parts, dated addresses, calendar identifiers and the preview.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Calendar;
use Datelark\Clock;
use Datelark\Feed;
use Datelark\Installer;
use Datelark\Occurrences;
use Datelark\Permalinks;
use Datelark\PostTypes;
use Datelark\Recurrence;
use Datelark\Redirects;
use Datelark\Series;
use Datelark\Continuation;

/**
 * Checks Continuation and what follows from it.
 */
class SplitTest extends TestCase {

	/**
	 * Editor user.
	 *
	 * @var int
	 */
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->freeze( '2027-01-01 00:00:00' );
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->editor );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Sets the clock.
	 *
	 * @param string $utc Time, UTC.
	 */
	private function freeze( string $utc ): void {
		Clock::freeze( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * A published series: Tuesdays at 19:00 from 5 January 2027, 10 times, unless told otherwise.
	 *
	 * @param array<string, mixed> $meta Meta over the defaults.
	 */
	private function series( array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'post_title'  => 'Yoga',
				'post_name'   => 'yoga',
				'post_author' => $this->editor,
				'meta_input'  => array_merge(
					array(
						'_datelark_start'    => '2027-01-05 19:00:00',
						'_datelark_end'      => '2027-01-05 20:00:00',
						'_datelark_timezone' => 'Europe/London',
						'_datelark_rrule'    => 'FREQ=WEEKLY;BYDAY=TU;COUNT=10',
					),
					$meta
				),
			)
		);
	}

	/**
	 * Stored rows of an event, as "start|end|start in UTC".
	 *
	 * @param int ...$event_ids Events.
	 * @return string[]
	 */
	private function rows( int ...$event_ids ): array {
		global $wpdb;
		$rows = array();
		foreach ( $event_ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = array_merge( $rows, $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT(start_local, '|', end_local, '|', start_utc) FROM %i WHERE event_id = %d ORDER BY start_local", Installer::occurrences_table(), $id ) ) );
		}
		return $rows;
	}

	/**
	 * Days an event has dates on.
	 *
	 * @param int $event_id Event.
	 * @return string[]
	 */
	private function days( int $event_id ): array {
		return array_map( static fn( $row ) => substr( $row, 0, 10 ), $this->rows( $event_id ) );
	}

	/**
	 * Splits an event, and publishes the new part unless told not to.
	 *
	 * @param int    $event_id Event.
	 * @param string $day      Day.
	 * @param bool   $publish  Publish it.
	 */
	private function take_over( int $event_id, string $day, bool $publish = true ): int {
		$part = Continuation::start_part( $event_id, $day );
		$this->assertIsInt( $part, is_wp_error( $part ) ? $part->get_error_message() : '' );
		if ( $publish ) {
			wp_publish_post( $part );
		}
		return $part;
	}

	/**
	 * Makes and publishes a one-date edit.
	 *
	 * @param int    $event_id Event.
	 * @param string $day      Day.
	 */
	private function edit( int $event_id, string $day ): int {
		$edit = Series::detach( $event_id, $day );
		$this->assertIsInt( $edit );
		wp_publish_post( $edit );
		return $edit;
	}

	/**
	 * Sends a REST request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   Body.
	 */
	private function rest( string $method, string $route, array $body = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		if ( 'GET' === $method ) {
			$request->set_query_params( $body );
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Series of every kind, each with a day to split on.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function kinds(): array {
		$weekly = 'FREQ=WEEKLY;BYDAY=TU';
		return array(
			'weekly, 10 times'              => array( array(), '2027-02-02' ),
			'weekly, no end'                => array( array( '_datelark_rrule' => $weekly ), '2027-06-08' ),
			'weekly, until'                 => array( array( '_datelark_rrule' => $weekly . ';UNTIL=20270601' ), '2027-03-02' ),
			'second weeks, first week day'  => array( array( '_datelark_rrule' => 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU,TH' ), '2027-02-02' ),
			'second weeks, second week day' => array( array( '_datelark_rrule' => 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU,TH;COUNT=20' ), '2027-02-04' ),
			'second weeks, Sunday first'    => array( array( '_datelark_rrule' => 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU,SU;WKST=SU' ), '2027-01-17' ),
			'every third day'               => array( array( '_datelark_rrule' => 'FREQ=DAILY;INTERVAL=3' ), '2027-01-14' ),
			'monthly on the 31st'           => array(
				array(
					'_datelark_start' => '2027-01-31 19:00:00',
					'_datelark_end'   => '2027-01-31 20:00:00',
					'_datelark_rrule' => 'FREQ=MONTHLY',
				),
				'2027-05-31',
			),
			'second Tuesday, two months'    => array(
				array(
					'_datelark_start' => '2027-01-12 19:00:00',
					'_datelark_end'   => '2027-01-12 20:00:00',
					'_datelark_rrule' => 'FREQ=MONTHLY;INTERVAL=2;BYDAY=2TU;COUNT=9',
				),
				'2027-05-11',
			),
			'last work day (BYSETPOS)'      => array(
				array(
					'_datelark_start' => '2027-01-29 19:00:00',
					'_datelark_end'   => '2027-01-29 20:00:00',
					'_datelark_rrule' => 'FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1',
				),
				'2027-04-30',
			),
			'first and last (BYSETPOS)'     => array(
				array(
					'_datelark_start' => '2027-01-01 19:00:00',
					'_datelark_end'   => '2027-01-01 20:00:00',
					'_datelark_rrule' => 'FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=1,-1;COUNT=12',
				),
				'2027-03-31',
			),
			'yearly'                        => array( array( '_datelark_rrule' => 'FREQ=YEARLY;COUNT=5' ), '2028-01-05' ),
			'start outside its own rule'    => array( array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TH;COUNT=6' ), '2027-01-21' ),
			'all day'                       => array(
				array(
					'_datelark_all_day' => true,
					'_datelark_start'   => '2027-01-05 00:00:00',
					'_datelark_end'     => '2027-01-05 23:59:59',
				),
				'2027-02-02',
			),
			'three days, all day'           => array(
				array(
					'_datelark_all_day' => true,
					'_datelark_start'   => '2027-01-05 00:00:00',
					'_datelark_end'     => '2027-01-07 23:59:59',
				),
				'2027-02-02',
			),
			'past midnight'                 => array( array( '_datelark_end' => '2027-01-06 02:00:00' ), '2027-02-02' ),
			'across a clock change'         => array( array( '_datelark_rrule' => $weekly . ';COUNT=30' ), '2027-03-23' ),
			'skipped and extra dates'       => array(
				array(
					'_datelark_rrule'   => $weekly . ';COUNT=12',
					'_datelark_exdates' => array( '2027-01-12', '2027-02-16' ),
					'_datelark_rdates'  => array( '2027-01-14 10:00:00', '2027-02-02 09:00:00', '2027-02-20 10:00:00' ),
				),
				'2027-02-02',
			),
		);
	}

	/**
	 * @dataProvider kinds
	 *
	 * @param array<string, mixed> $meta Event meta.
	 * @param string               $day  Day to split on.
	 */
	public function test_both_events_together_keep_every_date( array $meta, string $day ): void {
		$event  = $this->series( $meta );
		$before = $this->rows( $event );
		$saved  = get_post_meta( $event );

		$part = $this->take_over( $event, $day, false );
		$this->assertSame( 'draft', get_post_status( $part ) );
		$this->assertSame( $before, $this->rows( $event ), 'A draft changes nothing.' );

		wp_publish_post( $part );
		$this->assertSame( $before, $this->rows( $event, $part ) );
		$this->assertSame( $day, $this->days( $part )[0] );
		$this->assertLessThan( $day, max( $this->days( $event ) ) );

		// Nothing was written to the old event but the engine's own "filled until" note.
		$now = get_post_meta( $event );
		unset( $saved[ Occurrences::FILLED_UNTIL_META ], $now[ Occurrences::FILLED_UNTIL_META ] );
		$this->assertSame( $saved, $now );

		wp_trash_post( $part );
		$this->assertSame( $before, $this->rows( $event ), 'The Trash gives the dates back.' );
	}

	public function test_the_copy_keeps_the_rest_of_the_count_and_only_its_own_dates(): void {
		$event = $this->series(
			array(
				'_datelark_exdates' => array( '2027-01-12', '2027-02-16' ),
				'_datelark_rdates'  => array( '2027-01-14 10:00:00', '2027-02-20 10:00:00' ),
				'_datelark_cost'    => '10 euros',
			)
		);
		$part  = $this->take_over( $event, '2027-02-02', false );

		// Four Tuesdays lie before 2 February, the skipped one included.
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU;COUNT=6', get_post_meta( $part, '_datelark_rrule', true ) );
		$this->assertSame( array( '2027-02-16' ), get_post_meta( $part, '_datelark_exdates', true ) );
		$this->assertSame( array( '2027-02-20 10:00:00' ), get_post_meta( $part, '_datelark_rdates', true ) );
		$this->assertSame( '10 euros', get_post_meta( $part, '_datelark_cost', true ) );
		$this->assertSame( (string) $event, get_post_meta( $part, Continuation::GROUP_META, true ) );
		$this->assertSame( '2027-02-02', get_post_meta( $part, Continuation::FROM_META, true ) );
	}

	public function test_a_long_count_ends_on_the_same_date(): void {
		// 200 weeks end long after the two-year window the comparison looks at.
		$event = $this->series( array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU;COUNT=200' ) );
		$part  = $this->take_over( $event, '2027-02-02' );
		$this->freeze( '2030-06-01 00:00:00' );
		Occurrences::rebuild( $part );
		$this->assertSame( ( new \DateTimeImmutable( '2027-01-05' ) )->modify( '+199 weeks' )->format( 'Y-m-d' ), max( $this->days( $part ) ) );
	}

	public function test_a_changed_part_moves_only_later_dates(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02', false );
		update_post_meta( $part, '_datelark_start', '2027-02-02 18:00:00' );
		update_post_meta( $part, '_datelark_end', '2027-02-02 19:30:00' );
		wp_publish_post( $part );

		$this->assertCount( 4, $this->rows( $event ) );
		$this->assertStringStartsWith( '2027-01-26 19:00:00|', $this->rows( $event )[3] );
		$this->assertCount( 6, $this->rows( $part ) );
		$this->assertStringStartsWith( '2027-02-02 18:00:00|2027-02-02 19:30:00', $this->rows( $part )[0] );
	}

	public function test_a_split_of_a_split_and_an_earlier_split_stay_in_one_group(): void {
		$event  = $this->series();
		$before = $this->rows( $event );
		$third  = $this->take_over( $event, '2027-02-16' );
		$last   = $this->take_over( $third, '2027-03-02' );
		$second = $this->take_over( $event, '2027-01-19' ); // Earlier than the parts that exist.

		$this->assertSame(
			array(
				$second => '2027-01-19',
				$third  => '2027-02-16',
				$last   => '2027-03-02',
			),
			Continuation::parts( $event, array( 'publish' ) )
		);
		$this->assertSame( $before, $this->rows( $event, $second, $third, $last ) );
		$this->assertSame( array( 2, 4, 2, 2 ), array_map( fn( $id ) => count( $this->rows( $id ) ), array( $event, $second, $third, $last ) ) );
	}

	/**
	 * Undoing two splits in every order and way.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function undo_ways(): array {
		$ways = array();
		foreach ( array( 'trash', 'draft', 'delete' ) as $how ) {
			$ways[ "$how, earlier part first" ] = array( $how, true );
			$ways[ "$how, later part first" ]   = array( $how, false );
		}
		return $ways;
	}

	/**
	 * @dataProvider undo_ways
	 *
	 * @param string $how           How to undo.
	 * @param bool   $earlier_first Undo the earlier part first.
	 */
	public function test_undo_gives_the_dates_to_the_part_before( string $how, bool $earlier_first ): void {
		$event  = $this->series();
		$before = $this->rows( $event );
		$second = $this->take_over( $event, '2027-01-19' );
		$third  = $this->take_over( $second, '2027-02-16' );
		$undo   = static function ( int $id ) use ( $how ): void {
			if ( 'trash' === $how ) {
				wp_trash_post( $id );
			} elseif ( 'delete' === $how ) {
				wp_delete_post( $id, true );
			} else {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'draft',
					)
				);
			}
		};

		$undo( $earlier_first ? $second : $third );
		$this->assertSame( $before, $earlier_first ? $this->rows( $event, $third ) : $this->rows( $event, $second ) );
		$undo( $earlier_first ? $third : $second );
		$this->assertSame( $before, $this->rows( $event ) );

		if ( 'trash' === $how ) {
			wp_untrash_post( $second ); // WordPress restores it as a draft.
			$this->assertSame( $before, $this->rows( $event ) );
			wp_publish_post( $second );
			$this->assertSame( $before, $this->rows( $event, $second ) );
		}
	}

	public function test_scheduled_publishing_makes_the_change(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02', false );
		wp_update_post(
			array(
				'ID'            => $part,
				'post_status'   => 'future',
				'edit_date'     => true,
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->assertSame( 'future', get_post_status( $part ) );
		$this->assertCount( 10, $this->rows( $event ) );
		wp_publish_post( $part );
		$this->assertCount( 4, $this->rows( $event ) );
	}

	public function test_a_stopped_series_needs_no_top_up_and_keeps_its_past(): void {
		$event = $this->series( array( '_datelark_rrule' => 'FREQ=DAILY' ) );
		$this->assertNotSame( '', get_post_meta( $event, Occurrences::FILLED_UNTIL_META, true ) );
		$part = $this->take_over( $event, '2027-02-02' );
		$this->assertSame( '', get_post_meta( $event, Occurrences::FILLED_UNTIL_META, true ) );
		$past = $this->rows( $event );
		$this->assertCount( 28, $past );

		// Five years later the rolling window no longer reaches back to 2027.
		$this->freeze( '2032-01-01 00:00:00' );
		Occurrences::rebuild( $event );
		$this->assertSame( $past, $this->rows( $event ) );

		$this->freeze( '2027-01-01 00:00:00' );
		wp_trash_post( $part );
		$this->assertNotSame( '', get_post_meta( $event, Occurrences::FILLED_UNTIL_META, true ), 'It is topped up again.' );
	}

	public function test_a_stop_day_beyond_the_window_keeps_the_top_up(): void {
		$event = $this->series( array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU' ) );
		$part  = $this->take_over( $event, '2027-06-08' );
		$this->freeze( '2024-01-02 00:00:00' );
		Occurrences::rebuild( $event );
		$this->assertNotSame( '', get_post_meta( $event, Occurrences::FILLED_UNTIL_META, true ) );
		$this->assertSame( '2027-06-08', Continuation::stop_day( $event ) );
		$this->assertSame( '', Continuation::stop_day( $part ) );
	}

	public function test_a_second_click_opens_the_same_draft_also_from_the_trash(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02', false );
		$this->assertSame( $part, Continuation::start_part( $event, '2027-02-02' ) );
		wp_trash_post( $part );
		$this->assertSame( $part, Continuation::start_part( $event, '2027-02-02' ) );
		$this->assertSame( 'draft', get_post_status( $part ) );
	}

	public function test_refused_days(): void {
		$event = $this->series(
			array(
				'_datelark_exdates' => array( '2027-01-12' ),
				'_datelark_rdates'  => array( '2027-01-14 10:00:00' ),
			)
		);
		$count = array_sum( (array) wp_count_posts( PostTypes::EVENT ) );
		$codes = array(
			'2027-01-05' => 'datelark_first_date',
			'2027-01-01' => 'datelark_first_date',
			'2027-01-12' => 'datelark_not_a_rule_date', // Skipped.
			'2027-01-14' => 'datelark_not_a_rule_date', // Extra.
			'2027-01-20' => 'datelark_not_a_rule_date', // No date.
			'2027-06-01' => 'datelark_not_a_rule_date', // After the last.
		);
		foreach ( $codes as $day => $code ) {
			$result = Continuation::start_part( $event, $day );
			$this->assertWPError( $result, $day );
			$this->assertSame( $code, $result->get_error_code(), $day );
		}
		$single = $this->series( array( '_datelark_rrule' => '' ) );
		$this->assertSame( 'datelark_not_a_series', Continuation::start_part( $single, '2027-01-05' )->get_error_code() );
		$edit = Series::detach( $event, '2027-01-19' );
		$this->assertSame( 'datelark_not_a_series', Continuation::start_part( $edit, '2027-01-19' )->get_error_code() );
		$this->assertSame( $count + 2, array_sum( (array) wp_count_posts( PostTypes::EVENT ) ), 'Only the single event and the edit were added.' );
	}

	public function test_a_split_that_would_change_dates_creates_nothing(): void {
		// The clock change of 28 March 2027 skips 01:30 in London, so that date is stored
		// as 02:30. A copy starting there would move every later date to 02:30.
		$event  = $this->series(
			array(
				'_datelark_start' => '2027-03-14 01:30:00',
				'_datelark_end'   => '2027-03-14 01:45:00',
				'_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=SU;COUNT=6',
			)
		);
		$count  = array_sum( (array) wp_count_posts( PostTypes::EVENT ) );
		$result = Continuation::start_part( $event, '2027-03-28' );
		$this->assertWPError( $result );
		$this->assertSame( 'datelark_split_differs', $result->get_error_code() );
		$this->assertSame( $count, array_sum( (array) wp_count_posts( PostTypes::EVENT ) ) );
		$this->assertIsInt( Continuation::start_part( $event, '2027-04-04' ) );
	}

	public function test_a_part_moved_earlier_cannot_be_split_before_its_first_day(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02' );
		update_post_meta( $part, '_datelark_start', '2027-01-19 18:00:00' );
		update_post_meta( $part, '_datelark_end', '2027-01-19 19:00:00' );
		Occurrences::rebuild( $part );
		$this->assertSame( 'datelark_first_date', Continuation::start_part( $part, '2027-01-26' )->get_error_code() );
		$this->assertIsInt( Continuation::start_part( $part, '2027-02-09' ) );
	}

	public function test_permissions(): void {
		$event = $this->series();
		$route = "/datelark/v1/events/{$event}/split";
		$body  = array( 'date' => '2027-02-02' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'POST', $route, $body )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', $route, $body )->get_status(), 'Not their event.' );
		$this->assertSame( array(), Continuation::parts( $event, Continuation::statuses( true ) ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( 400, $this->rest( 'POST', $route, array( 'date' => '2027-02-30' ) )->get_status() );
		$response = $this->rest( 'POST', $route, $body );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'post=' . $response->get_data()['id'], $response->get_data()['edit_link'] );
	}

	public function test_an_existing_part_of_someone_else_is_not_opened(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$event  = $this->series();
		$part   = $this->take_over( $event, '2027-02-02', false );
		wp_trash_post( $part );
		wp_update_post(
			array(
				'ID'          => $event,
				'post_author' => $author,
			)
		);
		wp_set_current_user( $author );
		$this->assertSame( 'datelark_split_exists', Continuation::start_part( $event, '2027-02-02' )->get_error_code() );
		$this->assertSame( 'trash', get_post_status( $part ) );
	}

	public function test_an_edit_replaces_its_day_in_whichever_part_covers_it(): void {
		$event  = $this->series();
		$before = $this->edit( $event, '2027-01-19' );
		$after  = $this->edit( $event, '2027-02-16' );
		$part   = $this->take_over( $event, '2027-02-02' );

		$this->assertSame( array( '2027-01-05', '2027-01-12', '2027-01-26' ), $this->days( $event ) );
		$this->assertSame( array( '2027-02-02', '2027-02-09', '2027-02-23', '2027-03-02', '2027-03-09' ), $this->days( $part ) );

		// An edit drafted before the split and published after it.
		$this->assertSame( $after, Series::detach( $part, '2027-02-16' ), 'A day never gets two edits.' );
		wp_trash_post( $after );
		$this->assertContains( '2027-02-16', $this->days( $part ) );
		$this->assertNotContains( '2027-02-16', $this->days( $event ) );
		wp_untrash_post( $after );
		wp_publish_post( $after );
		$this->assertNotContains( '2027-02-16', $this->days( $part ) );

		$listed = static fn( int $id ) => array_column( (array) Series::rest_value( array( 'id' => $id ), '', self::edit_request() )['edits'], 'fits', 'id' );
		$this->assertSame( array( $before => true ), $listed( $event ) );
		$this->assertSame( array( $after => true ), $listed( $part ) );

		// Moved to Wednesdays, the part has no date for the edit to replace: it stays, and is marked.
		update_post_meta( $part, '_datelark_start', '2027-02-03 19:00:00' );
		update_post_meta( $part, '_datelark_end', '2027-02-03 20:00:00' );
		update_post_meta( $part, '_datelark_rrule', 'FREQ=WEEKLY;BYDAY=WE;COUNT=6' );
		Occurrences::rebuild( $part );
		$this->assertSame( array( $after => false ), $listed( $part ) );
		$this->assertSame( array( '2027-02-16' ), $this->days( $after ) );
	}

	/**
	 * A request in the edit context.
	 */
	private static function edit_request(): \WP_REST_Request {
		$request = new \WP_REST_Request( 'GET', '/' );
		$request->set_param( 'context', 'edit' );
		return $request;
	}

	public function test_trashing_the_original_leaves_later_parts_and_their_edits(): void {
		$event = $this->series();
		$early = $this->edit( $event, '2027-01-19' );
		$late  = $this->edit( $event, '2027-02-16' );
		$part  = $this->take_over( $event, '2027-02-02' );
		$dates = $this->rows( $part );

		wp_trash_post( $event );
		$this->assertSame( 'trash', get_post_status( $early ) );
		$this->assertSame( 'publish', get_post_status( $late ) );
		$this->assertSame( 'publish', get_post_status( $part ) );
		$this->assertSame( $dates, $this->rows( $part ) );
		wp_untrash_post( $event );
		$this->assertSame( 'publish', get_post_status( $early ) );
	}

	public function test_trashing_a_part_leaves_edits_made_from_another(): void {
		$event = $this->series();
		$first = $this->edit( $event, '2027-02-16' );
		$part  = $this->take_over( $event, '2027-02-02' );
		$own   = $this->edit( $part, '2027-02-23' );

		wp_trash_post( $part );
		$this->assertSame( 'publish', get_post_status( $first ) );
		$this->assertSame( 'trash', get_post_status( $own ) );
		$this->assertNotContains( '2027-02-16', $this->days( $event ) );
		$this->assertContains( '2027-02-23', $this->days( $event ) );
	}

	public function test_deleting_the_original_keeps_the_group(): void {
		$event = $this->series();
		$early = $this->edit( $event, '2027-01-19' );
		$late  = $this->edit( $event, '2027-02-16' );
		$part  = $this->take_over( $event, '2027-02-02' );
		$dates = $this->rows( $part );
		$uid   = Calendar::uid( $part, (object) array( 'start_local' => '2027-02-09 19:00:00' ) );

		wp_delete_post( $event, true );
		$this->assertSame( $dates, $this->rows( $part ) );
		Occurrences::rebuild( $part );
		$this->assertSame( $dates, $this->rows( $part ), 'The edited day does not come back beside its edit.' );
		$this->assertSame( $part, Series::series_of( $late ) );
		$this->assertSame( 0, Series::series_of( $early ) );
		$this->assertSame( $uid, Calendar::uid( $part, (object) array( 'start_local' => '2027-02-09 19:00:00' ) ) );

		$next = $this->take_over( $part, '2027-03-02' );
		$this->assertSame( $event, Continuation::group_of( $next ) );
		$this->assertSame( '2027-03-02', Continuation::stop_day( $part ) );
		$this->assertNull( Continuation::describe( $part )['continues'] );
	}

	public function test_deleting_a_part_hands_its_edits_to_the_event_before(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02' );
		$edit  = $this->edit( $part, '2027-02-23' );
		wp_delete_post( $part, true );
		$this->assertSame( $event, Series::series_of( $edit ) );
		$this->assertCount( 9, $this->rows( $event ) );
		$this->assertNotContains( '2027-02-23', $this->days( $event ) );
	}

	public function test_dated_addresses_follow_the_split(): void {
		$this->use_permalinks();
		$event = $this->series();
		$edit  = $this->edit( $event, '2027-02-16' );
		$part  = $this->take_over( $event, '2027-02-02' );
		$last  = $this->take_over( $part, '2027-03-02' );

		$this->assertSame( Permalinks::SHOW, Permalinks::decide( $event, '2027-01-26' )[0] );
		$this->assertSame( array( Permalinks::MOVED, Permalinks::occurrence_url( $part, '2027-02-09' ) ), Permalinks::decide( $event, '2027-02-09' ) );
		$this->assertStringEndsWith( '/2027-02-09/', Permalinks::decide( $event, '2027-02-09' )[1] );
		$this->assertSame( array( Permalinks::MOVED, get_permalink( $edit ) ), Permalinks::decide( $event, '2027-02-16' ) );
		$this->assertSame( array( Permalinks::MOVED, Permalinks::occurrence_url( $last, '2027-03-09' ) ), Permalinks::decide( $event, '2027-03-09' ) );
		$this->assertSame( array( Permalinks::MOVED, Permalinks::occurrence_url( $last, '2027-03-09' ) ), Permalinks::decide( $part, '2027-03-09' ) );
		$this->assertSame( array( Permalinks::MOVED, get_permalink( $part ) ), Permalinks::decide( $event, '2027-02-10' ), 'No date there: the part itself.' );
		$this->assertSame( Permalinks::NOT_FOUND, Permalinks::decide( $event, '2027-01-20' )[0] );

		wp_trash_post( $part );
		$this->assertSame( Permalinks::SHOW, Permalinks::decide( $event, '2027-02-09' )[0] );
	}

	public function test_old_plugin_addresses_follow_the_split(): void {
		$this->use_permalinks();
		$event = $this->series( array( \Datelark\Importer::SOURCE_META => 'tec:event:77' ) );
		$part  = $this->take_over( $event, '2027-02-02' );
		$this->assertSame( $event, Redirects::copied_event( 'yoga' ) );
		$status = 301;
		$this->assertSame( Permalinks::occurrence_url( $event, '2027-01-12' ), Redirects::target( '/event/yoga/2027-01-12/', $status ) );
		$this->assertSame( 301, $status );
		$this->assertSame( Permalinks::occurrence_url( $part, '2027-02-09' ), Redirects::target( '/event/yoga/2027-02-09/', $status ) );
		$this->assertSame( 302, $status, 'The change can be undone.' );
	}

	public function test_identifiers_stay_the_same_and_unique_in_the_feed(): void {
		$uids = static function (): array {
			preg_match_all( '/^UID:(\S+)/m', str_replace( "\r\n ", '', Feed::build() ), $found );
			sort( $found[1] );
			return $found[1];
		};

		$event = $this->series();
		$this->edit( $event, '2027-02-16' );
		$before = $uids();
		$this->assertCount( 10, $before );

		$part = $this->take_over( $event, '2027-02-02' );
		$this->assertSame( $before, $uids(), 'Subscribed calendars see the same events.' );
		$this->edit( $part, '2027-02-23' );
		$this->assertSame( $before, $uids(), 'An edit of a part keeps the identifier too.' );

		// The part now begins before the day it took over, on days the first event has as well.
		update_post_meta( $part, '_datelark_start', '2027-01-19 09:00:00' );
		update_post_meta( $part, '_datelark_end', '2027-01-19 10:00:00' );
		Occurrences::rebuild( $part );
		$this->edit( $part, '2027-01-26' );
		$this->assertContains( '2027-01-26', $this->days( $event ), 'That edit belongs to the part alone.' );
		$this->assertNotContains( '2027-01-26', $this->days( $part ) );
		$all = $uids();
		$this->assertSame( array_values( array_unique( $all ) ), $all );
		$this->assertCount( count( $this->rows( $event, $part ) ) + 3, $all );
	}

	public function test_a_part_that_no_longer_repeats_keeps_its_identifier(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02' );
		update_post_meta( $part, '_datelark_rrule', '' );
		$this->assertStringStartsWith( "datelark-{$event}-20270202@", Calendar::uid( $part, (object) array( 'start_local' => '2027-02-02 19:00:00' ) ) );
	}

	public function test_the_preview_matches_a_save_and_says_where_to_split(): void {
		$event   = $this->series(
			array(
				'_datelark_exdates' => array( '2027-01-05' ),
				'_datelark_rdates'  => array( '2027-01-21 10:00:00' ),
			)
		);
		$part    = $this->take_over( $event, '2027-02-02' );
		$preview = function ( int $id ): array {
			$fields = Recurrence::saved_fields( $id );
			return $this->rest(
				'POST',
				'/datelark/v1/preview',
				array(
					'post_id'  => $id,
					'start'    => $fields['start'],
					'end'      => $fields['end'],
					'timezone' => 'Europe/London',
					'rrule'    => $fields['rrule'],
					'rdates'   => $fields['rdates'],
					'exdates'  => $fields['exdates'],
					'limit'    => 50,
				)
			)->get_data()['dates'];
		};

		$dates = $preview( $event );
		$this->assertSame( $this->days( $event ), array_map( static fn( $d ) => substr( $d['start_local'], 0, 10 ), $dates ) );
		// 12 January is the first date now, 21 January is an extra date.
		$this->assertSame( array( false, true, false, true ), array_column( $dates, 'can_split' ) );
		$this->assertSame( array( false, true, true, true, true, true ), array_column( $preview( $part ), 'can_split' ) );

		// Every offered date really can be split, and no other rule date can.
		foreach ( $dates as $date ) {
			$result = Continuation::start_part( $event, substr( $date['start_local'], 0, 10 ) );
			$this->assertSame( $date['can_split'], is_int( $result ), $date['start_local'] );
		}
	}

	public function test_the_editor_field_describes_both_events(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02', false );
		$link  = fn( int $id ) => $this->rest( 'GET', "/wp/v2/datelark_event/{$id}", array( 'context' => 'edit' ) )->get_data()['datelark_series']['split'];

		$this->assertSame( '2027-02-02', $link( $part )['from'] );
		$this->assertSame( $event, $link( $part )['continues']['id'] );
		$this->assertSame( array(), $link( $part )['continued_by'] );
		$this->assertNull( $link( $event )['continues'] );
		$this->assertSame( array( array( $part, 'draft', '2027-02-02' ) ), array_map( static fn( $p ) => array( $p['id'], $p['status'], $p['date'] ), $link( $event )['continued_by'] ) );

		wp_publish_post( $part );
		$last = $this->take_over( $part, '2027-03-02' );
		$this->assertSame( array( $part ), array_column( $link( $event )['continued_by'], 'id' ), 'Only the next event, not the whole chain.' );
		$this->assertSame( $part, $link( $last )['continues']['id'] );
	}

	public function test_visitors_read_when_the_first_event_ends(): void {
		$event = $this->series();
		$text  = static fn( int $id ) => \Datelark\Summary::describe( Continuation::shown_rule( $id ), (string) get_post_meta( $id, '_datelark_start', true ) );
		$whole = $text( $event );
		$this->assertStringContainsString( '10', $whole );

		$part = $this->take_over( $event, '2027-02-02' );
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20270126', Continuation::shown_rule( $event ) );
		$this->assertStringContainsString( 'January 26, 2027', \Datelark\Details::html( $event ) );
		$this->assertStringNotContainsString( $whole, \Datelark\Details::html( $event ) );
		$this->assertStringContainsString( '6', $text( $part ) );

		// A rule that ends by itself before that day is shown as it is.
		foreach ( array( 'FREQ=WEEKLY;BYDAY=TU;COUNT=3', 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20270119' ) as $rule ) {
			update_post_meta( $event, '_datelark_rrule', $rule );
			$this->assertSame( $rule, Continuation::shown_rule( $event ) );
		}

		$second = $this->take_over( $part, '2027-02-09' );
		$this->assertSame( '', Continuation::shown_rule( $part ), 'One date is left: nothing repeats.' );
		wp_trash_post( $second );
		$this->assertSame( 'FREQ=WEEKLY;BYDAY=TU;COUNT=6', Continuation::shown_rule( $part ) );
	}

	public function test_the_page_leads_visitors_to_the_next_event(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02', false );
		wp_update_post(
			array(
				'ID'         => $part,
				'post_title' => 'Evening <em>yoga</em> & "tea"',
			)
		);
		$html = static fn( bool $compact = false ) => \Datelark\Details::html( $event, $compact );
		$this->assertStringNotContainsString( 'Continues', $html(), 'A draft is not announced.' );

		wp_publish_post( $part );
		$row = '<div class="datelark-details__item"><dt>Continues</dt><dd>From February 2, 2027: <a href="' . esc_url( get_permalink( $part ) ) . '">Evening yoga &amp; ' . esc_html( '“tea”' ) . '</a></dd></div></dl>';
		$this->assertStringEndsWith( $row, $html(), 'It is the last row.' );
		$this->assertStringNotContainsString( 'Continues', $html( true ), 'Not in the compact layout.' );
		$this->assertStringNotContainsString( 'Continues', \Datelark\Details::html( $part ) );

		update_option( 'date_format', 'Y-m-d' );
		$this->assertStringContainsString( 'From 2027-02-02: ', $html() );

		// The rows filter sees it like any other.
		$drop = static fn( $rows ) => array_filter( $rows, static fn( $r ) => 'Continues' !== $r[0] );
		add_filter( 'datelark_event_details_rows', $drop );
		$this->assertStringNotContainsString( 'Continues', $html() );
		remove_filter( 'datelark_event_details_rows', $drop );

		// Not for a part visitors should not be led to.
		update_post_meta( $part, \Datelark\Hidden::META, true );
		$this->assertStringNotContainsString( 'Continues', $html() );
		delete_post_meta( $part, \Datelark\Hidden::META );
		$this->assertStringContainsString( 'Continues', $html() );
		wp_update_post(
			array(
				'ID'            => $part,
				'post_password' => 'secret',
			)
		);
		$this->assertStringNotContainsString( 'Continues', $html() );
	}

	public function test_a_list_of_repeating_events_reads_the_parts_once(): void {
		$list = '<!-- wp:query {"query":{"perPage":20,"postType":"datelark_event","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"datelark/event","args":{"field":"repeat"}}}}} --><p></p><!-- /wp:paragraph --><!-- /wp:post-template --></div><!-- /wp:query -->';
		$run  = static function () use ( $list ): array {
			$seen  = array();
			$watch = static function ( $sql ) use ( &$seen ) {
				$seen[] = $sql;
				return $sql;
			};
			wp_cache_flush();
			Occurrences::flush_cache();
			add_filter( 'query', $watch );
			$html = do_blocks( $list );
			remove_filter( 'query', $watch );
			$with = static fn( string $key ) => count( array_filter( $seen, static fn( $sql ) => str_contains( $sql, $key ) ) );
			return array( $html, $with( Continuation::GROUP_META ), $with( Series::SERIES_DATE_META ) + $with( Series::SERIES_ID_META ) );
		};

		$events = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$events[] = $this->series( array( '_datelark_rrule' => 'FREQ=WEEKLY;BYDAY=TU' ) );
		}
		[ $html, $parts, $edits ] = $run();
		$this->assertSame( 6, substr_count( $html, 'Every Tuesday' ) );
		$this->assertSame( array( 1, 0 ), array( $parts, $edits ) );

		foreach ( array_slice( $events, 0, 4 ) as $event ) {
			$this->take_over( $event, '2027-02-02' );
		}
		[ $html, $parts, $edits ] = $run();
		$this->assertSame( 4, substr_count( $html, 'January 26, 2027' ) );
		$this->assertSame( array( 1, 0 ), array( $parts, $edits ), 'The same with events that stopped.' );
	}

	public function test_the_remembered_parts_are_never_stale(): void {
		global $wpdb;
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02' );
		$this->assertSame( '2027-02-02', Continuation::stop_day( $event ) );

		update_post_meta( $part, Continuation::FROM_META, '2027-02-09' );
		$this->assertSame( '2027-02-09', Continuation::stop_day( $event ) );
		delete_post_meta( $part, Continuation::GROUP_META );
		$this->assertSame( '', Continuation::stop_day( $event ) );
		add_post_meta( $part, Continuation::GROUP_META, $event );
		$this->assertSame( '2027-02-09', Continuation::stop_day( $event ) );

		// A status written straight to the database, as some tools do.
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $part ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $part );
		$this->assertSame( '', Continuation::stop_day( $event ) );

		// Another request changes it: a rebuild reads it anew.
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'publish' ), array( 'ID' => $part ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Occurrences::rebuild( $event, false );
		$this->assertCount( 5, $this->rows( $event ) );
	}

	public function test_titles_in_the_editor_notes_are_plain_text(): void {
		$event = $this->series();
		wp_update_post(
			array(
				'ID'         => $event,
				'post_title' => 'Tea <em>&</em> cake',
			)
		);
		$part   = $this->take_over( $event, '2027-02-02', false );
		$edit   = Series::detach( $event, '2027-01-19' );
		$series = fn( int $id ) => $this->rest( 'GET', "/wp/v2/datelark_event/{$id}", array( 'context' => 'edit' ) )->get_data()['datelark_series'];
		$this->assertSame( 'Tea & cake', $series( $part )['split']['continues']['title'] );
		$this->assertSame( 'Tea & cake', $series( $event )['split']['continued_by'][0]['title'] );
		$this->assertSame( 'Tea & cake', $series( $edit )['series']['title'] );
	}

	public function test_the_link_is_private(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02' );
		wp_set_current_user( 0 );
		$data = $this->rest( 'GET', "/wp/v2/datelark_event/{$part}" )->get_data();
		$this->assertArrayNotHasKey( Continuation::GROUP_META, $data['meta'] );
		$this->assertArrayNotHasKey( Continuation::FROM_META, $data['meta'] );
		$this->assertArrayNotHasKey( 'datelark_series', $data );
	}

	public function test_a_duplicate_of_a_part_is_an_ordinary_event(): void {
		$event = $this->series();
		$part  = $this->take_over( $event, '2027-02-02' );
		$copy  = Series::copy( $part, array(), $this->editor );
		wp_publish_post( $copy );
		$this->assertSame( '', get_post_meta( $copy, Continuation::GROUP_META, true ) );
		$this->assertSame( $copy, Continuation::group_of( $copy ) );
		$this->assertCount( 4, $this->rows( $event ) );
		$this->assertCount( 6, $this->rows( $part ) );
		$this->assertStringStartsWith( "datelark-{$copy}-", Calendar::uid( $copy, (object) array( 'start_local' => '2027-02-02 19:00:00' ) ) );
	}
}
