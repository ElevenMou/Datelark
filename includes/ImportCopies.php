<?php
/**
 * What every importer needs: marks on the copies, finding them again, telling
 * edited copies apart, one lock, and undo.
 *
 * Used by Importer (The Events Calendar, marks "tec:…") and FileImport (files,
 * marks "file:…"). Each only ever selects its own marks, so one never touches
 * what the other made.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Marks, finds, saves and removes imported items.
 */
final class ImportCopies {

	/**
	 * Post, term and comment meta: where a copy came from, such as "tec:event:123".
	 */
	public const SOURCE_META = '_datelark_source';

	/**
	 * Post and term meta: the run the copy belongs to. For The Events Calendar
	 * that is the run that last wrote it; for a file, the import that created it.
	 */
	public const RUN_META = '_datelark_import_run';

	/**
	 * Post meta: the copy's modified time (GMT) right after the import wrote it.
	 */
	public const AT_META = '_datelark_imported_at';

	/**
	 * Post meta on a draft that is only a draft because its series is not shown
	 * yet, or because its import has not finished. It is published along with them.
	 */
	public const WAITING_META = '_datelark_import_waiting';

	/**
	 * Post meta: fingerprint of what the import wrote, to skip unchanged copies.
	 */
	public const HASH_META = '_datelark_import_hash';

	/**
	 * Term meta on an existing category reused for an old one. Undo removes the
	 * meta but never the term, which was there before.
	 */
	public const LINKED_META = '_datelark_linked_source';

	/**
	 * Items per batch.
	 */
	public const BATCH = 50;

	/**
	 * Undo phases that remove posts, and their post type.
	 */
	private const POST_PHASES = array(
		'events'     => PostTypes::EVENT,
		'venues'     => PostTypes::VENUE,
		'organizers' => PostTypes::ORGANIZER,
	);

	/**
	 * Undo phases that remove terms: the word in their mark, and the taxonomy.
	 */
	private const TERM_PHASES = array(
		'categories' => array( 'category', PostTypes::CATEGORY ),
		'tags'       => array( 'tag', 'post_tag' ),
	);

	/**
	 * Copies found in this request, by source mark.
	 *
	 * @var array<string, int>
	 */
	private static array $copies = array();

	/**
	 * Forgets the copies found so far. Each batch starts fresh, so a copy
	 * deleted in between (by an undo, or by hand) is never reused.
	 */
	public static function reset(): void {
		self::$copies = array();
	}

	/**
	 * Remembers a copy just made or linked.
	 *
	 * @param string $source Source mark.
	 * @param int    $id     Post or term ID.
	 */
	public static function remember( string $source, int $id ): void {
		self::$copies[ $source ] = $id;
	}

