/**
 * Fails the build when a front-end script module loads translations itself.
 *
 * WordPress loads translations for script modules only from version 7.0
 * (wp_set_script_module_translations), and Datelark supports 6.9. So every
 * word a module shows comes from the server, in the Interactivity API state,
 * where PHP has already translated it.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const buildDir = path.join( __dirname, '..', 'build' );
if ( ! fs.existsSync( buildDir ) ) {
	process.exit( 0 );
}

/**
 * Every file under a folder.
 *
 * @param {string} dir Folder.
 * @return {string[]} Paths.
 */
const walk = ( dir ) =>
	fs.readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
		const full = path.join( dir, entry.name );
		return entry.isDirectory() ? walk( full ) : [ full ];
	} );

const problems = [];
let checked = 0;
for ( const asset of walk( buildDir ).filter( ( file ) =>
	file.endsWith( '.asset.php' )
) ) {
	const php = fs.readFileSync( asset, 'utf8' );
	if ( ! /'type'\s*=>\s*'module'/.test( php ) ) {
		continue;
	}
	checked++;
	const name = path.relative( buildDir, asset ).replace( /\\/g, '/' );
	if ( php.includes( "'@wordpress/i18n'" ) ) {
		problems.push( `${ name }: imports @wordpress/i18n` );
	}
	const js = asset.replace( /\.asset\.php$/, '.js' );
	if (
		fs.existsSync( js ) &&
		/\bwp\.i18n\b/.test( fs.readFileSync( js, 'utf8' ) )
	) {
		problems.push( `${ name }: uses wp.i18n` );
	}
}

process.stdout.write(
	`Script modules checked for translations: ${ checked }\n`
);
if ( problems.length ) {
	process.stderr.write(
		`Script modules must take their words from the server state, not translate them:\n  ${ problems.join(
			'\n  '
		) }\n`
	);
	process.exit( 1 );
}
