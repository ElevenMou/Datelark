<?php
/**
 * The search box of the Event Calendar and Upcoming Events blocks: the words
 * a visitor searched for, the form, and the texts about its results.
 *
 * One term for the page, in the address. Every block that shows the box
 * follows it; blocks that do not show it never read it. The matching itself
 * is in Occurrences.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the search and builds its form.
 */
final class Search {

	/**
	 * Address argument holding the words. Datelark Pro's filter bar uses the
	 * same one.
	 */
	public const ARG = 'datelark_search';

	/**
	 * Script module that searches without a page reload.
	 */
	public const MODULE = '@datelark/search';

	/**
	 * Most characters searched for.
	 */
	public const MAX_LENGTH = 100;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register_module' ) );
	}

	/**
	 * Registers the form's script module; form() enqueues it.
	 */
	public static function register_module(): void {
		$asset_file = DATELARK_DIR . 'build/shared/search.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;
		wp_register_script_module(
			self::MODULE,
			DATELARK_URL . 'build/shared/search.js',
			is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array( '@wordpress/interactivity' ),
			(string) ( $asset['version'] ?? DATELARK_VERSION )
		);
	}

	/**
	 * What a visitor of this page searched for, or ''. Always '' in the
	 * editor, REST requests, feeds, Ajax and cron.
	 */
	public static function term(): string {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() || ( did_action( 'parse_query' ) && is_feed() ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$raw = isset( $_GET[ self::ARG ] ) && is_string( $_GET[ self::ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) : '';
		return trim( mb_substr( $raw, 0, self::MAX_LENGTH ) );
	}

	/**
	 * Whether a block prints its search box.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $block      Block name.
	 */
	public static function shows_form( array $attributes, string $block ): bool {
		/**
		 * Filters whether a block with "Show search box" on prints it. An add-on with its own
		 * field for the `datelark_search` argument returns false, so the page
		 * has one search field. The block still follows the search.
		 *
		 * @param bool                 $show       Default true.
		 * @param string               $block      `datelark/month-calendar` or `datelark/upcoming-list`.
		 * @param array<string, mixed> $attributes Block attributes.
		 */
		return ! empty( $attributes['showSearch'] ) && apply_filters( 'datelark_show_search', true, $block, $attributes );
	}

	/**
	 * This page's address without the search and without any list's page
	 * number, so a new search starts on page one. Other arguments stay.
	 * Datelark Pro's photo pages (`datelark_photos`) follow the search too.
	 */
	public static function base_url(): string {
		$drop = array( self::ARG );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of argument names.
		foreach ( array_keys( $_GET ) as $name ) {
			if ( is_string( $name ) && ( str_starts_with( $name, Blocks::list_page_var( '' ) ) || str_starts_with( $name, 'datelark_photos' ) ) ) {
				$drop[] = $name;
			}
		}
		// One slash in front: "//name/" would be another site's address.
		return '/' . ltrim( remove_query_arg( $drop ), '/\\' );
	}

	/**
	 * The search form. A plain GET form: with no JavaScript it loads the page
	 * with the search in its address.
	 *
	 * @param string $term What was searched for.
	 * @param string $name The form's name for screen readers.
	 * @return string HTML, escaped.
	 */
	public static function form( string $term, string $name ): string {
		$base = self::base_url();
		wp_interactivity_state(
			'datelark/search',
			array(
				'term' => $term,
				'base' => $base,
			)
		);
		wp_enqueue_script_module( self::MODULE );

		$id = wp_unique_id( 'datelark-search-' );
		return '<form class="datelark-search" role="search" method="get" action="' . esc_url( (string) strtok( $base, '?' ) ) . '" aria-label="' . esc_attr( Blocks::unique_name( $name ) ) . '"'
			// The editor's preview shows the form; it must not leave the editor.
			. ( wp_is_serving_rest_request() ? ' inert' : '' )
			. ' data-wp-interactive="datelark/search" ' . wp_interactivity_data_wp_context( array( 'term' => $term ) )
			. ' data-wp-on--submit="actions.submit" data-wp-watch="callbacks.sync">'
			. '<label for="' . esc_attr( $id ) . '">' . esc_html__( 'Search events', 'datelark' ) . '</label>'
			. '<input type="search" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::ARG ) . '" value="' . esc_attr( $term ) . '" maxlength="' . self::MAX_LENGTH . '">'
			. '<button type="submit" class="wp-element-button">' . esc_html__( 'Search', 'datelark' ) . '</button>'
			. '<a href="' . esc_url( $base ) . '" rel="nofollow"' . ( '' === $term ? ' hidden' : '' )
			. ' data-wp-bind--href="state.base" data-wp-bind--hidden="!state.term" data-wp-on--click="actions.clear">' . esc_html__( 'Clear search', 'datelark' ) . '</a>'
			. self::hidden_fields( $base ) . '</form>';
	}

	/**
	 * An address's arguments as hidden fields: a GET form drops the ones in
	 * its own address.
	 *
	 * @param string $url Address.
	 * @return string HTML, escaped.
	 */
	public static function hidden_fields( string $url ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $keep );
		$hidden = '';
		foreach ( array_filter( explode( '&', http_build_query( $keep ) ) ) as $pair ) {
			[ $key, $value ] = array_map( 'urldecode', explode( '=', $pair, 2 ) + array( '', '' ) );
			$hidden         .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		return $hidden;
	}

	/**
	 * How many events match in the month or day a calendar shows.
	 *
	 * @param string $when  Month or day shown.
	 * @param int    $count Matching events.
	 * @param string $term  What was searched for.
	 * @return string Plain text.
	 */
	public static function calendar_text( string $when, int $count, string $term ): string {
		if ( 0 === $count ) {
			/* translators: 1: a month or day, such as "February 2027", 2: what the visitor searched for. */
			return sprintf( __( '%1$s: no events match “%2$s”.', 'datelark' ), $when, $term );
		}
		return sprintf(
			/* translators: 1: a month or day, such as "February 2027", 2: number of events, 3: what the visitor searched for. */
			_n( '%1$s: %2$s event matches “%3$s”.', '%1$s: %2$s events match “%3$s”.', $count, 'datelark' ),
			$when,
			number_format_i18n( $count ),
			$term
		);
	}

	/**
	 * How many upcoming events match, for a list.
	 *
	 * @param int    $count Matching events.
	 * @param string $term  What was searched for.
	 * @return string Plain text.
	 */
	public static function list_text( int $count, string $term ): string {
		if ( 0 === $count ) {
			/* translators: %s: what the visitor searched for. */
			return sprintf( __( 'No upcoming events match “%s”.', 'datelark' ), $term );
		}
		return sprintf(
			/* translators: 1: number of events, 2: what the visitor searched for. */
			_n( '%1$s upcoming event matches “%2$s”.', '%1$s upcoming events match “%2$s”.', $count, 'datelark' ),
			number_format_i18n( $count ),
			$term
		);
	}

	/**
	 * What a calendar says when nothing in the month or day shown matches,
	 * with a link to the next match if there is one.
	 *
	 * @param string $when Month or day shown.
	 * @param string $term What was searched for.
	 * @param string $url  Address of the next match, or ''.
	 * @param string $next Its month or day.
	 * @return string HTML, escaped.
	 */
	public static function none_html( string $when, string $term, string $url, string $next ): string {
		$out = esc_html( self::calendar_text( $when, 0, $term ) );
		if ( '' !== $url ) {
			/* translators: %s: a month or day, such as "March 2027". */
			$label = sprintf( __( 'Next match: %s', 'datelark' ), $next );
			$out  .= ' <a href="' . esc_url( $url ) . '" rel="nofollow" data-wp-on--click="actions.go">' . esc_html( $label ) . '</a>';
		}
		return $out;
	}
}
