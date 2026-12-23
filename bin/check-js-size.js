/**
 * Fails the build when the scripts visitors load grow past 10 KB together,
 * though no page needs all of them. Counts the front-end view modules of the blocks; core's own
 * interactivity and router modules are not counted.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const LIMIT = 10 * 1024;
const blocksDir = path.join( __dirname, '..', 'build', 'blocks' );
if ( ! fs.existsSync( blocksDir ) ) {
	process.exit( 0 );
}

let total = 0;
const lines = [];
for ( const block of fs.readdirSync( blocksDir ) ) {
	const file = path.join( blocksDir, block, 'view.js' );
	if ( fs.existsSync( file ) ) {
		const size = fs.statSync( file ).size;
		total += size;
		lines.push( `  ${ block }: ${ size } bytes` );
	}
}

// Shared modules that blocks load: the subscribe copy button, the search
// box, the venue map.
for ( const name of [ 'subscribe', 'search', 'map' ] ) {
	const file = path.join(
		__dirname,
		'..',
		'build',
		'shared',
		`${ name }.js`
	);
	if ( fs.existsSync( file ) ) {
		const size = fs.statSync( file ).size;
		total += size;
		lines.push( `  shared/${ name }: ${ size } bytes` );
	}
}

process.stdout.write(
	`Front-end scripts: ${ total } of ${ LIMIT } bytes\n${ lines.join( '\n' ) }\n`
);
if ( total > LIMIT ) {
	process.stderr.write( 'Front-end scripts are over the 10 KB budget.\n' );
	process.exit( 1 );
}
