<?php
/**
 * The event details markup: date, time, repeat, venue, organizers, cost, links, status.
 *
 * One function prints it for the Event details block (block themes) and for
 * the content of classic themes, so the two never differ.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Renders event details.
 */
final class Details {

	/**
	 * Coming dates listed under a repeating event.
	 */
	public const NEXT_DATES = 5;

	/**
	 * Status words, for the notice shown when an event is not going ahead as planned.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			'cancelled'    => __( 'Cancelled', 'datelark' ),
			'postponed'    => __( 'Postponed', 'datelark' ),
			'moved_online' => __( 'Moved online', 'datelark' ),
			'sold_out'     => __( 'Sold out', 'datelark' ),
		);
	}

	/**
	 * The label of an event's status, such as "Sold out", or '' when it goes ahead as planned.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function status_label( int $event_id ): string {
		return self::status_labels()[ (string) get_post_meta( $event_id, '_datelark_status', true ) ] ?? '';
	}

	/**
	 * The details of an event.
	 *
	 * @param int      $event_id Event post ID.
	 * @param bool     $compact  Date, time and venue only (for lists).
	 * @param bool     $calendar Show the "Add to calendar" links (full layout only).
	 * @param string[] $hide     Parts of the venue to leave out: "directions", "map", "phone", "website".
	 * @param bool     $repeats  In the compact details, say how the event repeats. The full ones always do.
	 * @param bool     $cats     Show the event's categories (full layout only).
	 * @return string HTML, escaped.
	 */
	public static function html( int $event_id, bool $compact = false, bool $calendar = true, array $hide = array(), bool $repeats = false, bool $cats = false ): string {
		// A password-protected or hidden event keeps its details hidden too.
		if ( ! Fields::can_show( $event_id ) ) {
			return '';
		}
		$row = Permalinks::occurrence_for( $event_id );

		$items = array();
		if ( $row ) {
			$items = array_merge( $items, self::when_items( $row, $event_id ) );
		}
		if ( $row && ! $compact ) {
			$others = self::other_times_html( $event_id, $row );
			if ( '' !== $others ) {
				$items[] = array( __( 'Other times that day', 'datelark' ), $others );
			}
		}

		if ( ! $compact && Permalinks::is_series( $event_id ) ) {
			$summary = Summary::describe( Continuation::shown_rule( $event_id ), (string) get_post_meta( $event_id, '_datelark_start', true ) );
			if ( '' !== $summary ) {
				$items[] = array( __( 'Repeats', 'datelark' ), esc_html( $summary ) );
			}
			$next = self::next_dates_html( $event_id, $row );
			if ( '' !== $next ) {
				$items[] = array( __( 'Next dates', 'datelark' ), $next );
			}
		}

		$groups = $compact ? array() : self::term_links( $event_id, PostTypes::EVENT_SERIES );
		if ( $groups ) {
			$items[] = array( _x( 'Part of', 'before the names of the event series an event belongs to', 'datelark' ), implode( ', ', $groups ) );
		}

		if ( $compact && $repeats ) {
			$text = Repeats::text( $event_id, self::listed_events() );
			if ( '' !== $text ) {
				$items[] = array( __( 'Repeats', 'datelark' ), esc_html( $text ) );
			}
		}

		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$items[] = array(
				__( 'Venue', 'datelark' ),
				self::venue_html(
					$compact ? esc_html( get_the_title( $venue_id ) ) : ContactPage::name_html( $venue_id ),
					$venue_id,
					$compact,
					$compact || in_array( 'directions', $hide, true ) ? '' : Directions::url( $venue_id, $event_id ),
					$compact || in_array( 'map', $hide, true ) ? '' : VenueMap::html( $venue_id, $event_id )
				),
			);
			if ( ! $compact ) {
				$phone = in_array( 'phone', $hide, true ) ? '' : trim( (string) get_post_meta( $venue_id, '_datelark_phone', true ) );
				if ( '' !== $phone ) {
					$items[] = array( __( 'Venue phone', 'datelark' ), self::phone_html( $phone ) );
				}
				$website = in_array( 'website', $hide, true ) ? '' : (string) get_post_meta( $venue_id, '_datelark_website', true );
				if ( '' !== esc_url( $website, array( 'http', 'https' ) ) ) {
					$items[] = array( __( 'Venue website', 'datelark' ), self::link( $website ) );
				}
			}
		}

