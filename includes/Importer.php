<?php
/**
 * Copies events from The Events Calendar into Datelark.
 *
 * The steps, and the order items are copied in:
 *
 *   scan ──> dry run (nothing written) ──> import in batches ──> report
 *                                             │
 *                         categories → venues → organizers → events
 *                                             │
 *                                   undo  or  keep the import
 *
 * Every copy carries _datelark_source ("tec:event:123"), so a rerun finds
 * what it made before: untouched copies are updated, new old events are
 * added, and copies edited since the import are left alone. Undo deletes
 * only marked copies. The old plugin's posts, meta, terms and tables are
 * only ever read (see TecSource).
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the import, its dry run and its undo.
 */
final class Importer {

	/**
	 * Option holding the last run: progress, counts and items to check. Not autoloaded.
	 */
	public const STATE_OPTION = 'datelark_import_tec';

	/**
	 * Option holding the redirect switch and the old address words.
	 */
	public const REDIRECTS_OPTION = 'datelark_tec_redirects';

	/**
	 * Post, term and comment meta: where a copy came from, such as "tec:event:123".
	 */
	public const SOURCE_META = '_datelark_source';

	/**
	 * Post and term meta: the run that last wrote the copy.
	 */
	public const RUN_META = '_datelark_import_run';

	/**
	 * Post meta: the copy's modified time (GMT) right after the import wrote it.
	 */
	public const AT_META = '_datelark_imported_at';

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
	 * Term meta: the old category's slug, so old shortcodes still find the
	 * category after it is renamed and the old data is deleted.
	 */
	public const SLUG_META = '_datelark_source_slug';

	/**
	 * Items per batch.
	 */
	public const BATCH = 50;

	/**
	 * Most items to check kept in the run log.
	 */
	public const MAX_ITEMS = 2000;

	/**
	 * Copy order, so every link points to a copy that already exists.
	 */
	public const PHASES = array( 'categories', 'venues', 'organizers', 'events' );

	/**
	 * Undo order: events first, so shared venues and categories can be checked.
	 */
	public const UNDO_PHASES = array( 'events', 'venues', 'organizers', 'categories' );

	/**
	 * Copies of old items found in this request, by source mark.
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
	 * What the scan shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function scan(): array {
		$pages = array_map(
			static function ( array $page ) {
				$page['edit'] = (string) get_edit_post_link( $page['id'], 'raw' );
				$page        += OldShortcodes::check( $page['content'] );
				unset( $page['content'] );
				return $page;
			},
			TecSource::pages_with_old_content()
		);
		// A page that only prints a shortcode's name holds nothing old.
		$pages = array_values( array_filter( $pages, static fn( $page ) => $page['found'] ) );
		return array(
			'has_data'   => TecSource::has_data(),
			'counts'     => TecSource::counts(),
			'pages'      => $pages,
			'tec_active' => post_type_exists( TecSource::EVENT ),
			'state'      => self::public_state(),
			'redirects'  => self::redirects_enabled(),
		);
	}

	/**
	 * The run log, with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		return array_merge(
			array(
				'run'         => '',
				'status'      => 'none',
				'kept'        => false,
				'started_at'  => '',
				'finished_at' => '',
				'cursor'      => array(
					'phase' => self::PHASES[0],
					'after' => 0,
				),
				'processed'   => 0,
				'total'       => 0,
				'counts'      => array(),
				'items'       => array(),
				'seo'         => array(),
				'undo'        => array(),
			),
			is_array( $state ) ? $state : array()
		);
	}

	/**
	 * The run log as the screen needs it.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_state(): array {
		$state = self::state();
		unset( $state['cursor'] );
		$state['redirects'] = self::redirects_enabled();
		return $state;
	}

	/**
	 * One dry-run batch. Nothing is written.
	 *
	 * @param array{phase?: string, after?: int} $cursor Where to go on from; empty to start.
	 * @return array{cursor: array, done: bool, items: array, processed: int, total: int}
	 */
	public static function preview( array $cursor ): array {
		self::reset();
		$cursor = self::clean_cursor( $cursor );
		$result = self::step( true, $cursor, '' );
		return array(
			'cursor'    => $result['cursor'],
			'done'      => $result['done'],
			'items'     => $result['items'],
			'processed' => count( $result['items'] ),
			'total'     => self::total(),
		);
	}

