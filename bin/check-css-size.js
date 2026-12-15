/**
 * Fails the build when the block stylesheets visitors load grow past 10 KB
 * together. Counts the left-to-right files only: a page loads either those
 * or their right-to-left copies, never both.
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
	const file = path.join( blocksDir, block, 'style-index.css' );
	if ( fs.existsSync( file ) ) {
		const size = fs.statSync( file ).size;
		total += size;
		lines.push( `  ${ block }: ${ size } bytes` );
	}
}

process.stdout.write(
	`Block stylesheets: ${ total } of ${ LIMIT } bytes\n${ lines.join( '\n' ) }\n`
);
if ( total > LIMIT ) {
	process.stderr.write( 'Block stylesheets are over the 10 KB budget.\n' );
	process.exit( 1 );
}