	/**
	 * Looks up many posts at once, so post_copy() needs no query for them.
	 *
	 * @param string[] $sources Source marks.
	 */
	public static function prime_posts( array $sources ): void {
		global $wpdb;
		foreach ( array_chunk( array_values( array_unique( $sources ) ), 500 ) as $chunk ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- import only; only placeholders are interpolated.
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
					WHERE m.meta_key = %s AND m.meta_value IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%s' ) ) . ') ORDER BY m.post_id DESC',
					array_merge( array( self::SOURCE_META ), $chunk )
				)
			);
			// phpcs:enable
			$ids = array();
			foreach ( $chunk as $source ) {
				self::$copies[ $source ] = 0;
			}
			foreach ( $rows as $row ) {
				self::$copies[ (string) $row->meta_value ] = (int) $row->post_id;
				$ids[]                                     = (int) $row->post_id;
			}
			_prime_post_caches( $ids, false, true );
		}
	}

	/**
	 * The copy made for a source mark, or 0.
	 *
	 * @param string $source Source mark.
	 */
	public static function post_copy( string $source ): int {
		if ( isset( self::$copies[ $source ] ) ) {
			return self::$copies[ $source ];
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- import only, indexed by meta_key.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s ORDER BY m.post_id ASC LIMIT 1", self::SOURCE_META, $source ) );
		if ( $id ) {
			self::$copies[ $source ] = $id;
		}
		return $id;
	}

	/**
	 * The Datelark category made for, or linked to, a source mark, or 0.
	 *
	 * @param string $source Source mark.
	 */
	public static function term_copy( string $source ): int {
		if ( isset( self::$copies[ $source ] ) ) {
			return self::$copies[ $source ];
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT m.term_id FROM {$wpdb->termmeta} m
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = m.term_id AND tt.taxonomy = %s
				WHERE m.meta_key IN (%s, %s) AND m.meta_value = %s ORDER BY m.term_id ASC LIMIT 1",
				PostTypes::CATEGORY,
				self::SOURCE_META,
				self::LINKED_META,
				$source
			)
		);
		if ( $id ) {
			self::$copies[ $source ] = $id;
		}
		return $id;
	}

	/**
	 * Whether a copy was changed after the import last wrote it.
	 *
	 * @param int $post_id Copy's ID.
	 */
	public static function is_edited( int $post_id ): bool {
		$at       = (string) get_post_meta( $post_id, self::AT_META, true );
		$modified = (string) get_post_field( 'post_modified_gmt', $post_id );
		return '' !== $at && $modified > $at;
	}

	/**
	 * Creates a copy, or writes an existing one again. Call finish() once its
	 * terms and comments are saved too.
	 *
	 * @param int                  $copy    Existing copy, or 0.
	 * @param array<string, mixed> $postarr Post fields and meta_input, not slashed.
	 * @param string[]             $clear   Meta keys to remove from an existing copy.
	 * @return int|\WP_Error Post ID.
	 */
	public static function save( int $copy, array $postarr, array $clear = array() ) {
		if ( ! $copy ) {
			return wp_insert_post( wp_slash( $postarr ), true );
		}
		// Until this copy is fully written again it has no fingerprint, so a
		// batch that dies halfway leaves it to be rewritten, never "unchanged"
		// or "edited by you".
		delete_post_meta( $copy, self::HASH_META );
		foreach ( array_merge( self::cleared_keys( $postarr['meta_input'] ), $clear ) as $key ) {
			delete_post_meta( $copy, $key );
		}
		delete_post_meta( $copy, self::AT_META );
		$postarr['ID'] = $copy;
		return wp_update_post( wp_slash( $postarr ), true );
	}

	/**
	 * Meta that is only written when set, and is empty now: one cleared at the
	 * source goes from the copy too.
	 *
	 * @param array<string, mixed> $meta Meta about to be written.
	 * @return string[]
	 */
	private static function cleared_keys( array $meta ): array {
		$keys = array();
		foreach ( array( Featured::META, Hidden::META, '_datelark_status_reason' ) as $key ) {
			if ( empty( $meta[ $key ] ) ) {
				$keys[] = $key;
			}
		}
		// So is a repeat rule: a series copied by its dates has none.
		if ( empty( $meta['_datelark_rrule'] ) ) {
			$keys[] = '_datelark_rrule';
			$keys[] = '_datelark_exdates';
		}
		return $keys;
	}

	/**
	 * Marks a copy as fully written. Runs last, once the post, its terms and
	 * comments are all saved.
	 *
	 * @param int    $post_id Copy's ID.
	 * @param string $hash    Fingerprint of what was written.
	 */
	public static function finish( int $post_id, string $hash ): void {
		clean_post_cache( $post_id );
		update_post_meta( $post_id, self::HASH_META, $hash );
		update_post_meta( $post_id, self::AT_META, (string) get_post_field( 'post_modified_gmt', $post_id ) );
	}

	/**
	 * Publishes a copy that was saved as a draft. WordPress gives a post its
	 * address when it is saved, never to a draft, and not when it is published
	 * this way. Saving it again would make it look edited.
	 *
	 * @param int $post_id Copy's ID.
	 */
	public static function publish( int $post_id ): void {
		global $wpdb;
		$post = get_post( $post_id );
		if ( $post && '' === $post->post_name ) {
			$name = wp_unique_post_slug( sanitize_title( $post->post_title, (string) $post_id ), $post_id, 'publish', $post->post_type, 0 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the cache is cleared below.
			$wpdb->update( $wpdb->posts, array( 'post_name' => $name ), array( 'ID' => $post_id ) );
			clean_post_cache( $post_id );
		}
		wp_publish_post( $post_id );
	}

	/**
	 * Undo progress before its first batch.
	 *
	 * @param string $phase  First phase.
	 * @param string $prefix Source marks to remove, such as "tec:".
	 * @param string $run    Only copies of this run; '' for all.
	 * @return array{phase: string, after: int, removed: int, kept: array, total: int}
	 */
	public static function undo_start( string $phase, string $prefix, string $run = '' ): array {
		return array(
			'phase'   => $phase,
			'after'   => 0,
			'removed' => 0,
			'kept'    => array(),
			'total'   => self::count( $prefix, $run ),
		);
	}

	/**
	 * One undo batch of one phase: deletes marked copies, keeping what the
	 * site owner edited, visitors commented on or other events still use.
	 *
	 * @param array<string, mixed> $undo        Undo progress.
	 * @param bool                 $also_edited Also delete edited events.
	 * @param string[]             $phases      Phases in order: events first, so shared items can be checked.
	 * @param string               $prefix      Source marks to remove, such as "tec:".
	 * @param string               $run         Only copies of this run; '' for all.
	 * @return array<string, mixed> Undo progress; phase '' when done.
	 */
	public static function undo_step( array $undo, bool $also_edited, array $phases, string $prefix, string $run = '' ): array {
		$phase = (string) $undo['phase'];
		$ids   = isset( self::TERM_PHASES[ $phase ] )
			? self::marked_terms( $prefix . self::TERM_PHASES[ $phase ][0] . ':', $run, (int) $undo['after'] )
			: self::marked_posts( self::POST_PHASES[ $phase ], $prefix, $run, (int) $undo['after'] );

		foreach ( $ids as $id ) {
			if ( isset( self::TERM_PHASES[ $phase ] ) ) {
				list( $type, $taxonomy ) = self::TERM_PHASES[ $phase ];
				if ( self::term_in_use( $id, $taxonomy ) ) {
					$undo['kept'][] = array(
						'type'   => $type,
						'new_id' => $id,
						'reason' => 'in_use',
					);
					continue;
				}
				wp_delete_term( $id, $taxonomy );
				++$undo['removed'];
				continue;
			}

			$reason = self::reason_to_keep( $id, self::POST_PHASES[ $phase ], $also_edited );
			if ( '' !== $reason ) {
				$undo['kept'][] = array(
					'type'   => rtrim( $phase, 's' ),
					'new_id' => $id,
					'title'  => (string) get_the_title( $id ),
					'reason' => $reason,
				);
				continue;
			}
			// Deleting a post never deletes its images: they stay in the Media Library.
			wp_delete_post( $id, true );
			++$undo['removed'];
		}

		if ( count( $ids ) < self::BATCH ) {
			$index         = array_search( $phase, $phases, true );
			$undo['phase'] = $phases[ (int) $index + 1 ] ?? '';
			$undo['after'] = 0;
		} else {
			$undo['after'] = (int) end( $ids );
		}
		return $undo;
	}

	/**
	 * Whether an imported event can go: nobody edited it or commented on it.
	 *
	 * @param int $id Post ID.
	 */
	public static function is_untouched( int $id ): bool {
		return '' === self::reason_to_keep( $id, PostTypes::EVENT, false );
	}

	/**
	 * Why undo should leave a post, or ''.
	 *
	 * @param int    $id          Post ID.
	 * @param string $post_type   Its type.
	 * @param bool   $also_edited Also delete edited events.
	 */
	private static function reason_to_keep( int $id, string $post_type, bool $also_edited ): string {
		if ( ! $also_edited && self::is_edited( $id ) ) {
			return 'edited';
		}
		if ( ! $also_edited && PostTypes::EVENT === $post_type && self::has_new_comments( $id ) ) {
			// Comments written on the new page are visitors' words, not the import's.
			return 'new_comments';
		}
		if ( PostTypes::VENUE === $post_type && self::venue_in_use( $id ) ) {
			return 'in_use';
		}
		if ( PostTypes::ORGANIZER === $post_type && self::organizer_in_use( $id ) ) {
			return 'in_use';
		}
		return '';
	}

	/**
	 * The next marked posts of a type.
	 *
	 * @param string $post_type Post type.
	 * @param string $prefix    Start of the source mark.
	 * @param string $run       Only this run; '' for all.
	 * @param int    $after     After this ID.
	 * @return int[]
	 */
	private static function marked_posts( string $post_type, string $prefix, string $run, int $after ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s
				WHERE p.post_type = %s AND m.meta_value LIKE %s AND p.ID > %d AND ( %s = '' OR r.meta_value = %s )
				ORDER BY p.ID ASC LIMIT %d",
				self::SOURCE_META,
				self::RUN_META,
				$post_type,
				$wpdb->esc_like( $prefix ) . '%',
				$after,
				$run,
				$run,
				self::BATCH
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * The next marked terms.
	 *
	 * @param string $prefix Start of the source mark.
	 * @param string $run    Only this run; '' for all.
	 * @param int    $after  After this ID.
	 * @return int[]
	 */
	private static function marked_terms( string $prefix, string $run, int $after ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT m.term_id FROM {$wpdb->termmeta} m
				LEFT JOIN {$wpdb->termmeta} r ON r.term_id = m.term_id AND r.meta_key = %s
				WHERE m.meta_key = %s AND m.meta_value LIKE %s AND m.term_id > %d AND ( %s = '' OR r.meta_value = %s )
				ORDER BY m.term_id ASC LIMIT %d",
				self::RUN_META,
				self::SOURCE_META,
				$wpdb->esc_like( $prefix ) . '%',
				$after,
				$run,
				$run,
				self::BATCH
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * How many marked posts and terms exist.
	 *
	 * @param string $prefix Start of the source mark, such as "tec:".
	 * @param string $run    Only this run; '' for all.
	 */
	public static function count( string $prefix, string $run = '' ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				LEFT JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s
				WHERE m.meta_key = %s AND m.meta_value LIKE %s AND p.post_type IN (%s, %s, %s) AND ( %s = '' OR r.meta_value = %s )",
				self::RUN_META,
				self::SOURCE_META,
				$wpdb->esc_like( $prefix ) . '%',
				PostTypes::EVENT,
				PostTypes::VENUE,
				PostTypes::ORGANIZER,
				$run,
				$run
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$terms = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->termmeta} m
				LEFT JOIN {$wpdb->termmeta} r ON r.term_id = m.term_id AND r.meta_key = %s
				WHERE m.meta_key = %s AND m.meta_value LIKE %s AND ( %s = '' OR r.meta_value = %s )",
				self::RUN_META,
				self::SOURCE_META,
				$wpdb->esc_like( $prefix ) . '%',
				$run,
				$run
			)
		);
		return $posts + $terms;
	}

	/**
	 * Whether a copy has comments that the import did not copy.
	 *
	 * @param int $post_id Copy's ID.
	 */
	private static function has_new_comments( int $post_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT c.comment_ID FROM {$wpdb->comments} c
				LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = %s
				WHERE c.comment_post_ID = %d AND m.meta_id IS NULL LIMIT 1",
				self::SOURCE_META,
				$post_id
			)
		);
	}

	/**
	 * Whether any remaining event uses a venue.
	 *
	 * @param int $venue_id Venue ID.
	 */
	private static function venue_in_use( int $venue_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s WHERE m.meta_key = '_datelark_venue_id' AND m.meta_value = %s LIMIT 1", PostTypes::EVENT, (string) $venue_id ) );
	}

	/**
	 * Whether any remaining event lists an organizer. The list is saved serialized.
	 *
	 * @param int $organizer_id Organizer ID.
	 */
	private static function organizer_in_use( int $organizer_id ): bool {
		global $wpdb;
		// The LIKE narrows the rows; it also matches list positions, so each list is read to be sure.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lists = (array) $wpdb->get_col( $wpdb->prepare( "SELECT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s WHERE m.meta_key = '_datelark_organizer_ids' AND m.meta_value LIKE %s", PostTypes::EVENT, '%' . $wpdb->esc_like( 'i:' . $organizer_id . ';' ) . '%' ) );
		foreach ( $lists as $list ) {
			if ( in_array( $organizer_id, array_map( 'intval', (array) maybe_unserialize( $list ) ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether any post still has a term.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	private static function term_in_use( int $term_id, string $taxonomy ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d AND tt.taxonomy = %s LIMIT 1", $term_id, $taxonomy ) );
	}

	/**
	 * Takes the import lock. Every importer shares it, so two batches never run at once.
	 */
	public static function lock(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $wpdb->prefix . 'datelark_import' ) );
	}

	/**
	 * Releases the import lock.
	 */
	public static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wpdb->prefix . 'datelark_import' ) );
	}

	/**
	 * The error for a batch that finds another one running.
	 */
	public static function busy(): \WP_Error {
		return new \WP_Error( 'datelark_import_busy', __( 'Another import step is running. Wait a moment and try again.', 'datelark' ), array( 'status' => 409 ) );
	}
}
