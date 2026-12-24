<?php
/**
 * Turns old records from The Events Calendar into Datelark fields.
 *
 * Pure functions: they take the rows TecSource reads and return what the
 * importer writes, plus warnings for the report. Only looking up the copies
 * of linked venues, organizers and categories is left to the caller, through
 * the $links argument.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Maps one old record at a time.
 */
final class TecMapper {

	/**
	 * Blocks of the old plugin that show event details. Datelark's event page
	 * shows the same details, so the copy drops them; every other block stays.
	 */
	public const DETAIL_BLOCKS = array(
		'tribe/event-datetime',
		'tribe/event-venue',
		'tribe/event-organizer',
		'tribe/event-price',
		'tribe/event-website',
		'tribe/event-links',
		'tribe/featured-image',
		'tribe/classic-event-details',
	);

	/**
	 * Post fields copied as they are.
	 */
	private const POST_FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_author', 'post_name', 'post_status', 'post_date', 'post_date_gmt', 'post_password', 'comment_status', 'ping_status', 'menu_order' );

	/**
	 * Maps an old event.
	 *
	 * @param object               $post   Row of the posts table.
	 * @param array<string, array> $meta   Its meta, key => values.
	 * @param array<int, array>    $dates  Series dates from TecSource::series_dates(), or empty for a one-off.
	 * @param array<string, mixed> $links {
	 *    Copies of linked items, found by the caller.
	 *
	 *     @type int|null $venue      Copy of the venue; null when the venue is missing; 0 when there is none.
	 *     @type array    $more_venues The event's other venues: name, and whether it is public.
	 *     @type int[]    $organizers Copies of the organizers, in order.
	 *     @type int      $missing_organizers How many linked organizers have no copy.
	 *     @type string   $rule_set   Repeat rules kept by version 6, or ''.
	 *     @type string   $now        Current UTC time, Y-m-d H:i:s.
	 * }
	 * @return array{post: array<string, mixed>, meta: array<string, mixed>, seo: array<string, string|string[]>, repeat: array{kept: bool, code: string, message: string}|null, warnings: array<int, array{code: string, message: string}>}
	 */
	public static function event( object $post, array $meta, array $dates, array $links ): array {
		$warnings = array();
		$post_arr = self::post_fields( $post, PostTypes::EVENT );

		$content = self::strip_detail_blocks( (string) $post->post_content );
		if ( $content !== $post->post_content ) {
			$post_arr['post_content'] = $content;
		}

		$all_day  = self::is_yes( self::first( $meta, '_EventAllDay' ) );
		$timezone = self::timezone( self::first( $meta, '_EventTimezone' ) );
		if ( null === $timezone ) {
			$timezone   = '';
			$raw        = self::first( $meta, '_EventTimezone' );
			$warnings[] = self::warning(
				'timezone',
				'' === $raw
					? __( 'No time zone was saved, so the site time zone is used.', 'datelark' )
					: sprintf(
						/* translators: %s: time zone as saved by the old plugin, such as UTC+1. */
						__( 'The time zone "%s" is not a named zone, so the site time zone is used. Check the times.', 'datelark' ),
						$raw
					)
			);
		}

		$start = self::datetime( self::first( $meta, '_EventStartDate' ) );
		$end   = self::datetime( self::first( $meta, '_EventEndDate' ) );
		if ( '' === $start ) {
			$warnings[] = self::warning( 'no_date', __( 'The event has no start date, so it is copied without dates.', 'datelark' ) );
		}
		if ( '' === $end || $end < $start ) {
			$end = $start;
		}

		$rdates = array();
		$rule   = array();
		$repeat = null;
		if ( count( $dates ) > 1 ) {
			$series   = self::series( $dates, $all_day, (string) ( $links['now'] ?? gmdate( Meta::DATETIME_FORMAT ) ) );
			$start    = $series['start'];
			$end      = $series['end'];
			$rdates   = $series['rdates'];
			$warnings = array_merge( $warnings, $series['warnings'] );

			$rule_set   = (string) ( $links['rule_set'] ?? '' );
			$recurrence = self::first( $meta, '_EventRecurrence' );
			$found      = TecRepeat::convert( $series['stored'], $series, $all_day, '' !== $timezone ? new \DateTimeZone( $timezone ) : wp_timezone(), $rule_set, $recurrence );
			$repeat     = array(
				'kept'    => $found['kept'],
				'code'    => $found['code'],
				'message' => self::repeat_message( $found ),
			);
			if ( $found['kept'] ) {
				// Only set when a rule is kept, so every other copy keeps its fingerprint.
				$start  = $series['stored'][0];
				$end    = $series['stored_end'];
				$rdates = $found['rdates'];
				$rule   = array(
					'_datelark_rrule'   => $found['rrule'],
					'_datelark_exdates' => $found['exdates'],
				);
				if ( ! $found['cut'] ) {
					// The rule makes the later dates in time, so none is lost.
					$warnings = array_values( array_filter( $warnings, static fn( $warning ) => 'series_cut' !== $warning['code'] ) );
				}
			} elseif ( TecRepeat::is_open_ended( $rule_set, $recurrence ) ) {
				$warnings[] = self::warning( 'open_series', __( 'This series repeats with no end date. Its stored dates were copied; add a repeat rule in the editor to keep it going.', 'datelark' ) );
			}
		}

		if ( $all_day && '' !== $start ) {
			$start = substr( $start, 0, 10 ) . ' 00:00:00';
			$end   = substr( $end, 0, 10 ) . ' 23:59:59';
		}

		// Null means a venue was linked but no longer exists; 0 means none was linked.
		$venue = array_key_exists( 'venue', $links ) ? $links['venue'] : 0;
		if ( null === $venue ) {
			$venue      = 0;
			$warnings[] = self::warning( 'venue_missing', __( 'The venue was deleted, so the event has no venue.', 'datelark' ) );
		}
		$more = (array) ( $links['more_venues'] ?? array() );
		if ( $more ) {
			// A private venue is named to the site owner only.
			$public = wp_list_pluck( wp_list_filter( $more, array( 'public' => true ) ), 'name' );
			if ( $public ) {
				$post_arr['post_content'] = self::add_venues( (string) ( $post_arr['post_content'] ?? '' ), $public );
			}
			$warnings[] = self::warning(
				'more_venues',
				sprintf(
					/* translators: %s: names of venues, such as "Room 218 and Online via Zoom". */
					__( 'The event has more than one venue. Only the first is linked; the event text names the others that are public. Not linked: %s', 'datelark' ),
					wp_sprintf( '%l', wp_list_pluck( $more, 'name' ) )
				)
			);
		}
		if ( ! empty( $links['missing_organizers'] ) ) {
			$warnings[] = self::warning( 'organizer_missing', __( 'An organizer was deleted, so it is not linked.', 'datelark' ) );
		}

		$status = self::status( self::first( $meta, '_tribe_events_status' ) );
		$reason = sanitize_text_field( self::first( $meta, '_tribe_events_status_reason' ) );

		$thumbnail = absint( self::first( $meta, '_thumbnail_id' ) );

		$fields = array(
			'_datelark_start'         => $start,
			'_datelark_end'           => $end,
			'_datelark_all_day'       => $all_day,
			'_datelark_timezone'      => $timezone,
			'_datelark_venue_id'      => (int) $venue,
			'_datelark_organizer_ids' => array_values( array_map( 'intval', (array) ( $links['organizers'] ?? array() ) ) ),
			'_datelark_cost'          => self::cost( self::first( $meta, '_EventCost' ), self::first( $meta, '_EventCurrencySymbol' ), self::first( $meta, '_EventCurrencyPosition' ) ),
			'_datelark_url'           => esc_url_raw( self::first( $meta, '_EventURL' ) ),
			'_datelark_status'        => $status,
			'_datelark_rdates'        => $rdates,
		) + $rule;
		if ( self::is_yes( self::first( $meta, '_tribe_featured' ) ) ) {
			$fields[ Featured::META ] = true;
		}
		// Like featured, only set when used, so every other copy keeps its fingerprint.
		if ( 'scheduled' !== $status && '' !== $reason ) {
			$fields['_datelark_status_reason'] = $reason;
		}
		if ( self::is_yes( self::first( $meta, '_EventHideFromUpcoming' ) ) ) {
			$fields[ Hidden::META ] = true;
		}
		if ( $thumbnail ) {
			$fields['_thumbnail_id'] = $thumbnail;
		}

		$seo = TecSeo::read( $meta );
		if ( $seo['placeholders'] ) {
			$warnings[] = self::warning(
				'seo_placeholder',
				sprintf(
					/* translators: %s: list of placeholders, such as %%ct_tribe_events_cat%%. */
					__( 'The search title or description uses details of The Events Calendar, which will be empty once it is gone: %s. Change them in your SEO plugin.', 'datelark' ),
					implode( ', ', $seo['placeholders'] )
				)
			);
		}

		return array(
			'post'     => $post_arr,
			'meta'     => $fields,
			'seo'      => $seo['fields'],
			'repeat'   => $repeat,
			'warnings' => $warnings,
		);
	}

