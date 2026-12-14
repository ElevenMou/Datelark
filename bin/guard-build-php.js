/**
 * Adds a direct-access guard to PHP files that wp-scripts generates in build/.
 *
 * wordpress.org's Plugin Check requires every PHP file to stop when it is
 * opened directly, and build/blocks-manifest.php is generated without one.
 * Runs automatically after `npm run build` (the "postbuild" script).
 */
const fs = require( 'fs' );
const path = require( 'path' );

const GUARD = "defined( 'ABSPATH' ) || exit;";

function walk( dir ) {
	return fs
		.readdirSync( dir, { withFileTypes: true } )
		.flatMap( ( entry ) => {
			const full = path.join( dir, entry.name );
			return entry.isDirectory() ? walk( full ) : [ full ];
		} );
}

const buildDir = path.join( __dirname, '..', 'build' );
if ( ! fs.existsSync( buildDir ) ) {
	process.exit( 0 );
}

for ( const file of walk( buildDir ).filter( ( f ) => f.endsWith( '.php' ) ) ) {
	const source = fs.readFileSync( file, 'utf8' );
	if (
		source.includes( "defined( 'ABSPATH' )" ) ||
		! source.startsWith( '<?php' )
	) {
		continue;
	}
	fs.writeFileSync(
		file,
		source.replace( /^<\?php\s+/, `<?php\n${ GUARD }\n` )
	);
	process.stdout.write(
		`Added ABSPATH guard to ${ path.relative( process.cwd(), file ) }\n`
	);
}
