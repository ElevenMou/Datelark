/**
 * Fails the build when the block stylesheets one page loads grow past 10 KB.
 *
 * WordPress loads a block's stylesheet only on pages with that block, in
 * block and classic themes (checked by tests/e2e/venue-map.spec.js). So the
 * limit counts per type of page, with every stylesheet that page can load.
 * Counts the left-to-right files only: a page loads either those or their
 * right-to-left copies, never both.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const LIMIT = 10 * 1024;
const PAGES = {
	// A page can hold both the calendar and the list.
	'Calendar page': [ 'month-calendar', 'upcoming-list' ],
	'Event page': [ 'event-details', 'event-navigation' ],
	'Venue or organizer page': [ 'event-details', 'upcoming-list' ],
};
// Loaded on top of a calendar page's styles, only by a calendar with the open
// layout.
const OPEN_LIMIT = 4 * 1024;
const openFile = path.join(
	__dirname,
	'..',
	'build',
	'styles',
	'calendar-open.css'
);
const blocksDir = path.join( __dirname, '..', 'build', 'blocks' );
if ( ! fs.existsSync( blocksDir ) ) {
	process.exit( 0 );
}

const sizes = {};
for ( const block of fs.readdirSync( blocksDir ) ) {
	const file = path.join( blocksDir, block, 'style-index.css' );
	if ( fs.existsSync( file ) ) {
		sizes[ block ] = fs.statSync( file ).size;
	}
}

let failed = false;
const open = fs.existsSync( openFile ) ? fs.statSync( openFile ).size : NaN;
process.stdout.write(
	`Open calendar layout: ${ open } of ${ OPEN_LIMIT } bytes\n`
);
if ( ! ( open <= OPEN_LIMIT ) ) {
	process.stderr.write(
		'The open calendar layout is missing or over its 4 KB budget.\n'
	);
	failed = true;
}
for ( const [ page, blocks ] of Object.entries( PAGES ) ) {
	const total = blocks.reduce( ( sum, block ) => sum + sizes[ block ], 0 );
	process.stdout.write(
		`${ page } styles: ${ total } of ${ LIMIT } bytes\n`
	);
	for ( const block of blocks ) {
		process.stdout.write( `  ${ block }: ${ sizes[ block ] } bytes\n` );
	}
	// Not a number when a stylesheet is missing: also a failure.
	if ( ! ( total <= LIMIT ) ) {
		process.stderr.write( `${ page } styles are over the 10 KB budget.\n` );
		failed = true;
	}
}
for ( const block of Object.keys( sizes ) ) {
	if ( ! Object.values( PAGES ).flat().includes( block ) ) {
		process.stderr.write(
			`${ block } has a stylesheet: add it to the page types in bin/check-css-size.js.\n`
		);
		failed = true;
	}
}
if ( failed ) {
	process.exit( 1 );
}