	/**
	 * Adds a line with an event's other venues to the end of its text, as a
	 * paragraph block when the text is made of blocks.
	 *
	 * @param string   $content Event text.
	 * @param string[] $names   Venue names.
	 */
	private static function add_venues( string $content, array $names ): string {
		// In the site's language, whoever runs the import.
		$switched = switch_to_locale( get_locale() );
		/* translators: %s: names of an event's other venues, such as "Online via Zoom". */
		$line = esc_html( sprintf( __( 'Also at: %s', 'datelark' ), wp_sprintf( '%l', $names ) ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( has_blocks( $content ) ) {
			$line = "<!-- wp:paragraph -->\n<p>{$line}</p>\n<!-- /wp:paragraph -->";
		}
		return '' === trim( $content ) ? $line : rtrim( $content ) . "\n\n" . $line;
	}

	/**
	 * Maps an old venue.
	 *
	 * @param object               $post Row of the posts table.
	 * @param array<string, array> $meta Its meta.
	 * @return array{post: array<string, mixed>, meta: array<string, mixed>, warnings: array}
	 */
	public static function venue( object $post, array $meta ): array {
		$region = self::first( $meta, '_VenueStateProvince' );
		if ( '' === $region ) {
			$region = self::first( $meta, '_VenueState' );
		}
		if ( '' === $region ) {
			$region = self::first( $meta, '_VenueProvince' );
		}

		$fields   = array(
			'_datelark_address'  => self::first( $meta, '_VenueAddress' ),
			'_datelark_city'     => self::first( $meta, '_VenueCity' ),
			'_datelark_region'   => $region,
			'_datelark_postcode' => self::first( $meta, '_VenueZip' ),
			'_datelark_country'  => self::first( $meta, '_VenueCountry' ),
			'_datelark_phone'    => self::first( $meta, '_VenuePhone' ),
			'_datelark_website'  => esc_url_raw( self::first( $meta, '_VenueURL' ) ),
		);
		$position = VenueMap::pair( self::first( $meta, '_VenueLat' ), self::first( $meta, '_VenueLng' ) );
		if ( $position ) {
			$fields['_datelark_lat'] = $position['lat'];
			$fields['_datelark_lng'] = $position['lng'];
		}
		$thumbnail = absint( self::first( $meta, '_thumbnail_id' ) );
		if ( $thumbnail ) {
			$fields['_thumbnail_id'] = $thumbnail;
		}

		return array(
			'post'     => self::post_fields( $post, PostTypes::VENUE ),
			'meta'     => $fields,
			'warnings' => array(),
		);
	}

	/**
	 * Maps an old organizer.
	 *
	 * @param object               $post Row of the posts table.
	 * @param array<string, array> $meta Its meta.
	 * @return array{post: array<string, mixed>, meta: array<string, mixed>, warnings: array}
	 */
	public static function organizer( object $post, array $meta ): array {
		$fields    = array(
			'_datelark_email'   => sanitize_email( self::first( $meta, '_OrganizerEmail' ) ),
			'_datelark_phone'   => self::first( $meta, '_OrganizerPhone' ),
			'_datelark_website' => esc_url_raw( self::first( $meta, '_OrganizerWebsite' ) ),
		);
		$thumbnail = absint( self::first( $meta, '_thumbnail_id' ) );
		if ( $thumbnail ) {
			$fields['_thumbnail_id'] = $thumbnail;
		}
		return array(
			'post'     => self::post_fields( $post, PostTypes::ORGANIZER ),
			'meta'     => $fields,
			'warnings' => array(),
		);
	}

	/**
	 * The post fields of a copy.
	 *
	 * @param object $post      Row of the posts table.
	 * @param string $post_type Datelark post type.
	 * @return array<string, mixed>
	 */
	public static function post_fields( object $post, string $post_type ): array {
		$fields = array( 'post_type' => $post_type );
		foreach ( self::POST_FIELDS as $key ) {
			if ( isset( $post->$key ) ) {
				$fields[ $key ] = $post->$key;
			}
		}
		$fields['post_author'] = (int) ( $fields['post_author'] ?? 0 );
		$fields['menu_order']  = (int) ( $fields['menu_order'] ?? 0 );
		return $fields;
	}

	/**
	 * Turns a series' dates into a first date plus extra dates.
	 *
	 * Datelark keeps at most Recurrence::MAX_ROWS dates: upcoming dates are
	 * kept first, then the most recent past ones. Every date gets the length
	 * of the first kept date; dates with another length are listed.
	 *
	 * @param array<int, array{start: string, end: string, start_utc: string}> $dates   Dates in time order.
	 * @param bool                                                             $all_day All-day series.
	 * @param string                                                           $now     Current UTC time, Y-m-d H:i:s.
	 * @return array{start: string, end: string, rdates: string[], stored: string[], stored_end: string, warnings: array}
	 *         stored holds every start the old plugin has, and stored_end the end of the first one.
	 */
	public static function series( array $dates, bool $all_day, string $now ): array {
		$warnings = array();
		$clean    = array();
		foreach ( $dates as $date ) {
			$start = self::datetime( $date['start'] );
			if ( '' === $start ) {
				continue;
			}
			$end             = self::datetime( $date['end'] );
			$end             = '' === $end || $end < $start ? $start : $end;
			$utc             = self::datetime( $date['start_utc'] );
			$clean[ $start ] = array(
				'start'     => $start,
				'end'       => $end,
				'start_utc' => '' !== $utc ? $utc : $start,
			);
		}
		ksort( $clean );
		$clean  = array_values( $clean );
		$total  = count( $clean );
		$stored = array();
		foreach ( $clean as $date ) {
			$stored[] = $all_day ? substr( $date['start'], 0, 10 ) . ' 00:00:00' : $date['start'];
		}
		$stored     = array_values( array_unique( $stored ) );
		$stored_end = $clean[0]['end'] ?? '';

		if ( $total > Recurrence::MAX_ROWS ) {
			$upcoming = array();
			$past     = array();
			foreach ( $clean as $date ) {
				if ( $date['start_utc'] >= $now ) {
					$upcoming[] = $date;
				} else {
					$past[] = $date;
				}
			}
			$keep = array_slice( $upcoming, 0, Recurrence::MAX_ROWS );
			$room = Recurrence::MAX_ROWS - count( $keep );
			if ( $room > 0 ) {
				$keep = array_merge( array_slice( $past, -$room ), $keep );
			}
			$clean      = $keep;
			$warnings[] = self::warning(
				'series_cut',
				sprintf(
					/* translators: 1: number of dates in the old series, 2: most dates Datelark keeps for one event. */
					__( 'This series has %1$d dates; Datelark keeps %2$d per event. Upcoming dates were kept first, then the most recent past ones.', 'datelark' ),
					$total,
					Recurrence::MAX_ROWS
				)
			);
		}

		if ( ! $clean ) {
			return array(
				'start'      => '',
				'end'        => '',
				'rdates'     => array(),
				'stored'     => array(),
				'stored_end' => '',
				'warnings'   => $warnings,
			);
		}

		$first  = $clean[0];
		$length = self::length( $first['start'], $first['end'], $all_day );
		$odd    = array();
		$rdates = array();
		foreach ( array_slice( $clean, 1 ) as $date ) {
			$rdates[] = $all_day ? substr( $date['start'], 0, 10 ) . ' 00:00:00' : $date['start'];
			if ( self::length( $date['start'], $date['end'], $all_day ) !== $length ) {
				$odd[] = substr( $date['start'], 0, 10 );
			}
		}
		if ( $odd ) {
			$shown = implode( ', ', array_slice( $odd, 0, 20 ) );
			$more  = count( $odd ) - 20;
			if ( $more > 0 ) {
				$shown .= ' ' . sprintf(
					/* translators: %d: number of dates not listed. */
					__( '(and %d more)', 'datelark' ),
					$more
				);
			}
			$warnings[] = self::warning(
				'lengths',
				sprintf(
					/* translators: %s: list of dates, Y-m-d. */
					__( 'These dates had another length and now last as long as the first date: %s.', 'datelark' ),
					$shown
				)
			);
		}

		return array(
			'start'      => $first['start'],
			'end'        => $first['end'],
			'rdates'     => $rdates,
			'stored'     => $stored,
			'stored_end' => $stored_end,
			'warnings'   => $warnings,
		);
	}

	/**
	 * What happened to a series' repeat rule, in words.
	 *
	 * @param array{code: string, rrule: string, rdates: string[], exdates: string[]} $found From TecRepeat::convert().
	 */
	private static function repeat_message( array $found ): string {
		switch ( $found['code'] ) {
			case 'kept':
				$message = preg_match( '/;(COUNT|UNTIL)=/', $found['rrule'] )
					? __( 'Repeat rule kept.', 'datelark' )
					: __( 'Repeat rule kept. New dates keep coming, as it has no end.', 'datelark' );
				if ( $found['exdates'] || $found['rdates'] ) {
					$message .= ' ' . sprintf(
						/* translators: 1: number of skipped dates, 2: number of extra dates. */
						__( 'Skipped dates: %1$d. Extra dates: %2$d.', 'datelark' ),
						count( $found['exdates'] ),
						count( $found['rdates'] )
					);
				}
				return $message;
			case 'no_rule':
				return __( 'Dates copied one by one: no repeat rule was saved.', 'datelark' );
			case 'unsupported':
				return __( 'Dates copied one by one: Datelark has no repeat rule like the one saved.', 'datelark' );
			case 'several':
				return __( 'Dates copied one by one: it has several repeat rules, and a Datelark event has one.', 'datelark' );
			case 'same_day':
				return __( 'Dates copied one by one: some dates were moved to another time on the same day.', 'datelark' );
			case 'too_many':
				return __( 'Dates copied one by one: with the repeat rule, older dates would no longer fit.', 'datelark' );
			default:
				return __( 'Dates copied one by one: they do not follow the saved repeat rule closely enough.', 'datelark' );
		}
	}

	/**
	 * Removes the old plugin's detail blocks, at any depth, and keeps every other block as it is.
	 * Content with none of them is returned unchanged, byte for byte.
	 *
	 * @param string $content Post content.
	 */
	public static function strip_detail_blocks( string $content ): string {
		if ( ! str_contains( $content, '<!-- wp:tribe/' ) ) {
			return $content;
		}
		$removed = false;
		$blocks  = self::filter_blocks( parse_blocks( $content ), $removed );
		return $removed ? serialize_blocks( $blocks ) : $content;
	}

	/**
	 * Drops detail blocks from a block list, inner blocks included.
	 *
	 * @param array<int, array> $blocks  Parsed blocks.
	 * @param bool              $removed Set to true when a block was dropped.
	 * @return array<int, array>
	 */
	private static function filter_blocks( array $blocks, bool &$removed ): array {
		$kept = array();
		foreach ( $blocks as $block ) {
			if ( in_array( $block['blockName'] ?? '', self::DETAIL_BLOCKS, true ) ) {
				$removed = true;
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$inner   = array();
				$content = array();
				$index   = 0;
				foreach ( $block['innerContent'] as $piece ) {
					if ( null !== $piece ) {
						$content[] = $piece;
						continue;
					}
					$child = $block['innerBlocks'][ $index++ ] ?? null;
					if ( null === $child || in_array( $child['blockName'] ?? '', self::DETAIL_BLOCKS, true ) ) {
						$removed = $removed || null !== $child;
						continue;
					}
					$children  = self::filter_blocks( array( $child ), $removed );
					$inner[]   = $children[0];
					$content[] = null;
				}
				$block['innerBlocks']  = $inner;
				$block['innerContent'] = $content;
			}
			$kept[] = $block;
		}
		return $kept;
	}

	/**
	 * The cost as one text: the currency symbol goes before or after each
	 * number, as the old plugin showed it. "0" becomes "Free"; other words are kept.
	 *
	 * @param string $cost     Saved cost, such as "10", "5 - 15" or "Donation".
	 * @param string $symbol   Currency symbol.
	 * @param string $position "prefix" or "suffix".
	 */
	public static function cost( string $cost, string $symbol, string $position ): string {
		$cost = trim( wp_strip_all_tags( $cost ) );
		if ( '' === $cost ) {
			return '';
		}
		if ( preg_match( '/^0+([.,]0+)?$/', $cost ) ) {
			return __( 'Free', 'datelark' );
		}
		$symbol = trim( $symbol );
		if ( '' === $symbol || ! preg_match( '/\d/', $cost ) || str_contains( $cost, $symbol ) ) {
			return sanitize_text_field( $cost );
		}
		$suffix = 'suffix' === trim( $position );
		$text   = preg_replace_callback(
			'/\d+(?:[.,]\d+)*/',
			static function ( $found ) use ( $symbol, $suffix ) {
				return $suffix ? $found[0] . ' ' . $symbol : $symbol . $found[0];
			},
			$cost
		);
		return sanitize_text_field( (string) $text );
	}

	/**
	 * A named time zone, or null when the saved one cannot be used.
	 * "UTC" is kept; offsets such as "UTC+1" are not named zones.
	 *
	 * @param string $value Saved time zone.
	 */
	public static function timezone( string $value ): ?string {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}
		return in_array( $value, timezone_identifiers_list(), true ) ? $value : null;
	}

	/**
	 * Datelark's status for the old one.
	 *
	 * @param string $value Saved status, such as "canceled".
	 */
	public static function status( string $value ): string {
		switch ( strtolower( trim( $value ) ) ) {
			case 'canceled':
			case 'cancelled':
				return 'cancelled';
			case 'postponed':
				return 'postponed';
			default:
				return 'scheduled';
		}
	}

	/**
	 * A date and time as Y-m-d H:i:s, or '' when it cannot be read.
	 *
	 * @param string $value Saved date.
	 */
	public static function datetime( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$value .= ' 00:00:00';
		}
		return Meta::sanitize_datetime( $value );
	}

