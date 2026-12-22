<?php
/**
 * Turns the repeat rules saved by The Events Calendar into a Datelark rule.
 *
 * A saved rule is only a claim. It is kept when it is proven: Datelark's own
 * engine expands it over the whole period the old plugin stored dates for,
 * and the result has to be those same dates.
 *
 *   saved rule ──> candidates ──> compare with every stored date ──> limits ──> final check ──> kept
 *                                      │                              │             │
 *                                      └──────────── any doubt ───────┴─────────────┘
 *                                                       ▼
 *                                    the dates are copied one by one, as before
 *
 * Pure functions, no database.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the rule behind a series' stored dates.
 */
final class TecRepeat {

	/**
	 * How far a rule may be from the stored dates.
	 *
	 * Some dates are explained: the old plugin itself lists them as skipped
	 * (EXDATE) or added (RDATE). Others are only guesses: a date that is
	 * missing or added with no trace of why, such as one moved by hand.
	 *
	 * Guesses: at most 1 in 10 stored dates skipped, and 1 in 10 added. The
	 * closest wrong rule is a weekly pattern with one week day too many or too
	 * few. That is off by at least 1 date in 7, so it never passes. Series of
	 * 4 dates or more may have one guess; shorter ones none, because there a
	 * single odd date is too big a part of the proof.
	 *
	 * Skipped and added dates together, explained ones too: at most 1 in 3.
	 * That leaves room for school holidays in a weekly class, while a series
	 * that is mostly exceptions is better off as a plain list of dates.
	 */
	public const GUESSES_ONE_IN     = 10;
	public const MIN_DATES_TO_GUESS = 4;
	public const EXCEPTIONS_ONE_IN  = 3;

	/**
	 * Stored dates compared at once. The engine returns at most
	 * Recurrence::MAX_ROWS dates, and drops the oldest first.
	 */
	private const CHUNK = 500;

	/**
	 * Week days as the old plugin numbers them, 1 to 7.
	 */
	private const DAYS = array(
		1 => 'MO',
		2 => 'TU',
		3 => 'WE',
		4 => 'TH',
		5 => 'FR',
		6 => 'SA',
		7 => 'SU',
	);