	/**
	 * One import batch. Goes on with the current run; starts a new one when
	 * asked to, or when there was never a run.
	 *
	 * @param bool $restart Start a new run.
	 * @return array<string, mixed>|\WP_Error The run log after the batch.
	 */
	public static function batch( bool $restart = false ) {
		if ( ! self::lock() ) {
			return self::busy();
		}
		self::reset();
		try {
			$state = self::state();
			if ( $restart || 'none' === $state['status'] ) {
				$state = self::start_run( $state );
			} elseif ( 'running' !== $state['status'] ) {
				return self::public_state();
			}

			wp_defer_term_counting( true );
			$kses = self::suspend_kses();
			try {
				$result = self::step( false, $state['cursor'], $state['run'] );
			} finally {
				self::restore_kses( $kses );
				wp_defer_term_counting( false );
			}

			foreach ( $result['items'] as $item ) {
				$type                             = $item['type'];
				$act                              = $item['action'];
				$state['counts'][ $type ][ $act ] = ( $state['counts'][ $type ][ $act ] ?? 0 ) + 1;
				foreach ( $item['seo'] as $plugin ) {
					$state['seo'][ $plugin ] = ( $state['seo'][ $plugin ] ?? 0 ) + 1;
				}
				if ( ( $item['warnings'] || $item['repeat'] || in_array( $act, array( 'kept', 'skip' ), true ) ) && count( $state['items'] ) < self::MAX_ITEMS ) {
					$state['items'][] = $item;
				}
			}
			$state['processed'] += count( $result['items'] );
			$state['cursor']     = $result['cursor'];
			if ( $result['done'] ) {
				$state['status']      = 'done';
				$state['finished_at'] = gmdate( 'Y-m-d H:i:s' );
				$state['processed']   = max( $state['processed'], $state['total'] );
				OldShortcodes::set_answered( true );
			}
			update_option( self::STATE_OPTION, $state, false );
			return self::public_state();
		} finally {
			self::unlock();
		}
	}

	/**
	 * One undo batch: deletes marked copies, keeping what other events still use.
	 *
	 * @param bool $also_edited Also delete events edited since the import.
	 * @return array<string, mixed>|\WP_Error The run log after the batch.
	 */
	public static function undo( bool $also_edited = false ) {
		if ( ! self::lock() ) {
			return self::busy();
		}
		self::reset();
		try {
			// Read the log inside the lock, so a batch or a "keep" in another tab is seen.
			$state = self::state();
			if ( 'none' === $state['status'] ) {
				return new \WP_Error( 'datelark_import_none', __( 'There is no import to undo.', 'datelark' ), array( 'status' => 409 ) );
			}
			if ( $state['kept'] ) {
				return new \WP_Error( 'datelark_import_kept', __( 'This import was kept, so it can no longer be undone.', 'datelark' ), array( 'status' => 409 ) );
			}
			if ( 'undoing' !== $state['status'] ) {
				$state['status'] = 'undoing';
				$state['undo']   = array(
					'phase'   => self::UNDO_PHASES[0],
					'after'   => 0,
					'removed' => 0,
					'kept'    => array(),
					'total'   => self::count_copies(),
				);
			}
			// Undo turns the redirects off at once: the pages they point to are going.
			self::set_redirects( false );
			OldShortcodes::set_answered( false );

			wp_defer_term_counting( true );
			$undo = self::undo_step( $state['undo'], $also_edited );
			wp_defer_term_counting( false );

			$state['undo'] = $undo;
			if ( '' === $undo['phase'] ) {
				$state['status']      = 'undone';
				$state['finished_at'] = gmdate( 'Y-m-d H:i:s' );
				self::forget_linked_terms();
			}
			update_option( self::STATE_OPTION, $state, false );
			Occurrences::flush_cache();
			return self::public_state();
		} finally {
			self::unlock();
		}
	}

	/**
	 * Keeps the import: the undo button goes away. Only a finished import
	 * can be kept; a running import or undo has to finish first.
	 *
	 * @return array<string, mixed>|\WP_Error The run log.
	 */
	public static function keep() {
		if ( ! self::lock() ) {
			return self::busy();
		}
		try {
			$state = self::state();
			if ( 'done' !== $state['status'] ) {
				return new \WP_Error( 'datelark_import_not_done', __( 'Only a finished import can be kept.', 'datelark' ), array( 'status' => 409 ) );
			}
			$state['kept'] = true;
			update_option( self::STATE_OPTION, $state, false );
			return self::public_state();
		} finally {
			self::unlock();
		}
	}