		if ( ! $compact ) {
			$organizers = array();
			foreach ( (array) get_post_meta( $event_id, '_datelark_organizer_ids', true ) as $organizer_id ) {
				$title = get_the_title( (int) $organizer_id );
				if ( (int) $organizer_id && '' !== $title && 'publish' === get_post_status( (int) $organizer_id ) ) {
					$organizers[] = ContactPage::name_html( (int) $organizer_id );
				}
			}
			if ( $organizers ) {
				$items[] = array( _n( 'Organizer', 'Organizers', count( $organizers ), 'datelark' ), implode( ', ', $organizers ) );
			}

			$categories = $cats ? self::term_links( $event_id, PostTypes::CATEGORY ) : array();
			if ( $categories ) {
				$items[] = array( _n( 'Category', 'Categories', count( $categories ), 'datelark' ), implode( ', ', $categories ) );
			}

			$cost = (string) get_post_meta( $event_id, '_datelark_cost', true );
			if ( '' !== $cost ) {
				$items[] = array( __( 'Cost', 'datelark' ), esc_html( $cost ) );
			}
			$url = (string) get_post_meta( $event_id, '_datelark_url', true );
			if ( '' !== $url ) {
				$items[] = array( __( 'Website', 'datelark' ), self::link( $url ) );
			}
			$online = (string) get_post_meta( $event_id, '_datelark_online_url', true );
			if ( '' !== $online ) {
				$items[] = array( __( 'Online', 'datelark' ), self::link( $online, __( 'Join online', 'datelark' ) ) );
			}

			if ( $calendar && $row && self::show_calendar_links( $event_id ) && Calendar::offers( $event_id, $row ) ) {
				$items[] = array( __( 'Add to calendar', 'datelark' ), self::calendar_links_html( $event_id, $row ) );
			}

			$continues = self::continues_html( $event_id );
			if ( '' !== $continues ) {
				$items[] = array( __( 'Continues', 'datelark' ), $continues );
			}
		}

