<?php
/**
 * "Change this and later dates": a repeating event that continues as another event.
 *
 * The new part is an ordinary event with a repeat rule of its own. It remembers
 * two things: the event the chain began with (the group) and the first day it
 * takes over. Nothing is written to the old event. Its last day follows from
 * the published parts every time its dates are built, so trashing, unpublishing
 * or deleting a part gives the dates back by itself.
 *
 *   original ───────────┤ part (from 9 March) ──────┤ part (from 1 June) ──────>
 *   group: its own ID     group: original's ID        group: original's ID
 *
 * A one-date edit belongs to the whole group, not to one part: it replaces its
 * day in whichever event covers that day.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a series and answers which event of a group covers a day.
 */
final class Continuation {

	/**
	 * Meta on a part: ID of the event the chain began with, kept even when that event is deleted.
	 */
	public const GROUP_META = '_datelark_split_group';

	/**
	 * Meta on a part: the first day (Y-m-d) it takes over.
	 */
	public const FROM_META = '_datelark_split_from';

	/**
	 * Parts read on this request: site and statuses => group ID => (post ID => first day).
	 *
	 * @var array<string, array<int, array<int, string>>>
	 */
	private static array $parts = array();

	/**
	 * Groups waiting to be rebuilt while together() runs, or null.
	 *
	 * @var array<int, true>|null
	 */
	private static ?array $waiting = null;

	/**
	 * Registers hooks. They run before Series and Occurrences rebuild anything.
	 */
	public static function hooks(): void {
		add_action( 'transition_post_status', array( self::class, 'on_status_change' ), 0, 3 );
		add_action( 'clean_post_cache', array( self::class, 'on_post_change' ), 0, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $action ) {
			add_action( $action, array( self::class, 'on_meta_change' ), 0, 3 );
		}
	}

	/**
	 * The group an event belongs to: the ID of the event the chain began with.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function group_of( int $event_id ): int {
		$group = (int) get_post_meta( $event_id, self::GROUP_META, true );
		return $group > 0 ? $group : $event_id;
	}

	/**
	 * The first day a part takes over, or '' for an event that is not a part.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function first_day( int $event_id ): string {
		$day = (string) get_post_meta( $event_id, self::FROM_META, true );
		return get_post_meta( $event_id, self::GROUP_META, true ) && Permalinks::is_day( $day ) ? $day : '';
	}

	/**
	 * Every status an event can really be in, with or without the Trash.
	 *
	 * @param bool $trash Include trashed events.
	 * @return string[]
	 */
	public static function statuses( bool $trash ): array {
		return array_values( array_diff( array_keys( get_post_stati() ), $trash ? array( 'auto-draft', 'inherit' ) : array( 'trash', 'auto-draft', 'inherit' ) ) );
	}

	/**
	 * The parts of a group, earliest first. The original event is not one of them.
	 *
	 * Lists of repeating events ask this once per event, so the first question
	 * about a set of statuses loads the parts of every group in one query and the
	 * answer is kept for the request (see forget()).
	 *
	 * @param int      $group    Group ID.
	 * @param string[] $statuses Post statuses to include.
	 * @return array<int, string> Post ID => first day.
	 */
	public static function parts( int $group, array $statuses ): array {
		if ( $group <= 0 || ! $statuses ) {
			return array();
		}
		$key = get_current_blog_id() . '|' . implode( ',', $statuses );
		if ( ! isset( self::$parts[ $key ] ) ) {
			self::$parts[ $key ] = self::load_parts( $statuses );
		}
		return self::$parts[ $key ][ $group ] ?? array();
	}

