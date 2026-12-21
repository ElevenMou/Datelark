<?php
/**
 * The All Events screen in wp-admin: columns, sorting and the
 * Upcoming, Past and Recurring tabs.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Adds event columns, sorting and tabs to the events list.
 *
 * Dates come from the occurrences table, which holds UTC times with an index,
 * so a weekly series counts as upcoming until its last date.
 */
final class AdminList {

	/**
	 * Query var for the tabs.
	 */
	public const VIEW_VAR = 'datelark_when';

	/**
	 * Orderby value for the event date.
	 */
	public const ORDER_DATE = 'datelark_date';

	/**
	 * Orderby value for the venue name.
	 */
	public const ORDER_VENUE = 'datelark_venue';

	/**
	 * Registers the hooks.
	 */
	public static function hooks(): void {
		add_filter( 'manage_' . PostTypes::EVENT . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . PostTypes::EVENT . '_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_filter( 'manage_edit-' . PostTypes::EVENT . '_sortable_columns', array( self::class, 'sortable_columns' ) );
		add_filter( 'views_edit-' . PostTypes::EVENT, array( self::class, 'views' ) );
		add_action( 'pre_get_posts', array( self::class, 'read_request' ) );
		add_filter( 'posts_clauses', array( self::class, 'posts_clauses' ), 10, 2 );
	}

	/**
	 * Tab keys and their labels.
	 *
	 * @return array<string, string>
	 */
	public static function view_labels(): array {
		return array(
			'upcoming'  => __( 'Upcoming', 'datelark' ),
			'past'      => __( 'Past', 'datelark' ),
			'recurring' => __( 'Recurring', 'datelark' ),
			'featured'  => __( 'Featured', 'datelark' ),
		);
	}

	/**
	 * Status values and their labels.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			'scheduled'    => __( 'Scheduled', 'datelark' ),
			'cancelled'    => __( 'Cancelled', 'datelark' ),
			'postponed'    => __( 'Postponed', 'datelark' ),
			'moved_online' => __( 'Moved online', 'datelark' ),
			'sold_out'     => __( 'Sold out', 'datelark' ),
		);
	}

	/**
	 * Adds When, Venue and Status after the title, and renames the publish date column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$ours = array(
			'datelark_when'   => __( 'When', 'datelark' ),
			'datelark_venue'  => __( 'Venue', 'datelark' ),
			'datelark_status' => __( 'Status', 'datelark' ),
		);

		$result = array();
		foreach ( $columns as $key => $label ) {
			$result[ $key ] = 'date' === $key ? __( 'Published', 'datelark' ) : $label;
			if ( 'title' === $key ) {
				$result += $ours;
			}
		}
		// No title column (unlikely): add ours at the end.
		return $result + $ours;
	}

	/**
	 * Prints one of our cells.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Event ID.
	 */
	public static function render_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'datelark_when':
				echo wp_kses_post( self::when_cell( $post_id ) );
				break;
			case 'datelark_venue':
				echo wp_kses_post( self::venue_cell( $post_id ) );
				break;
			case 'datelark_status':
				$labels = self::status_labels();
				$status = Meta::sanitize_status( get_post_meta( $post_id, '_datelark_status', true ) );
				echo esc_html( $labels[ $status ] );
				break;
		}
	}

	/**
	 * Next date (or last, once over) in the event's own time zone.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function when_cell( int $post_id ): string {
		$row = Occurrences::next_or_last( $post_id );
		if ( ! $row ) {
			return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No date', 'datelark' ) . '</span>';
		}

		$all_day = (bool) get_post_meta( $post_id, '_datelark_all_day', true );
		$format  = (string) get_option( 'date_format' );
		if ( ! $all_day ) {
			/* translators: 1: date, 2: time. Change the order or the word between them if your language needs it. */
			$format = sprintf( _x( '%1$s %2$s', 'date and time', 'datelark' ), $format, (string) get_option( 'time_format' ) );
		}
		$html = esc_html( Blocks::format_local( (string) $row->start_local, $format ) );

		$notes = array();
		if ( '' !== (string) get_post_meta( $post_id, '_datelark_rrule', true ) ) {
			$notes[] = __( 'Repeats', 'datelark' );
		}
		if ( $row->is_past ) {
			$notes[] = __( 'Ended', 'datelark' );
		}
		if ( $notes ) {
			$html .= '<br><small>' . esc_html( implode( ' · ', $notes ) ) . '</small>';
		}
		return $html;
	}

	/**
	 * Venue name, linked when the user can edit it, plus "Online" for events with a meeting link.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function venue_cell( int $post_id ): string {
		$parts    = array();
		$venue_id = (int) get_post_meta( $post_id, '_datelark_venue_id', true );
		if ( $venue_id && PostTypes::VENUE === get_post_type( $venue_id ) ) {
			$name    = get_the_title( $venue_id );
			$name    = '' !== $name ? $name : __( '(no title)', 'datelark' );
			$link    = current_user_can( 'edit_post', $venue_id ) ? get_edit_post_link( $venue_id ) : '';
			$parts[] = $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
		}
		if ( '' !== (string) get_post_meta( $post_id, '_datelark_online_url', true ) ) {
			$parts[] = esc_html__( 'Online', 'datelark' );
		}
		if ( ! $parts ) {
			return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No venue', 'datelark' ) . '</span>';
		}
		return implode( '<br>', $parts );
	}

	/**
	 * Makes When and Venue sortable. The array form (WordPress 6.3+) adds a
	 * screen reader description of the current sort.
	 *
	 * @param array<string, mixed> $columns Sortable columns.
	 * @return array<string, mixed>
	 */
	public static function sortable_columns( array $columns ): array {
		$columns['datelark_when']  = array( self::ORDER_DATE, false, __( 'When', 'datelark' ), __( 'Table ordered by event date.', 'datelark' ), 'asc' );
		$columns['datelark_venue'] = array( self::ORDER_VENUE, false, __( 'Venue', 'datelark' ), __( 'Table ordered by venue.', 'datelark' ), 'asc' );
		return $columns;
	}

	/**
	 * Adds the Upcoming, Past, Recurring and Featured tabs with counts. The
	 * Featured tab is left out while no event is featured.
	 *
	 * @param array<string, string> $views Existing tabs.
	 * @return array<string, string>
	 */
	public static function views( array $views ): array {
		$current = self::requested_view();
		if ( '' !== $current ) {
			// Only one tab may look current.
			$views = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views );
		}

		foreach ( self::view_labels() as $key => $label ) {
			$url   = add_query_arg(
				array(
					'post_type'    => PostTypes::EVENT,
					self::VIEW_VAR => $key,
				),
				admin_url( 'edit.php' )
			);
			$attrs = $key === $current ? ' class="current" aria-current="page"' : '';
			$count = self::count( $key );
			if ( 'featured' === $key && 0 === $count && $key !== $current ) {
				continue; // No featured events yet: no empty tab.
			}

			$views[ 'datelark_' . $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$attrs,
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}
		return $views;
	}

	/**
	 * Number of events in a tab, counting the statuses shown under "All".
	 *
	 * @param string $view Tab key.
	 */
	public static function count( string $view ): int {
		$query = new \WP_Query(
			array(
				'post_type'              => PostTypes::EVENT,
				'post_status'            => get_post_stati( array( 'show_in_admin_all_list' => true ) ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				self::VIEW_VAR           => $view,
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * The tab asked for on the events screen, or "".
	 */
	private static function requested_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$view = isset( $_GET[ self::VIEW_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_VAR ] ) ) : '';
		return array_key_exists( $view, self::view_labels() ) ? $view : '';
	}

	/**
	 * Copies the tab from the address into the events screen's main query,
	 * and picks a sensible default order for the Upcoming and Past tabs.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function read_request( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || PostTypes::EVENT !== $query->get( 'post_type' ) ) {
			return;
		}
		$view = self::requested_view();
		if ( '' === $view ) {
			return;
		}
		$query->set( self::VIEW_VAR, $view );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list sort.
		if ( empty( $_GET['orderby'] ) && 'recurring' !== $view ) {
			$query->set( 'orderby', self::ORDER_DATE );
			$query->set( 'order', 'past' === $view ? 'DESC' : 'ASC' );
		}
	}

	/**
	 * Adds the tab filter and our sort orders to any event query that asks for them.
	 *
	 * @param array<string, string> $clauses Query clauses.
	 * @param \WP_Query             $query   Query.
	 * @return array<string, string>
	 */
	public static function posts_clauses( array $clauses, \WP_Query $query ): array {
		global $wpdb;

		$post_type = $query->get( 'post_type' );
		if ( PostTypes::EVENT !== $post_type && array( PostTypes::EVENT ) !== $post_type ) {
			return $clauses;
		}

		$table = Installer::occurrences_table();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$id    = "{$wpdb->posts}.ID";

		$upcoming = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$table} dlo WHERE dlo.event_id = {$id} AND dlo.end_utc >= %s)", $now ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names are ours.
		$any      = "EXISTS (SELECT 1 FROM {$table} dlo WHERE dlo.event_id = {$id})";

		switch ( $query->get( self::VIEW_VAR ) ) {
			case 'upcoming':
				$clauses['where'] .= " AND {$upcoming}";
				break;
			case 'past':
				$clauses['where'] .= " AND {$any} AND NOT {$upcoming}";
				break;
			case 'recurring':
				$clauses['where'] .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} dlr WHERE dlr.post_id = {$id} AND dlr.meta_key = '_datelark_rrule' AND dlr.meta_value <> '')";
				break;
			case 'featured':
				$clauses['where'] .= $wpdb->prepare( " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} dlf WHERE dlf.post_id = {$id} AND dlf.meta_key = %s AND dlf.meta_value = '1')", Featured::META ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names are core's.
				break;
		}

		$order = 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';

		switch ( $query->get( 'orderby' ) ) {
			case self::ORDER_DATE:
				// Next date that has not ended; once all have ended, the last one. Events with no date go last.
				$next = $wpdb->prepare( "(SELECT MIN(dln.start_utc) FROM {$table} dln WHERE dln.event_id = {$id} AND dln.end_utc >= %s)", $now ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names are ours.
				$last = "(SELECT MAX(dll.start_utc) FROM {$table} dll WHERE dll.event_id = {$id})";

				$clauses['orderby'] = "COALESCE({$next}, {$last}) IS NULL ASC, COALESCE({$next}, {$last}) {$order}, {$id} {$order}";
				break;
			case self::ORDER_VENUE:
				$clauses['join']   .= " LEFT JOIN {$wpdb->postmeta} dlvm ON dlvm.post_id = {$id} AND dlvm.meta_key = '_datelark_venue_id'"
					. " LEFT JOIN {$wpdb->posts} dlvp ON dlvp.ID = dlvm.meta_value";
				$clauses['orderby'] = "dlvp.post_title IS NULL ASC, dlvp.post_title {$order}, {$id} {$order}";
				break;
		}

		return $clauses;
	}
}
