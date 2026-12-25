<?php
/**
 * Markup of the month calendar's grid and list.
 *
 * Kept apart from render.php so the inner markup can be cached whole and
 * tested on its own; the header and wrapper are added fresh on each render.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the grid and list markup of one month.
 */
final class MonthView {

	/**
	 * Term meta holding a category's color, a #rrggbb value.
	 */
	public const COLOR_META = '_datelark_color';

	/**
	 * Stand-in for the list address in cached markup; render.php swaps in
	 * the real one, which depends on the page's address.
	 */
	public const LIST_URL_TOKEN = 'https://datelark.invalid/list';

	/**
	 * Stand-in for the address of the list of next events from a day on,
	 * followed by the day (Y-m-d).
	 */
	public const FROM_URL_TOKEN = 'https://datelark.invalid/from/';

	/**
	 * Everything both layouts need.
	 *
	 * @var array{month: \DateTimeImmutable, start: \DateTimeImmutable, end: \DateTimeImmutable, days: array<string, array<int, array<string, mixed>>>, today: string, max: int, colors: bool, list_url: string, id: string, title: string}
	 */
	private array $c;

	/**
	 * Category color per event ID, memoized.
	 *
	 * @var array<int, string>
	 */
	private array $color_memo = array();

	/**
	 * Sets up the view. An optional `empty` key holds what to say, as escaped
	 * HTML, when the month has no events. With an optional `list_from` key,
	 * "+2 more" opens the list of next events on its day. With an optional
	 * `details` key, the list shows photos, texts and addresses.
	 *
	 * @param array{month: \DateTimeImmutable, start: \DateTimeImmutable, end: \DateTimeImmutable, days: array<string, array<int, array<string, mixed>>>, today: string, max: int, colors: bool, list_url: string, id: string, title: string} $c View data.
	 */
	public function __construct( array $c ) {
		$this->c = $c;
	}

	/**
	 * Loads the posts, meta, venues and categories of the month's rows in a
	 * few queries instead of a few per event.
	 *
	 * @param array<int, object> $rows Occurrence rows.
	 */
	public static function prime( array $rows ): void {
		Blocks::prime_list_caches( $rows, false );
		$ids = array_values( array_unique( array_map( static fn( $row ) => (int) $row->event_id, $rows ) ) );
		if ( $ids ) {
			update_object_term_cache( $ids, PostTypes::EVENT );
		}
	}

	/**
	 * A category's color, or '' when it has none or it is not a valid hex color.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function term_color( int $term_id ): string {
		$color = sanitize_hex_color( (string) get_term_meta( $term_id, self::COLOR_META, true ) );
		return is_string( $color ) ? strtolower( $color ) : '';
	}

	/**
	 * The color of an event: that of its first colored category by name.
	 *
	 * @param int $event_id Event post ID.
	 */
	public function event_color( int $event_id ): string {
		if ( ! $this->c['colors'] ) {
			return '';
		}
		if ( ! isset( $this->color_memo[ $event_id ] ) ) {
			$this->color_memo[ $event_id ] = self::first_color( $event_id );
		}
		return $this->color_memo[ $event_id ];
	}

	/**
	 * The color of an event's first colored category by name, or ''.
	 *
	 * @param int $event_id Event post ID.
	 */
	public static function first_color( int $event_id ): string {
		$terms = get_the_terms( $event_id, PostTypes::CATEGORY );
		if ( is_array( $terms ) ) {
			usort( $terms, static fn( $a, $b ) => strcasecmp( $a->name, $b->name ) );
			foreach ( $terms as $term ) {
				$color = self::term_color( (int) $term->term_id );
				if ( '' !== $color ) {
					return $color;
				}
			}
		}
		return '';
	}

