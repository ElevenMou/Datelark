<?php
/**
 * Turns the events of a calendar file into Datelark's event arrays, or into
 * reasons to refuse them.
 *
 * The arrays have the shape CsvEvents describes. These fields are added:
 *
 *  - rdates    string[]  Extra starts, Y-m-d H:i:s, local.
 *  - exdates   string[]  Skipped days, Y-m-d.
 *  - changes   array[]   Dates of the series that are different: event arrays of
 *                        their own, without "changes", and with these fields:
 *       - day    string  Day (Y-m-d) of the series it replaces, or takes over from.
 *       - later  bool    False: only that date. True: that date and every later one.
 *       - of     string  The day of the "later" change this date belongs to, or "".
 *
 * A calendar file always holds the whole event, so every field it can hold is
 * set, and one that is not in the file is empty.
 *
 * Rules followed: RFC 5545. When it leaves no single answer, or the file breaks
 * it, the event is refused with a reason. Nothing is guessed.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads one series with its changes, or one single event.
 */
final class IcsEvents {

	/**
	 * Hosts whose links open an online meeting.
	 */
	private const MEETINGS = '#https?://(?:[a-z0-9-]+\.)*(?:zoom\.us|zoomgov\.com|teams\.microsoft\.com|teams\.live\.com|meet\.google\.com)(?=[/:?\#\s]|$)#i';

	/**
	 * Tags that show a description was written as HTML.
	 */
	private const HTML = '~</?(?:a|abbr|b|blockquote|body|br|code|div|em|font|h[1-6]|hr|html|i|iframe|img|li|meta|o:p|ol|p|pre|s|script|span|strong|style|sub|sup|table|tbody|td|th|tr|u|ul)\b[^>]*>~i';

	/**
	 * Reads the events that share a UID.
	 *
	 * Each result has: row (line in the file), event (or null), title, notes,
	 * error, changes (change ID => its row and notes), floating (the time zone
	 * that times without one were read in, or "") and whole (whether every change
	 * of the series could be read).
	 *
	 * @param array<int, array<string, mixed>> $unit Events as IcsReader gives them.
	 * @return array<int, array<string, mixed>>
	 */
	public static function read( array $unit ): array {
		$results = array();
		$series  = null;
		$broken  = 0;
		$changes = array();

		foreach ( self::newest( $unit, $results ) as $raw ) {
			$is_change = isset( $raw['props']['RECURRENCE-ID'] );
			if ( '' !== $raw['error'] ) {
				$results[] = self::refused( $raw, $raw['error'] );
				$broken    = $is_change ? $broken : $raw['line'];
			} elseif ( $is_change ) {
				$changes[] = $raw;
			} else {
				$series = $raw;
			}
		}

		if ( $series ) {
			$result = self::event( $series, $changes, $results );
			if ( null === $result['event'] ) {
				$broken = $series['line'];
			}
			array_unshift( $results, $result );
			if ( ! $broken ) {
				return $results;
			}
		}
		foreach ( $changes as $raw ) {
			if ( $broken ) {
				/* translators: %d: line number in the file. */
				$results[] = self::refused( $raw, sprintf( __( 'This is one date of the series on line %d, which could not be imported.', 'datelark' ), $broken ) );
			} else {
				$results[] = self::orphan( $raw );
			}
		}
		return $results;
	}

	/**
	 * Keeps the newest version of each event. The others are reported.
	 *
	 * @param array<int, array<string, mixed>> $unit    Events.
	 * @param array<int, array<string, mixed>> $results Results, added to.
	 * @return array<int, array<string, mixed>>
	 */
	private static function newest( array $unit, array &$results ): array {
		$kept = array();
		foreach ( $unit as $raw ) {
			$key   = '';
			$which = $raw['props']['RECURRENCE-ID'][0] ?? null;
			if ( $which ) {
				$moment = self::moment( $which, $raw['zone'] );
				$key    = ( is_string( $moment ) ? $which['value'] : $moment['at']->getTimestamp() ) . ( self::is_later( $raw ) ? ' later' : '' );
			}
			$other = $kept[ $key ] ?? null;
			if ( $other ) {
				$old = self::version( $raw ) < self::version( $other ) ? $raw : $other;
				$raw = $old === $raw ? $other : $raw;
				/* translators: %d: line number in the file. */
				$results[] = self::refused( $old, sprintf( __( 'Line %d has a newer version of the same event. Only that one is imported.', 'datelark' ), $raw['line'] ) );
			}
			$kept[ $key ] = $raw;
		}
		return $kept;
	}

	/**
	 * What decides which of two versions is newer. One that can be read wins.
	 *
	 * @param array<string, mixed> $raw Event.
	 * @return array{0: bool, 1: int, 2: string}
	 */
	private static function version( array $raw ): array {
		return array( '' === $raw['error'], (int) self::value( $raw, 'SEQUENCE' ), self::value( $raw, 'DTSTAMP' ) );
	}

	/**
	 * Reads a single event, or a series with its changes.
	 *
	 * @param array<string, mixed>             $raw     Event.
	 * @param array<int, array<string, mixed>> $changes Changes of its dates.
	 * @param array<int, array<string, mixed>> $results Results of refused changes, added to.
	 * @return array<string, mixed>
	 */
	private static function event( array $raw, array $changes, array &$results ): array {
		$repeats = isset( $raw['props']['RRULE'] ) || isset( $raw['props']['RDATE'] ) || isset( $raw['props']['EXRULE'] );
		$result  = self::blank( $raw );
		$when    = self::when( $raw, $repeats );
		if ( is_string( $when ) ) {
			return self::refused( $raw, $when );
		}
		$event = self::details( $raw, '', $result['notes'] );
		if ( is_string( $event ) ) {
			return self::refused( $raw, $event );
		}
		$result['notes']    = array_merge( $when['notes'], $result['notes'] );
		$result['floating'] = $when['floating'];
		$event['id']        = trim( self::value( $raw, 'UID' ) );
		$event             += self::dates( $when );
		$event['changes']   = array();

		if ( $repeats ) {
			$plan = self::series_dates( $raw, $when, $changes );
			if ( is_string( $plan ) ) {
				return self::refused( $raw, $plan );
			}
			$refused = array();
			$done    = self::series( $event, $when, $plan, $changes, $result, $refused );
			if ( is_string( $done ) ) {
				return self::refused( $raw, $done );
			}
			$event = $done;

			$result['whole'] = ! $refused;
			$results         = array_merge( $results, $refused );
		} else {
			foreach ( $changes as $change ) {
				/* translators: %d: line number in the file. */
				$results[] = self::refused( $change, sprintf( __( 'It changes one date of the event on line %d, but that event does not repeat.', 'datelark' ), $raw['line'] ) );
			}
		}
		$result['event'] = $event;
		return $result;
	}

