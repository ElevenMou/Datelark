<?php
/**
 * The "Go to date" field of the Event Calendar block: a date field and a
 * button above the calendar that open the month, or in the day view and the
 * list of next events the day, of the date a visitor picks.
 *
 * A date field, not a month field: Firefox and Safari on computers have no
 * month picker. The field is empty on every page, so it never shows another
 * date than the calendar after a visitor uses the arrows.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the form, and gives its months their normal address.
 */
final class DateField {

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Before redirect_canonical (priority 10), so there is one redirect, not two.
		add_action( 'template_redirect', array( self::class, 'redirect' ), 5 );
	}

	/**
	 * The form. A plain GET form: with no JavaScript it loads the page with
	 * the date in the calendar's own month or day argument.
	 *
	 * @param string $base  Address of the view shown, without a month or day.
	 * @param string $arg   The calendar's month argument, or its day argument in the day view and the list of next events.
	 * @param string $first First day that can be picked, Y-m-d.
	 * @param string $last  Last day that can be picked, Y-m-d.
	 * @return string HTML, escaped.
	 */
	public static function form( string $base, string $arg, string $first, string $last ): string {
		// One slash in front: "//name/" would be another site's address.
		$base = '/' . ltrim( $base, '/\\' );
		$id   = wp_unique_id( 'datelark-date-' );
		return '<form class="datelark-goto" method="get" action="' . esc_url( (string) strtok( $base, '?' ) ) . '"'
			// The editor's preview shows the form; it must not leave the editor.
			. ( wp_is_serving_rest_request() ? ' inert' : '' )
			. ' data-wp-on--submit="actions.goToDate">'
			. '<label for="' . esc_attr( $id ) . '">' . esc_html__( 'Go to date', 'datelark' ) . '</label>'
			. '<input type="date" id="' . esc_attr( $id ) . '" name="' . esc_attr( $arg ) . '" min="' . esc_attr( $first ) . '" max="' . esc_attr( $last ) . '" required autocomplete="off">'
			. '<button type="submit" class="wp-element-button">' . esc_html_x( 'Go', 'button of the "Go to date" field', 'datelark' ) . '</button>'
			. Search::hidden_fields( $base ) . '</form>';
	}

	/**
	 * Sends a month argument that holds a whole date, as the form does without
	 * JavaScript, to the month's normal address. Temporary: the first and last
	 * month with events change.
	 */
	public static function redirect(): void {
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$months = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		foreach ( wp_unslash( $_GET ) as $name => $value ) {
			if ( is_string( $name ) && is_string( $value ) && ( Month::MONTH_ARG === $name || str_starts_with( $name, Month::MONTH_ARG . '_' ) ) && Permalinks::is_day( $value ) ) {
				$months[ $name ] = substr( $value, 0, 7 );
			}
		}
		if ( ! $months ) {
			return;
		}
		[ $first, $last ] = Month::allowed( Month::this_month() );
		foreach ( $months as $name => $month ) {
			$months[ $name ] = max( $first, min( $last, $month ) );
		}
		wp_safe_redirect( '/' . ltrim( add_query_arg( $months ), '/\\' ) );
		exit;
	}
}