	/**
	 * The month as a table, one row per week.
	 */
	public function grid(): string {
		$start = $this->c['start'];
		$month = $this->c['month']->format( 'm' );
		$out   = '';

		if ( ! $this->has_events_in_month() ) {
			$out .= '<p class="datelark-month__empty datelark-month__grid-note">' . $this->empty_html() . '</p>';
		}

		$out .= '<table class="datelark-month__grid"><caption class="datelark-sr">' . esc_html( $this->c['title'] ) . '</caption><thead><tr>';
		for ( $i = 0; $i < 7; $i++ ) {
			$day  = $start->modify( "+{$i} days" )->format( 'Y-m-d' ) . ' 00:00:00';
			$out .= '<th scope="col"><span aria-hidden="true">' . esc_html( Blocks::format_local( $day, 'D' ) ) . '</span><span class="datelark-sr">' . esc_html( Blocks::format_local( $day, 'l' ) ) . '</span></th>';
		}
		$out .= '</tr></thead><tbody>';

		$day   = $start->format( 'Y-m-d' );
		$after = $this->c['end']->format( 'Y-m-d' );
		$col   = 0;
		while ( $day < $after ) {
			if ( 0 === $col ) {
				$out .= '<tr>';
			}
			$out .= $this->cell( $day, substr( $day, 5, 2 ) !== $month );
			++$col;
			if ( 7 === $col ) {
				$out .= '</tr>';
				$col  = 0;
			}
			$day = Month::next_day( $day );
		}
		return $out . '</tbody></table>';
	}

	/**
	 * One day of the grid.
	 *
	 * @param string $day   Y-m-d.
	 * @param bool   $other Whether the day belongs to the month before or after.
	 */
	private function cell( string $day, bool $other ): string {
		$classes = array( 'datelark-month__day' );
		if ( $other ) {
			$classes[] = 'is-other-month';
		}
		$current = '';
		if ( $day === $this->c['today'] ) {
			$classes[] = 'is-today';
			$current   = ' aria-current="date"';
		}
		$entries = $this->c['days'][ $day ] ?? array();
		if ( $entries ) {
			$classes[] = 'has-events';
		}

		$number = esc_html( (string) (int) substr( $day, 8, 2 ) );
		if ( $entries || ! empty( $this->c['day_links'] ) ) {
			// The day number opens the day view, or the day in the list where that
			// view is off (render.php decides); on a phone it shows the day's
			// events below the grid. Its name says how busy the day is.
			$label = $entries
				? sprintf(
					/* translators: 1: a day such as "Tuesday 2 February", 2: number of events. */
					_n( '%1$s, %2$d event', '%1$s, %2$d events', count( $entries ), 'datelark' ),
					self::day_label( $day ),
					count( $entries )
				)
				: sprintf(
					/* translators: %s: a day such as "Tuesday 2 February". */
					__( '%s, no events', 'datelark' ),
					self::day_label( $day )
				);
			$date = '<a class="datelark-month__date" href="' . esc_url( DayView::token( $day ) ) . '" rel="nofollow" aria-label="' . esc_attr( $label ) . '" data-wp-on--click="actions.pick">'
				. '<span aria-hidden="true">' . $number . '</span></a>';
		} else {
			$date = '<span class="datelark-month__date"><span aria-hidden="true">' . $number . '</span>'
				. '<span class="datelark-sr">' . esc_html( self::day_label( $day ) ) . '</span></span>';
		}
		$out = '<td class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $current . self::day_directives( $day ) . '>' . $date;

		if ( $entries ) {
			$shown = array_slice( $entries, 0, $this->c['max'] );
			$out  .= '<ul class="datelark-month__events">';
			foreach ( $shown as $entry ) {
				$out .= $this->grid_event( $entry );
			}
			$out .= '</ul>';

			$hidden = count( $entries ) - count( $shown );
			if ( $hidden > 0 ) {
				$label = sprintf(
					/* translators: 1: number of events not shown, 2: a day such as "Tuesday 2 February". */
					_n( '%1$d more event on %2$s', '%1$d more events on %2$s', $hidden, 'datelark' ),
					$hidden,
					self::day_label( $day )
				);
				/* translators: %d: number of events not shown. */
				$more = sprintf( __( '+%d more', 'datelark' ), $hidden );
				$list = empty( $this->c['list_from'] ) ? $this->c['list_url'] : self::FROM_URL_TOKEN . $day;
				$out .= '<a class="datelark-month__more" href="' . esc_url( $list . '#' . self::day_anchor( $this->c['id'], $day ) ) . '" rel="nofollow" aria-label="' . esc_attr( $label ) . '" data-wp-on--click="actions.go">'
					. esc_html( $more ) . '</a>';
			}
		}
		return $out . '</td>';
	}