	/**
	 * A changed date whose series is not in the file: an event of its own.
	 *
	 * @param array<string, mixed> $raw Event.
	 * @return array<string, mixed>
	 */
	private static function orphan( array $raw ): array {
		$result = self::blank( $raw );
		if ( self::is_cancelled( $raw ) ) {
			return self::refused( $raw, __( 'It cancels one date of a series that is not in this file.', 'datelark' ) );
		}
		if ( self::is_later( $raw ) ) {
			return self::refused( $raw, __( 'It changes the later dates of a series that is not in this file.', 'datelark' ) );
		}
		$when = self::when( $raw, false );
		if ( is_string( $when ) ) {
			return self::refused( $raw, $when );
		}
		$replaced = self::moment( $raw['props']['RECURRENCE-ID'][0], $raw['zone'] );
		if ( is_string( $replaced ) ) {
			return self::refused( $raw, $replaced );
		}
		$event = self::details( $raw, '', $result['notes'] );
		if ( is_string( $event ) ) {
			return self::refused( $raw, $event );
		}
		// The same mark it gets when the series is in the file too, so a later import ties them together.
		$uid                = trim( self::value( $raw, 'UID' ) );
		$event['id']        = '' !== $uid ? $uid . '/' . substr( self::start_of( $replaced, $when ), 0, 10 ) : '';
		$result['event']    = $event + self::dates( $when );
		$result['notes']    = array_merge( $when['notes'], $result['notes'], array( __( 'It is one date of a series that is not in this file, so it becomes an event of its own.', 'datelark' ) ) );
		$result['floating'] = $when['floating'];
		return $result;
	}

	/**
	 * Every start of a series and the ones to skip, as the file says.
	 *
	 * @param array<string, mixed>             $raw     Event.
	 * @param array<string, mixed>             $when    Its first date, from when().
	 * @param array<int, array<string, mixed>> $changes Changes of its dates.
	 * @return array<string, mixed>|string Plan, or the reason to refuse the series.
	 */
	private static function series_dates( array $raw, array $when, array $changes ) {
		if ( isset( $raw['props']['EXRULE'] ) ) {
			return __( 'It skips dates with a rule of its own (EXRULE), which the calendar standard no longer has.', 'datelark' );
		}
		$zone  = $when['first']->getTimezone();
		$first = $when['first']->format( Meta::DATETIME_FORMAT );
		$near  = max( Clock::now(), $when['first'] )->setTimezone( $zone )->modify( Recurrence::WINDOW );

		$extra = array();
		foreach ( self::listed( $raw, 'RDATE' ) as $value ) {
			$start = self::extra_start( $value, $raw, $when );
			if ( ! isset( $start['start'] ) ) {
				return $start['error'];
			}
			$extra[ $start['start'] ] = true;
		}
		$skip = array();
		$days = array();
		$last = $near;
		foreach ( self::listed( $raw, 'EXDATE' ) as $value ) {
			$moment = self::moment( $value, $raw['zone'] );
			if ( is_string( $moment ) ) {
				return $moment;
			}
			$start = self::start_of( $moment, $when );
			if ( 'date' === $moment['kind'] && ! $when['all_day'] ) {
				$days[ substr( $start, 0, 10 ) ] = true;
			} else {
				$skip[ $start ] = true;
			}
			$last = max( $last, $moment['at'] );
		}
		foreach ( $changes as $change ) {
			$moment = self::moment( $change['props']['RECURRENCE-ID'][0], $change['zone'] );
			$last   = is_string( $moment ) ? $last : max( $last, $moment['at'] );
		}

		$starts = array( $first => true );
		$rules  = array();
		$cut    = false;
		foreach ( $raw['props']['RRULE'] ?? array() as $rule ) {
			$parts = IcsRepeat::parts( $rule['value'], $zone, $when['all_day'] );
			$made  = null === $parts ? '' : IcsRepeat::rule_starts( $parts, $when['first'], min( $last, $near->modify( '+20 years' ) ) );
			if ( is_string( $made ) ) {
				/* translators: %s: repeat rule as written in the file. */
				return '' !== $made ? $made : sprintf( __( 'The repeat rule "%s" is not supported.', 'datelark' ), wp_html_excerpt( $rule['value'], 100, '…' ) );
			}
			$rules[] = $parts;
			$starts += $made;
			$cut     = $cut || ! ( isset( $parts['COUNT'] ) || isset( $parts['UNTIL'] ) ) || array_key_last( $made ) > $near->format( Meta::DATETIME_FORMAT );
		}
		$extra   = array_diff_key( $extra, $starts );
		$starts += $extra;
		ksort( $starts );
		ksort( $extra );

		$missed = count( array_diff_key( $skip, $starts ) );
		foreach ( array_keys( $starts ) as $start ) {
			if ( isset( $days[ substr( $start, 0, 10 ) ] ) ) {
				$skip[ $start ] = true;
			}
		}
		return array(
			'starts' => $starts,
			'extra'  => $extra,
			'skip'   => array_intersect_key( $skip, $starts ),
			'missed' => $missed,
			'rule'   => 1 === count( $rules ) ? $rules[0] : null,
			'near'   => $near->format( Meta::DATETIME_FORMAT ),
			'cut'    => $cut,
		);
	}