	/**
	 * Finds the rule for a series.
	 *
	 * Codes when no rule is kept: no_rule (none was saved), unsupported (a kind
	 * Datelark does not have), several (more than one rule), mismatch (the
	 * stored dates do not follow it), same_day (a date was moved to another
	 * time of the same day), too_many (the rule would push out past dates).
	 *
	 * @param string[]             $stored     Every stored local start, Y-m-d H:i:s, sorted; midnight for all-day series.
	 * @param array<string, mixed> $copy       The series as TecMapper::series() copies it date by date.
	 * @param bool                 $all_day    All-day series.
	 * @param \DateTimeZone        $tz         Time zone of the copy.
	 * @param string               $rule_set   Version 6 rule text, or ''.
	 * @param string               $recurrence Older serialized repeat settings, or ''.
	 * @return array{kept: bool, code: string, cut: bool, rrule: string, rdates: string[], exdates: string[]} cut is
	 *         true when the oldest dates do not fit in the most dates an event keeps.
	 */
	public static function convert( array $stored, array $copy, bool $all_day, \DateTimeZone $tz, string $rule_set, string $recurrence ): array {
		$saved = '' !== trim( $rule_set ) ? self::read_rule_set( $rule_set, $tz ) : self::read_recurrence( $recurrence );
		if ( null === $saved ) {
			return self::refused( 'unsupported' );
		}
		$rules = array_values( array_unique( $saved['rules'] ) );
		if ( ! $rules ) {
			return self::refused( 'no_rule' );
		}
		if ( ! Recurrence::library_available() || count( $stored ) < 2 ) {
			return self::refused( 'mismatch' );
		}

		// The copy starts at the first date the old plugin still has, so dates it no longer keeps are never made up.
		$fields  = array(
			'start'    => $stored[0],
			'end'      => $all_day ? substr( $copy['end'], 0, 10 ) . ' 23:59:59' : $copy['end'],
			'all_day'  => $all_day,
			'timezone' => $tz,
			'rrule'    => '',
			'rdates'   => array(),
			'exdates'  => array(),
			'detached' => array(),
		);
		$started = '' !== $saved['start'] ? $saved['start'] : $stored[0];
		if ( $all_day ) {
			$started         = substr( $started, 0, 10 ) . ' 00:00:00';
			$saved['rdates'] = array_map( static fn( $date ) => substr( $date, 0, 10 ) . ' 00:00:00', $saved['rdates'] );
		}

		$best = null;
		$code = 'unsupported';
		foreach ( $rules as $index => $rule ) {
			$others = $rules;
			unset( $others[ $index ] );
			if ( ! self::all_end_by( $others, $started, end( $stored ), $fields ) ) {
				continue; // Dates of the other rules would stop.
			}
			foreach ( self::candidates( $rule, $started, $fields ) as $candidate ) {
				$code   = 'mismatch';
				$result = self::prove( array( 'rrule' => $candidate ) + $fields, $stored, $saved );
				if ( null !== $result && ( null === $best || self::exceptions( $result ) < self::exceptions( $best ) ) ) {
					$best = $result;
				}
				if ( null !== $best && 0 === self::exceptions( $best ) ) {
					break 2;
				}
			}
		}
		if ( null === $best ) {
			return self::refused( count( $rules ) > 1 ? 'several' : $code );
		}

		// Skipped days and extra dates listed for after the last stored date.
		$last = end( $stored );
		foreach ( $saved['exdates'] as $day ) {
			if ( $day > substr( $last, 0, 10 ) ) {
				$best['exdates'][] = $day;
			}
		}
		foreach ( $saved['rdates'] as $date ) {
			if ( $date > $last ) {
				$best['rdates'][] = $date;
			}
		}
		$best['exdates'] = Meta::sanitize_exdates( $best['exdates'] );
		$best['rdates']  = Meta::sanitize_rdates( $best['rdates'] );

		// Expanded exactly as a save will do it.
		$series = Recurrence::expand_fields( $best + $fields );
		$made   = array_column( $series['rows'], 'start_local' );
		$code   = self::final_check( $series['filled_until'], $made, $best['exdates'], $stored, array_merge( array( $copy['start'] ), $copy['rdates'] ), $tz );
		return '' === $code ? array(
			'kept' => true,
			'code' => 'kept',
			'cut'  => $made[0] > $stored[0],
		) + $best : self::refused( $code );
	}

