<?php
/**
 * Test data in the shape The Events Calendar leaves in the database.
 *
 * Rows are written straight into the tables, as the old plugin saved them,
 * without registering its post types or category. That is also how the data
 * looks once the old plugin is deactivated.
 *
 * @package Datelark
 */

namespace Datelark\Tests\Support;

/**
 * Loads the sample export and builds odd cases for the importer tests.
 */
final class TecData {

	/**
	 * The sample export made on a real site (see docs/testing.md).
	 */
	public const SAMPLE = __DIR__ . '/../../fixtures/tec-sample.xml';

	/**
	 * Creates the old plugin's custom tables for real (not as temporary
	 * tables), so SHOW TABLES finds them. Call from wpSetUpBeforeClass().
	 */
	public static function create_tables(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test tables; the charset comes from WordPress.
		$charset = $wpdb->get_charset_collate();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tec_events (
				event_id bigint unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint unsigned NOT NULL,
				start_date varchar(19) NOT NULL,
				end_date varchar(19) DEFAULT NULL,
				timezone varchar(30) NOT NULL DEFAULT 'UTC',
				start_date_utc varchar(19) NOT NULL,
				end_date_utc varchar(19) DEFAULT NULL,
				duration mediumint DEFAULT 7200,
				updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
				hash varchar(40) NOT NULL DEFAULT '',
				rset text NULL,
				PRIMARY KEY (event_id),
				UNIQUE KEY post_id (post_id)
			) {$charset}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tec_occurrences (
				occurrence_id bigint unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint unsigned NOT NULL,
				post_id bigint unsigned NOT NULL,
				start_date varchar(19) NOT NULL,
				start_date_utc varchar(19) NOT NULL,
				end_date varchar(19) NOT NULL,
				end_date_utc varchar(19) NOT NULL,
				duration mediumint DEFAULT 7200,
				hash varchar(40) NOT NULL DEFAULT '',
				updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY (occurrence_id),
				KEY post_id (post_id)
			) {$charset}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS {$wpdb->prefix}tec_series_relationships (
				relationship_id bigint unsigned NOT NULL AUTO_INCREMENT,
				series_post_id bigint unsigned NOT NULL,
				event_id bigint unsigned NOT NULL,
				event_post_id bigint unsigned NOT NULL,
				PRIMARY KEY (relationship_id),
				KEY series_post_id (series_post_id),
				KEY event_post_id (event_post_id)
			) {$charset}"
		);
		// phpcs:enable
	}

	/**
	 * Drops the custom tables. Call from wpTearDownAfterClass().
	 */
	public static function drop_tables(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tec_series_relationships" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tec_occurrences" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tec_events" );
		// phpcs:enable
	}

	/**
	 * Loads posts, meta and term links from the sample export.
	 *
	 * Every ID is moved up by the same offset, past the posts already in the
	 * test database, and the venue and organizer IDs in the meta move with them.
	 *
	 * @return array{events: int, venues: int, organizers: int, categories: string[], offset: int}
	 * @throws \RuntimeException When the sample file cannot be read.
	 */
	public static function load_sample(): array {
		global $wpdb;
		$xml = simplexml_load_file( self::SAMPLE );
		if ( ! $xml ) {
			throw new \RuntimeException( 'Could not read tec-sample.xml.' );
		}
		$ns = $xml->getNamespaces( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$offset = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ) + 1000;
		$moved  = array( '_EventVenueID', '_EventOrganizerID', '_thumbnail_id' );

		$counts = array(
			'events'     => 0,
			'venues'     => 0,
			'organizers' => 0,
			'categories' => array(),
			'offset'     => $offset,
		);
		$meta   = array();
		foreach ( $xml->channel->item as $item ) {
			$wp      = $item->children( $ns['wp'] );
			$content = $item->children( $ns['content'] );
			$excerpt = $item->children( $ns['excerpt'] );
			$id      = (int) $wp->post_id + $offset;
			$type    = (string) $wp->post_type;
			$parent  = (int) $wp->post_parent;

			self::insert_post(
				array(
					'ID'                => $id,
					'post_author'       => 1,
					'post_title'        => (string) $item->title,
					'post_content'      => (string) $content->encoded,
					'post_excerpt'      => (string) $excerpt->encoded,
					'post_date'         => (string) $wp->post_date,
					'post_date_gmt'     => (string) $wp->post_date_gmt,
					'post_modified'     => (string) $wp->post_modified,
					'post_modified_gmt' => (string) $wp->post_modified_gmt,
					'post_name'         => (string) $wp->post_name,
					'post_status'       => (string) $wp->status,
					'post_parent'       => $parent ? $parent + $offset : 0,
					'post_type'         => $type,
					'comment_status'    => (string) $wp->comment_status,
					'ping_status'       => (string) $wp->ping_status,
				)
			);
			$key = array(
				'tribe_events'    => 'events',
				'tribe_venue'     => 'venues',
				'tribe_organizer' => 'organizers',
			)[ $type ] ?? '';
			if ( $key ) {
				++$counts[ $key ];
			}

			foreach ( $wp->postmeta as $row ) {
				$key   = (string) $row->meta_key;
				$value = (string) $row->meta_value;
				if ( in_array( $key, $moved, true ) && ctype_digit( $value ) && '0' !== $value ) {
					$value = (string) ( (int) $value + $offset );
				}
				$meta[] = $wpdb->prepare( '(%d, %s, %s)', $id, $key, $value );
			}
			foreach ( $item->category as $category ) {
				$taxonomy = (string) $category['domain'];
				$slug     = (string) $category['nicename'];
				self::link_term( $id, $taxonomy, $slug, (string) $category );
				if ( 'tribe_events_cat' === $taxonomy ) {
					$counts['categories'][ $slug ] = $slug;
				}
			}
		}
		foreach ( array_chunk( $meta, 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ', ', $chunk ) );
		}
		$counts['categories'] = array_values( $counts['categories'] );
		wp_cache_flush();
		return $counts;
	}

	/**
	 * Adds one old event with sensible defaults.
	 *
	 * @param array<string, mixed> $post Post fields to change.
	 * @param array<string, mixed> $meta Meta to add or change; arrays add one row per value.
	 * @return int Post ID.
	 */
	public static function add_event( array $post = array(), array $meta = array() ): int {
		$id = self::insert_post(
			array_merge(
				array(
					'post_title'  => 'Old event',
					'post_name'   => 'old-event-' . wp_generate_password( 6, false ),
					'post_status' => 'publish',
					'post_type'   => 'tribe_events',
				),
				$post
			)
		);
		self::add_meta(
			$id,
			array_merge(
				array(
					'_EventStartDate'    => '2027-03-14 19:00:00',
					'_EventEndDate'      => '2027-03-14 21:00:00',
					'_EventStartDateUTC' => '2027-03-14 19:00:00',
					'_EventEndDateUTC'   => '2027-03-14 21:00:00',
					'_EventTimezone'     => 'UTC',
				),
				$meta
			)
		);
		return $id;
	}

	/**
	 * Adds one old venue or organizer.
	 *
	 * @param string               $type tribe_venue or tribe_organizer.
	 * @param string               $title Title.
	 * @param array<string, mixed> $meta  Meta.
	 * @return int Post ID.
	 */
	public static function add_place( string $type, string $title, array $meta = array() ): int {
		$id = self::insert_post(
			array(
				'post_title'  => $title,
				'post_name'   => sanitize_title( $title ),
				'post_status' => 'publish',
				'post_type'   => $type,
			)
		);
		self::add_meta( $id, $meta );
		return $id;
	}

	/**
	 * Adds a version 6 series: one row per date in the occurrences table.
	 *
	 * @param int                                     $post_id Old event ID.
	 * @param array<int, array{0: string, 1: string}> $dates   Local start and end, Y-m-d H:i:s.
	 * @param string                                  $tz      Time zone the dates are in.
	 * @param string                                  $rset    Rule set, or ''.
	 */
	public static function add_occurrences( int $post_id, array $dates, string $tz = 'UTC', string $rset = '' ): void {
		global $wpdb;
		$utc   = new \DateTimeZone( 'UTC' );
		$zone  = new \DateTimeZone( $tz );
		$first = $dates[0];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->prefix . 'tec_events',
			array(
				'post_id'        => $post_id,
				'start_date'     => $first[0],
				'end_date'       => $first[1],
				'timezone'       => $tz,
				'start_date_utc' => ( new \DateTimeImmutable( $first[0], $zone ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'rset'           => $rset,
			)
		);
		$event_id = (int) $wpdb->insert_id;
		$rows     = array();
		foreach ( $dates as [ $start, $end ] ) {
			$start_utc = ( new \DateTimeImmutable( $start, $zone ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$end_utc   = ( new \DateTimeImmutable( $end, $zone ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$rows[]    = $wpdb->prepare( '(%d, %d, %s, %s, %s, %s, %d, %s)', $event_id, $post_id, $start, $start_utc, $end, $end_utc, strtotime( $end ) - strtotime( $start ), md5( $start ) );
		}
		foreach ( array_chunk( $rows, 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			$wpdb->query( "INSERT INTO {$wpdb->prefix}tec_occurrences (event_id, post_id, start_date, start_date_utc, end_date, end_date_utc, duration, hash) VALUES " . implode( ', ', $chunk ) );
		}
	}

	/**
	 * Adds a Pro series page and links events to it, as Pro 6 and later do.
	 *
	 * @param string                $slug      Series slug.
	 * @param int[]                 $event_ids Old event IDs in the series.
	 * @param array<string, string> $post Other post fields.
	 * @return int Series post ID.
	 */
	public static function add_pro_series( string $slug, array $event_ids, array $post = array() ): int {
		global $wpdb;
		$id = self::insert_post(
			$post + array(
				'post_title'  => 'Old series',
				'post_name'   => $slug,
				'post_status' => 'publish',
				'post_type'   => 'tribe_event_series',
			)
		);
		foreach ( $event_ids as $event_post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$wpdb->prefix . 'tec_series_relationships',
				array(
					'series_post_id' => $id,
					'event_id'       => 0,
					'event_post_id'  => $event_post_id,
				)
			);
		}
		return $id;
	}

	/**
	 * Adds an old category.
	 *
	 * @param string $name      Name.
	 * @param int    $parent_id Parent term ID.
	 * @return int Term ID.
	 */
	public static function add_category( string $name, int $parent_id = 0 ): int {
		global $wpdb;
		$slug = sanitize_title( $name );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->terms,
			array(
				'name' => $name,
				'slug' => $slug,
			)
		);
		$term_id = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->term_taxonomy,
			array(
				'term_id'     => $term_id,
				'taxonomy'    => 'tribe_events_cat',
				'description' => '',
				'parent'      => $parent_id,
			)
		);
		// phpcs:enable
		return $term_id;
	}

	/**
	 * Links a post to a term, creating the term when needed.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @param string $slug     Term slug.
	 * @param string $name     Term name.
	 */
	public static function link_term( int $post_id, string $taxonomy, string $slug, string $name = '' ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$tt_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT tt.term_taxonomy_id FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = %s AND t.slug = %s", $taxonomy, $slug ) );
		if ( ! $tt_id ) {
			$wpdb->insert(
				$wpdb->terms,
				array(
					'name' => '' !== $name ? $name : $slug,
					'slug' => $slug,
				)
			);
			$wpdb->insert(
				$wpdb->term_taxonomy,
				array(
					'term_id'     => (int) $wpdb->insert_id,
					'taxonomy'    => $taxonomy,
					'description' => '',
				)
			);
			$tt_id = (int) $wpdb->insert_id;
		}
		$wpdb->replace(
			$wpdb->term_relationships,
			array(
				'object_id'        => $post_id,
				'term_taxonomy_id' => $tt_id,
			)
		);
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->term_taxonomy} SET count = count + 1 WHERE term_taxonomy_id = %d", $tt_id ) );
		// phpcs:enable
	}

	/**
	 * A fingerprint of every row the old plugin owns: its posts, their meta,
	 * comments and term links, its categories and its custom tables.
	 */
	public static function fingerprint(): string {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test helper; the ID lists are cast to integers.
		$ids   = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('tribe_events', 'tribe_venue', 'tribe_organizer')" ) );
		$in    = $ids ? implode( ',', $ids ) : '0';
		$cat   = "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat'";
		$parts = array(
			$wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE ID IN ({$in}) ORDER BY ID", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} WHERE post_id IN ({$in}) ORDER BY meta_id", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->comments} WHERE comment_post_ID IN ({$in}) ORDER BY comment_ID", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->term_relationships} WHERE object_id IN ({$in}) ORDER BY object_id, term_taxonomy_id", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->terms} WHERE term_id IN ({$cat}) ORDER BY term_id", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'tribe_events_cat' ORDER BY term_id", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->termmeta} WHERE term_id IN ({$cat}) ORDER BY meta_id", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->prefix}tec_events ORDER BY event_id", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->prefix}tec_occurrences ORDER BY occurrence_id", ARRAY_A ),
			get_option( 'tribe_events_calendar_options' ),
		);
		// phpcs:enable
		return md5( serialize( $parts ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	/**
	 * Inserts a post row as the old plugin left it.
	 *
	 * @param array<string, mixed> $fields Columns.
	 * @return int Post ID.
	 */
	private static function insert_post( array $fields ): int {
		global $wpdb;
		$now    = '2026-12-01 10:00:00';
		$fields = array_merge(
			array(
				'post_author'           => 1,
				'post_date'             => $now,
				'post_date_gmt'         => $now,
				'post_modified'         => $now,
				'post_modified_gmt'     => $now,
				'post_content'          => '',
				'post_excerpt'          => '',
				'to_ping'               => '',
				'pinged'                => '',
				'post_content_filtered' => '',
			),
			$fields
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $wpdb->posts, $fields );
		return (int) ( $fields['ID'] ?? $wpdb->insert_id );
	}

	/**
	 * Adds meta rows. An array value adds one row per item, as the old plugin
	 * does for organizers.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $meta    Key => value.
	 */
	public static function add_meta( int $post_id, array $meta ): void {
		global $wpdb;
		foreach ( $meta as $key => $value ) {
			if ( null === $value ) {
				continue; // Null leaves the key out.
			}
			foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
				$wpdb->insert(
					$wpdb->postmeta,
					array(
						'post_id'    => $post_id,
						'meta_key'   => $key,
						'meta_value' => (string) $one,
					)
				);
				// phpcs:enable
			}
		}
	}
}
