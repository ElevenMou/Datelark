<?php
/**
 * Changing the site's time zone or date settings.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\Installer;
use Datelark\Occurrences;
use Datelark\PostTypes;

/**
 * Events that follow the site's time zone move with it; events with their own stay put.
 */
class SiteTimezoneTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/New_York' );
		Clock::freeze( new \DateTimeImmutable( '2027-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		wp_clear_scheduled_hook( Occurrences::CRON_MORE_HOOK );
		update_option( 'timezone_string', 'UTC' );
		parent::tear_down();
	}

	/**
	 * Creates a published event; saving it builds its rows.
	 *
	 * @param string               $timezone IANA time zone, or '' to follow the site.
	 * @param array<string, mixed> $meta     Extra meta.
	 */
	private function event( string $timezone, array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => PostTypes::EVENT,
				'post_status' => 'publish',
				'meta_input'  => array_merge(
					array(
						'_datelark_start'    => '2027-03-02 19:00:00',
						'_datelark_end'      => '2027-03-02 21:00:00',
						'_datelark_timezone' => $timezone,
					),
					$meta
				),
			)
		);
	}

	/**
	 * Local start => UTC start for one event.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<string, string>
	 */
	private function utc_by_local( int $event_id ): array {
		global $wpdb;
		$table = Installer::occurrences_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT start_local, start_utc FROM {$table} WHERE event_id = %d ORDER BY start_utc", $event_id ), ARRAY_A );
		return array_column( $rows, 'start_utc', 'start_local' );
	}

	public function test_event_following_the_site_moves_with_it(): void {
		$id = $this->event( '' );
		$this->assertSame( array( '2027-03-02 19:00:00' => '2027-03-03 00:00:00' ), $this->utc_by_local( $id ) );

		update_option( 'timezone_string', 'Europe/Paris' );

		$this->assertSame( array( '2027-03-02 19:00:00' => '2027-03-02 18:00:00' ), $this->utc_by_local( $id ) );
	}

	public function test_series_following_the_site_moves_with_it(): void {
		// Open-ended: carries the top-up meta before the change.
		$id = $this->event( '', array( '_datelark_rrule' => 'FREQ=WEEKLY' ) );
		$this->assertSame( '2027-03-10 00:00:00', $this->utc_by_local( $id )['2027-03-09 19:00:00'] );

		update_option( 'timezone_string', 'Europe/Paris' );

		$utc = $this->utc_by_local( $id );
		$this->assertSame( '2027-03-09 18:00:00', $utc['2027-03-09 19:00:00'] );
		// Paris moves its clocks on 28 March.
		$this->assertSame( '2027-03-30 17:00:00', $utc['2027-03-30 19:00:00'] );
	}

	public function test_event_with_its_own_zone_stays_put(): void {
		$id = $this->event( 'America/New_York' );

		update_option( 'timezone_string', 'Europe/Paris' );

		$this->assertSame( array( '2027-03-02 19:00:00' => '2027-03-03 00:00:00' ), $this->utc_by_local( $id ) );
		$this->assertSame( '', (string) get_post_meta( $id, Occurrences::FILLED_UNTIL_META, true ) );
	}

	public function test_many_events_catch_up_in_one_background_run(): void {
		$ids = array();
		for ( $i = 0; $i < Occurrences::BATCH * 2 + 5; $i++ ) {
			$ids[] = $this->event( '' );
		}

		update_option( 'timezone_string', 'Europe/Paris' );
		// The settings request rebuilt one batch and left the rest to the background job.
		$this->assertNotFalse( wp_next_scheduled( Occurrences::CRON_MORE_HOOK ) );
		$this->assertSame( Occurrences::BATCH + 5, Occurrences::run_background() );

		foreach ( $ids as $id ) {
			$this->assertSame( array( '2027-03-02 19:00:00' => '2027-03-02 18:00:00' ), $this->utc_by_local( $id ) );
		}
	}

	public function test_utc_offset_setting_moves_events_too(): void {
		$id = $this->event( '' );

		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 1 );

		$this->assertSame( array( '2027-03-02 19:00:00' => '2027-03-02 18:00:00' ), $this->utc_by_local( $id ) );
	}

	/**
	 * @dataProvider date_settings
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public function test_date_settings_clear_cached_calendars( string $option, $value ): void {
		$before = Occurrences::cache_version();
		update_option( $option, $value );
		$this->assertNotSame( $before, Occurrences::cache_version() );
	}

	/**
	 * Site settings that change how cached months and feeds print dates.
	 */
	public static function date_settings(): array {
		return array(
			'week start'  => array( 'start_of_week', 6 ),
			'date format' => array( 'date_format', 'd/m/Y' ),
			'time format' => array( 'time_format', 'H:i' ),
			'time zone'   => array( 'timezone_string', 'Africa/Casablanca' ),
		);
	}
}
