/**
 * Helpers that turn the site's date settings (Settings > General) into what
 * the WordPress date picker needs, and small helpers for stored event times.
 *
 * Stored times are local wall time in the event's own time zone,
 * "Y-m-d H:i:s", so every helper here works on plain calendar numbers and
 * never converts between time zones.
 */

/**
 * Removes escaped characters (such as "\h" in the French "G \h i") from a
 * PHP date format, so only real format letters are left.
 *
 * @param {string} format PHP date format.
 * @return {string} Format letters only.
 */
function formatLetters( format ) {
	return String( format || '' ).replace( /\\./g, '' );
}

/**
 * Whether a PHP time format uses a 12 hour clock.
 *
 * @param {string} timeFormat PHP time format, such as "g:i a" or "H:i".
 * @return {boolean} True for a 12 hour clock.
 */
export function is12HourFormat( timeFormat ) {
	return /[aAgh]/.test( formatLetters( timeFormat ) );
}

/**
 * The day, month and year order of a PHP date format.
 *
 * @param {string} dateFormat PHP date format, such as "j F Y" or "F j, Y".
 * @return {'dmy'|'mdy'|'ymd'} Order for the date picker; "dmy" when unclear.
 */
export function dateOrderFromFormat( dateFormat ) {
	const letters = formatLetters( dateFormat );
	const find = ( pattern ) => letters.search( pattern );
	const positions = [
		[ 'd', find( /[dj]/ ) ],
		[ 'm', find( /[mnFM]/ ) ],
		[ 'y', find( /[Yyo]/ ) ],
	];
	if ( positions.some( ( [ , index ] ) => index < 0 ) ) {
		return 'dmy';
	}
	const order = positions
		.sort( ( a, b ) => a[ 1 ] - b[ 1 ] )
		.map( ( [ part ] ) => part )
		.join( '' );
	return [ 'dmy', 'mdy', 'ymd' ].includes( order ) ? order : 'dmy';
}

/**
 * Settings for DateTimePicker and DatePicker from the `@wordpress/date` settings.
 *
 * @param {Object} dateSettings Result of getSettings() from `@wordpress/date`.
 * @return {{is12Hour: boolean, dateOrder: string, startOfWeek: number}} Picker props.
 */
export function pickerSettings( dateSettings ) {
	return {
		is12Hour: is12HourFormat( dateSettings?.formats?.time ),
		dateOrder: dateOrderFromFormat( dateSettings?.formats?.date ),
		startOfWeek: Number( dateSettings?.l10n?.startOfWeek ) || 0,
	};
}

const STORED = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/;

/**
 * Reads a stored or picker value into calendar numbers.
 *
 * @param {string} value "Y-m-d H:i:s", or the picker's "Y-m-dTH:i:s".
 * @return {number[]|null} [year, month, day, hours, minutes, seconds], or null.
 */
function parts( value ) {
	const match = STORED.exec( String( value || '' ) );
	return match ? match.slice( 1 ).map( ( n ) => Number( n || 0 ) ) : null;
}

/**
 * Writes calendar numbers held in a UTC Date as a stored value.
 *
 * @param {Date} date Date whose UTC fields hold the wall time.
 * @return {string} "Y-m-d H:i:s".
 */
function stored( date ) {
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return (
		`${ date.getUTCFullYear() }-${ pad( date.getUTCMonth() + 1 ) }-` +
		`${ pad( date.getUTCDate() ) } ${ pad( date.getUTCHours() ) }:` +
		`${ pad( date.getUTCMinutes() ) }:${ pad( date.getUTCSeconds() ) }`
	);
}

/**
 * Wall time as a UTC Date, so adding minutes never skips a daylight-saving hour.
 *
 * @param {string} value Stored value.
 * @return {Date|null} Date, or null.
 */
function wallClock( value ) {
	const p = parts( value );
	return p
		? new Date( Date.UTC( p[ 0 ], p[ 1 ] - 1, ...p.slice( 2 ) ) )
		: null;
}

/**
 * Stored value to the picker's format.
 *
 * @param {string} value "Y-m-d H:i:s".
 * @return {string|null} "Y-m-dTH:i:s", or null when empty.
 */
export function toPicker( value ) {
	const date = wallClock( value );
	return date ? stored( date ).replace( ' ', 'T' ) : null;
}

/**
 * Picker value to the stored format.
 *
 * @param {string} value The picker's "Y-m-dTH:i:s".
 * @return {string} "Y-m-d H:i:s", or "" when unreadable.
 */
export function fromPicker( value ) {
	const date = wallClock( value );
	return date ? stored( date ) : '';
}

/**
 * Moves the end so the event keeps its length when the start changes.
 *
 * @param {string} oldStart Previous start.
 * @param {string} newStart New start.
 * @param {string} end      Current end.
 * @return {string} New end, or the current end when it cannot be worked out.
 */
export function shiftEnd( oldStart, newStart, end ) {
	const before = wallClock( oldStart );
	const after = wallClock( newStart );
	const finish = wallClock( end );
	if ( ! before || ! after || ! finish ) {
		return end;
	}
	return stored(
		new Date( finish.getTime() + ( after.getTime() - before.getTime() ) )
	);
}

/**
 * Start and end for a new event: the next whole hour, lasting one hour.
 *
 * @param {Date} now Current local time.
 * @return {{start: string, end: string}} Stored values.
 */
export function defaultTimes( now ) {
	const start = new Date(
		Date.UTC(
			now.getFullYear(),
			now.getMonth(),
			now.getDate(),
			now.getHours() + 1
		)
	);
	const end = new Date( start.getTime() + 60 * 60 * 1000 );
	return { start: stored( start ), end: stored( end ) };
}

/**
 * Whole-day start or end for an all-day event.
 *
 * @param {string}        value Stored value.
 * @param {'start'|'end'} edge  Which end.
 * @return {string} Same day at 00:00:00 or 23:59:59.
 */
export function wholeDay( value, edge ) {
	const p = parts( value );
	if ( ! p ) {
		return value;
	}
	const date = String( value ).slice( 0, 10 );
	return `${ date } ${ edge === 'end' ? '23:59:59' : '00:00:00' }`;
}

/**
 * Whether an end is on or after its start, as Meta::is_valid_range() in PHP.
 *
 * @param {string}  start  Stored start.
 * @param {string}  end    Stored end.
 * @param {boolean} allDay All-day event.
 * @return {boolean} True when valid or when either is empty.
 */
export function isValidRange( start, end, allDay ) {
	if ( ! start || ! end ) {
		return true;
	}
	if ( allDay ) {
		return end.slice( 0, 10 ) >= start.slice( 0, 10 );
	}
	return end >= start;
}

/**
 * Whether a web address is empty or a full http(s) address.
 *
 * @param {string} value Address.
 * @return {boolean} True when empty or valid.
 */
export function isValidWebAddress( value ) {
	if ( ! value ) {
		return true;
	}
	try {
		const url = new URL( value );
		return url.protocol === 'https:' || url.protocol === 'http:';
	} catch {
		return false;
	}
}