	/**
	 * One RDATE as a start of the series.
	 *
	 * @param array<string, string> $value Value and parameters.
	 * @param array<string, mixed>  $raw   Event.
	 * @param array<string, mixed>  $when  Its first date.
	 * @return array{start: string}|array{error: string}
	 */
	private static function extra_start( array $value, array $raw, array $when ): array {
		$period         = explode( '/', $value['value'], 2 );
		$value['value'] = $period[0];
		$moment         = self::moment( $value, $raw['zone'] );
		if ( is_string( $moment ) ) {
			return array( 'error' => $moment );
		}
		if ( ( 'date' === $moment['kind'] ) !== $when['all_day'] ) {
			return array( 'error' => __( 'One of its extra dates has a time and its start has none, or the other way round.', 'datelark' ) );
		}
		$start = self::start_of( $moment, $when );
		if ( isset( $period[1] ) ) {
			$at = $moment['at']->setTimezone( $when['first']->getTimezone() );
			if ( str_starts_with( $period[1], 'P' ) ) {
				$end = self::after( $at, $period[1] );
			} else {
				$value['value'] = $period[1];
				$end            = self::moment( $value, $raw['zone'] );
				$end            = is_string( $end ) ? null : $end['at']->setTimezone( $at->getTimezone() );
			}
			if ( ! $end || $end->format( Meta::DATETIME_FORMAT ) !== IcsRepeat::moved( $when['last']->format( Meta::DATETIME_FORMAT ), $when['first']->format( Meta::DATETIME_FORMAT ), $start ) ) {
				return array( 'error' => __( 'One of its extra dates is longer or shorter than the others, which Datelark cannot show.', 'datelark' ) );
			}
		}
		return array( 'start' => $start );
	}

	/**
	 * Puts a series together: its repeat, its changed dates and its later parts.
	 *
	 * A part takes over from a day on. Its dates are the series' own from there,
	 * moved as far as its first one moved. A changed date belongs to the part
	 * that covers it.
	 *
	 * @param array<string, mixed>             $event   The series' own event array.
	 * @param array<string, mixed>             $when    Its first date.
	 * @param array<string, mixed>             $plan    Its dates, from series_dates().
	 * @param array<int, array<string, mixed>> $changes Changes.
	 * @param array<string, mixed>             $result  Result; its notes and changes are added to.
	 * @param array<int, array<string, mixed>> $results Results of refused changes, added to.
	 * @return array<string, mixed>|string Event, or the reason to refuse the series.
	 */
	private static function series( array $event, array $when, array $plan, array $changes, array &$result, array &$results ) {
		$singles = array();
		$later   = array();
		foreach ( $changes as $raw ) {
			$start = self::changed_start( $raw, $when, $plan );
			if ( isset( $start['error'] ) ) {
				$results[] = self::refused( $raw, $start['error'] );
			} elseif ( self::is_later( $raw ) ) {
				$later[ $start['start'] ] = $raw;
			} elseif ( self::is_cancelled( $raw ) ) {
				$plan['skip'][ $start['start'] ] = true;
			} else {
				$singles[ $start['start'] ] = $raw;
			}
		}
		ksort( $later );
		ksort( $singles );

		$parts = self::parts( $event, $when, $plan, $later, $results );
		$forms = self::forms( $when, $plan, $parts, $results );
		if ( ! isset( $forms[''] ) ) {
			return __( 'Every date of this series is skipped or cancelled.', 'datelark' );
		}

		$event            = array_merge( $event, $forms['']['form'] );
		$event['changes'] = array();
		$result['notes']  = array_merge( $result['notes'], self::repeat_notes( $forms[''], $plan ) );
		foreach ( $parts as $from => $part ) {
			if ( ! $part['raw'] || ! isset( $forms[ $from ] ) ) {
				continue;
			}
			$day  = substr( $from, 0, 10 );
			$id   = $event['id'] . '/' . $day . '/later';
			$item = array_merge(
				$part['event'],
				$forms[ $from ]['form'],
				array(
					'id'      => $id,
					'day'     => $day,
					'later'   => true,
					'of'      => '',
					'private' => $event['private'] || $part['event']['private'],
				)
			);

			if ( $item['private'] && ! $event['private'] ) {
				$part['notes'][] = __( 'It is private, so it arrives as a draft. Until you publish it, the series shows these dates as usual.', 'datelark' );
			}

			$event['changes'][]       = $item;
			$result['changes'][ $id ] = array(
				'row'   => $part['raw']['line'],
				'notes' => array_merge( $part['notes'], self::repeat_notes( $forms[ $from ], $plan ) ),
			);
		}
		foreach ( $singles as $start => $raw ) {
			$change = self::single( $event, $raw, $start, $when, $parts, $result );
			if ( is_string( $change ) ) {
				$results[] = self::refused( $raw, $change );
			} else {
				$event['changes'][] = $change;
			}
		}
		return $event;
	}

	/**
	 * The start of the series that a change is about.
	 *
	 * @param array<string, mixed> $raw  Change.
	 * @param array<string, mixed> $when The series' first date.
	 * @param array<string, mixed> $plan The series' dates.
	 * @return array{start: string}|array{error: string}
	 */
	private static function changed_start( array $raw, array $when, array $plan ): array {
		if ( 'THISANDPRIOR' === strtoupper( $raw['props']['RECURRENCE-ID'][0]['RANGE'] ?? '' ) ) {
			return array( 'error' => __( 'It changes a date and every earlier one, which the calendar standard no longer has.', 'datelark' ) );
		}
		$moment = self::moment( $raw['props']['RECURRENCE-ID'][0], $raw['zone'] );
		if ( is_string( $moment ) ) {
			return array( 'error' => $moment );
		}
		$start = self::start_of( $moment, $when );
		$day   = substr( $start, 0, 10 );
		$same  = array_values( array_filter( array_keys( $plan['starts'] ), static fn( $other ) => str_starts_with( $other, $day ) ) );
		if ( 1 === count( $same ) && ( 'date' === $moment['kind'] || $same[0] === $start ) ) {
			return array( 'start' => $same[0] );
		}
		if ( count( $same ) > 1 ) {
			/* translators: %s: date. */
			return array( 'error' => sprintf( __( 'It changes one time on %s, but the series has more than one that day.', 'datelark' ), self::date( $start ) ) );
		}
		/* translators: %s: date. */
		return array( 'error' => sprintf( __( 'It changes the date %s, which is not a date of its series.', 'datelark' ), self::date( $start ) ) );
	}