	/**
	 * One event in a grid day.
	 *
	 * @param array<string, mixed> $entry Placed entry.
	 */
	private function grid_event( array $entry ): string {
		$row      = $entry['row'];
		$event_id = (int) $row->event_id;
		$classes  = array( 'datelark-month__event' );
		if ( $entry['long'] ) {
			$classes[] = 'is-long';
		}
		if ( ! $entry['first'] ) {
			$classes[] = 'is-continued';
		}
		if ( self::is_cancelled( $event_id ) ) {
			$classes[] = 'is-cancelled';
		}
		$featured = Featured::is( $event_id );
		if ( $featured ) {
			$classes[] = 'is-featured';
		}
		$color = $this->event_color( $event_id );
		$style = '';
		if ( '' !== $color ) {
			$classes[] = 'has-color';
			$style     = ' style="--datelark-cat:' . esc_attr( $color ) . '"';
		}

		$inner = '';
		if ( $entry['first'] && ! (int) $row->all_day ) {
			$inner .= '<time class="datelark-month__time" datetime="' . esc_attr( str_replace( ' ', 'T', $row->start_local ) ) . '">' . esc_html( Details::with_zone( Blocks::format_local( $row->start_local ), $event_id ) ) . '</time> ';
		}
		$status = Details::status_label( $event_id );
		if ( '' !== $status ) {
			$inner .= '<span class="datelark-month__flag">' . esc_html( $status ) . '</span> ';
		}
		if ( $featured ) {
			$inner .= Featured::label_html( true ) . ' ';
		}
		$inner .= '<span class="datelark-month__name">' . esc_html( $this->title( $event_id ) ) . '</span>';
		if ( $entry['long'] ) {
			// On the first day the time above already names the time zone.
			$inner .= '<span class="datelark-sr">, ' . esc_html( self::when( $entry, ! $entry['first'] ) ) . '</span>';
		}

		return '<li class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $style . '><a href="' . esc_url( Permalinks::occurrence_url( $event_id, $row->start_local ) ) . '">' . $inner . '</a></li>';
	}

	/**
	 * The month view: the grid, and the list that shows one day of it below the
	 * grid on narrow screens. The key makes a new month, or a new search, start
	 * on its own day instead of keeping the day chosen before.
	 *
	 * @param string $term What the visitor searched for, or ''.
	 */
	public function month( string $term = '' ): string {
		$context = array(
			'picked' => $this->opening_day(),
			'note'   => '',
		);
		return '<div data-wp-key="' . esc_attr( $this->c['month']->format( 'Y-m' ) . ' ' . $term ) . '" ' . wp_interactivity_data_wp_context( $context ) . '>'
			. $this->grid() . $this->agenda( true ) . '</div>';
	}

	/**
	 * The day whose events a phone shows first: today or the next day of the
	 * month with events, else the month's first day with events, else ''.
	 */
	private function opening_day(): string {
		$month = $this->c['month']->format( 'Y-m' );
		$days  = array_filter( array_keys( $this->c['days'] ), static fn( $day ) => str_starts_with( (string) $day, $month ) );
		$ahead = array_filter( $days, fn( $day ) => $day >= $this->c['today'] );
		return (string) ( $ahead ? reset( $ahead ) : reset( $days ) );
	}

	/**
	 * What ties a grid cell and its day in the list to the chosen day.
	 *
	 * @param string $day Y-m-d.
	 */
	private static function day_directives( string $day ): string {
		return ' ' . wp_interactivity_data_wp_context( array( 'day' => $day ) ) . ' data-wp-class--is-picked="state.isPicked"';
	}

	/**
	 * Whether the element being rendered belongs to the chosen day. The server's
	 * side of `state.isPicked` in view.js: without it WordPress would drop the mark.
	 */
	public static function is_picked(): bool {
		$context = wp_interactivity_get_context();
		return isset( $context['day'], $context['picked'] ) && $context['day'] === $context['picked'];
	}

