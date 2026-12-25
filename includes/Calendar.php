<?php
/**
 * "Add to calendar": Google Calendar and Outlook links and a one-date .ics
 * file, and the iCalendar pieces the subscribe feed (Feed) is built from.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds calendar links and serves single-date .ics files.
 */
final class Calendar {

	/**
	 * Query argument that turns an event address into its .ics file. Prefixed,
	 * so it never clashes with another calendar plugin left active during a move.
	 */
	public const QUERY_VAR = 'datelark_ics';

	/**
	 * Most characters of the description in an Outlook link, so the whole
	 * address stays under the 2,000 characters some browsers allow.
	 */
	public const OUTLOOK_BODY_MAX = 1000;

	/**
	 * Outlook web addresses: work and school accounts (Microsoft 365), and
	 * personal accounts (Outlook.com).
	 */
	public const OUTLOOK_HOSTS = array(
		'outlook_365' => 'https://outlook.office.com',
		'outlook_com' => 'https://outlook.live.com',
	);

	/**
	 * The STATUS in calendar files of the event statuses that are not CONFIRMED.
	 */
	public const STATUSES = array(
		'cancelled' => 'CANCELLED',
		'postponed' => 'TENTATIVE',
	);

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Before redirect_canonical (priority 10) and after the date page is resolved on `wp`.
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
	}

	/**
	 * Whether calendar links are offered for a date: a public event, a date
	 * that has not ended, and not cancelled.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	public static function offers( int $event_id, object $row ): bool {
		if ( ! is_post_publicly_viewable( $event_id ) || post_password_required( $event_id ) ) {
			return false;
		}
		if ( 'cancelled' === get_post_meta( $event_id, '_datelark_status', true ) ) {
			return false;
		}
		return $row->end_utc >= Clock::now()->format( Meta::DATETIME_FORMAT );
	}

	/**
	 * Google Calendar's "new event" address, filled in for one date.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	public static function google_url( int $event_id, object $row ): string {
		[ $start, $end ] = self::google_dates( $row );
		$args            = array(
			'action'   => 'TEMPLATE',
			'text'     => self::event_title( $event_id ),
			'dates'    => $start . '/' . $end,
			// Line breaks would be stripped from the link, so parts are joined on one line.
			'details'  => str_replace( "\n\n", ' — ', self::description( $event_id, $row ) ),
			'location' => self::location( $event_id ),
		);
		$args            = array_filter( $args, 'strlen' );
		return 'https://calendar.google.com/calendar/render?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Outlook on the web's "new event" address, filled in for one date.
	 *
	 * Microsoft does not document this address; it is the one Outlook itself
	 * opens. Timed dates go in UTC, all-day dates as plain dates with the day
	 * after the last day as the end.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @param string $account  "outlook_365" (work and school) or "outlook_com" (personal).
	 */
	public static function outlook_url( int $event_id, object $row, string $account = 'outlook_365' ): string {
		$host = self::OUTLOOK_HOSTS[ $account ] ?? self::OUTLOOK_HOSTS['outlook_365'];
		if ( (int) $row->all_day ) {
			$span  = Details::span( $row );
			$start = $span['start_day'];
			$end   = gmdate( 'Y-m-d', (int) strtotime( $span['end_day'] . ' 00:00:00 UTC +1 day' ) );
		} else {
			$start = gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $row->start_utc . ' UTC' ) );
			$end   = gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $row->end_utc . ' UTC' ) );
		}
		$args = array(
			'path'     => '/calendar/action/compose',
			'rru'      => 'addevent',
			'subject'  => self::event_title( $event_id ),
			'startdt'  => $start,
			'enddt'    => $end,
			'allday'   => (int) $row->all_day ? 'true' : 'false',
			'body'     => implode( ' — ', self::description_parts( $event_id, $row, self::OUTLOOK_BODY_MAX ) ),
			'location' => self::location( $event_id ),
		);
		$args = array_filter( $args, 'strlen' );
		return $host . '/calendar/0/deeplink/compose?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * The "Add to calendar" links of one date, in order: key => label, address
	 * and whether it downloads a file. Run through `datelark_calendar_links`.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @return array<string, array{label: string, url: string, download: bool}>
	 */
	public static function links( int $event_id, object $row ): array {
		$links = array(
			'google'      => array(
				'label'    => __( 'Google Calendar', 'datelark' ),
				'url'      => self::google_url( $event_id, $row ),
				'download' => false,
			),
			'outlook_365' => array(
				'label'    => __( 'Outlook (Microsoft 365)', 'datelark' ),
				'url'      => self::outlook_url( $event_id, $row, 'outlook_365' ),
				'download' => false,
			),
			'outlook_com' => array(
				'label'    => __( 'Outlook.com', 'datelark' ),
				'url'      => self::outlook_url( $event_id, $row, 'outlook_com' ),
				'download' => false,
			),
			'ics'         => array(
				'label'    => __( 'Download .ics', 'datelark' ),
				'url'      => self::ics_url( $event_id, $row ),
				'download' => true,
			),
		);

		/**
		 * Filters the "Add to calendar" links of one event date. Remove a key
		 * to hide that link, or return the keys in another order.
		 *
		 * @param array<string, array{label: string, url: string, download: bool}> $links    Key => link.
		 * @param int                                                              $event_id Event post ID.
		 * @param object                                                           $row      Occurrence row.
		 */
		$filtered = apply_filters( 'datelark_calendar_links', $links, $event_id, $row );
		$links    = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $link ) {
			if ( ! is_string( $key ) || ! is_array( $link ) || ! isset( $link['label'], $link['url'] ) || ! is_scalar( $link['label'] ) || ! is_scalar( $link['url'] ) ) {
				continue;
			}
			if ( '' === (string) $link['label'] || '' === (string) $link['url'] ) {
				continue;
			}
			$links[ $key ] = array(
				'label'    => (string) $link['label'],
				'url'      => (string) $link['url'],
				'download' => ! empty( $link['download'] ),
			);
		}
		return $links;
	}

	/**
	 * The address of the .ics file for one date.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	public static function ics_url( int $event_id, object $row ): string {
		return add_query_arg( self::QUERY_VAR, '1', Permalinks::occurrence_url( $event_id, $row->start_local ) );
	}

	/**
	 * On `template_redirect`: sends the .ics file of the event date being
	 * viewed, or a 404 when the event is not public.
	 */
	public static function serve(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only download.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) || ! is_singular( PostTypes::EVENT ) ) {
			return;
		}
		$event_id = (int) get_queried_object_id();
		$row      = Permalinks::occurrence_for( $event_id );
		if ( ! $row || ! is_post_publicly_viewable( $event_id ) || post_password_required( $event_id ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::file_name( $event_id, $row ) . '"' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		echo self::ics( $event_id, $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a text/calendar file, escaped for iCalendar in ics().
		exit;
	}

	/**
	 * The name of the .ics file of one date, such as yoga-2027-03-14.ics. With
	 * the time for the second and later times of a day.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	public static function file_name( int $event_id, object $row ): string {
		$slug = (string) get_post_field( 'post_name', $event_id );
		$time = Permalinks::later_time( $event_id, $row->start_local );
		return sanitize_file_name( ( '' !== $slug ? $slug : 'event' ) . '-' . substr( $row->start_local, 0, 10 ) . ( '' !== $time ? '-' . $time : '' ) . '.ics' );
	}

	/**
	 * A one-date iCalendar file (RFC 5545).
	 *
	 * Timed dates are written in UTC, which every calendar reads without time
	 * zone blocks; all-day dates are plain dates with the day after the last
	 * day as the end, as the standard asks.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	public static function ics( int $event_id, object $row ): string {
		return self::document( self::header_lines(), self::vevent( $event_id, $row ) );
	}

	/**
	 * The calendar's opening lines, before its events.
	 *
	 * @param string[] $extra More calendar properties, such as a name.
	 * @return string[]
	 */
	public static function header_lines( array $extra = array() ): array {
		return array_merge(
			array(
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Datelark//Datelark ' . DATELARK_VERSION . '//EN',
				'CALSCALE:GREGORIAN',
				'METHOD:PUBLISH',
			),
			$extra
		);
	}

	/**
	 * A whole iCalendar file from its header lines and event lines, folded
	 * and joined with CRLF.
	 *
	 * @param string[] $header Header lines.
	 * @param string[] $events Event lines.
	 */
	public static function document( array $header, array $events ): string {
		$lines   = array_merge( $header, $events );
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * One VEVENT, unfolded, for one date of an event.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @return string[]
	 */
	public static function vevent( int $event_id, object $row ): array {
		$lines = array(
			'BEGIN:VEVENT',
			'UID:' . self::uid( $event_id, $row ),
			'DTSTAMP:' . Clock::now()->format( 'Ymd\THis\Z' ),
		);

		if ( (int) $row->all_day ) {
			[ $first, $after ] = self::all_day_dates( $row );
			$lines[]           = 'DTSTART;VALUE=DATE:' . $first;
			$lines[]           = 'DTEND;VALUE=DATE:' . $after;
		} else {
			$lines[] = 'DTSTART:' . self::utc_stamp( $row->start_utc );
			// An end must be later than the start (RFC 5545, 3.8.2.2). Without
			// one, the event ends when it starts.
			if ( $row->end_utc > $row->start_utc ) {
				$lines[] = 'DTEND:' . self::utc_stamp( $row->end_utc );
			}
		}

		$lines[]     = 'SUMMARY:' . self::text( self::event_title( $event_id ) );
		$description = self::description( $event_id, $row );
		if ( '' !== $description ) {
			$lines[] = 'DESCRIPTION:' . self::text( $description );
		}
		$location = self::location( $event_id );
		if ( '' !== $location ) {
			$lines[] = 'LOCATION:' . self::text( $location );
		}
		$lines[] = 'URL:' . esc_url_raw( Permalinks::occurrence_url( $event_id, $row->start_local ) );
		$status  = Meta::sanitize_status( get_post_meta( $event_id, '_datelark_status', true ) );
		$lines[] = 'STATUS:' . ( self::STATUSES[ $status ] ?? 'CONFIRMED' );
		if ( 'scheduled' !== $status ) {
			// What the title and the status are without the words added for calendar apps, for importing this file.
			$lines[] = 'X-DATELARK-STATUS:' . $status;
			$lines[] = 'X-DATELARK-TITLE:' . self::text( self::plain_title( $event_id ) );
		}
		$lines[] = 'END:VEVENT';
		return $lines;
	}

	/**
	 * A stable identifier, so a second download updates the first instead of
	 * adding a copy. A one-date edit keeps the identifier of the series date it
	 * replaced; a one-off event keeps one identifier when its date moves. Events
	 * that continue one another (see Continuation) share the identifiers of the first,
	 * so a subscribed calendar updates the dates that changed. The second and later
	 * times of a day add their time; the first keeps the identifier of the day.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	public static function uid( int $event_id, object $row ): string {
		$host      = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$series_id = (int) get_post_meta( $event_id, Series::SERIES_ID_META, true );
		$day       = (string) get_post_meta( $event_id, Series::SERIES_DATE_META, true );
		if ( $series_id && Permalinks::is_day( $day ) ) {
			return 'datelark-' . self::uid_owner( $series_id, $day ) . '-' . str_replace( '-', '', $day ) . '@' . $host;
		}
		if ( '' !== Continuation::first_day( $event_id ) || Permalinks::is_series( $event_id ) ) {
			$day  = substr( $row->start_local, 0, 10 );
			$time = Permalinks::later_time( $event_id, $row->start_local );
			$time = '' !== $time ? 'T' . $time : '';
			return 'datelark-' . self::uid_owner( $event_id, $day ) . '-' . str_replace( '-', '', $day . $time ) . '@' . $host;
		}
		return 'datelark-' . $event_id . '@' . $host;
	}

	/**
	 * Whose ID goes into a date's identifier: the group's. A part moved to begin
	 * before the day it took over uses its own ID for those early dates, because
	 * the event before it may have dates on the same days.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $day      Day, Y-m-d.
	 */
	private static function uid_owner( int $event_id, string $day ): int {
		return $day >= Continuation::first_day( $event_id ) ? Continuation::group_of( $event_id ) : $event_id;
	}

	/**
	 * Escapes a TEXT value: backslash, semicolon, comma and line breaks.
	 *
	 * @param string $value Plain text.
	 */
	public static function text( string $value ): string {
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $value );
	}

	/**
	 * Folds a content line at 75 bytes, never inside a UTF-8 character.
	 *
	 * @param string $line Content line.
	 */
	public static function fold( string $line ): string {
		// Old data in another encoding would make the split below fail.
		$line = mb_scrub( $line, 'UTF-8' );
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		$limit = 75;
		foreach ( (array) preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( strlen( $chunk ) + strlen( (string) $char ) > $limit ) {
				$out  .= $chunk . "\r\n ";
				$chunk = '';
				$limit = 74; // The leading space counts.
			}
			$chunk .= $char;
		}
		return $out . $chunk;
	}

	/**
	 * Start and end for Google's `dates` parameter.
	 *
	 * @param object $row Occurrence row.
	 * @return array{0: string, 1: string}
	 */
	private static function google_dates( object $row ): array {
		if ( (int) $row->all_day ) {
			return self::all_day_dates( $row );
		}
		return array( self::utc_stamp( $row->start_utc ), self::utc_stamp( $row->end_utc ) );
	}

	/**
	 * First day and the day after the last day, as Ymd.
	 *
	 * @param object $row Occurrence row.
	 * @return array{0: string, 1: string}
	 */
	private static function all_day_dates( object $row ): array {
		$span  = Details::span( $row );
		$after = gmdate( 'Ymd', (int) strtotime( $span['end_day'] . ' 00:00:00 UTC +1 day' ) );
		return array( str_replace( '-', '', $span['start_day'] ), $after );
	}

	/**
	 * A stored UTC time (Y-m-d H:i:s) as an iCalendar UTC stamp.
	 *
	 * @param string $utc UTC time.
	 */
	private static function utc_stamp( string $utc ): string {
		return gmdate( 'Ymd\THis\Z', (int) strtotime( $utc . ' UTC' ) );
	}

	/**
	 * The event title as plain text.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function plain_title( int $event_id ): string {
		// Decode first, then strip: "&lt;b&gt;" must not come back as a tag.
		return wp_strip_all_tags( html_entity_decode( get_the_title( $event_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The event title for calendar apps. Many do not show the status of an
	 * event, so its label comes first: "Postponed: Summer fair".
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function event_title( int $event_id ): string {
		$title  = self::plain_title( $event_id );
		$status = Details::status_label( $event_id );
		return '' === $status ? $title : sprintf(
			/* translators: 1: event status, such as "Postponed", 2: event title. */
			_x( '%1$s: %2$s', 'event title in calendar apps', 'datelark' ),
			$status,
			$title
		);
	}

	/**
	 * Short description: the excerpt, the online link, and the event address.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	private static function description( int $event_id, object $row ): string {
		return implode( "\n\n", self::description_parts( $event_id, $row ) );
	}

	/**
	 * The parts of the short description. With a limit, the excerpt is cut
	 * so the parts joined with " — " fit; the addresses are never cut.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @param int    $max      Most characters, or 0 for no limit.
	 * @return string[]
	 */
	private static function description_parts( int $event_id, object $row, int $max = 0 ): array {
		$excerpt = has_excerpt( $event_id ) ? trim( html_entity_decode( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $event_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
		$links   = array();
		$online  = (string) get_post_meta( $event_id, '_datelark_online_url', true );
		if ( '' !== $online ) {
			$links[] = esc_url_raw( $online );
		}
		$links[] = esc_url_raw( Permalinks::occurrence_url( $event_id, $row->start_local ) );

		if ( $max > 0 && '' !== $excerpt ) {
			// Room left for the excerpt, its " — " and an ellipsis.
			$room = $max - mb_strlen( implode( ' — ', $links ) ) - 3;
			if ( mb_strlen( $excerpt ) > $room ) {
				$excerpt = $room > 0 ? rtrim( mb_substr( $excerpt, 0, max( 0, $room - 1 ) ) ) . '…' : '';
			}
		}
		return '' !== $excerpt ? array_merge( array( $excerpt ), $links ) : $links;
	}

	/**
	 * Venue name and address, or the online link for an event without a venue.
	 *
	 * @param int $event_id Event post ID.
	 */
	private static function location( int $event_id ): string {
		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$name    = html_entity_decode( wp_strip_all_tags( get_the_title( $venue_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$address = Fields::venue_address( $venue_id );
			return '' !== $address ? $name . ', ' . $address : $name;
		}
		return esc_url_raw( (string) get_post_meta( $event_id, '_datelark_online_url', true ) );
	}
}