	/**
	 * The stretches of a series, by their first start ("" for the first one).
	 *
	 * @param array<string, mixed>                $event   The series' own event array.
	 * @param array<string, mixed>                $when    Its first date.
	 * @param array<string, mixed>                $plan    Its dates.
	 * @param array<string, array<string, mixed>> $later   Changes of later dates, by start.
	 * @param array<int, array<string, mixed>>    $results Results of refused changes, added to.
	 * @return array<string, array<string, mixed>> Each with raw (null when its dates are cancelled), event, notes, first, last, all_day.
	 */
	private static function parts( array $event, array $when, array $plan, array $later, array &$results ): array {
		$parts = array(
			'' => array(
				'raw' => null,
			) + $when,
		);
		foreach ( $later as $start => $raw ) {
			if ( array_key_first( $plan['starts'] ) === $start ) {
				$results[] = self::refused( $raw, __( 'It changes every date of the series, from the first one on. Change the series itself in your calendar, then export it again.', 'datelark' ) );
				continue;
			}
			if ( $start > $plan['near'] ) {
				$results[] = self::refused( $raw, __( 'It changes dates that begin more than two years from now. Import the file again closer to that day.', 'datelark' ) );
				continue;
			}
			if ( self::is_cancelled( $raw ) ) {
				$parts[ $start ] = array( 'raw' => null );
				continue;
			}
			$notes = array();
			$dates = self::when( $raw, true, $when );
			$own   = is_string( $dates ) ? $dates : self::details( $raw, $event['title'], $notes );
			if ( is_string( $own ) ) {
				$results[] = self::refused( $raw, $own );
				continue;
			}
			$parts[ $start ] = array(
				'raw'   => $raw,
				'event' => $own + self::dates( $dates ),
				'notes' => array_merge( $dates['notes'], $notes ),
			) + $dates;
		}
		return $parts;
	}

	/**
	 * How Datelark keeps the dates of each stretch.
	 *
	 * @param array<string, mixed>                $when    The series' first date.
	 * @param array<string, mixed>                $plan    Its dates.
	 * @param array<string, array<string, mixed>> $parts   Stretches; one that does not work is taken out.
	 * @param array<int, array<string, mixed>>    $results Results of refused changes, added to.
	 * @return array<string, array{form: array<string, mixed>, listed: bool}>
	 */
	private static function forms( array $when, array $plan, array &$parts, array &$results ): array {
		$forms = array();
		$froms = array_map( 'strval', array_keys( $parts ) );
		$first = $when['first']->format( Meta::DATETIME_FORMAT );
		foreach ( $froms as $at => $from ) {
			$part = $parts[ $from ];
			$next = $froms[ $at + 1 ] ?? '';
			if ( '' !== $from && ! $part['raw'] ) {
				continue;
			}
			// Another event taking over ends this one by itself, unless its dates moved or nothing takes over.
			$ends = '' !== $next && ( '' !== $from || ! $parts[ $next ]['raw'] );
			$own  = array_filter(
				$plan['starts'],
				static fn( $start ) => $start >= $from && ( ! $ends || $start < $next ) && ( $start <= $plan['near'] || isset( $plan['extra'][ $start ] ) ),
				ARRAY_FILTER_USE_KEY
			);
			$move = static fn( string $start ): string => '' === $from ? $start : self::shifted( $start, $from, $part );
			$left = array_map( $move, array_keys( array_diff_key( $own, $plan['skip'] ) ) );
			if ( '' !== $from && $left && '' !== $next && substr( end( $left ), 0, 10 ) >= substr( $next, 0, 10 ) ) {
				$results[] = self::refused( $part['raw'], __( 'Its moved dates would run into the next change of the series, so it cannot be kept apart from it.', 'datelark' ) );
				unset( $parts[ $from ] );
				// The stretch before it now reaches further.
				return self::forms( $when, $plan, $parts, $results );
			}

			$rules = array();
			if ( $plan['rule'] ) {
				$before = count( array_filter( array_keys( array_diff_key( $plan['starts'], $plan['extra'] ) ), static fn( $start ) => $start < $from ) );
				$old    = '' === $from ? $first : $from;
				$rules  = IcsRepeat::later_rules( $plan['rule'], $before, $old, $move( $old ), $part['first']->getTimezone(), $part['all_day'], $ends && $left ? end( $left ) : '' );
			}
			$form = IcsRepeat::form(
				$part['first'],
				$part['last'],
				$part['all_day'],
				$rules,
				array_fill_keys( $left, true ),
				array_map( $move, array_keys( array_intersect_key( $own, array_diff_key( $plan['extra'], $plan['skip'] ) ) ) ),
				array_map( $move, array_keys( array_filter( $plan['skip'], static fn( $start ) => $start >= $from && ( ! $ends || $start < $next ), ARRAY_FILTER_USE_KEY ) ) )
			);
			if ( $form ) {
				$forms[ $from ] = array(
					'form'   => $form,
					'listed' => '' === $form['rrule'] && null !== $plan['rule'],
				);
			} elseif ( '' !== $from ) {
				$results[] = self::refused( $part['raw'], __( 'Every date of this change is skipped or cancelled.', 'datelark' ) );
			}
		}
		return $forms;
	}