	/**
	 * The month as an agenda: a heading for each day with events.
	 *
	 * @param bool $below_grid Whether it goes below the grid: then every day of the grid is in it.
	 */
	public function agenda( bool $below_grid = false ): string {
		$first = $this->c['month']->format( 'Y-m-d' );
		$after = $this->c['month']->modify( 'first day of next month' )->format( 'Y-m-d' );
		$out   = '';
		foreach ( $this->c['days'] as $day => $entries ) {
			if ( ! $below_grid && ( $day < $first || $day >= $after ) ) {
				continue;
			}
			$out .= $this->list_day( $day, $entries, self::day_label( $day ), $below_grid ? self::day_directives( $day ) : '' );
		}

		if ( $below_grid ) {
			// The note names a chosen day that has no events.
			return '<div class="datelark-month__list"><p class="datelark-month__list-date" tabindex="-1" hidden data-wp-bind--hidden="!context.note" data-wp-text="context.note"></p>'
				. ( '' === $out ? '' : '<ul class="datelark-month__list-days">' . $out . '</ul>' ) . '</div>';
		}
		if ( '' === $out ) {
			return '<div class="datelark-month__list"><p class="datelark-month__empty">' . $this->empty_html() . '</p></div>';
		}
		return '<div class="' . $this->list_class() . '"><ul class="datelark-month__list-days">' . $out . '</ul></div>';
	}

	/**
	 * The next events, whatever their month: a heading for each day with
	 * events, with its year when it is not the current one. With details, the
	 * days are in a list for each month, under its heading.
	 *
	 * @return string HTML, escaped.
	 */
	public function upcoming(): string {
		$out   = '';
		$month = '';
		foreach ( $this->c['days'] as $day => $entries ) {
			$day = (string) $day;
			if ( ! empty( $this->c['details'] ) && substr( $day, 0, 7 ) !== $month ) {
				$out  .= ( '' === $month ? '' : '</ul>' )
					. '<h3 class="datelark-month__list-month">' . esc_html( Blocks::format_local( $day . ' 00:00:00', _x( 'F Y', 'calendar month heading', 'datelark' ) ) ) . '</h3>'
					. '<ul class="datelark-month__list-days">';
				$month = substr( $day, 0, 7 );
			}
			$out .= $this->list_day( $day, $entries, self::day_with_year( $day, $this->c['today'] ), '', '' === $month ? 'h3' : 'h4' );
		}
		if ( '' !== $month ) {
			return '<div class="' . $this->list_class() . '">' . $out . '</ul></div>';
		}
		return '<div class="' . $this->list_class() . '">'
			. ( '' === $out ? '<p class="datelark-month__empty">' . $this->empty_html() . '</p>' : '<ul class="datelark-month__list-days">' . $out . '</ul>' )
			. '</div>';
	}

	/**
	 * Class names of the list, with or without photos and texts.
	 */
	private function list_class(): string {
		return 'datelark-month__list' . ( empty( $this->c['details'] ) ? '' : ' has-details' );
	}

	/**
	 * One day of the agenda: its heading and events.
	 *
	 * @param string                           $day        Y-m-d.
	 * @param array<int, array<string, mixed>> $entries    Placed entries.
	 * @param string                           $heading    Heading, plain text.
	 * @param string                           $directives Attributes for the list item, escaped.
	 * @param string                           $tag        Heading element.
	 */
	private function list_day( string $day, array $entries, string $heading, string $directives = '', string $tag = 'h3' ): string {
		$current = $day === $this->c['today'] ? ' aria-current="date"' : '';
		$anchor  = ' id="' . esc_attr( self::day_anchor( $this->c['id'], $day ) ) . '" tabindex="-1">';
		$date    = empty( $this->c['details'] )
			? '<' . $tag . ' class="datelark-month__list-date"' . $anchor . esc_html( $heading )
			: '<' . $tag . ' class="datelark-summary__date"' . $anchor . SummaryView::date_html( $day, $heading );
		$out     = '<li class="datelark-month__list-day"' . $current . $directives . '>' . $date . '</' . $tag . '><ul class="datelark-month__list-events">';
		foreach ( $entries as $entry ) {
			$out .= empty( $this->c['details'] ) ? $this->list_event( $entry ) : DayView::event( $entry, $this->c['colors'], true );
		}
		return $out . '</ul></li>';
	}

