<?php
/**
 * Links from one event page to the events before and after it, by date.
 *
 * Printed by the Event Navigation block, which the Single event pattern holds,
 * and added under the content in classic themes (see Templates).
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the "Previous event" and "Next event" links.
 */
final class EventNavigation {

	/**
	 * Name of the block.
	 */
	public const BLOCK = 'datelark/event-navigation';

	/**
	 * The whole navigation, for places without the block.
	 *
	 * @param int $event_id Event post ID.
	 * @return string HTML, escaped; '' when there is nothing to link to.
	 */
	public static function html( int $event_id ): string {
		$links = self::links_html( $event_id );
		if ( '' === $links ) {
			return '';
		}
		$attributes = '';
		foreach ( self::nav_attributes() as $name => $value ) {
			$attributes .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return '<nav' . $attributes . '>' . $links . '</nav>';
	}

	/**
	 * Attributes of the nav element: its class, and a name of its own so screen
	 * reader users can tell it from the site's menus.
	 *
	 * @return array{class: string, aria-label: string}
	 */
	public static function nav_attributes(): array {
		return array(
			'class'      => 'datelark-nav',
			'aria-label' => Blocks::unique_name( __( 'Event navigation', 'datelark' ) ),
		);
	}

	/**
	 * The one or two links.
	 *
	 * @param int $event_id Event post ID.
	 * @return string HTML, escaped; '' when there is nothing to link to.
	 */
	public static function links_html( int $event_id ): string {
		$labels = array(
			'previous' => __( 'Previous event', 'datelark' ),
			'next'     => __( 'Next event', 'datelark' ),
		);
		$links  = self::links( $event_id );
		$out    = '';
		foreach ( $labels as $side => $label ) {
			$link = $links[ $side ] ?? null;
			$text = static function ( string $key ) use ( $link ): string {
				return is_array( $link ) && is_scalar( $link[ $key ] ?? null ) ? trim( (string) $link[ $key ] ) : '';
			};
			$url  = esc_url( $text( 'url' ) );
			if ( '' === $url || '' === $text( 'title' ) ) {
				continue;
			}
			// Spaces between the parts, so the link does not read as one long word.
			$parts = array(
				'<span class="datelark-nav__label">' . esc_html( $label ) . '</span>',
				'<span class="datelark-nav__title">' . esc_html( $text( 'title' ) ) . '</span>',
			);
			if ( '' !== $text( 'date' ) ) {
				$parts[] = '<time class="datelark-nav__date" datetime="' . esc_attr( $text( 'datetime' ) ) . '">' . esc_html( $text( 'date' ) ) . '</time>';
			}
			if ( '' !== $text( 'status' ) ) {
				$parts[] = '<strong class="datelark-nav__status">' . esc_html( $text( 'status' ) ) . '</strong>';
			}
			$out .= '<a class="datelark-nav__link is-' . $side . '" href="' . $url . '">' . implode( ' ', $parts ) . '</a> ';
		}
		return trim( $out );
	}

	/**
	 * What the links say, for the date of the event being viewed.
	 *
	 * An event that is in no public list (a draft, protected by a password or
	 * hidden) has no place in the order, so its page links nowhere.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<string, mixed> "previous" and "next": link data, or null.
	 */
	private static function links( int $event_id ): array {
		if ( ! Visibility::is_public( $event_id ) || Hidden::is( $event_id ) ) {
			return array();
		}
		$date = Permalinks::occurrence_for( $event_id );
		if ( ! $date ) {
			return array();
		}
		$links = array_map( array( self::class, 'link' ), Occurrences::neighbours( $event_id, (string) $date->start_utc ) );
		/**
		 * Filters the links to the events before and after an event.
		 *
		 * @param array<string, array<string, mixed>|null> $links    "previous" and "next": event_id, title, url, date, datetime and status, as plain text, or null.
		 * @param int                                      $event_id Event post ID.
		 * @param object                                   $date     The date being viewed: start_utc, end_utc, start_local, end_local, all_day.
		 */
		$links = apply_filters( 'datelark_event_navigation', $links, $event_id, clone $date );
		return is_array( $links ) ? $links : array();
	}

	/**
	 * What one link says.
	 *
	 * @param object|null $row Row of Occurrences::neighbours().
	 * @return array{event_id: int, title: string, url: string, date: string, datetime: string, status: string}|null
	 */
	private static function link( ?object $row ): ?array {
		if ( ! $row ) {
			return null;
		}
		$event_id = (int) $row->event_id;
		$title    = Fields::plain( get_the_title( $event_id ) );
		return array(
			'event_id' => $event_id,
			'title'    => '' !== $title ? $title : __( '(no title)', 'datelark' ),
			'url'      => Permalinks::occurrence_url( $event_id, (string) $row->start_local ),
			'date'     => Blocks::format_local( (string) $row->start_local, (string) get_option( 'date_format' ) ),
			'datetime' => substr( (string) $row->start_local, 0, 10 ),
			'status'   => Details::status_label( $event_id ),
		);
	}
}