	/**
	 * A start of the series as a later part has it.
	 *
	 * @param string               $start Start in the series.
	 * @param string               $from  The part's first start in the series.
	 * @param array<string, mixed> $part  Part.
	 */
	private static function shifted( string $start, string $from, array $part ): string {
		$to = $part['first']->format( Meta::DATETIME_FORMAT );
		if ( $part['same_kind'] ) {
			return IcsRepeat::moved( $start, $from, $to );
		}
		// From whole days to times or back: the day moves, the time is the part's own.
		$midnight = static fn( string $time ): string => substr( $time, 0, 10 ) . ' 00:00:00';
		return substr( IcsRepeat::moved( $midnight( $start ), $midnight( $from ), $midnight( $to ) ), 0, 11 ) . substr( $to, 11 );
	}

	/**
	 * One changed date of a series.
	 *
	 * @param array<string, mixed>                $series The series' event array.
	 * @param array<string, mixed>                $raw    Change.
	 * @param string                              $start  Start in the series it replaces.
	 * @param array<string, mixed>                $when   The series' first date.
	 * @param array<string, array<string, mixed>> $parts  Stretches of the series.
	 * @param array<string, mixed>                $result Result; its changes are added to.
	 * @return array<string, mixed>|string Event array, or the reason to refuse it.
	 */
	private static function single( array $series, array $raw, string $start, array $when, array $parts, array &$result ) {
		if ( count( $series['changes'] ) >= Recurrence::MAX_ROWS ) {
			/* translators: %s: number of dates. */
			return sprintf( __( 'This series has more than %s changed dates.', 'datelark' ), number_format_i18n( Recurrence::MAX_ROWS ) );
		}
		$notes = array();
		$dates = self::when( $raw, false, $when );
		if ( is_string( $dates ) ) {
			return $dates;
		}
		$event = self::details( $raw, $series['title'], $notes );
		if ( is_string( $event ) ) {
			return $event;
		}
		$from = '';
		foreach ( array_keys( $parts ) as $other ) {
			$from = (string) $other <= $start ? (string) $other : $from;
		}
		if ( '' !== $from && ! $parts[ $from ]['raw'] ) {
			return __( 'The series ends before this date.', 'datelark' );
		}
		$day              = substr( $start, 0, 10 );
		$event           += self::dates( $dates );
		$event['id']      = $series['id'] . '/' . $day;
		$event['day']     = '' === $from ? $day : substr( self::shifted( $start, $from, $parts[ $from ] ), 0, 10 );
		$event['later']   = false;
		$event['of']      = substr( $from, 0, 10 );
		$event['private'] = $event['private'] || $series['private'];
		if ( $event['private'] && ! $series['private'] ) {
			$notes[] = __( 'It is private, so it arrives as a draft. Until you publish it, the series shows this date as usual.', 'datelark' );
		}
		$result['changes'][ $event['id'] ] = array(
			'row'   => $raw['line'],
			'notes' => array_merge( $dates['notes'], $notes ),
		);
		return $event;
	}

	/**
	 * What to say about how a series is kept.
	 *
	 * @param array{form: array<string, mixed>, listed: bool} $form Form.
	 * @param array<string, mixed>                            $plan The series' dates.
	 * @return string[]
	 */
	private static function repeat_notes( array $form, array $plan ): array {
		$notes = array();
		if ( $form['listed'] || ( '' === $form['form']['rrule'] && $plan['cut'] ) ) {
			if ( $plan['cut'] ) {
				/* translators: %s: date. */
				$notes[] = sprintf( __( 'Datelark cannot keep this repeat rule, so its dates up to %s are saved one by one. Import the file again later to add more.', 'datelark' ), self::date( $plan['near'] ) );
			} else {
				$notes[] = __( 'Datelark cannot keep this repeat rule, so its dates are saved one by one.', 'datelark' );
			}
		}
		if ( $plan['missed'] ) {
			$notes[] = __( 'The file also skips dates the series does not have. They were ignored.', 'datelark' );
		}
		return $notes;
	}

	/**
	 * First start and end of an event.
	 *
	 * @param array<string, mixed>      $raw     Event.
	 * @param bool                      $repeats Whether it repeats.
	 * @param array<string, mixed>|null $series  First date of the series it changes.
	 * @return array{first: \DateTimeImmutable, last: \DateTimeImmutable, all_day: bool, timezone: string, floating: string, same_kind: bool, notes: string[]}|string Dates, or the reason to refuse it.
	 */
	private static function when( array $raw, bool $repeats, ?array $series = null ) {
		$props = $raw['props'];
		foreach ( array( 'DTSTART', 'DTEND', 'DURATION', 'RECURRENCE-ID' ) as $name ) {
			if ( count( $props[ $name ] ?? array() ) > 1 ) {
				/* translators: %s: name of a field in a calendar file, such as DTSTART. */
				return sprintf( __( 'It has %s more than once.', 'datelark' ), $name );
			}
		}
		if ( ! isset( $props['DTSTART'] ) ) {
			return __( 'The start date is missing.', 'datelark' );
		}
		$start = self::moment( $props['DTSTART'][0], $raw['zone'] );
		if ( is_string( $start ) ) {
			return $start;
		}
		if ( isset( $props['DTEND'], $props['DURATION'] ) ) {
			return __( 'It has both an end and a length.', 'datelark' );
		}
		$notes   = array();
		$all_day = 'date' === $start['kind'];
		$end     = $all_day ? self::last_day( $start['at'], $props, $raw['zone'], $notes ) : self::end( $start['at'], $props, $raw['zone'], $notes );
		if ( is_string( $end ) ) {
			return $end;
		}

		$first = $start['at'];
		$last  = $end;
		$zone  = $start['zone'];
		if ( ! $all_day ) {
			$wanted = null;
			if ( $series && ! $series['all_day'] && ( $repeats || 'utc' === $start['kind'] ) ) {
				$wanted = $series['timezone'];
			} elseif ( ! $repeats && 'utc' === $start['kind'] ) {
				$wanted = ZoneNames::find( $raw['zone'] );
			}
			$shown = null === $wanted ? null : self::in_zone( $first, $last, $wanted );
			if ( ! $shown && $series && $repeats ) {
				return __( 'Its time falls on a clock change, so it cannot be told apart.', 'datelark' );
			}
			if ( $shown ) {
				list( $first, $last ) = $shown;
				$zone                 = $wanted;
			}
			$last = $last->setTimezone( $first->getTimezone() );
		}
		if ( $last->format( Meta::DATETIME_FORMAT ) < $first->format( Meta::DATETIME_FORMAT ) ) {
			return __( 'The event ends before it starts.', 'datelark' );
		}
		return array(
			'first'     => $first,
			'last'      => $last,
			'all_day'   => $all_day,
			'timezone'  => $zone,
			'floating'  => 'floating' === $start['kind'] ? ( '' !== $start['zone'] ? $start['zone'] : wp_timezone_string() ) : '',
			'same_kind' => ! $series || $series['all_day'] === $all_day,
			'notes'     => $notes,
		);
	}