	/**
	 * Reads the parts of every group, earliest first. Two small rows per part.
	 *
	 * @param string[] $statuses Post statuses to include.
	 * @return array<int, array<int, string>> Group ID => (post ID => first day).
	 */
	private static function load_parts( array $statuses ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- finds posts by meta key (indexed), once per request; only placeholders are interpolated.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS id, g.meta_value AS split_group, f.meta_value AS day
				FROM {$wpdb->postmeta} g
				INNER JOIN {$wpdb->postmeta} f ON f.post_id = g.post_id AND f.meta_key = %s
				INNER JOIN {$wpdb->posts} p ON p.ID = g.post_id
				WHERE g.meta_key = %s AND p.post_type = %s
				AND p.post_status IN (" . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')
				ORDER BY f.meta_value ASC, p.ID ASC',
				array_merge( array( self::FROM_META, self::GROUP_META, PostTypes::EVENT ), $statuses )
			)
		);
		// phpcs:enable
		$groups = array();
		foreach ( $rows as $row ) {
			if ( (int) $row->split_group > 0 && Permalinks::is_day( (string) $row->day ) ) {
				$groups[ (int) $row->split_group ][ (int) $row->id ] = (string) $row->day;
			}
		}
		return $groups;
	}

	/**
	 * Forgets the parts read on this request. Runs before every rebuild, with
	 * every Occurrences::flush_cache(), and when an event or a part's link changes.
	 */
	public static function forget(): void {
		self::$parts = array();
	}

	/**
	 * Forgets the parts when a part's link to its group is added, changed or removed.
	 *
	 * @param int|int[] $meta_id  Meta ID, or IDs when deleted.
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( self::GROUP_META === $meta_key || self::FROM_META === $meta_key ) {
			self::forget();
			Fields::reset();
		}
	}

	/**
	 * Forgets the parts when an event is saved, changes status or is deleted.
	 *
	 * @param int            $post_id Post ID.
	 * @param \WP_Post|mixed $post    Post.
	 */
	public static function on_post_change( $post_id, $post ): void {
		if ( $post instanceof \WP_Post && PostTypes::EVENT === $post->post_type ) {
			self::forget();
			Fields::reset();
		}
	}

	/**
	 * The same, for a status change.
	 *
	 * @param string         $new_status New status.
	 * @param string         $old_status Old status.
	 * @param \WP_Post|mixed $post       Post.
	 */
	public static function on_status_change( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status ) {
			self::on_post_change( 0, $post );
		}
	}

	/**
	 * The day an event stops because a later published part took over, or ''.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function stop_day( int $event_id ): string {
		return (string) current( self::next_part( $event_id ) );
	}

	/**
	 * The published part that takes over from an event.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<int, string> Post ID => first day, or an empty array.
	 */
	public static function next_part( int $event_id ): array {
		if ( $event_id <= 0 || Series::series_of( $event_id ) ) {
			return array();
		}
		$own = self::first_day( $event_id );
		foreach ( self::parts( self::group_of( $event_id ), Series::LIVE_STATUSES ) as $id => $day ) {
			if ( $id !== $event_id && $day > $own ) {
				return array( $id => $day );
			}
		}
		return array();
	}

	/**
	 * The part that took a day over from an event, or 0 when the event still covers it.
	 *
	 * @param int      $event_id Event post ID.
	 * @param string   $day      Day, Y-m-d.
	 * @param string[] $statuses Post statuses of parts to consider.
	 */
	public static function taken_over_by( int $event_id, string $day, array $statuses = Series::LIVE_STATUSES ): int {
		$own   = self::first_day( $event_id );
		$found = 0;
		foreach ( self::parts( self::group_of( $event_id ), $statuses ) as $id => $first ) {
			if ( $id !== $event_id && $first > $own && $first <= $day ) {
				$found = $id;
			}
		}
		return $found;
	}

	/**
	 * Whether a one-date edit replaces its day in an event.
	 *
	 * An edit counts for the whole group. The exception is a part moved to begin
	 * before the day it took over: edits of those early dates are its own.
	 *
	 * @param int    $event_id  Event.
	 * @param int    $series_id Event the edit was made from.
	 * @param string $day       Day the edit replaces, Y-m-d.
	 */
	public static function edit_applies( int $event_id, int $series_id, string $day ): bool {
		return $event_id === $series_id
			|| ( $day >= self::first_day( $event_id ) && $day >= self::first_day( $series_id ) );
	}

	/**
	 * The event a deleted event's one-date edit belongs to from now on, or 0.
	 *
	 * @param int    $event_id Event about to be deleted.
	 * @param string $day      Day the edit replaces, Y-m-d.
	 */
	public static function heir( int $event_id, string $day ): int {
		if ( '' === $day || $day < self::first_day( $event_id ) ) {
			return 0;
		}
		$group = self::group_of( $event_id );
		foreach ( array( Series::LIVE_STATUSES, self::statuses( false ) ) as $statuses ) {
			$found = 0;
			foreach ( self::parts( $group, $statuses ) as $id => $first ) {
				if ( $id !== $event_id && $first <= $day ) {
					$found = $id;
				}
			}
			if ( ! $found && $group !== $event_id && PostTypes::EVENT === get_post_type( $group ) && in_array( get_post_status( $group ), $statuses, true ) ) {
				$found = $group;
			}
			if ( $found ) {
				return $found;
			}
		}
		return 0;
	}

	/**
	 * Runs work that changes many events of a group, and rebuilds each group once
	 * after it instead of after every change.
	 *
	 * @param callable(): mixed $work The work.
	 * @return mixed What the work returned.
	 */
	public static function together( callable $work ) {
		if ( null !== self::$waiting ) {
			return $work();
		}
		self::$waiting = array();
		try {
			return $work();
		} finally {
			$groups        = array_keys( self::$waiting );
			self::$waiting = null;
			array_map( array( self::class, 'rebuild_group' ), $groups );
		}
	}

	/**
	 * Rebuilds the dates of every event in a group.
	 *
	 * @param int $group Group ID.
	 */
	public static function rebuild_group( int $group ): void {
		if ( null !== self::$waiting ) {
			self::$waiting[ $group ] = true;
			return;
		}
		$ids = array_keys( self::parts( $group, self::statuses( false ) ) );
		if ( PostTypes::EVENT === get_post_type( $group ) ) {
			array_unshift( $ids, $group );
		}
		foreach ( $ids as $id ) {
			Occurrences::rebuild( $id, false );
		}
		Occurrences::flush_cache();
	}

	/**
	 * The day after which an event can be split: its first date or, for a part,
	 * the day it took over when that is later. '' when it has no dates.
	 *
	 * @param array<string, mixed> $fields   Event fields, as Recurrence::saved_fields() gives them.
	 * @param int                  $event_id Event post ID.
	 */
	public static function after_day( array $fields, int $event_id ): string {
		// An edited first date still counts as the first date.
		$rows = Recurrence::expand_fields( array_merge( $fields, array( 'detached' => array() ) ), $event_id )['rows'];
		return $rows ? max( substr( $rows[0]['start_local'], 0, 10 ), self::first_day( $event_id ) ) : '';
	}

	/**
	 * Creates the event that takes over from a day on (a draft), or returns the
	 * one that already begins on that day.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day of the event, Y-m-d.
	 * @return int|\WP_Error Post ID of the new or existing part.
	 */
	public static function start_part( int $event_id, string $day ) {
		if ( PostTypes::EVENT !== get_post_type( $event_id ) || Series::series_of( $event_id ) || '' === (string) get_post_meta( $event_id, '_datelark_rrule', true ) ) {
			return new \WP_Error( 'datelark_not_a_series', __( 'Only a repeating event can be changed from one date on.', 'datelark' ), array( 'status' => 400 ) );
		}
		return Series::locked( self::group_of( $event_id ), static fn() => self::start_part_locked( $event_id, $day ) );
	}

	/**
	 * The work of start_part(), inside the group's lock.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day, Y-m-d.
	 * @return int|\WP_Error
	 */
	private static function start_part_locked( int $event_id, string $day ) {
		$group = self::group_of( $event_id );

		// A part beginning on this day already exists: open it, bringing it back
		// from the Trash if needed, so two parts never take over the same day.
		foreach ( self::parts( $group, self::statuses( true ) ) as $id => $first ) {
			if ( $first === $day && $id !== $event_id ) {
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return new \WP_Error( 'datelark_split_exists', __( 'Someone else already prepared a change from this date on, and you cannot edit it.', 'datelark' ), array( 'status' => 403 ) );
				}
				if ( 'trash' === get_post_status( $id ) ) {
					wp_untrash_post( $id );
				}
				return $id;
			}
		}

		$fields = Recurrence::saved_fields( $event_id );
		$after  = self::after_day( $fields, $event_id );
		if ( '' === $after || $day <= $after ) {
			return new \WP_Error( 'datelark_first_date', __( 'This is where the event begins. Change the event itself instead.', 'datelark' ), array( 'status' => 400 ) );
		}

		$part = self::part_fields( $fields, $event_id, $day );
		if ( is_wp_error( $part ) ) {
			return $part;
		}

		$event = get_post( $event_id );
		return Series::copy(
			$event_id,
			array(
				'_datelark_start'   => $part['start'],
				'_datelark_end'     => $part['end'],
				'_datelark_rrule'   => $part['rrule'],
				'_datelark_rdates'  => $part['rdates'],
				'_datelark_exdates' => $part['exdates'],
				self::GROUP_META    => $group,
				self::FROM_META     => $day,
			),
			$event ? (int) $event->post_author : get_current_user_id()
		);
	}

	/**
	 * Dates and repeat settings of the part that takes over from a day on,
	 * checked against the event's present dates. Nothing is saved.
	 *
	 * @param array<string, mixed> $fields   The event's saved fields.
	 * @param int                  $event_id Event post ID.
	 * @param string               $day      Day, Y-m-d.
	 * @return array<string, mixed>|\WP_Error Fields for the part.
	 */
	private static function part_fields( array $fields, int $event_id, string $day ) {
		$present = Recurrence::expand_fields( $fields, $event_id )['rows'];

		// The rule's own dates, before skipped, edited and extra ones: they are what COUNT counts.
		$plain  = array_merge(
			$fields,
			array(
				'rdates'   => array(),
				'exdates'  => array(),
				'detached' => array(),
			)
		);
		$before = 0;
		$row    = null;
		foreach ( Recurrence::expand_fields( $plain, $event_id )['rows'] as $candidate ) {
			$candidate_day = substr( $candidate['start_local'], 0, 10 );
			if ( $candidate_day < $day ) {
				++$before;
			} elseif ( $candidate_day === $day ) {
				$row = $candidate;
				break;
			}
		}
		if ( null === $row || ! in_array( $row, $present, true ) ) {
			return new \WP_Error( 'datelark_not_a_rule_date', __( 'This day is not one of the dates made by the event’s repeat rule.', 'datelark' ), array( 'status' => 400 ) );
		}

		$parts = (array) RuleParser::parse( $fields['rrule'] );
		if ( isset( $parts['COUNT'] ) ) {
			$parts['COUNT'] = (string) max( 1, (int) $parts['COUNT'] - $before );
		}
		$from = static fn( $date ) => substr( (string) $date, 0, 10 ) >= $day;
		$part = array_merge(
			$fields,
			array(
				'start'   => $row['start_local'],
				'end'     => $row['end_local'],
				'rrule'   => RuleParser::join( $parts ),
				'rdates'  => array_values( array_filter( $fields['rdates'], $from ) ),
				'exdates' => array_values( array_filter( $fields['exdates'], $from ) ),
			)
		);

		// Both events together must give the dates visitors see now, or nothing is created.
		$old    = Recurrence::expand_fields( array_merge( $fields, array( 'stop' => $day ) ), $event_id )['rows'];
		$new    = Recurrence::expand_fields( $part, $event_id )['rows'];
		$today  = Clock::now()->setTimezone( $fields['timezone'] )->format( 'Y-m-d' );
		$since  = min( $today, $day );
		$recent = static fn( array $rows ) => array_values( array_filter( $rows, static fn( $r ) => $r['end_local'] >= $since ) );
		if ( $recent( array_merge( $old, $new ) ) !== $recent( $present ) ) {
			return new \WP_Error( 'datelark_split_differs', __( 'The event cannot be split on this date without changing its other dates. Nothing was changed. Try another date.', 'datelark' ), array( 'status' => 409 ) );
		}
		return $part;
	}

	/**
	 * An event's repeat rule as visitors should read it: when another event took
	 * over before the rule ends, it ends with the event's last date. '' when only
	 * one date is left, because nothing repeats then.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function shown_rule( int $event_id ): string {
		$rule  = (string) get_post_meta( $event_id, '_datelark_rrule', true );
		$parts = RuleParser::parse( $rule );
		$stop  = null !== $parts ? self::stop_day( $event_id ) : '';
		if ( '' === $stop || ( isset( $parts['UNTIL'] ) && substr( $parts['UNTIL'], 0, 8 ) < str_replace( '-', '', $stop ) ) ) {
			return $rule;
		}
		$fields = array_merge(
			Recurrence::saved_fields( $event_id, false ),
			array(
				'rdates'  => array(),
				'exdates' => array(),
			)
		);
		$rows   = Recurrence::expand_fields( $fields, $event_id )['rows'];
		if ( isset( $parts['COUNT'] ) && count( $rows ) >= (int) $parts['COUNT'] ) {
			return $rule;
		}
		if ( count( $rows ) < 2 ) {
			return '';
		}
		unset( $parts['COUNT'] );
		$parts['UNTIL'] = str_replace( '-', '', substr( end( $rows )['start_local'], 0, 10 ) );
		return RuleParser::join( $parts );
	}

	/**
	 * How an event is tied to its group, for the editor.
	 *
	 * @param int $event_id Event post ID.
	 * @return array{from: string, continues: array<string, mixed>|null, continued_by: array<int, array<string, mixed>>}
	 */
	public static function describe( int $event_id ): array {
		$own      = self::first_day( $event_id );
		$group    = self::group_of( $event_id );
		$stop     = self::stop_day( $event_id );
		$previous = 0;
		$later    = array();
		if ( '' !== $own && PostTypes::EVENT === get_post_type( $group ) && 'trash' !== get_post_status( $group ) ) {
			$previous = $group;
		}
		foreach ( self::parts( $group, self::statuses( false ) ) as $id => $first ) {
			if ( $id === $event_id ) {
				continue;
			}
			if ( $first < $own && in_array( get_post_status( $id ), Series::LIVE_STATUSES, true ) ) {
				$previous = $id;
			} elseif ( $first > $own && ( '' === $stop || $first <= $stop ) && current_user_can( 'read_post', $id ) ) {
				$later[] = self::link( $id, $first );
			}
		}
		return array(
			'from'         => $own,
			'continues'    => $previous && current_user_can( 'read_post', $previous ) ? self::link( $previous, $own ) : null,
			'continued_by' => $later,
		);
	}

	/**
	 * One event of a group, for the editor.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day the later of the two events begins, Y-m-d.
	 * @return array{id: int, title: string, status: string, date: string, edit_link: string}
	 */
	private static function link( int $event_id, string $day ): array {
		return array(
			'id'        => $event_id,
			'title'     => Fields::plain( get_the_title( $event_id ) ),
			'status'    => (string) get_post_status( $event_id ),
			'date'      => $day,
			'edit_link' => current_user_can( 'edit_post', $event_id ) ? (string) get_edit_post_link( $event_id, 'raw' ) : '',
		);
	}
}