	/**
	 * Whether a rule set or the older settings hold a rule with no end.
	 *
	 * @param string $rule_set   Version 6 rule text, or ''.
	 * @param string $recurrence Older serialized repeat settings, or ''.
	 */
	public static function is_open_ended( string $rule_set, string $recurrence ): bool {
		if ( preg_match_all( '/RRULE[^:\r\n]*:([^\r\n]+)/i', $rule_set, $found ) ) {
			foreach ( $found[1] as $rule ) {
				if ( ! preg_match( '/(^|;)(UNTIL|COUNT)=/i', $rule ) ) {
					return true;
				}
			}
			return false;
		}
		foreach ( self::rules_of( self::unserialize( $recurrence ) ) as $rule ) {
			if ( 'never' === self::word( $rule['end-type'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reads a version 6 rule set: iCalendar lines (RFC 5545).
	 *
	 * @param string        $text Rule set.
	 * @param \DateTimeZone $tz   Event time zone.
	 * @return array{start: string, rules: string[], rdates: string[], exdates: string[]}|null Null when it holds something Datelark cannot follow.
	 */
	private static function read_rule_set( string $text, \DateTimeZone $tz ): ?array {
		$saved = array(
			'start'   => '',
			'rules'   => array(),
			'rdates'  => array(),
			'exdates' => array(),
		);
		$text  = (string) preg_replace( '/\r\n?/', "\n", $text );
		$text  = (string) preg_replace( '/\n[ \t]/', '', $text ); // Long lines are folded with a leading space.
		foreach ( explode( "\n", $text ) as $line ) {
			if ( ! preg_match( '/^(DTSTART|RRULE|EXRULE|RDATE|EXDATE)(;[^:]*)?:(.+)$/i', trim( $line ), $m ) ) {
				continue;
			}
			switch ( strtoupper( $m[1] ) ) {
				case 'EXRULE':
					return null; // Datelark skips single days, not a pattern of days.
				case 'RRULE':
					$saved['rules'][] = strtoupper( trim( $m[3] ) );
					break;
				default:
					$name = strtoupper( $m[1] );
					foreach ( explode( ',', $m[3] ) as $value ) {
						$date = self::read_date( $value, $tz );
						if ( '' === $date ) {
							return null;
						}
						if ( 'EXDATE' === $name ) {
							$saved['exdates'][] = substr( $date, 0, 10 );
						} elseif ( 'RDATE' === $name ) {
							$saved['rdates'][] = $date;
						} elseif ( '' === $saved['start'] ) {
							$saved['start'] = $date;
						}
					}
			}
		}
		return $saved;
	}

	/**
	 * An iCalendar date as local wall time, or ''. A period (start/end) gives its start.
	 *
	 * @param string        $value Such as 20270321T190000, 20270321T190000Z or 20270321.
	 * @param \DateTimeZone $tz    Event time zone.
	 */
	private static function read_date( string $value, \DateTimeZone $tz ): string {
		if ( ! preg_match( '#^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})(Z)?)?(?:/.*)?$#i', trim( $value ), $m ) ) {
			return '';
		}
		$date = Meta::sanitize_datetime( "{$m[1]}-{$m[2]}-{$m[3]} " . ( isset( $m[4] ) && '' !== $m[4] ? "{$m[4]}:{$m[5]}:{$m[6]}" : '00:00:00' ) );
		if ( '' !== $date && ! empty( $m[7] ) ) {
			$date = ( new \DateTimeImmutable( $date, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( Meta::DATETIME_FORMAT );
		}
		return $date;
	}

	/**
	 * Reads the settings older versions saved, as the same parts as a rule set.
	 *
	 * @param string $recurrence Serialized settings, or ''.
	 * @return array{start: string, rules: string[], rdates: string[], exdates: string[]}|null Null when they hold something Datelark cannot follow.
	 */
	private static function read_recurrence( string $recurrence ): ?array {
		$data  = self::unserialize( $recurrence );
		$saved = array(
			'start'   => '',
			'rules'   => array(),
			'rdates'  => array(),
			'exdates' => array(),
		);
		foreach ( self::rules_of( $data ) as $rule ) {
			$start = Meta::sanitize_datetime( is_scalar( $rule['EventStartDate'] ?? '' ) ? (string) ( $rule['EventStartDate'] ?? '' ) : '' );
			if ( '' === $saved['start'] ) {
				$saved['start'] = $start;
			}
			$single = self::single_date( $rule );
			if ( '' !== $single ) {
				$saved['rdates'][] = $single . ( '' !== $start ? substr( $start, 10 ) : ' 00:00:00' );
				continue;
			}
			$text = self::recurrence_rule( $rule );
			if ( '' === $text ) {
				return null;
			}
			$saved['rules'][] = $text;
		}
		foreach ( self::rules_of( $data, 'exclusions' ) as $rule ) {
			$single = self::single_date( $rule );
			if ( '' === $single ) {
				return null;
			}
			$saved['exdates'][] = $single;
		}
		return $saved;
	}

	/**
	 * The day of an older "one date" setting, Y-m-d, or ''.
	 *
	 * @param array<string, mixed> $rule One rule or exclusion.
	 */
	private static function single_date( array $rule ): string {
		$custom = is_array( $rule['custom'] ?? null ) ? $rule['custom'] : array();
		if ( 'date' !== self::word( $rule['type'] ?? '' ) && 'date' !== self::word( $custom['type'] ?? '' ) ) {
			return '';
		}
		$date = is_array( $custom['date'] ?? null ) ? ( $custom['date']['date'] ?? '' ) : '';
		return substr( TecMapper::datetime( is_scalar( $date ) ? substr( (string) $date, 0, 10 ) : '' ), 0, 10 );
	}

	/**
	 * One older rule as iCalendar text, or '' when it is not understood.
	 *
	 * The reading does not have to be trusted: the rule is still compared with
	 * the stored dates. Only its end is taken as said, so an unknown end is refused.
	 *
	 * @param array<string, mixed> $rule One rule.
	 */
	private static function recurrence_rule( array $rule ): string {
		$custom = is_array( $rule['custom'] ?? null ) ? $rule['custom'] : array();
		$type   = self::word( $rule['type'] ?? '' );
		$type   = 'custom' === $type ? self::word( $custom['type'] ?? '' ) : $type;
		$freq   = array(
			'every day'   => 'DAILY',
			'daily'       => 'DAILY',
			'every week'  => 'WEEKLY',
			'weekly'      => 'WEEKLY',
			'every month' => 'MONTHLY',
			'monthly'     => 'MONTHLY',
			'every year'  => 'YEARLY',
			'yearly'      => 'YEARLY',
		)[ $type ] ?? '';
		if ( '' === $freq ) {
			return '';
		}

		$parts    = array( 'FREQ=' . $freq );
		$interval = absint( is_scalar( $custom['interval'] ?? 1 ) ? $custom['interval'] ?? 1 : 1 );
		if ( $interval > 1 ) {
			$parts[] = 'INTERVAL=' . $interval;
		}

		if ( 'WEEKLY' === $freq && isset( $custom['week']['day'] ) ) {
			$days = array();
			foreach ( self::numbers( $custom['week']['day'] ) as $day ) {
				$days[] = self::DAYS[ $day ] ?? '?';
			}
			if ( $days ) {
				$parts[] = 'BYDAY=' . implode( ',', $days );
			}
		}
		if ( 'MONTHLY' === $freq && is_array( $custom['month'] ?? null ) ) {
			$by = self::month_part( $custom['month'], $custom['month']['number'] ?? '', $custom['month']['day'] ?? '' );
			if ( null === $by ) {
				return '';
			}
			$parts[] = $by;
		}
		if ( 'YEARLY' === $freq && is_array( $custom['year'] ?? null ) ) {
			$year   = $custom['year'];
			$months = self::numbers( $year['month'] ?? '' );
			if ( $months ) {
				$parts[] = 'BYMONTH=' . implode( ',', $months );
			}
			$by = self::month_part( $year, $year['month-number'] ?? $year['number'] ?? '', $year['month-day'] ?? $year['day'] ?? '' );
			if ( null === $by ) {
				return '';
			}
			$parts[] = $by;
		}

		switch ( self::word( $rule['end-type'] ?? '' ) ) {
			case 'never':
				break;
			case 'after':
				$count = absint( is_scalar( $rule['end-count'] ?? 0 ) ? $rule['end-count'] ?? 0 : 0 );
				if ( ! $count ) {
					return '';
				}
				$parts[] = 'COUNT=' . $count;
				break;
			case 'on':
				$end = TecMapper::datetime( is_scalar( $rule['end'] ?? '' ) ? substr( (string) ( $rule['end'] ?? '' ), 0, 10 ) : '' );
				if ( '' === $end ) {
					return '';
				}
				$parts[] = 'UNTIL=' . str_replace( '-', '', substr( $end, 0, 10 ) );
				break;
			default:
				return '';
		}
		return implode( ';', array_filter( $parts ) );
	}

	/**
	 * BYDAY or BYMONTHDAY for an older monthly or yearly setting: '' when the
	 * day is the first date's own, null when it is not understood.
	 *
	 * @param array<string, mixed> $setting The month or year setting.
	 * @param mixed                $number  Position (First to Fifth, Last, 1 to 5, -1) or day of the month.
	 * @param mixed                $day     Week day 1 to 7; 8 or nothing means a day of the month.
	 */
	private static function month_part( array $setting, $number, $day ): ?string {
		$number = self::word( $number );
		$day    = self::word( $day );
		if ( 'yes' === self::word( $setting['same-day'] ?? '' ) || ( '' === $number && '' === $day ) ) {
			return '';
		}
		$number = array(
			'first'  => '1',
			'second' => '2',
			'third'  => '3',
			'fourth' => '4',
			'fifth'  => '5',
			'last'   => '-1',
		)[ $number ] ?? $number;
		if ( ! preg_match( '/^(-1|[1-9]|[12]\d|3[01])$/D', $number ) ) {
			return null;
		}
		if ( isset( self::DAYS[ (int) $day ] ) ) {
			return 'BYDAY=' . $number . self::DAYS[ (int) $day ];
		}
		return 'BYMONTHDAY=' . $number;
	}

	/**
	 * The rules to try for one saved rule, tidied for Datelark: written out in
	 * full when the copy starts on another day, with its end as a local day.
	 *
	 * @param string               $rule    Saved rule.
	 * @param string               $started First date of the old series, which may be long gone.
	 * @param array<string, mixed> $fields  Fields of the copy.
	 * @return string[] Accepted rules, best guess first; empty when the rule is refused.
	 */
	private static function candidates( string $rule, string $started, array $fields ): array {
		$ends = array( '' );
		if ( preg_match( '/(?:^|;)UNTIL=([^;]*)/', $rule, $m ) ) {
			$ends = self::end_days( $m[1], $fields );
			$rule = trim( (string) preg_replace( '/(^|;)UNTIL=[^;]*/', '', $rule ), ';' );
		}
		$parts = RuleParser::parse( $rule );
		if ( null === $parts || ( isset( $parts['COUNT'] ) && array( '' ) !== $ends ) ) {
			return array();
		}

		if ( substr( $started, 0, 10 ) !== substr( $fields['start'], 0, 10 ) ) {
			// The day a rule does not name is the old series' first one, not the copy's.
			$first = new \DateTimeImmutable( $started, new \DateTimeZone( 'UTC' ) );
			if ( ! isset( $parts['BYDAY'] ) && ! isset( $parts['BYMONTHDAY'] ) ) {
				if ( 'WEEKLY' === $parts['FREQ'] ) {
					$parts['BYDAY'] = self::DAYS[ (int) $first->format( 'N' ) ];
				} elseif ( 'DAILY' !== $parts['FREQ'] ) {
					$parts['BYMONTHDAY'] = $first->format( 'j' );
					if ( 'YEARLY' === $parts['FREQ'] && ! isset( $parts['BYMONTH'] ) ) {
						$parts['BYMONTH'] = $first->format( 'n' );
					}
				}
			}
			// "10 times" counts from the old first date, so it becomes the day of the tenth.
			if ( isset( $parts['COUNT'] ) ) {
				$ends = array( self::last_day( self::write( $parts ), $started, $fields ) );
				unset( $parts['COUNT'] );
			}
		}

		$candidates = array();
		foreach ( $ends as $end ) {
			$text = RuleParser::normalize( self::write( $parts ) . ( '' !== $end ? ';UNTIL=' . str_replace( '-', '', $end ) : '' ) );
			if ( '' !== $text ) {
				$candidates[] = $text;
			}
		}
		return array_values( array_unique( $candidates ) );
	}

	/**
	 * Days (Y-m-d) an UNTIL value can mean in the event's time zone, likeliest first.
	 *
	 * The standard wants UTC ("Z"). Some programs write local time and add the
	 * "Z" anyway, so that reading is tried second; the stored dates decide.
	 *
	 * @param string               $until  UNTIL value.
	 * @param array<string, mixed> $fields Fields of the copy.
	 * @return string[] Empty when the value cannot be read.
	 */
	private static function end_days( string $until, array $fields ): array {
		$days = array();
		foreach ( array( $until, rtrim( $until, 'Z' ) ) as $value ) {
			$end = self::read_date( $value, $fields['timezone'] );
			if ( '' === $end ) {
				return array();
			}
			$day = substr( $end, 0, 10 );
			// An end before the event's time of day leaves that day out.
			if ( strlen( $value ) > 8 && substr( $end, 11 ) < substr( $fields['start'], 11 ) ) {
				$day = ( new \DateTimeImmutable( $day, new \DateTimeZone( 'UTC' ) ) )->modify( '-1 day' )->format( 'Y-m-d' );
			}
			$days[ $day ] = $day;
		}
		return array_values( $days );
	}

	/**
	 * Compares a rule with the stored dates, and applies the limits above.
	 *
	 * @param array<string, mixed>                                                       $fields Fields with the rule to try.
	 * @param string[]                                                                   $stored Stored local starts.
	 * @param array{start: string, rules: string[], rdates: string[], exdates: string[]} $saved  What the old plugin lists.
	 * @return array{rrule: string, rdates: string[], exdates: string[]}|null Null when the rule is not proven.
	 */
	private static function prove( array $fields, array $stored, array $saved ): ?array {
		$total   = count( $stored );
		$most    = intdiv( $total, self::EXCEPTIONS_ONE_IN );
		$guesses = $total >= self::MIN_DATES_TO_GUESS ? max( 1, intdiv( $total, self::GUESSES_ONE_IN ) ) : 0;

		$skipped = array();
		$extra   = array();
		$after   = '';
		foreach ( array_chunk( $stored, self::CHUNK ) as $chunk ) {
			$until   = end( $chunk );
			$made    = self::starts( $fields, $after, $until );
			$skipped = array_merge( $skipped, array_diff( $made, $chunk ) );
			$extra   = array_merge( $extra, array_diff( $chunk, $made ) );
			if ( count( $skipped ) + count( $extra ) > $most ) {
				return null;
			}
			$after = $until;
		}

		/*
		 * The old plugin stores dates well ahead, two years unless its owner
		 * changed that. So when a series that has an end stops short of it
		 * within the coming year, those last dates were removed there, and they
		 * must not come back. A series with no end goes on, as its rule says.
		 */
		$last = end( $stored );
		if ( preg_match( '/;(COUNT|UNTIL)=/', $fields['rrule'] ) ) {
			$now     = Clock::now()->setTimezone( $fields['timezone'] )->format( Meta::DATETIME_FORMAT );
			$skipped = array_merge( $skipped, self::starts( $fields, $last, self::shift( max( $now, $stored[0] ), '+1 year' ) ) );
		}

		$skipped_days = array_map( static fn( $date ) => substr( $date, 0, 10 ), $skipped );
		if ( count( $skipped ) + count( $extra ) > $most
			|| count( array_diff( $skipped_days, $saved['exdates'] ) ) > $guesses
			|| count( array_diff( $extra, $saved['rdates'] ) ) > $guesses ) {
			return null;
		}
		return array(
			'rrule'   => $fields['rrule'],
			'rdates'  => array_values( $extra ),
			'exdates' => $skipped_days,
		);
	}

	/**
	 * Compares the finished series with the dates it replaces.
	 *
	 * @param string|null   $filled_until End of the rolling window in UTC, or null when the series is complete.
	 * @param string[]      $made         Local starts the finished series has.
	 * @param string[]      $exdates      Its skipped days.
	 * @param string[]      $stored       Stored local starts.
	 * @param string[]      $copied       Dates a copy without a rule would have.
	 * @param \DateTimeZone $tz           Time zone of the copy.
	 * @return string '' when all is well, or the code of the problem.
	 */
	private static function final_check( ?string $filled_until, array $made, array $exdates, array $stored, array $copied, \DateTimeZone $tz ): string {
		$last = end( $stored );
		foreach ( array_diff( $made, $stored ) as $date ) {
			if ( $date <= $last ) {
				return 'mismatch';
			}
		}

		// Dates after the rolling window come later, from the daily job. Every other one must be there already.
		$until   = null === $filled_until ? '9999' : ( new \DateTimeImmutable( $filled_until, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( Meta::DATETIME_FORMAT );
		$missing = array_filter( array_diff( $copied, $made ), static fn( $date ) => $date <= $until );
		if ( ! $missing ) {
			return '';
		}
		// A skipped day drops every date on it, so a date moved to another time that day is lost too.
		foreach ( $missing as $date ) {
			if ( in_array( substr( $date, 0, 10 ), $exdates, true ) ) {
				return 'same_day';
			}
		}
		return 'too_many';
	}

	/**
	 * Local starts the engine makes after one time and up to another.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @param string               $after  Local time, or '' for no lower limit.
	 * @param string               $until  Local time.
	 * @return string[]
	 */
	private static function starts( array $fields, string $after, string $until ): array {
		$fields['window_end'] = new \DateTimeImmutable( $until, $fields['timezone'] );
		$starts               = array_column( Recurrence::expand_fields( $fields )['rows'], 'start_local' );
		return array_values( array_filter( $starts, static fn( $date ) => $date > $after && $date <= $until ) );
	}

	/**
	 * Whether every rule in a list has made its last date by a given time.
	 *
	 * @param string[]             $rules   Saved rules.
	 * @param string               $started First date of the old series.
	 * @param string               $time    Local time.
	 * @param array<string, mixed> $fields  Fields of the copy.
	 */
	private static function all_end_by( array $rules, string $started, string $time, array $fields ): bool {
		foreach ( $rules as $rule ) {
			$candidates = self::candidates( $rule, $started, array( 'start' => $started ) + $fields );
			if ( ! $candidates || ! preg_match( '/;(COUNT|UNTIL)=/', $candidates[0] ) || self::last_day( $candidates[0], $started, $fields ) > substr( $time, 0, 10 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The day of the last date of a rule that has an end.
	 *
	 * @param string               $rrule  Accepted rule.
	 * @param string               $start  Local start.
	 * @param array<string, mixed> $fields Other fields.
	 * @return string Y-m-d.
	 */
	private static function last_day( string $rrule, string $start, array $fields ): string {
		$starts = self::starts(
			array(
				'start' => $start,
				'end'   => $start,
				'rrule' => $rrule,
			) + $fields,
			'',
			self::shift( $start, '+100 years' )
		);
		return substr( $starts ? end( $starts ) : $start, 0, 10 );
	}

	/**
	 * A local time moved by whole years.
	 *
	 * @param string $time Y-m-d H:i:s.
	 * @param string $by   Such as "+1 year".
	 */
	private static function shift( string $time, string $by ): string {
		return ( new \DateTimeImmutable( $time, new \DateTimeZone( 'UTC' ) ) )->modify( $by )->format( Meta::DATETIME_FORMAT );
	}

	/**
	 * Rule parts as text.
	 *
	 * @param array<string, string> $parts Parts.
	 */
	private static function write( array $parts ): string {
		return implode( ';', array_map( static fn( $key ) => $key . '=' . $parts[ $key ], array_keys( $parts ) ) );
	}

	/**
	 * How many skipped and extra dates a result needs.
	 *
	 * @param array{rrule: string, rdates: string[], exdates: string[]} $result From prove().
	 */
	private static function exceptions( array $result ): int {
		return count( $result['rdates'] ) + count( $result['exdates'] );
	}

	/**
	 * The answer when no rule is kept.
	 *
	 * @param string $code Why.
	 * @return array{kept: bool, code: string, cut: bool, rrule: string, rdates: string[], exdates: string[]}
	 */
	private static function refused( string $code ): array {
		return array(
			'kept'    => false,
			'code'    => $code,
			'cut'     => false,
			'rrule'   => '',
			'rdates'  => array(),
			'exdates' => array(),
		);
	}

	/**
	 * Older settings as an array; objects are never built.
	 *
	 * @param string $value Serialized settings.
	 * @return array<string, mixed>
	 */
	private static function unserialize( string $value ): array {
		if ( '' === $value || ! is_serialized( $value ) ) {
			return array();
		}
		$data = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- read-only, objects refused.
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The rules or exclusions in the older settings. "None" entries are left out.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @param string               $key  "rules" or "exclusions".
	 * @return array<int, array<string, mixed>>
	 */
	private static function rules_of( array $data, string $key = 'rules' ): array {
		$list = is_array( $data[ $key ] ?? null ) ? $data[ $key ] : array();
		return array_values(
			array_filter(
				$list,
				static fn( $rule ) => is_array( $rule ) && 'none' !== self::word( $rule['type'] ?? '' ) && '' !== self::word( $rule['type'] ?? $rule['end-type'] ?? '' )
			)
		);
	}

	/**
	 * A setting as lower-case text.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function word( $value ): string {
		return is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
	}

	/**
	 * Whole numbers from a list or a comma-separated text, once each, in order.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	private static function numbers( $value ): array {
		$list = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
		$list = array_unique( array_filter( array_map( static fn( $item ) => is_scalar( $item ) ? (int) $item : 0, $list ) ) );
		sort( $list );
		return $list;
	}
}