	/**
	 * A start and end in another time zone, or null when the clock change makes
	 * them unclear there.
	 *
	 * @param \DateTimeImmutable $first Start.
	 * @param \DateTimeImmutable $last  End.
	 * @param string             $name  Time zone, or "" for the site's.
	 * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
	 */
	private static function in_zone( \DateTimeImmutable $first, \DateTimeImmutable $last, string $name ): ?array {
		$zone  = self::zone( $name );
		$moved = array( $first->setTimezone( $zone ), $last->setTimezone( $zone ) );
		foreach ( $moved as $time ) {
			$again = new \DateTimeImmutable( $time->format( Meta::DATETIME_FORMAT ), $zone );
			if ( $again->getTimestamp() !== $time->getTimestamp() ) {
				return null;
			}
		}
		return $moved;
	}

	/**
	 * End of an event with a time.
	 *
	 * @param \DateTimeImmutable                              $start    Start.
	 * @param array<string, array<int, array<string, mixed>>> $props    Properties.
	 * @param string                                          $calendar The calendar's time zone.
	 * @param string[]                                        $notes    Notes, added to.
	 * @return \DateTimeImmutable|string End, or the reason to refuse the event.
	 */
	private static function end( \DateTimeImmutable $start, array $props, string $calendar, array &$notes ) {
		if ( isset( $props['DURATION'] ) ) {
			$end = self::after( $start, $props['DURATION'][0]['value'] );
			/* translators: %s: length as written in the file, such as PT1H30M. */
			return $end ?? sprintf( __( 'The length "%s" could not be read.', 'datelark' ), $props['DURATION'][0]['value'] );
		}
		if ( ! isset( $props['DTEND'] ) ) {
			$notes[] = __( 'No end in the file, so it ends when it starts.', 'datelark' );
			return $start;
		}
		$end = self::moment( $props['DTEND'][0], $calendar );
		if ( is_string( $end ) ) {
			return $end;
		}
		if ( 'date' === $end['kind'] ) {
			return __( 'Its start has a time but its end has none.', 'datelark' );
		}
		return $end['at'] < $start ? __( 'The event ends before it starts.', 'datelark' ) : $end['at'];
	}

	/**
	 * Last day of an all-day event. The file names the day after it.
	 *
	 * @param \DateTimeImmutable                              $start    First day.
	 * @param array<string, array<int, array<string, mixed>>> $props    Properties.
	 * @param string                                          $calendar The calendar's time zone.
	 * @param string[]                                        $notes    Notes, added to.
	 * @return \DateTimeImmutable|string Last second of the last day, or the reason to refuse the event.
	 */
	private static function last_day( \DateTimeImmutable $start, array $props, string $calendar, array &$notes ) {
		$after = $start->modify( '+1 day' );
		if ( isset( $props['DURATION'] ) ) {
			$length = $props['DURATION'][0]['value'];
			$after  = str_contains( strtoupper( $length ), 'T' ) ? null : self::after( $start, $length );
			if ( ! $after ) {
				/* translators: %s: length as written in the file, such as PT1H30M. */
				return sprintf( __( 'The length "%s" does not fit an all-day event.', 'datelark' ), $length );
			}
		} elseif ( isset( $props['DTEND'] ) ) {
			$end = self::moment( $props['DTEND'][0], $calendar );
			if ( is_string( $end ) ) {
				return $end;
			}
			if ( 'date' !== $end['kind'] ) {
				return __( 'Its end has a time but its start has none.', 'datelark' );
			}
			$after = $end['at'];
		}
		if ( $after < $start ) {
			return __( 'The event ends before it starts.', 'datelark' );
		}
		if ( $after == $start ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same moment in time.
			$notes[] = __( 'It ends on the day it starts, so it lasts that one day.', 'datelark' );
			$after   = $start->modify( '+1 day' );
		}
		return $after->modify( '-1 second' );
	}

	/**
	 * A time moved on by a length such as P1DT2H. Days follow the calendar,
	 * hours the clock's ticking, as the standard says. Null when it cannot be read.
	 *
	 * @param \DateTimeImmutable $time   Time.
	 * @param string             $length Length.
	 */
	private static function after( \DateTimeImmutable $time, string $length ): ?\DateTimeImmutable {
		if ( ! preg_match( '/^\+?P(?:(\d{1,4})W|(?=[\dT])(?:(\d{1,5})D)?(?:T(?=\d)(?:(\d{1,6})H)?(?:(\d{1,7})M)?(?:(\d{1,8})S)?)?)$/D', strtoupper( trim( $length ) ), $found ) ) {
			return null;
		}
		$found += array_fill( 0, 6, '' );
		$days   = 7 * (int) $found[1] + (int) $found[2];
		$time   = $time->modify( '+' . $days . ' days' );
		return $time->setTimestamp( $time->getTimestamp() + 3600 * (int) $found[3] + 60 * (int) $found[4] + (int) $found[5] );
	}

