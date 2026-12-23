/**
 * Pure helpers for the importer screen, kept apart so they can be unit tested.
 */
import { __ } from '@wordpress/i18n';

/**
 * Words for item types.
 *
 * @param {string} type category, venue, organizer or event.
 * @return {string} Label.
 */
export function typeLabel( type ) {
	const labels = {
		category: __( 'Category', 'datelark' ),
		venue: __( 'Venue', 'datelark' ),
		organizer: __( 'Organizer', 'datelark' ),
		event: __( 'Event', 'datelark' ),
	};
	return labels[ type ] || type;
}

/**
 * Words for what happens to an item.
 *
 * @param {string} action create, update, unchanged, kept, linked, skip or imported.
 * @return {string} Label.
 */
export function actionLabel( action ) {
	const labels = {
		create: __( 'New copy', 'datelark' ),
		update: __( 'Copy updated', 'datelark' ),
		unchanged: __( 'Already copied, no change', 'datelark' ),
		kept: __( 'Kept your changes', 'datelark' ),
		linked: __( 'Uses your existing category', 'datelark' ),
		skip: __( 'Skipped', 'datelark' ),
		imported: __( 'Copied', 'datelark' ),
	};
	return labels[ action ] || action;
}

/**
 * Counts items per type and action.
 *
 * @param {Array} items Report items.
 * @return {Object} Type => action => count.
 */
export function sumCounts( items ) {
	const counts = {};
	items.forEach( ( { type, action } ) => {
		counts[ type ] = counts[ type ] || {};
		counts[ type ][ action ] = ( counts[ type ][ action ] || 0 ) + 1;
	} );
	return counts;
}

/**
 * Counts the events that get search texts copied, per SEO plugin.
 *
 * @param {Array} items Report items.
 * @return {Object} yoast or rank_math => count.
 */
export function sumSeo( items ) {
	const counts = {};
	items.forEach( ( { seo } ) => {
		( seo || [] ).forEach( ( plugin ) => {
			counts[ plugin ] = ( counts[ plugin ] || 0 ) + 1;
		} );
	} );
	return counts;
}

/**
 * Counts the venues whose copy has no map position.
 *
 * @param {Array} items Report items.
 * @return {number} Venues.
 */
export function countNoPosition( items ) {
	return items.filter( ( item ) => item.no_position ).length;
}

/**
 * What the report says about one item: its repeat rule, then its warnings.
 *
 * @param {Object} row Report item or row.
 * @return {string[]} Messages.
 */
export function notes( row ) {
	return [ row.repeat, ...( row.warnings || [] ) ]
		.filter( Boolean )
		.map( ( note ) => note.message );
}

/**
 * One CSV cell, quoted. Cells that a spreadsheet would run as a formula
 * get a leading apostrophe.
 *
 * @param {string|number|null|undefined} value Value.
 * @return {string} Cell.
 */
export function csvCell( value ) {
	let text = value === null || value === undefined ? '' : String( value );
	if ( /^[=+\-@\t\r]/.test( text ) ) {
		text = `'${ text }`;
	}
	return `"${ text.replace( /"/g, '""' ) }"`;
}

/**
 * The report as CSV text, one row per copy.
 *
 * @param {Array} rows Rows from the report route.
 * @return {string} CSV.
 */
export function reportCsv( rows ) {
	const header = [
		'type',
		'old_id',
		'new_id',
		'title',
		'status',
		'action',
		'link',
		'edit',
		'notes',
	];
	const lines = [ header.map( csvCell ).join( ',' ) ];
	rows.forEach( ( row ) => {
		lines.push(
			[
				row.type,
				row.old_id,
				row.new_id,
				row.title,
				row.status,
				row.action,
				row.link,
				row.edit,
				notes( row ).join( ' | ' ),
			]
				.map( csvCell )
				.join( ',' )
		);
	} );
	return lines.join( '\r\n' ) + '\r\n';
}
