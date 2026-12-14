import { dateI18n, getSettings } from '@wordpress/date';

/**
 * Formats a stored local wall time ("Y-m-d H:i:s") without shifting it
 * to another time zone, matching Blocks::format_local() in PHP.
 *
 * @param {string} local  Local wall time.
 * @param {string} format PHP-style date format; defaults to the site time format.
 * @return {string} Formatted date.
 */
export function formatLocal( local, format ) {
	return dateI18n(
		format || getSettings().formats.time,
		local.replace( ' ', 'T' ),
		'UTC'
	);
}

/**
 * Y-m-d for a Date, using its own calendar fields.
 *
 * @param {Date} date Date.
 * @return {string} Y-m-d.
 */
export function ymd( date ) {
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return `${ date.getFullYear() }-${ pad( date.getMonth() + 1 ) }-${ pad(
		date.getDate()
	) }`;
}