	/**
	 * Reads a date or a time with its time zone.
	 *
	 * @param array<string, string> $prop     Value and parameters.
	 * @param string                $calendar The calendar's time zone, as written.
	 * @return array{at: \DateTimeImmutable, kind: string, zone: string}|string Kind: date, utc, zone or floating. Or the reason it cannot be read.
	 */
	private static function moment( array $prop, string $calendar ) {
		$value = strtoupper( trim( $prop['value'] ) );
		if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})(Z?))?$/D', $value, $found )
			|| ! checkdate( (int) $found[2], (int) $found[3], (int) $found[1] )
			|| ( isset( $found[4] ) && ( $found[4] > 23 || $found[5] > 59 || $found[6] > 60 ) ) ) {
			/* translators: %s: date as written in the file. */
			return sprintf( __( 'The date "%s" could not be read.', 'datelark' ), wp_html_excerpt( $prop['value'], 40, '…' ) );
		}
		$date = "{$found[1]}-{$found[2]}-{$found[3]}";
		if ( ! isset( $found[4] ) ) {
			return array(
				'at'   => new \DateTimeImmutable( $date, new \DateTimeZone( 'UTC' ) ),
				'kind' => 'date',
				'zone' => '',
			);
		}
		$written = $prop['TZID'] ?? '';
		$kind    = '' === $written ? 'floating' : 'zone';
		$zone    = '';
		if ( 'Z' === $found[7] ) {
			$kind = 'utc';
			$zone = 'UTC';
		} elseif ( '' !== $written || '' !== $calendar ) {
			$written = '' !== $written ? $written : $calendar;
			$zone    = ZoneNames::find( $written );
			if ( '' === $zone ) {
				/* translators: %s: time zone as written in the file. */
				return sprintf( __( 'The time zone "%s" is not known, so its time cannot be placed.', 'datelark' ), wp_html_excerpt( $written, 80, '…' ) );
			}
		}
		// A leap second counts as the second before it.
		$time = "{$found[4]}:{$found[5]}:" . min( 59, (int) $found[6] );
		return array(
			'at'   => new \DateTimeImmutable( "$date $time", self::zone( $zone ) ),
			'kind' => $kind,
			'zone' => $zone,
		);
	}

	/**
	 * A moment as a start of a series: in the series' zone, or its day alone.
	 *
	 * @param array{at: \DateTimeImmutable, kind: string, zone: string} $moment Moment.
	 * @param array<string, mixed>                                      $when   The series' first date.
	 */
	private static function start_of( array $moment, array $when ): string {
		if ( $when['all_day'] || 'date' === $moment['kind'] ) {
			return $moment['at']->format( 'Y-m-d' ) . ' 00:00:00';
		}
		return $moment['at']->setTimezone( $when['first']->getTimezone() )->format( Meta::DATETIME_FORMAT );
	}

	/**
	 * Date fields of an event array.
	 *
	 * @param array<string, mixed> $when From when().
	 * @return array<string, mixed>
	 */
	private static function dates( array $when ): array {
		return array(
			'start'    => $when['first']->format( Meta::DATETIME_FORMAT ),
			'end'      => $when['last']->format( Meta::DATETIME_FORMAT ),
			'all_day'  => $when['all_day'],
			'timezone' => $when['timezone'],
			'rrule'    => '',
			'rdates'   => array(),
			'exdates'  => array(),
		);
	}

	/**
	 * Title, texts, place, categories, link and status.
	 *
	 * @param array<string, mixed> $raw   Event.
	 * @param string               $title Title when it has none of its own.
	 * @param string[]             $notes Notes, added to.
	 * @return array<string, mixed>|string Fields, or the reason to refuse it.
	 */
	private static function details( array $raw, string $title, array &$notes ) {
		$own = self::title( $raw );
		if ( '' === $own && '' === $title ) {
			return __( 'The title is missing.', 'datelark' );
		}
		$description = self::text( self::value( $raw, 'DESCRIPTION' ) );
		$place       = self::text( self::value( $raw, 'LOCATION' ) );
		$website     = trim( self::value( $raw, 'URL' ) );
		$tentative   = 'TENTATIVE' === strtoupper( trim( self::value( $raw, 'STATUS' ) ) );
		$status      = self::own_status( $raw );
		$status      = '' === $status && self::is_cancelled( $raw ) ? 'cancelled' : $status;
		$event       = array(
			'title'       => '' !== $own ? $own : $title,
			// Any value but PUBLIC, known or not, means private.
			'private'     => ! in_array( strtoupper( trim( self::value( $raw, 'CLASS' ) ) ), array( '', 'PUBLIC' ), true ),
			'description' => self::description( $description ),
			'categories'  => self::categories( $raw ),
			'url'         => self::address( $website ),
			'status'      => '' !== $status ? $status : 'scheduled',
		) + self::place( $place, $notes );

		if ( $tentative && '' === $status ) {
			$notes[] = __( 'The calendar says it is not confirmed yet. It is shown as a normal event.', 'datelark' );
		}
		if ( '' === $event['url'] && '' !== $website ) {
			/* translators: 1: field, such as "Website", 2: text in the file. */
			$notes[] = sprintf( __( '%1$s left out: "%2$s" is not a full web address starting with https://.', 'datelark' ), FileColumns::labels()['url'], wp_html_excerpt( $website, 100, '…' ) );
		}
		if ( preg_match( self::MEETINGS, $description . ' ' . $place . ' ' . $event['url'] ) ) {
			$notes[] = __( 'It holds the link of an online meeting. Everyone who can see the event can open that link.', 'datelark' );
		}
		return $event;
	}

	/**
	 * A description as safe HTML. Plain text keeps its lines, as paragraphs.
	 *
	 * @param string $text Description.
	 */
	private static function description( string $text ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		$html = preg_match( self::HTML, $text ) ? $text : htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' );
		return trim( wpautop( CsvEvents::clean_html( $html ) ) );
	}

	/**
	 * Venue and online link from the one line a calendar has for the place.
	 *
	 * @param string   $text  Place.
	 * @param string[] $notes Notes, added to.
	 * @return array{venue: array<string, string>, online_url: string}
	 */
	private static function place( string $text, array &$notes ): array {
		$link = '';
		if ( preg_match( '#https?://[^\s<>"]+#i', $text, $found ) ) {
			$link = self::address( rtrim( $found[0], '.,;)' ) );
			$text = (string) preg_replace( '#https?://[^\s<>"]+#i', ',', $text );
		}
		if ( '' !== $link ) {
			$notes[] = __( 'The web address in the place became the online link.', 'datelark' );
		}
		$pieces = array_values( array_filter( array_map( 'sanitize_text_field', (array) preg_split( '/[,\n]/', $text ) ), static fn( $piece ) => '' !== trim( $piece, ' ;<>()-' ) ) );
		return array(
			'venue'      => array(
				'name'     => (string) array_shift( $pieces ),
				'address'  => implode( ', ', $pieces ),
				'city'     => '',
				'region'   => '',
				'postcode' => '',
				'country'  => '',
			),
			'online_url' => $link,
		);
	}

	/**
	 * Category names, once each.
	 *
	 * @param array<string, mixed> $raw Event.
	 * @return string[]
	 */
	private static function categories( array $raw ): array {
		$names = array();
		foreach ( $raw['props']['CATEGORIES'] ?? array() as $prop ) {
			// A comma with a backslash is part of a name.
			preg_match_all( '/(?:[^\\\\,]|\\\\.)+/s', $prop['value'], $found );
			foreach ( $found[0] as $name ) {
				$name = sanitize_text_field( self::text( $name ) );
				if ( '' !== $name ) {
					$names[ strtolower( $name ) ] = $name;
				}
			}
		}
		return array_values( $names );
	}

	/**
	 * A full http or https address, or "".
	 *
	 * @param string $value Text.
	 */
	private static function address( string $value ): string {
		return Meta::is_web_address( $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
	}

	/**
	 * A text value without the standard's escapes.
	 *
	 * @param string $value Value as written.
	 */
	private static function text( string $value ): string {
		return (string) preg_replace_callback( '/\\\\(.)/su', static fn( $found ) => 'n' === strtolower( $found[1] ) ? "\n" : $found[1], $value );
	}

	/**
	 * The values of a property that may hold several, each with its parameters.
	 *
	 * @param array<string, mixed> $raw  Event.
	 * @param string               $name Property.
	 * @return array<int, array<string, string>>
	 */
	private static function listed( array $raw, string $name ): array {
		$values = array();
		foreach ( $raw['props'][ $name ] ?? array() as $prop ) {
			foreach ( array_filter( array_map( 'trim', explode( ',', $prop['value'] ) ), 'strlen' ) as $value ) {
				$values[] = array( 'value' => $value ) + $prop;
			}
		}
		return $values;
	}

	/**
	 * First value of a property, or "".
	 *
	 * @param array<string, mixed> $raw  Event.
	 * @param string               $name Property.
	 */
	private static function value( array $raw, string $name ): string {
		return (string) ( $raw['props'][ $name ][0]['value'] ?? '' );
	}

	/**
	 * Whether a change is about a date and every later one.
	 *
	 * @param array<string, mixed> $raw Event.
	 */
	private static function is_later( array $raw ): bool {
		return 'THISANDFUTURE' === strtoupper( $raw['props']['RECURRENCE-ID'][0]['RANGE'] ?? '' );
	}

	/**
	 * Whether the file says an event does not take place.
	 *
	 * @param array<string, mixed> $raw Event.
	 */
	private static function is_cancelled( array $raw ): bool {
		return 'CANCELLED' === strtoupper( trim( self::value( $raw, 'STATUS' ) ) );
	}

	/**
	 * A time zone by the name kept with an event.
	 *
	 * @param string $name Name, or "" for the site's.
	 */
	private static function zone( string $name ): \DateTimeZone {
		return '' !== $name ? new \DateTimeZone( $name ) : wp_timezone();
	}

	/**
	 * A date for a message, with the month as a name.
	 *
	 * @param string $local Local time.
	 */
	private static function date( string $local ): string {
		/* translators: date format with the month as a name, see https://www.php.net/manual/datetime.format.php. */
		return (string) mysql2date( __( 'j M Y', 'datelark' ), $local );
	}

	/**
	 * The status Datelark wrote in its own file, or '' in other files and
	 * when another program changed the event's status since.
	 *
	 * @param array<string, mixed> $raw Event.
	 */
	private static function own_status( array $raw ): string {
		$status = Meta::sanitize_status( trim( self::value( $raw, 'X-DATELARK-STATUS' ) ) );
		$known  = strtoupper( trim( self::value( $raw, 'STATUS' ) ) );
		return 'scheduled' !== $status && ( Calendar::STATUSES[ $status ] ?? 'CONFIRMED' ) === $known ? $status : '';
	}

	/**
	 * The title of an event. In Datelark's own files without the status in
	 * front of it, unless another program changed the title since.
	 *
	 * @param array<string, mixed> $raw Event.
	 */
	private static function title( array $raw ): string {
		$title = sanitize_text_field( self::text( self::value( $raw, 'SUMMARY' ) ) );
		$plain = sanitize_text_field( self::text( self::value( $raw, 'X-DATELARK-TITLE' ) ) );
		return '' !== $plain && '' !== self::own_status( $raw ) && str_ends_with( $title, $plain ) ? $plain : $title;
	}

	/**
	 * A result with nothing in it yet.
	 *
	 * @param array<string, mixed> $raw Event.
	 * @return array<string, mixed>
	 */
	private static function blank( array $raw ): array {
		return array(
			'row'      => $raw['line'],
			'event'    => null,
			'title'    => self::title( $raw ),
			'notes'    => array(),
			'error'    => '',
			'changes'  => array(),
			'floating' => '',
			'whole'    => true,
		);
	}

	/**
	 * A result for an event that is left out.
	 *
	 * @param array<string, mixed> $raw    Event.
	 * @param string               $reason Reason.
	 * @return array<string, mixed>
	 */
	private static function refused( array $raw, string $reason ): array {
		return array( 'error' => $reason ) + self::blank( $raw );
	}
}
