/**
 * Texts and small sums for importing a file. No browser or network here, so
 * everything can be tested by itself.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { csvCell } from '../importer/helpers';

/**
 * What happens to an event, in words.
 *
 * @param {string}  action Action from the server.
 * @param {boolean} done   Whether it happened already.
 * @return {string} Label.
 */
export function fileActionLabel( action, done = false ) {
	const labels = {
		create: done ? __( 'Added', 'datelark' ) : __( 'New', 'datelark' ),
		update: done
			? __( 'Updated', 'datelark' )
			: __( 'Will be updated', 'datelark' ),
		unchanged: __( 'Already here, no change', 'datelark' ),
		kept: __( 'Your version stays', 'datelark' ),
		denied: __( 'Not changed', 'datelark' ),
		trashed: __( 'Stays in the Trash', 'datelark' ),
		error: __( 'Not saved', 'datelark' ),
	};
	return labels[ action ] || action;
}

/**
 * Counts items per action, in a fixed order.
 *
 * @param {Array} items Items.
 * @return {Object} Action => count.
 */
export function countActions( items ) {
	return items.reduce( ( counts, { action } ) => {
		counts[ action ] = ( counts[ action ] || 0 ) + 1;
		return counts;
	}, {} );
}

/**
 * Turns the match around: which field each column fills.
 *
 * @param {Object} map     Field => column number.
 * @param {number} columns Number of columns.
 * @return {string[]} Field or '' for each column.
 */
export function fieldsByColumn( map, columns ) {
	const fields = Array( columns ).fill( '' );
	Object.keys( map ).forEach( ( field ) => {
		fields[ map[ field ] ] = field;
	} );
	return fields;
}

/**
 * Gives a column another field. A field comes from one column only, so
 * another column that had it is set free.
 *
 * @param {Object} map    Field => column number.
 * @param {number} column Column number.
 * @param {string} field  Field, or '' to leave the column out.
 * @return {Object} New match.
 */
export function assignColumn( map, column, field ) {
	const next = {};
	Object.keys( map ).forEach( ( key ) => {
		if ( map[ key ] !== column && key !== field ) {
			next[ key ] = map[ key ];
		}
	} );
	if ( field ) {
		next[ field ] = column;
	}
	return next;
}

/**
 * Fields that a file must have and that no column fills yet.
 *
 * @param {Object}   map      Field => column number.
 * @param {string[]} required Required fields.
 * @return {string[]} Missing fields.
 */
export function missingFields( map, required ) {
	return required.filter( ( field ) => map[ field ] === undefined );
}

/**
 * The two ways to read a date such as "03/04/2027 19:00".
 *
 * @param {string} example Date from the file.
 * @param {string} locale  Language tag, such as "en-GB".
 * @return {{dmy: string, mdy: string}} Both dates with the month as a name.
 */
export function readBothWays( example, locale ) {
	const [ , first, second, year ] = example.match(
		/(\d{1,2})\D(\d{1,2})\D(\d{4})/
	) || [ '', '1', '1', '2000' ];
	const write = ( day, month ) =>
		new Intl.DateTimeFormat( locale || undefined, {
			day: 'numeric',
			month: 'long',
			year: 'numeric',
			timeZone: 'UTC',
		} ).format( new Date( Date.UTC( +year, +month - 1, +day ) ) );
	return { dmy: write( first, second ), mdy: write( second, first ) };
}

/**
 * Bytes as megabytes, for people. Some hosts allow less than one.
 *
 * @param {number} bytes Bytes.
 * @return {string} Number with at most one decimal.
 */
export function megabytes( bytes ) {
	return String( Math.floor( ( bytes / 1048576 ) * 10 ) / 10 );
}

/**
 * Why a file cannot be sent at all, or ''.
 *
 * @param {{name: string, size: number}} file     File.
 * @param {number}                       maxBytes Largest size.
 * @return {string} Reason.
 */
export function fileProblem( file, maxBytes ) {
	if ( /\.zip$/i.test( file.name ) ) {
		return __(
			'This is a .zip file. Unzip it first, then choose one of the .ics files inside.',
			'datelark'
		);
	}
	if ( ! /\.(csv|tsv|txt|ics|ical)$/i.test( file.name ) ) {
		return __(
			'Choose a file that ends in .csv or .ics. In a spreadsheet program, save or download the sheet as CSV first.',
			'datelark'
		);
	}
	if ( maxBytes && file.size > maxBytes ) {
		return sprintf(
			/* translators: %s: number of megabytes. */
			__(
				'This file is too big. The limit is %s MB. Split it into smaller files.',
				'datelark'
			),
			megabytes( maxBytes )
		);
	}
	return '';
}

/**
 * How many rows, or events of a calendar file, were refused.
 *
 * @param {number}  count    Number.
 * @param {boolean} calendar Whether the file is a calendar file.
 * @return {string} Text.
 */
export function refusedLabel( count, calendar ) {
	return calendar
		? sprintf(
				/* translators: %d: number of events of a calendar file. */
				_n(
					'%d event refused',
					'%d events refused',
					count,
					'datelark'
				),
				count
			)
		: sprintf(
				/* translators: %d: number of rows of a file. */
				_n( '%d row refused', '%d rows refused', count, 'datelark' ),
				count
			);
}

/**
 * What a past import did, in one line.
 *
 * @param {Object} run Run from the server.
 * @return {string} Text.
 */
export function runSummary( run ) {
	const added = run.counts.create || 0;
	const updated = run.counts.update || 0;
	const parts = [
		sprintf(
			/* translators: %d: number of events. */
			_n( '%d event added', '%d events added', added, 'datelark' ),
			added
		),
	];
	if ( updated ) {
		parts.push(
			sprintf(
				/* translators: %d: number of events. */
				_n( '%d updated', '%d updated', updated, 'datelark' ),
				updated
			)
		);
	}
	if ( run.refused_all ) {
		parts.push( refusedLabel( run.refused_all, run.format === 'ics' ) );
	}
	return parts.join( ', ' );
}

/**
 * Every event and refused row as CSV text, safe to open in a spreadsheet.
 *
 * @param {Array}   items    Items.
 * @param {Array}   refused  Refused rows.
 * @param {boolean} done     Whether the import ran.
 * @param {boolean} calendar Whether the file is a calendar file.
 * @return {string} CSV.
 */
export function fileReportCsv( items, refused, done, calendar = false ) {
	const lines = [
		[
			calendar ? 'line' : 'row',
			'title',
			'when',
			'result',
			'notes',
			'edit',
		],
		...[
			...items.map( ( item ) => [
				item.row,
				item.title,
				item.when,
				fileActionLabel( item.action, done ),
				item.notes.join( ' ' ),
				item.edit,
			] ),
			...refused.map( ( row ) => [
				row.row,
				row.title,
				'',
				__( 'Refused', 'datelark' ),
				row.reason,
				'',
			] ),
		].sort( ( a, b ) => a[ 0 ] - b[ 0 ] ),
	];
	return (
		'\uFEFF' +
		lines
			.map( ( line ) => line.map( csvCell ).join( ',' ) )
			.join( '\r\n' ) +
		'\r\n'
	);
}