	/**
	 * One event in the agenda.
	 *
	 * @param array<string, mixed> $entry Placed entry.
	 */
	private function list_event( array $entry ): string {
		$row      = $entry['row'];
		$event_id = (int) $row->event_id;
		$classes  = array( 'datelark-month__item' );
		$color    = $this->event_color( $event_id );
		$style    = '';
		if ( '' !== $color ) {
			$classes[] = 'has-color';
			$style     = ' style="--datelark-cat:' . esc_attr( $color ) . '"';
		}
		if ( self::is_cancelled( $event_id ) ) {
			$classes[] = 'is-cancelled';
		}
		$featured = Featured::is( $event_id );
		if ( $featured ) {
			$classes[] = 'is-featured';
		}

		$out    = '<li class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $style . '>'
			. '<span class="datelark-month__when">' . esc_html( self::when( $entry ) ) . '</span> ';
		$status = Details::status_label( $event_id );
		if ( '' !== $status ) {
			$out .= '<span class="datelark-month__flag">' . esc_html( $status ) . '</span> ';
		}
		$out .= '<a class="datelark-month__name" href="' . esc_url( Permalinks::occurrence_url( $event_id, $row->start_local ) ) . '">' . esc_html( $this->title( $event_id ) ) . '</a>';
		if ( $featured ) {
			$out .= ' ' . Featured::label_html();
		}

		$open     = ! post_password_required( $event_id );
		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $open && $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$out .= ' <span class="datelark-month__venue">' . esc_html( get_the_title( $venue_id ) ) . '</span>';
		}
		$names = $this->category_names( $event_id );
		if ( '' !== $names ) {
			$out .= ' <span class="datelark-month__cats">' . esc_html( $names ) . '</span>';
		}
		return $out . '</li>';
	}

	/**
	 * When an event happens, as text: a time range, "All day", or the first
	 * and last day of a multi-day event. Times in another time zone than the
	 * site's are followed by its name.
	 *
	 * @param array<string, mixed> $entry Placed entry.
	 * @param bool                 $zone  Whether to name the time zone.
	 */
	public static function when( array $entry, bool $zone = true ): string {
		$row     = $entry['row'];
		$all_day = (bool) (int) $row->all_day;
		if ( Blocks::month_first() ) {
			/* translators: Date format for the first and last day of a multi-day event, on sites that write the month first, see https://www.php.net/manual/datetime.format.php */
			$date = _x( 'F j', 'multi-day event day, month first', 'datelark' );
		} else {
			/* translators: Date format for the first and last day of a multi-day event, see https://www.php.net/manual/datetime.format.php */
			$date = _x( 'j F', 'multi-day event day', 'datelark' );
		}

		if ( $entry['start_day'] === $entry['end_day'] ) {
			if ( $all_day ) {
				return __( 'All day', 'datelark' );
			}
			$time = Details::time_range( $row );
			return $zone ? Details::with_zone( $time, (int) $row->event_id ) : $time;
		}

		if ( $all_day ) {
			return sprintf(
				/* translators: 1: first date, 2: last date of an event that runs over several days. */
				__( '%1$s to %2$s', 'datelark' ),
				Blocks::format_local( $entry['start_day'] . ' 00:00:00', $date ),
				Blocks::format_local( $entry['end_day'] . ' 00:00:00', $date )
			);
		}
		$time = sprintf(
			/* translators: 1: first date, 2: last date of an event that runs over several days. */
			__( '%1$s to %2$s', 'datelark' ),
			Blocks::format_local( $row->start_local, $date ) . ' ' . Blocks::format_local( $row->start_local ),
			Blocks::format_local( $row->end_local, $date ) . ' ' . Blocks::format_local( $row->end_local )
		);
		return $zone ? Details::with_zone( $time, (int) $row->event_id ) : $time;
	}

	/**
	 * A day written out, such as "Tuesday 2 February" in the site's language,
	 * or "Tuesday, February 2" on a site that writes the month first.
	 *
	 * @param string $day Y-m-d.
	 */
	public static function day_label( string $day ): string {
		if ( Blocks::month_first() ) {
			/* translators: Date format for a calendar day with its week day, on sites that write the month first, see https://www.php.net/manual/datetime.format.php */
			$format = _x( 'l, F j', 'calendar day, month first', 'datelark' );
		} else {
			/* translators: Date format for a calendar day with its week day, see https://www.php.net/manual/datetime.format.php */
			$format = _x( 'l j F', 'calendar day', 'datelark' );
		}
		return Blocks::format_local( $day . ' 00:00:00', $format );
	}

	/**
	 * A day with its year, the heading of the day view.
	 *
	 * @param string $day Y-m-d.
	 */
	public static function day_heading( string $day ): string {
		if ( Blocks::month_first() ) {
			/* translators: Date format for the day view heading, on sites that write the month first, see https://www.php.net/manual/datetime.format.php */
			$format = _x( 'l, F j, Y', 'calendar day heading, month first', 'datelark' );
		} else {
			/* translators: Date format for the day view heading, see https://www.php.net/manual/datetime.format.php */
			$format = _x( 'l j F Y', 'calendar day heading', 'datelark' );
		}
		return Blocks::format_local( $day . ' 00:00:00', $format );
	}

	/**
	 * A day written out, with its year unless that is the current one.
	 *
	 * @param string $day   Y-m-d.
	 * @param string $today Today, Y-m-d.
	 */
	public static function day_with_year( string $day, string $today ): string {
		return substr( $day, 0, 4 ) === substr( $today, 0, 4 ) ? self::day_label( $day ) : self::day_heading( $day );
	}

	/**
	 * The ID of a day's heading in the list, the target of "+2 more".
	 *
	 * @param string $id  Calendar ID, or ''.
	 * @param string $day Y-m-d.
	 */
	public static function day_anchor( string $id, string $day ): string {
		return 'datelark-' . ( '' !== $id ? $id . '-' : '' ) . $day;
	}

	/**
	 * Whether any event falls inside the month itself.
	 */
	private function has_events_in_month(): bool {
		$prefix = $this->c['month']->format( 'Y-m' );
		foreach ( array_keys( $this->c['days'] ) as $day ) {
			if ( str_starts_with( (string) $day, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * "No events in February 2027.", or the `empty` text the view was given.
	 *
	 * @return string HTML, escaped.
	 */
	private function empty_html(): string {
		if ( '' !== ( $this->c['empty'] ?? '' ) ) {
			return $this->c['empty'];
		}
		/* translators: %s: a month and year, such as "February 2027". */
		return esc_html( sprintf( __( 'No events in %s.', 'datelark' ), $this->c['title'] ) );
	}

	/**
	 * Whether an event is marked cancelled: the only status whose title is crossed out.
	 *
	 * @param int $event_id Event post ID.
	 */
	private static function is_cancelled( int $event_id ): bool {
		return 'cancelled' === get_post_meta( $event_id, '_datelark_status', true );
	}

	/**
	 * The event title as plain text; a protected event still shows its title.
	 *
	 * @param int $event_id Event post ID.
	 */
	private function title( int $event_id ): string {
		$title = wp_strip_all_tags( get_the_title( $event_id ) );
		return '' !== $title ? html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : __( '(no title)', 'datelark' );
	}

	/**
	 * The event's category names, joined for display.
	 *
	 * @param int $event_id Event post ID.
	 */
	private function category_names( int $event_id ): string {
		$terms = get_the_terms( $event_id, PostTypes::CATEGORY );
		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}
		$names = array_map( static fn( $term ) => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $terms );
		sort( $names, SORT_NATURAL | SORT_FLAG_CASE );
		return wp_sprintf( '%l', $names );
	}
}
