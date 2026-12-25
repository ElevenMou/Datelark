<?php
/**
 * Markup of the Event Calendar block's day view: one day's events, all-day
 * and multi-day ones first, then by start time.
 *
 * Kept apart from render.php so it can be cached whole and tested on its
 * own, like MonthView.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the day view's body.
 */
final class DayView {

	/**
	 * Stand-in for a day's address in cached markup, followed by the day
	 * (Y-m-d); render.php swaps in the real address, which depends on the page.
	 */
	public const URL_TOKEN = 'https://datelark.invalid/day/';

	/**
	 * The stand-in address of one day.
	 *
	 * @param string $day Y-m-d.
	 */
	public static function token( string $day ): string {
		return self::URL_TOKEN . $day;
	}

	/**
	 * Replaces every day stand-in in cached markup with a real address.
	 *
	 * @param string                   $html  Markup with escaped stand-ins.
	 * @param callable(string): string $url   Day (Y-m-d) => address.
	 * @param string                   $token The stand-in, without its day.
	 */
	public static function fill_urls( string $html, callable $url, string $token = self::URL_TOKEN ): string {
		return (string) preg_replace_callback(
			'#' . preg_quote( esc_url( $token ), '#' ) . '(\d{4}-\d{2}-\d{2})#',
			static fn( array $m ): string => esc_url( $url( $m[1] ) ),
			$html
		);
	}

	/**
	 * The day's events.
	 *
	 * @param string                           $day     Y-m-d.
	 * @param array<int, array<string, mixed>> $entries Entries from Month::place() for the day.
	 * @param string                           $next    The next day with events (Y-m-d), or ''.
	 * @param bool                             $colors  Show category colors.
	 * @return string HTML, escaped.
	 */
	public static function html( string $day, array $entries, string $next, bool $colors = true ): string {
		if ( ! $entries ) {
			$out = '<div class="datelark-day"><p class="datelark-month__empty">' . esc_html__( 'No events on this day.', 'datelark' ) . '</p>';
			if ( '' !== $next ) {
				$out .= '<p class="datelark-day__next"><a href="' . esc_url( self::token( $next ) ) . '" rel="nofollow" data-wp-on--click="actions.go">'
					. esc_html(
						sprintf(
							/* translators: %s: a day such as "Friday 5 February". */
							__( 'Next day with events: %s', 'datelark' ),
							MonthView::day_label( $next )
						)
					)
					. '</a></p>';
			}
			return $out . '</div>';
		}

		$out = '<div class="datelark-day"><ul class="datelark-day__events">';
		foreach ( $entries as $entry ) {
			$out .= self::event( $entry, $colors );
		}
		return $out . '</ul></div>';
	}

	/**
	 * One event of the day, or of a list with details.
	 *
	 * @param array<string, mixed> $entry   Placed entry.
	 * @param bool                 $colors  Show category colors.
	 * @param bool                 $in_list For a list: a larger photo, the address of the venue, and first and last day.
	 */
	public static function event( array $entry, bool $colors, bool $in_list = false ): string {
		$row       = $entry['row'];
		$event_id  = (int) $row->event_id;
		$open      = ! post_password_required( $event_id );
		$cancelled = 'cancelled' === get_post_meta( $event_id, '_datelark_status', true );
		$featured  = Featured::is( $event_id );
		$thumb     = $open ? (int) get_post_thumbnail_id( $event_id ) : 0;

		$classes = array( 'datelark-day__event' );
		if ( $cancelled ) {
			$classes[] = 'is-cancelled';
		}
		if ( $featured ) {
			$classes[] = 'is-featured';
		}
		if ( $thumb ) {
			$classes[] = 'has-image';
		}
		$style = '';
		$color = $colors ? MonthView::first_color( $event_id ) : '';
		if ( '' !== $color ) {
			$classes[] = 'has-color';
			$style     = ' style="--datelark-cat:' . esc_attr( $color ) . '"';
		}

		$link  = Permalinks::occurrence_url( $event_id, $row->start_local );
		$title = wp_strip_all_tags( get_the_title( $event_id ) );
		$title = '' !== $title ? html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : __( '(no title)', 'datelark' );

		$out = '<li class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $style . '>';
		if ( $thumb ) {
			$out .= '<a class="datelark-day__image" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true">'
				. wp_get_attachment_image(
					$thumb,
					$in_list ? 'medium' : 'thumbnail',
					false,
					$in_list ? array(
						'alt'   => '',
						'sizes' => '(max-width: 700px) 90vw, 360px',
					) : array( 'alt' => '' )
				) . '</a>';
		}
		$out   .= '<div class="datelark-day__text">'
			. '<span class="datelark-day__when">' . esc_html( $in_list ? MonthView::when( $entry ) : self::when( $entry ) ) . '</span> '
			. '<span class="datelark-day__title">';
		$status = Details::status_label( $event_id );
		if ( '' !== $status ) {
			$out .= '<span class="datelark-month__flag">' . esc_html( $status ) . '</span> ';
		}
		$out .= '<a class="datelark-day__name" href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>';
		if ( $featured ) {
			$out .= ' ' . Featured::label_html();
		}
		$out .= '</span>';

		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $open && $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$venue   = html_entity_decode( wp_strip_all_tags( get_the_title( $venue_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$address = $in_list ? Fields::venue_address( $venue_id ) : '';
			$out    .= ' <span class="datelark-day__venue">' . esc_html( implode( ', ', array_filter( array( $venue, $address ), 'strlen' ) ) ) . '</span>';
		}
		// A list has the names only where a color needs explaining.
		$names = $in_list && '' === $color ? '' : self::category_names( $event_id );
		if ( '' !== $names ) {
			$out .= ' <span class="datelark-day__cats">' . esc_html( $names ) . '</span>';
		}
		if ( $open ) {
			$words   = $in_list ? 45 : 30;
			$excerpt = has_excerpt( $event_id )
				? wp_trim_words( trim( html_entity_decode( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $event_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), $words )
				: Details::opening_text( $event_id, $words );
			if ( '' !== $excerpt ) {
				$out .= '<p class="datelark-day__excerpt">' . esc_html( $excerpt ) . '</p>';
			}
		}
		return $out . '</div></li>';
	}

	/**
	 * When an event happens on this day: its times, "All day", or, for an
	 * event over several days, the day it ends.
	 *
	 * @param array<string, mixed> $entry Placed entry.
	 */
	public static function when( array $entry ): string {
		$row     = $entry['row'];
		$all_day = (bool) (int) $row->all_day;
		if ( $entry['start_day'] === $entry['end_day'] ) {
			return MonthView::when( $entry );
		}
		$last = MonthView::day_label( $entry['end_day'] );
		if ( $entry['first'] && ! $all_day ) {
			return sprintf(
				/* translators: 1: start time, 2: the last day of an event that runs over several days, such as "Friday 5 February". */
				__( '%1$s, until %2$s', 'datelark' ),
				Details::with_zone( Blocks::format_local( $row->start_local ), (int) $row->event_id ),
				$last
			);
		}
		/* translators: %s: the last day of an event that runs over several days, such as "Friday 5 February". */
		return sprintf( __( 'until %s', 'datelark' ), $last );
	}

	/**
	 * The event's category names, joined for display.
	 *
	 * @param int $event_id Event post ID.
	 */
	private static function category_names( int $event_id ): string {
		$terms = get_the_terms( $event_id, PostTypes::CATEGORY );
		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}
		$names = array_map( static fn( $term ) => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $terms );
		sort( $names, SORT_NATURAL | SORT_FLAG_CASE );
		return wp_sprintf( '%l', $names );
	}
}