	/**
	 * Whether old addresses are redirected.
	 */
	public static function redirects_enabled(): bool {
		$option = get_option( self::REDIRECTS_OPTION, array() );
		return is_array( $option ) && ! empty( $option['enabled'] );
	}

	/**
	 * Turns the redirects on or off, and saves the old address words with them,
	 * so they still work after the old plugin and its settings are deleted.
	 *
	 * @param bool $enabled On or off.
	 */
	public static function set_redirects( bool $enabled ): void {
		$option = get_option( self::REDIRECTS_OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		$slugs  = TecSource::slugs();
		// Keep words saved earlier when the old settings are gone.
		if ( ! get_option( TecSource::SETTINGS_OPTION ) && isset( $option['slugs'] ) ) {
			$slugs = (array) $option['slugs'];
		}
		update_option(
			self::REDIRECTS_OPTION,
			array(
				'enabled' => $enabled,
				'slugs'   => $slugs,
			),
			false // Read only on "not found" pages.
		);
	}

	/**
	 * Every copy, for the report and its CSV file.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function report(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, p.post_title, p.post_status, m.meta_value AS source FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type IN (%s, %s, %s) AND m.meta_value LIKE %s
				ORDER BY FIELD(p.post_type, %s, %s, %s), p.ID ASC",
				self::SOURCE_META,
				PostTypes::EVENT,
				PostTypes::VENUE,
				PostTypes::ORGANIZER,
				$wpdb->esc_like( 'tec:' ) . '%',
				PostTypes::EVENT,
				PostTypes::VENUE,
				PostTypes::ORGANIZER
			)
		);

		$notes = array();
		foreach ( self::state()['items'] as $item ) {
			$notes[ $item['type'] . ':' . $item['old_id'] ] = $item;
		}

		$report = array();
		foreach ( $rows as $row ) {
			$parts    = explode( ':', (string) $row->source );
			$type     = $parts[1] ?? '';
			$old_id   = (int) ( $parts[2] ?? 0 );
			$item     = $notes[ $type . ':' . $old_id ] ?? null;
			$report[] = array(
				'type'     => $type,
				'old_id'   => $old_id,
				'new_id'   => (int) $row->ID,
				'title'    => (string) $row->post_title,
				'status'   => (string) $row->post_status,
				'link'     => PostTypes::EVENT === $row->post_type ? (string) get_permalink( (int) $row->ID ) : '',
				'edit'     => (string) get_edit_post_link( (int) $row->ID, 'raw' ),
				'action'   => $item ? $item['action'] : 'imported',
				'warnings' => $item ? $item['warnings'] : array(),
				'repeat'   => $item['repeat'] ?? null,
			);
		}
		return $report;
	}

	/**
	 * Does one batch of one phase.
	 *
	 * @param bool                             $dry_run Write nothing.
	 * @param array{phase: string, after: int} $cursor  Where to go on from.
	 * @param string                           $run     Run ID written on copies.
	 * @return array{cursor: array{phase: string, after: int}, done: bool, items: array<int, array<string, mixed>>}
	 */
	private static function step( bool $dry_run, array $cursor, string $run ): array {
		$phase = $cursor['phase'];
		$after = (int) $cursor['after'];
		$items = array();

		if ( 'categories' === $phase ) {
			foreach ( TecSource::categories() as $term ) {
				$items[] = self::category( $term, $dry_run, $run );
			}
			$next = self::next_cursor( $phase );
		} else {
			$type  = self::old_type( $phase );
			$posts = TecSource::posts( $type, $after, self::BATCH );
			if ( $posts ) {
				$items = self::posts( $phase, $posts, $dry_run, $run );
				$next  = array(
					'phase' => $phase,
					'after' => (int) max( array_keys( $posts ) ),
				);
				if ( count( $posts ) < self::BATCH ) {
					$next = self::next_cursor( $phase );
				}
			} else {
				$next = self::next_cursor( $phase );
			}
		}

		return array(
			'cursor' => $next,
			'done'   => '' === $next['phase'],
			'items'  => $items,
		);
	}

	/**
	 * Copies one old category.
	 *
	 * @param object $term    Old term.
	 * @param bool   $dry_run Write nothing.
	 * @param string $run     Run ID.
	 * @return array<string, mixed> Report item.
	 */
	private static function category( object $term, bool $dry_run, string $run ): array {
		$source = 'tec:category:' . $term->term_id;
		$item   = self::item( 'category', (int) $term->term_id, (string) $term->name );

		$copy = self::term_copy( $source );
		if ( $copy ) {
			// Categories are not updated on a rerun: the site owner may have renamed them.
			$item['action'] = 'unchanged';
			$item['new_id'] = $copy;
			if ( ! $dry_run ) {
				update_term_meta( $copy, self::SLUG_META, wp_slash( (string) $term->slug ) );
			}
			return $item;
		}

		$existing = term_exists( (string) $term->slug, PostTypes::CATEGORY );
		if ( $existing ) {
			$item['action'] = 'linked';
			$item['new_id'] = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
			if ( ! $dry_run ) {
				update_term_meta( $item['new_id'], self::LINKED_META, $source );
				update_term_meta( $item['new_id'], self::SLUG_META, wp_slash( (string) $term->slug ) );
				self::$copies[ $source ] = $item['new_id'];
			}
			return $item;
		}

		$item['action'] = 'create';
		if ( $dry_run ) {
			return $item;
		}

		$parent = $term->parent ? self::term_copy( 'tec:category:' . $term->parent ) : 0;
		$made   = wp_insert_term(
			wp_slash( (string) $term->name ),
			PostTypes::CATEGORY,
			wp_slash(
				array(
					'slug'        => (string) $term->slug,
					'description' => (string) $term->description,
					'parent'      => (int) $parent,
				)
			)
		);
		if ( is_wp_error( $made ) ) {
			$term_id = (int) $made->get_error_data( 'term_exists' );
			if ( $term_id ) {
				$item['action'] = 'linked';
				$item['new_id'] = $term_id;
				update_term_meta( $term_id, self::LINKED_META, $source );
				update_term_meta( $term_id, self::SLUG_META, wp_slash( (string) $term->slug ) );
				self::$copies[ $source ] = $term_id;
				return $item;
			}
			$item['action']     = 'skip';
			$item['warnings'][] = array(
				'code'    => 'error',
				'message' => $made->get_error_message(),
			);
			return $item;
		}
		$item['new_id'] = (int) $made['term_id'];
		update_term_meta( $item['new_id'], self::SOURCE_META, $source );
		update_term_meta( $item['new_id'], self::SLUG_META, wp_slash( (string) $term->slug ) );
		update_term_meta( $item['new_id'], self::RUN_META, $run );
		self::$copies[ $source ] = $item['new_id'];
		return $item;
	}

	/**
	 * Copies a batch of old venues, organizers or events.
	 *
	 * @param string             $phase   venues, organizers or events.
	 * @param array<int, object> $posts  Old posts, by ID.
	 * @param bool               $dry_run Write nothing.
	 * @param string             $run     Run ID.
	 * @return array<int, array<string, mixed>> Report items.
	 */
	private static function posts( string $phase, array $posts, bool $dry_run, string $run ): array {
		$ids   = array_keys( $posts );
		$meta  = TecSource::meta( $ids );
		$tags  = TecSource::term_ids( $ids, 'post_tag' );
		$cats  = 'events' === $phase ? TecSource::term_ids( $ids, TecSource::CATEGORY ) : array();
		$dates = 'events' === $phase ? TecSource::series_dates( $ids ) : array();
		$now   = Clock::now()->format( Meta::DATETIME_FORMAT );
		$type  = rtrim( $phase, 's' );

		$items = array();
		foreach ( $posts as $id => $post ) {
			$source = 'tec:' . $type . ':' . $id;
			$item   = self::item( $type, $id, (string) $post->post_title );

			if ( 'events' === $phase ) {
				$links  = self::event_links( $meta[ $id ], $dry_run );
				$links += array(
					'now'      => $now,
					'rule_set' => isset( $dates[ $id ] ) ? TecSource::rule_set( $id ) : '',
				);
				$mapped = TecMapper::event( $post, $meta[ $id ], $dates[ $id ] ?? array(), $links );
				$terms  = array(
					PostTypes::CATEGORY => self::category_copies( $cats[ $id ] ?? array() ),
					'post_tag'          => $tags[ $id ] ?? array(),
				);
				if ( isset( $dates[ $id ] ) ) {
					$item['series'] = count( $dates[ $id ] );
				}
			} else {
				$mapped = 'venues' === $phase ? TecMapper::venue( $post, $meta[ $id ] ) : TecMapper::organizer( $post, $meta[ $id ] );
				$terms  = array();
			}
			$item['warnings'] = $mapped['warnings'];
			$item['repeat']   = $mapped['repeat'] ?? null;

			$items[] = self::write( $item, $source, $mapped, $terms, $dry_run, $run );
		}
		return $items;
	}

	/**
	 * Creates or updates one copy, unless it was edited since the import.
	 *
	 * @param array<string, mixed> $item    Report item so far.
	 * @param string               $source  Source mark.
	 * @param array<string, mixed> $mapped  From TecMapper.
	 * @param array<string, int[]> $terms   Taxonomy => term IDs.
	 * @param bool                 $dry_run Write nothing.
	 * @param string               $run     Run ID.
	 * @return array<string, mixed> Report item.
	 */
	private static function write( array $item, string $source, array $mapped, array $terms, bool $dry_run, string $run ): array {
		$old_id   = (int) $item['old_id'];
		$comments = TecSource::comments( $old_id );
		$seo      = $mapped['seo'] ?? array();
		$hash     = md5( (string) wp_json_encode( array( $mapped['post'], array_merge( $mapped['meta'], $seo ), $terms, wp_list_pluck( $comments, 'comment_ID' ) ) ) );
		$copy     = self::post_copy( $source );

		if ( $copy ) {
			$item['new_id'] = $copy;
			$current        = get_post( $copy );
			if ( ! $current || 'trash' === $current->post_status ) {
				$item['action']     = 'skip';
				$item['repeat']     = null;
				$item['warnings'][] = array(
					'code'    => 'trashed',
					'message' => __( 'You moved the copy to the trash, so it was left there.', 'datelark' ),
				);
				return $item;
			}
			if ( self::is_edited( $copy ) ) {
				$item['action'] = 'kept';
				$item['repeat'] = null; // Nothing is written, so nothing to say about its rule.
				return $item;
			}
			if ( get_post_meta( $copy, self::HASH_META, true ) === $hash ) {
				$item['action'] = 'unchanged';
				return $item;
			}
			$item['action'] = 'update';
		} else {
			$item['action'] = 'create';
		}
		$seo         = TecSeo::changes( $copy, $seo );
		$item['seo'] = $seo['plugins'];

		if ( $dry_run ) {
			return $item;
		}

		$postarr               = $mapped['post'];
		$postarr['meta_input'] = array_merge(
			$mapped['meta'],
			$seo['write'],
			array(
				self::SOURCE_META => $source,
				self::RUN_META    => $run,
			)
		);
		if ( $copy ) {
			// Until this copy is fully written again it has no fingerprint, so a
			// batch that dies halfway leaves it to be rewritten, never "unchanged"
			// or "edited by you".
			delete_post_meta( $copy, self::HASH_META );
			// These are only written when set; one cleared at the source goes too.
			foreach ( array( Featured::META, Hidden::META, '_datelark_status_reason' ) as $key ) {
				if ( empty( $mapped['meta'][ $key ] ) ) {
					delete_post_meta( $copy, $key );
				}
			}
			// So is a repeat rule: a series copied by its dates has none.
			if ( empty( $mapped['meta']['_datelark_rrule'] ) ) {
				delete_post_meta( $copy, '_datelark_rrule' );
				delete_post_meta( $copy, '_datelark_exdates' );
			}
			foreach ( $seo['clear'] as $key ) {
				delete_post_meta( $copy, $key );
			}
			delete_post_meta( $copy, self::AT_META );
			$postarr['ID'] = $copy;
			$result        = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$result = wp_insert_post( wp_slash( $postarr ), true );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			$item['action']     = 'skip';
			$item['repeat']     = null;
			$item['seo']        = array();
			$item['warnings'][] = array(
				'code'    => 'error',
				'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'WordPress could not save the copy.', 'datelark' ),
			);
			return $item;
		}

		$new_id                  = (int) $result;
		$item['new_id']          = $new_id;
		self::$copies[ $source ] = $new_id;

		foreach ( $terms as $taxonomy => $ids ) {
			wp_set_object_terms( $new_id, array_map( 'intval', $ids ), $taxonomy );
		}
		self::copy_comments( $comments, $new_id );
		if ( $seo['write'] || $seo['clear'] ) {
			TecSeo::remember( $new_id, array_keys( $seo['write'] ), $seo['clear'] );
		}

		// Written last, once the post, its terms and comments are all saved.
		clean_post_cache( $new_id );
		update_post_meta( $new_id, self::HASH_META, $hash );
		update_post_meta( $new_id, self::AT_META, (string) get_post_field( 'post_modified_gmt', $new_id ) );

		if ( 'event' === $item['type'] ) {
			/**
			 * Fires after an event from The Events Calendar was copied, or its
			 * copy brought up to date, with its dates, terms and comments.
			 * Meta added here does not count as an edit by the site owner.
			 *
			 * @param int    $new_id Datelark event ID.
			 * @param int    $old_id The Events Calendar's event ID, which is only read.
			 * @param string $action "create" or "update".
			 */
			do_action( 'datelark_imported_event', $new_id, $old_id, (string) $item['action'] );
		}
		return $item;
	}

	/**
	 * Copies comments that were not copied before, keeping replies under their parent.
	 *
	 * @param array<int, object> $comments Old comments, oldest first.
	 * @param int                $post_id  Copy's ID.
	 */
	private static function copy_comments( array $comments, int $post_id ): void {
		$map = array();
		foreach ( $comments as $comment ) {
			$source = 'tec:comment:' . $comment->comment_ID;
			$copy   = self::comment_copy( $source );
			if ( $copy ) {
				$map[ (int) $comment->comment_ID ] = $copy;
				continue;
			}
			$data = array(
				'comment_post_ID'      => $post_id,
				'comment_author'       => $comment->comment_author,
				'comment_author_email' => $comment->comment_author_email,
				'comment_author_url'   => $comment->comment_author_url,
				'comment_author_IP'    => $comment->comment_author_IP,
				'comment_date'         => $comment->comment_date,
				'comment_date_gmt'     => $comment->comment_date_gmt,
				'comment_content'      => $comment->comment_content,
				'comment_karma'        => $comment->comment_karma,
				'comment_approved'     => $comment->comment_approved,
				'comment_agent'        => $comment->comment_agent,
				'comment_type'         => $comment->comment_type,
				'comment_parent'       => $map[ (int) $comment->comment_parent ] ?? 0,
				'user_id'              => $comment->user_id,
				'comment_meta'         => array( self::SOURCE_META => $source ),
			);
			$new  = wp_insert_comment( wp_slash( $data ) );
			if ( $new ) {
				$map[ (int) $comment->comment_ID ] = (int) $new;
			}
		}
	}

	/**
	 * Finds the copies of an old event's venue and organizers.
	 *
	 * @param array<string, string[]> $meta    Old event meta.
	 * @param bool                    $dry_run In a dry run nothing is copied yet, so links stay empty.
	 * @return array{venue: int|null, organizers: int[], missing_organizers: int}
	 */
	private static function event_links( array $meta, bool $dry_run ): array {
		$venue    = 0;
		$venue_id = absint( $meta['_EventVenueID'][0] ?? 0 );
		if ( $venue_id ) {
			$copy  = self::post_copy( 'tec:venue:' . $venue_id );
			$venue = $copy ? $copy : ( TecSource::post( $venue_id ) ? 0 : null );
		}

		$organizers = array();
		$missing    = 0;
		foreach ( self::organizer_ids( $meta['_EventOrganizerID'] ?? array() ) as $organizer_id ) {
			$copy = self::post_copy( 'tec:organizer:' . $organizer_id );
			if ( $copy ) {
				$organizers[] = $copy;
			} elseif ( $dry_run && TecSource::post( $organizer_id ) ) {
				continue;
			} else {
				++$missing;
			}
		}
		return array(
			'venue'              => $venue,
			'organizers'         => array_values( array_unique( $organizers ) ),
			'missing_organizers' => $missing,
		);
	}

	/**
	 * Organizer IDs from the saved values: one per row, or an old serialized list.
	 *
	 * @param string[] $values Saved values.
	 * @return int[]
	 */
	private static function organizer_ids( array $values ): array {
		$ids = array();
		foreach ( $values as $value ) {
			if ( is_serialized( $value ) ) {
				$list = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- read-only, objects refused.
				$ids  = array_merge( $ids, is_array( $list ) ? array_map( 'absint', $list ) : array() );
			} else {
				$ids[] = absint( $value );
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Datelark categories for old category IDs.
	 *
	 * @param int[] $old_ids Old term IDs.
	 * @return int[]
	 */
	private static function category_copies( array $old_ids ): array {
		$ids = array();
		foreach ( $old_ids as $old_id ) {
			$copy = self::term_copy( 'tec:category:' . $old_id );
			if ( $copy ) {
				$ids[] = $copy;
			}
		}
		return $ids;
	}

	/**
	 * The copy of an old post, or 0.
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
	 * The Datelark category made for, or linked to, an old category, or 0.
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
	 * The copy of an old comment, or 0.
	 *
	 * @param string $source Source mark.
	 */
	private static function comment_copy( string $source ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT comment_id FROM {$wpdb->commentmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", self::SOURCE_META, $source ) );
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
	 * One undo batch of one phase.
	 *
	 * @param array<string, mixed> $undo        Undo progress.
	 * @param bool                 $also_edited Also delete edited events.
	 * @return array<string, mixed> Undo progress.
	 */
	private static function undo_step( array $undo, bool $also_edited ): array {
		global $wpdb;
		$phase = (string) $undo['phase'];

		if ( 'categories' === $phase ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value LIKE %s AND term_id > %d ORDER BY term_id ASC LIMIT %d", self::SOURCE_META, $wpdb->esc_like( 'tec:category:' ) . '%', (int) $undo['after'], self::BATCH ) );
			foreach ( $ids as $id ) {
				$id = (int) $id;
				if ( self::term_in_use( $id ) ) {
					$undo['kept'][] = array(
						'type'   => 'category',
						'new_id' => $id,
						'reason' => 'in_use',
					);
					continue;
				}
				wp_delete_term( $id, PostTypes::CATEGORY );
				++$undo['removed'];
			}
		} else {
			$type = 'events' === $phase ? PostTypes::EVENT : ( 'venues' === $phase ? PostTypes::VENUE : PostTypes::ORGANIZER );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = (array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
					WHERE p.post_type = %s AND m.meta_value LIKE %s AND p.ID > %d ORDER BY p.ID ASC LIMIT %d",
					self::SOURCE_META,
					$type,
					$wpdb->esc_like( 'tec:' ) . '%',
					(int) $undo['after'],
					self::BATCH
				)
			);
			foreach ( $ids as $id ) {
				$id     = (int) $id;
				$reason = '';
				if ( ! $also_edited && self::is_edited( $id ) ) {
					$reason = 'edited';
				} elseif ( ! $also_edited && PostTypes::EVENT === $type && self::has_new_comments( $id ) ) {
					// Comments written on the new page are visitors' words, not the import's.
					$reason = 'new_comments';
				} elseif ( PostTypes::VENUE === $type && self::venue_in_use( $id ) ) {
					$reason = 'in_use';
				} elseif ( PostTypes::ORGANIZER === $type && self::organizer_in_use( $id ) ) {
					$reason = 'in_use';
				}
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
		}

		if ( count( $ids ) < self::BATCH ) {
			$index         = array_search( $phase, self::UNDO_PHASES, true );
			$undo['phase'] = self::UNDO_PHASES[ (int) $index + 1 ] ?? '';
			$undo['after'] = 0;
		} else {
			$undo['after'] = (int) end( $ids );
		}
		return $undo;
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
	 * Whether any post still has a category.
	 *
	 * @param int $term_id Term ID.
	 */
	private static function term_in_use( int $term_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_id = %d AND tt.taxonomy = %s LIMIT 1", $term_id, PostTypes::CATEGORY ) );
	}

	/**
	 * Removes the link mark from categories that existed before the import.
	 */
	private static function forget_linked_terms(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s", self::LINKED_META ) );
		foreach ( $ids as $id ) {
			delete_term_meta( (int) $id, self::LINKED_META );
			delete_term_meta( (int) $id, self::SLUG_META );
		}
		self::$copies = array();
	}

	/**
	 * How many marked copies exist.
	 */
	private static function count_copies(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value LIKE %s AND p.post_type IN (%s, %s, %s)", self::SOURCE_META, $wpdb->esc_like( 'tec:' ) . '%', PostTypes::EVENT, PostTypes::VENUE, PostTypes::ORGANIZER ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$terms = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value LIKE %s", self::SOURCE_META, $wpdb->esc_like( 'tec:category:' ) . '%' ) );
		return $posts + $terms;
	}

	/**
	 * Starts a new run.
	 *
	 * @param array<string, mixed> $old Previous run log.
	 * @return array<string, mixed> New run log.
	 */
	private static function start_run( array $old ): array {
		// Redirects come on with the first import, and again after an undo.
		$option = get_option( self::REDIRECTS_OPTION, null );
		self::set_redirects( null === $option || 'undone' === $old['status'] || self::redirects_enabled() );
		self::$copies = array();

		$state = array_merge(
			self::state(),
			array(
				'run'         => gmdate( 'Ymd-His' ),
				'status'      => 'running',
				'kept'        => 'undone' === $old['status'] ? false : (bool) $old['kept'],
				'started_at'  => gmdate( 'Y-m-d H:i:s' ),
				'finished_at' => '',
				'cursor'      => array(
					'phase' => self::PHASES[0],
					'after' => 0,
				),
				'processed'   => 0,
				'total'       => self::total(),
				'counts'      => array(),
				'items'       => array(),
				'seo'         => array(),
				'undo'        => array(),
			)
		);
		update_option( self::STATE_OPTION, $state, false );
		return $state;
	}

	/**
	 * How many old items a full run goes through.
	 */
	private static function total(): int {
		return count( TecSource::categories() ) + TecSource::count_posts( TecSource::VENUE ) + TecSource::count_posts( TecSource::ORGANIZER ) + TecSource::count_events();
	}

	/**
	 * The cursor at the start of the phase after this one.
	 *
	 * @param string $phase Current phase.
	 * @return array{phase: string, after: int} Phase '' when the run is over.
	 */
	private static function next_cursor( string $phase ): array {
		$index = array_search( $phase, self::PHASES, true );
		return array(
			'phase' => self::PHASES[ (int) $index + 1 ] ?? '',
			'after' => 0,
		);
	}

	/**
	 * A cursor sent by the screen, checked.
	 *
	 * @param array<string, mixed> $cursor Raw cursor.
	 * @return array{phase: string, after: int}
	 */
	private static function clean_cursor( array $cursor ): array {
		$phase = isset( $cursor['phase'] ) && in_array( $cursor['phase'], self::PHASES, true ) ? (string) $cursor['phase'] : self::PHASES[0];
		return array(
			'phase' => $phase,
			'after' => absint( $cursor['after'] ?? 0 ),
		);
	}

	/**
	 * The old post type read in a phase.
	 *
	 * @param string $phase venues, organizers or events.
	 */
	private static function old_type( string $phase ): string {
		$types = array(
			'venues'     => TecSource::VENUE,
			'organizers' => TecSource::ORGANIZER,
			'events'     => TecSource::EVENT,
		);
		return $types[ $phase ];
	}

	/**
	 * A fresh report item.
	 *
	 * @param string $type   category, venue, organizer or event.
	 * @param int    $old_id Old ID.
	 * @param string $title  Old title.
	 * @return array<string, mixed>
	 */
	private static function item( string $type, int $old_id, string $title ): array {
		return array(
			'type'     => $type,
			'old_id'   => $old_id,
			'title'    => html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ),
			'action'   => '',
			'new_id'   => 0,
			'warnings' => array(),
			'repeat'   => null,
			'seo'      => array(),
		);
	}

	/**
	 * Turns off content filtering while copying, so content that WordPress
	 * already accepted for the old event is copied byte for byte, whoever
	 * runs the import (the command line has no logged-in user).
	 *
	 * @return bool Whether the filters were on.
	 */
	private static function suspend_kses(): bool {
		$on = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $on ) {
			kses_remove_filters();
		}
		return $on;
	}

	/**
	 * Turns content filtering back on when it was on.
	 *
	 * @param bool $was_on From suspend_kses().
	 */
	private static function restore_kses( bool $was_on ): void {
		if ( $was_on ) {
			kses_init_filters();
		}
	}

	/**
	 * Takes the import lock, so two batches never run at once.
	 */
	private static function lock(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $wpdb->prefix . 'datelark_import' ) );
	}

	/**
	 * Releases the import lock.
	 */
	private static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wpdb->prefix . 'datelark_import' ) );
	}

	/**
	 * The error for a batch that finds another one running.
	 */
	private static function busy(): \WP_Error {
		return new \WP_Error( 'datelark_import_busy', __( 'Another import step is running. Wait a moment and try again.', 'datelark' ), array( 'status' => 409 ) );
	}
}