	/**
	 * A date's length in seconds of wall time, or in days for all-day dates.
	 *
	 * @param string $start   Y-m-d H:i:s.
	 * @param string $end     Y-m-d H:i:s.
	 * @param bool   $all_day All-day date.
	 */
	private static function length( string $start, string $end, bool $all_day ): int {
		$utc = new \DateTimeZone( 'UTC' );
		$a   = new \DateTimeImmutable( $all_day ? substr( $start, 0, 10 ) : $start, $utc );
		$b   = new \DateTimeImmutable( $all_day ? substr( $end, 0, 10 ) : $end, $utc );
		$sec = $b->getTimestamp() - $a->getTimestamp();
		return $all_day ? intdiv( $sec, DAY_IN_SECONDS ) : $sec;
	}

	/**
	 * Whether a saved flag is on ("yes", "1", "true").
	 *
	 * @param string $value Saved value.
	 */
	private static function is_yes( string $value ): bool {
		return in_array( strtolower( trim( $value ) ), array( 'yes', '1', 'true', 'on' ), true );
	}

	/**
	 * The first saved value of a key, or ''.
	 *
	 * @param array<string, array> $meta Meta, key => values.
	 * @param string               $key  Key.
	 */
	private static function first( array $meta, string $key ): string {
		return isset( $meta[ $key ][0] ) ? (string) $meta[ $key ][0] : '';
	}

	/**
	 * One warning for the report.
	 *
	 * @param string $code    Short code, used in the CSV.
	 * @param string $message Text for the site owner.
	 * @return array{code: string, message: string}
	 */
	private static function warning( string $code, string $message ): array {
		return array(
			'code'    => $code,
			'message' => $message,
		);
	}
}