		/**
		 * Filters the rows of an event's details, as printed by the Event
		 * Details block, classic event pages and datelark_event_details().
		 *
		 * Each row is a two-item list: a plain-text label (escaped when
		 * printed) and its value as HTML, which must already be escaped.
		 *
		 * @param array<int, array{0: string, 1: string}> $items    Rows, in order.
		 * @param int                                     $event_id Event post ID.
		 * @param bool                                    $compact  Date, time and venue only.
		 */
		$filtered = apply_filters( 'datelark_event_details_rows', $items, $event_id, $compact );
		$items    = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $item ) {
			if ( is_array( $item ) && isset( $item[0], $item[1] ) && is_scalar( $item[0] ) && is_scalar( $item[1] ) && '' !== (string) $item[1] ) {
				$items[] = array( (string) $item[0], (string) $item[1] );
			}
		}

		$status = (string) get_post_meta( $event_id, '_datelark_status', true );
		$labels = self::status_labels();
		$notice = '';
		if ( isset( $labels[ $status ] ) ) {
			$text   = '<strong>' . esc_html( $labels[ $status ] ) . '</strong>';
			$reason = trim( (string) get_post_meta( $event_id, '_datelark_status_reason', true ) );
			if ( '' !== $reason ) {
				$text = sprintf(
					/* translators: 1: event status, such as "Cancelled", 2: the reason the site owner typed, such as "the teacher is ill". */
					esc_html_x( '%1$s: %2$s', 'event status and reason', 'datelark' ),
					$text,
					esc_html( $reason )
				);
			}
			$notice = '<p class="datelark-details__status is-' . esc_attr( $status ) . '">' . $text . '</p>';
		}
		if ( Featured::is( $event_id ) ) {
			$notice = '<p class="datelark-details__featured">' . Featured::label_html() . '</p>' . $notice;
		}

		if ( ! $items && '' === $notice ) {
			return '';
		}

		return $notice . self::rows_html( $items );
	}

	/**
	 * The details of a venue or an organizer, for its own page.
	 *
	 * @param int      $post_id Venue or organizer post ID.
	 * @param string[] $hide    Parts of a venue to leave out: "directions", "map", "phone", "website".
	 * @return string HTML, escaped; '' when there is nothing to show, or the page is not open to the visitor.
	 */
	public static function contact_html( int $post_id, array $hide = array() ): string {
		if ( ! ContactPage::can_show( $post_id ) ) {
			return '';
		}
		$items = array();
		$phone = trim( (string) get_post_meta( $post_id, '_datelark_phone', true ) );
		if ( PostTypes::VENUE === get_post_type( $post_id ) ) {
			$address = self::venue_html(
				'',
				$post_id,
				false,
				in_array( 'directions', $hide, true ) ? '' : Directions::url( $post_id, 0 ),
				in_array( 'map', $hide, true ) ? '' : VenueMap::html( $post_id, 0 )
			);
			if ( '' !== $address ) {
				$items[] = array( '' !== Fields::venue_address( $post_id ) ? __( 'Address', 'datelark' ) : __( 'Map', 'datelark' ), $address );
			}
			$phone = in_array( 'phone', $hide, true ) ? '' : $phone;
		} else {
			// Imported or typed for the owner's own use: shown only when they say so.
			$open  = (bool) get_post_meta( $post_id, ContactPage::SHOW_META, true );
			$email = $open ? sanitize_email( (string) get_post_meta( $post_id, '_datelark_email', true ) ) : '';
			$phone = $open ? $phone : '';
			if ( '' !== $email ) {
				$items[] = array( __( 'Email', 'datelark' ), '<a href="' . esc_url( 'mailto:' . antispambot( $email ), array( 'mailto' ) ) . '">' . esc_html( antispambot( $email ) ) . '</a>' );
			}
		}
		if ( '' !== $phone ) {
			$items[] = array( __( 'Phone', 'datelark' ), self::phone_html( $phone ) );
		}
		$website = in_array( 'website', $hide, true ) ? '' : (string) get_post_meta( $post_id, '_datelark_website', true );
		if ( '' !== esc_url( $website, array( 'http', 'https' ) ) ) {
			$items[] = array( __( 'Website', 'datelark' ), self::link( $website ) );
		}
		return $items ? self::rows_html( $items ) : '';
	}

	/**
	 * Rows of details as a list.
	 *
	 * @param array<int, array{0: string, 1: string}> $items Label as plain text, and value as escaped HTML.
	 */
	private static function rows_html( array $items ): string {
		$out = '<dl class="datelark-details__list">';
		foreach ( $items as $item ) {
			$out .= '<div class="datelark-details__item"><dt>' . esc_html( $item[0] ) . '</dt><dd>' . $item[1] . '</dd></div>';
		}
		return $out . '</dl>';
	}

	/**
	 * Links to the pages of an event's categories or event series, by name.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string[] HTML, escaped.
	 */
	private static function term_links( int $event_id, string $taxonomy ): array {
		$terms = get_the_terms( $event_id, $taxonomy );
		$terms = is_array( $terms ) ? $terms : array();
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => strnatcasecmp( $a->name, $b->name ) );
		$links = array();
		foreach ( $terms as $term ) {
			$url     = get_term_link( $term );
			$links[] = is_string( $url ) ? '<a href="' . esc_url( $url ) . '" rel="tag">' . esc_html( $term->name ) . '</a>' : esc_html( $term->name );
		}
		return $links;
	}

	/**
	 * The events of the page's own list, such as /events/.
	 *
	 * @return int[]
	 */
	private static function listed_events(): array {
		global $wp_query;
		return $wp_query instanceof \WP_Query && $wp_query->is_archive() ? array_map( 'intval', wp_list_pluck( (array) $wp_query->posts, 'ID' ) ) : array();
	}

	/**
	 * From when and as which event this one goes on ("Change this and later dates").
	 *
	 * @param int $event_id Event post ID.
	 * @return string HTML, or '' when no event took over or visitors should not be led to it.
	 */
	private static function continues_html( int $event_id ): string {
		$next    = Continuation::next_part( $event_id );
		$part_id = (int) key( $next );
		if ( ! $part_id || ! Visibility::is_public( $part_id ) || Hidden::is( $part_id ) ) {
			return '';
		}
		$title = Fields::plain( get_the_title( $part_id ) );
		return sprintf(
			/* translators: 1: a date, 2: linked title of the event that takes over from that date. */
			esc_html__( 'From %1$s: %2$s', 'datelark' ),
			esc_html( Blocks::format_local( current( $next ) . ' 00:00:00', (string) get_option( 'date_format' ) ) ),
			self::link( (string) get_permalink( $part_id ), '' !== $title ? $title : __( '(no title)', 'datelark' ) )
		);
	}

	/**
	 * Date and time rows for one occurrence, in the event's own time zone.
	 *
	 * @param object $row      Occurrence row.
	 * @param int    $event_id Event post ID.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function when_items( object $row, int $event_id ): array {
		$date_format = (string) get_option( 'date_format' );
		$span        = self::span( $row );
		$all_day     = $span['all_day'];
		$start_day   = $span['start_day'];
		$end_local   = $span['end_local'];
		$end_day     = $span['end_day'];

		if ( ! $all_day && $end_day > $start_day ) {
			// Several days with times: pair each date with its time, so it does
			// not read as daily hours.
			$when = sprintf(
				/* translators: 1: first date, 2: last date of an event that runs over several days. */
				__( '%1$s to %2$s', 'datelark' ),
				self::date_and_time( $row->start_local, $date_format ),
				self::date_and_time( $row->end_local, $date_format )
			);
			$event_tz = self::event_timezone_label( $event_id );
			return array( array( __( 'Date', 'datelark' ), '' !== $event_tz ? $when . ' (' . esc_html( $event_tz ) . ')' : $when ) );
		}

		$date = self::time_tag( $row->start_local, Blocks::format_local( $row->start_local, $date_format ), $all_day );
		if ( $end_day > $start_day ) {
			$date = sprintf(
				/* translators: 1: first date, 2: last date of an event that runs over several days. */
				__( '%1$s to %2$s', 'datelark' ),
				$date,
				self::time_tag( $end_local, Blocks::format_local( $end_local, $date_format ), true )
			);
		}

		$items = array( array( __( 'Date', 'datelark' ), $date ) );
		if ( $all_day ) {
			$items[] = array( __( 'Time', 'datelark' ), esc_html__( 'All day', 'datelark' ) );
		} else {
			$time    = self::time_range( $row );
			$items[] = array( __( 'Time', 'datelark' ), esc_html( self::with_zone( $time, $event_id ) ) );
		}
		return $items;
	}

	/**
	 * The start and end time of an occurrence within one day, as text. One
	 * time only when both read the same: no end time was given.
	 *
	 * @param object $row Occurrence row.
	 */
	public static function time_range( object $row ): string {
		$start = Blocks::format_local( $row->start_local );
		$end   = Blocks::format_local( $row->end_local );
		// From midnight to the next midnight is a whole day, not one moment.
		if ( $start === $end && substr( $row->start_local, 0, 10 ) === substr( $row->end_local, 0, 10 ) ) {
			return $start;
		}
		/* translators: 1: start time, 2: end time. */
		return sprintf( __( '%1$s – %2$s', 'datelark' ), $start, $end );
	}

	/**
	 * The start of an event's description as plain text, for lists of events
	 * without an excerpt of their own.
	 *
	 * Blocks, shortcodes and `the_content` do not run: an event that holds a
	 * list of events would otherwise list itself, and themes add their
	 * "Read more" links there.
	 *
	 * @param int $event_id Event post ID.
	 * @param int $words    Most words.
	 */
	public static function opening_text( int $event_id, int $words = 30 ): string {
		$text = excerpt_remove_blocks( strip_shortcodes( (string) get_post_field( 'post_content', $event_id ) ) );
		// Lines and paragraphs written without a space between them.
		$text = (string) preg_replace( '#<(?:br|/p|/div|/li|/h[1-6]|/t[dhr])\b#i', ' $0', $text );
		$text = html_entity_decode( wp_trim_words( $text, $words, '…' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The event's time zone name when it differs from the site's, else ''.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function event_timezone_label( int $event_id ): string {
		$tz = Meta::event_timezone( $event_id );
		return wp_timezone()->getName() === $tz->getName() ? '' : str_replace( '_', ' ', $tz->getName() );
	}

	/**
	 * A time followed by the event's time zone in brackets, when that is not the site's.
	 *
	 * @param string $time     Time as text.
	 * @param int    $event_id Event post ID.
	 */
	public static function with_zone( string $time, int $event_id ): string {
		$zone = self::event_timezone_label( $event_id );
		return '' !== $zone ? $time . ' (' . $zone . ')' : $time;
	}

	/**
	 * A <time> element with both the date and the time of a local wall time.
	 *
	 * @param string $local       Local wall time.
	 * @param string $date_format Date format.
	 */
	private static function date_and_time( string $local, string $date_format ): string {
		return self::time_tag( $local, self::date_and_time_text( $local, $date_format ), false );
	}

	/**
	 * A local wall time as "date, time" text.
	 *
	 * @param string $local       Local wall time.
	 * @param string $date_format Date format.
	 */
	public static function date_and_time_text( string $local, string $date_format ): string {
		return sprintf(
			/* translators: 1: a date, 2: a time of day. */
			__( '%1$s, %2$s', 'datelark' ),
			Blocks::format_local( $local, $date_format ),
			Blocks::format_local( $local )
		);
	}

	/**
	 * The days an occurrence covers.
	 *
	 * All-day rows end at 23:59:59 of their last day; one second back also
	 * handles an end written as the next midnight. A timed event that ends at
	 * midnight still ends on the day before.
	 *
	 * @param object $row Occurrence row.
	 * @return array{all_day: bool, start_day: string, end_local: string, end_day: string}
	 */
	public static function span( object $row ): array {
		$all_day   = (bool) (int) $row->all_day;
		$end_local = $all_day ? gmdate( 'Y-m-d H:i:s', (int) strtotime( $row->end_local . ' UTC -1 second' ) ) : $row->end_local;
		$end_day   = substr( $end_local, 0, 10 );
		if ( ! $all_day && str_ends_with( $row->end_local, ' 00:00:00' ) ) {
			$end_day = substr( gmdate( 'Y-m-d H:i:s', (int) strtotime( $row->end_local . ' UTC -1 second' ) ), 0, 10 );
		}
		return array(
			'all_day'   => $all_day,
			'start_day' => substr( $row->start_local, 0, 10 ),
			'end_local' => $end_local,
			'end_day'   => $end_day,
		);
	}

	/**
	 * Whether the "Add to calendar" row is shown for an event.
	 *
	 * @param int $event_id Event post ID.
	 */
	private static function show_calendar_links( int $event_id ): bool {
		/**
		 * Filters whether event details show the "Add to calendar" links.
		 *
		 * The Event Details block also has its own setting; this filter is the
		 * way to hide them in classic themes.
		 *
		 * @param bool $show     Default true.
		 * @param int  $event_id Event post ID.
		 */
		return (bool) apply_filters( 'datelark_show_calendar_links', true, $event_id );
	}

	/**
	 * The "Add to calendar" links for one date: Google Calendar, Outlook and
	 * the .ics file, as `datelark_calendar_links` leaves them.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 */
	private static function calendar_links_html( int $event_id, object $row ): string {
		$links = array();
		foreach ( Calendar::links( $event_id, $row ) as $link ) {
			if ( $link['download'] ) {
				$links[] = '<a href="' . esc_url( $link['url'] ) . '" rel="nofollow" download>' . esc_html( $link['label'] ) . '</a>';
				continue;
			}
			$links[] = '<a href="' . esc_url( $link['url'] ) . '" rel="nofollow noopener" target="_blank">' . esc_html( $link['label'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'datelark' ) . '</span></a>';
		}
		return $links ? '<span class="datelark-details__calendar">' . implode( ' <span aria-hidden="true">·</span> ', $links ) . '</span>' : '';
	}

	/**
	 * A <time> element for a local wall time.
	 *
	 * @param string $local   Local time, Y-m-d H:i:s.
	 * @param string $label   Shown text.
	 * @param bool   $all_day Date only.
	 */
	private static function time_tag( string $local, string $label, bool $all_day ): string {
		$machine = $all_day ? substr( $local, 0, 10 ) : str_replace( ' ', 'T', substr( $local, 0, 16 ) );
		return '<time datetime="' . esc_attr( $machine ) . '">' . esc_html( $label ) . '</time>';
	}

	/**
	 * Links to the event's other times on the day of a date.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $shown    The occurrence shown.
	 * @return string List, or '' when the event starts once that day.
	 */
	private static function other_times_html( int $event_id, object $shown ): string {
		$starts = Occurrences::shared_days( $event_id )[ substr( $shown->start_local, 0, 10 ) ] ?? array();
		return self::date_links( $event_id, array_diff( $starts, array( $shown->start_local ) ), static fn( string $start ): string => Blocks::format_local( $start ) );
	}

	/**
	 * Links to the coming dates of a series, without the one being shown.
	 *
	 * @param int         $event_id Event post ID.
	 * @param object|null $shown    Occurrence on the page.
	 */
	private static function next_dates_html( int $event_id, ?object $shown ): string {
		global $wpdb;
		// The date shown, with the other times of its day: those are listed above.
		$day  = $shown ? substr( $shown->start_local, 0, 10 ) : '';
		$skip = '' !== $day ? Occurrences::shared_days( $event_id )[ $day ] ?? array( $shown->start_local ) : array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed query per event page; the table name is ours.
		$starts = $wpdb->get_col( $wpdb->prepare( 'SELECT start_local FROM %i WHERE event_id = %d AND end_utc >= %s ORDER BY start_utc ASC LIMIT %d', Installer::occurrences_table(), $event_id, Clock::now()->format( Meta::DATETIME_FORMAT ), self::NEXT_DATES + count( $skip ) ) );
		$starts = array_slice( array_diff( $starts, $skip ), 0, self::NEXT_DATES );
		return self::date_links( $event_id, $starts, static fn( string $start ): string => Permalinks::date_label( $event_id, $start ) );
	}

	/**
	 * A list of links to dates of an event.
	 *
	 * @param int                      $event_id Event post ID.
	 * @param string[]                 $starts   Local starts.
	 * @param callable(string): string $label    Text of the link to a start.
	 * @return string HTML, or '' without dates.
	 */
	private static function date_links( int $event_id, array $starts, callable $label ): string {
		$links = '';
		foreach ( $starts as $start ) {
			$links .= '<li><a href="' . esc_url( Permalinks::occurrence_url( $event_id, $start ) ) . '">' . esc_html( $label( $start ) ) . '</a></li>';
		}
		return '' !== $links ? '<ul class="datelark-details__dates">' . $links . '</ul>' : '';
	}

	/**
	 * Venue name, with its address, a directions link and a map unless compact.
	 *
	 * @param string $name       Name as escaped HTML; '' on the venue's own page, which has it as its title.
	 * @param int    $venue_id   Venue post ID.
	 * @param bool   $compact    Name only.
	 * @param string $directions Address of the directions link; '' for none.
	 * @param string $map        Map markup from VenueMap::html(); '' for none.
	 */
	private static function venue_html( string $name, int $venue_id, bool $compact, string $directions, string $map ): string {
		if ( $compact ) {
			return $name;
		}
		$lines = array( $name );
		$parts = array();
		foreach ( array( '_datelark_address', '_datelark_city', '_datelark_region', '_datelark_postcode', '_datelark_country' ) as $key ) {
			$value = trim( (string) get_post_meta( $venue_id, $key, true ) );
			if ( '' !== $value ) {
				$parts[] = esc_html( $value );
			}
		}
		if ( $parts ) {
			$lines[] = '<span class="datelark-details__address">' . implode( ', ', $parts ) . '</span>';
		}
		if ( '' !== $directions ) {
			$name = Calendar::plain_title( $venue_id );
			$name = '' !== $name ? $name : Fields::venue_address( $venue_id );
			if ( '' === $name ) {
				$position = VenueMap::position( $venue_id );
				$name     = $position ? VenueMap::text( $position ) : '';
			}
			/* translators: Accessibility text, read after "Get directions". %s: venue name. */
			$hidden  = sprintf( __( 'to %s (opens in a new tab)', 'datelark' ), $name );
			$lines[] = '<a class="datelark-details__directions" href="' . esc_url( $directions ) . '" rel="nofollow noopener" target="_blank">' . esc_html__( 'Get directions', 'datelark' )
				. '<span class="screen-reader-text"> ' . esc_html( $hidden ) . '</span></a>';
		}
		$lines[] = $map;
		return implode( '<br />', array_filter( $lines, 'strlen' ) );
	}

	/**
	 * A phone number as typed, linked when it is one number a phone can call.
	 *
	 * @param string $phone Phone number.
	 */
	private static function phone_html( string $phone ): string {
		$number = self::phone_number( $phone );
		// Numbers read left to right in every language.
		return '' === $number
			? esc_html( $phone )
			: '<a href="' . esc_url( 'tel:' . $number, array( 'tel' ) ) . '" dir="ltr">' . esc_html( $phone ) . '</a>';
	}

	/**
	 * The number to call, or '' when the text is not one clear number: words,
	 * or two numbers, would dial something wrong.
	 *
	 * @param string $phone Phone number as typed.
	 */
	private static function phone_number( string $phone ): string {
		// Arabic and Persian digits.
		$phone = strtr( $phone, array_combine( (array) preg_split( '//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
		$ext   = '';
		if ( preg_match( '/^(.*\d.*?)[\s,;]*(?:ext\.?|x)\s*(\d{1,7})$/iu', $phone, $match ) ) {
			$phone = $match[1];
			$ext   = ';ext=' . $match[2];
		}
		if ( ! preg_match( '#^\+?[\d\s().\-‐‑–/]+$#u', $phone ) || preg_match( '#\s/|/\s#', $phone ) ) {
			return '';
		}
		// "030/1234567" is one number, "555-1234/555-5678" is two.
		$halves = explode( '/', $phone );
		if ( 2 === count( $halves ) && strlen( (string) preg_replace( '/\D/', '', $halves[0] ) ) > 6 ) {
			return '';
		}
		$plus = '+' === $phone[0];
		if ( $plus ) {
			// "+44 (0)20…": the 0 is only for calls inside the country.
			$phone = str_replace( '(0)', '', $phone );
		}
		$digits = (string) preg_replace( '/\D/', '', $phone );
		return strlen( $digits ) >= 3 && strlen( $digits ) <= 15 ? ( $plus ? '+' : '' ) . $digits . $ext : '';
	}

	/**
	 * An external link that shows its own address unless a label is given.
	 *
	 * @param string $url   Address.
	 * @param string $label Link text.
	 */
	private static function link( string $url, string $label = '' ): string {
		$shown = '' !== $label ? $label : (string) preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $url ) );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $shown ) . '</a>';
	}
}
