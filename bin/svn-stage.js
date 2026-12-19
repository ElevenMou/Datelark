#!/usr/bin/env node
/**
 * Fills a WordPress.org SVN checkout from the release zip, ready to commit.
 *
 *   node bin/svn-stage.js datelark.zip C:\svn\datelark
 *
 * - trunk/ gets exactly the zip's contents (old files are removed).
 * - tags/<version>/ gets a copy, with the version read from the plugin
 *   header in the zip. An existing tag is never overwritten.
 * - assets/ gets the icons, banners and screenshots from .wordpress-org/,
 *   and .wordpress-org/blueprints/blueprint.json as assets/blueprints/.
 *
 * It only writes files. It never runs svn, so nothing is sent anywhere;
 * docs/release.md has the svn steps that follow. No dependencies: the zip
 * is read with Node's own zlib.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const zlib = require( 'node:zlib' );

const ROOT = path.join( __dirname, '..' );
const ASSETS = path.join( ROOT, '.wordpress-org' );
const SLUG = 'datelark';

/**
 * Stops with a message.
 *
 * @param {string} message What went wrong.
 */
function fail( message ) {
	process.stderr.write( `svn-stage: ${ message }\n` );
	process.exit( 1 );
}

/**
 * Reads every file in a zip.
 *
 * @param {Buffer} zip Zip file.
 * @return {Map<string, Buffer>} Path => contents (folders left out).
 */
function readZip( zip ) {
	// End of central directory: the last record that starts with PK\5\6.
	let end = -1;
	for (
		let i = zip.length - 22;
		i >= Math.max( 0, zip.length - 65557 );
		i--
	) {
		if ( zip.readUInt32LE( i ) === 0x06054b50 ) {
			end = i;
			break;
		}
	}
	if ( end < 0 ) {
		fail( 'this is not a zip file.' );
	}
	const count = zip.readUInt16LE( end + 10 );
	let at = zip.readUInt32LE( end + 16 );
	const files = new Map();
	for ( let n = 0; n < count; n++ ) {
		if ( zip.readUInt32LE( at ) !== 0x02014b50 ) {
			fail( 'the zip directory is damaged.' );
		}
		const method = zip.readUInt16LE( at + 10 );
		const size = zip.readUInt32LE( at + 20 );
		const nameLength = zip.readUInt16LE( at + 28 );
		const extraLength = zip.readUInt16LE( at + 30 );
		const commentLength = zip.readUInt16LE( at + 32 );
		const local = zip.readUInt32LE( at + 42 );
		const name = zip.toString( 'utf8', at + 46, at + 46 + nameLength );
		at += 46 + nameLength + extraLength + commentLength;

		if ( name.endsWith( '/' ) ) {
			continue;
		}
		if ( name.split( '/' ).includes( '..' ) || path.isAbsolute( name ) ) {
			fail( `unsafe path in the zip: ${ name }` );
		}
		const start =
			local +
			30 +
			zip.readUInt16LE( local + 26 ) +
			zip.readUInt16LE( local + 28 );
		const data = zip.subarray( start, start + size );
		if ( method === 0 ) {
			files.set( name, Buffer.from( data ) );
		} else if ( method === 8 ) {
			files.set( name, zlib.inflateRawSync( data ) );
		} else {
			fail( `unsupported compression in ${ name }.` );
		}
	}
	return files;
}

/**
 * Empties a folder but keeps its .svn data, if any.
 *
 * @param {string} dir Folder.
 */
function emptyKeepingSvn( dir ) {
	fs.mkdirSync( dir, { recursive: true } );
	for ( const entry of fs.readdirSync( dir ) ) {
		if ( entry !== '.svn' ) {
			fs.rmSync( path.join( dir, entry ), {
				recursive: true,
				force: true,
			} );
		}
	}
}

/**
 * Writes the plugin files into a folder.
 *
 * @param {Map<string, Buffer>} files Plugin-relative path => contents.
 * @param {string}              dir   Folder.
 */
function writeAll( files, dir ) {
	for ( const [ name, data ] of files ) {
		const target = path.join( dir, ...name.split( '/' ) );
		fs.mkdirSync( path.dirname( target ), { recursive: true } );
		fs.writeFileSync( target, data );
	}
}

const [ zipPath, svnPath ] = process.argv.slice( 2 );
if ( ! zipPath || ! svnPath ) {
	fail( 'usage: node bin/svn-stage.js <datelark.zip> <svn checkout folder>' );
}
if ( ! fs.existsSync( zipPath ) ) {
	fail( `no zip at ${ zipPath }. Run npm run build and npm run plugin-zip.` );
}
if ( ! fs.existsSync( path.join( svnPath, '.svn' ) ) ) {
	fail(
		`${ svnPath } is not an SVN checkout. Run: svn checkout https://plugins.svn.wordpress.org/${ SLUG } "${ svnPath }"`
	);
}

// Only the files inside datelark/, with that prefix removed.
const plugin = new Map();
for ( const [ name, data ] of readZip( fs.readFileSync( zipPath ) ) ) {
	if ( name.startsWith( `${ SLUG }/` ) ) {
		plugin.set( name.slice( SLUG.length + 1 ), data );
	}
}
const main = plugin.get( `${ SLUG }.php` );
if ( ! main ) {
	fail( `the zip has no ${ SLUG }/${ SLUG }.php.` );
}
const version = ( main
	.toString( 'utf8' )
	.match( /^[ \t/*#@]*Version:\s*(\S+)/m ) || [] )[ 1 ];
if ( ! version || ! /^\d+\.\d+\.\d+$/.test( version ) ) {
	fail( 'could not read a x.y.z version from the plugin header.' );
}
const stable = ( ( plugin.get( 'readme.txt' ) || '' )
	.toString( 'utf8' )
	.match( /^Stable tag:\s*(\S+)/m ) || [] )[ 1 ];
if ( stable !== version ) {
	fail(
		`readme.txt says Stable tag ${ stable }, the header says ${ version }.`
	);
}

const tag = path.join( svnPath, 'tags', version );
if ( fs.existsSync( tag ) ) {
	fail(
		`tags/${ version } already exists. Tags are never changed: raise the version instead.`
	);
}

const trunk = path.join( svnPath, 'trunk' );
emptyKeepingSvn( trunk );
writeAll( plugin, trunk );
fs.mkdirSync( tag, { recursive: true } );
writeAll( plugin, tag );

const assets = path.join( svnPath, 'assets' );
fs.mkdirSync( assets, { recursive: true } );
const pictures = fs.existsSync( ASSETS )
	? fs
			.readdirSync( ASSETS )
			.filter( ( name ) =>
				/^(icon|banner|screenshot)-[\w-]+\.(png|jpg|gif|svg)$/.test(
					name
				)
			)
	: [];
for ( const name of pictures ) {
	fs.copyFileSync( path.join( ASSETS, name ), path.join( assets, name ) );
}
const blueprint = path.join( ASSETS, 'blueprints', 'blueprint.json' );
if ( fs.existsSync( blueprint ) ) {
	fs.mkdirSync( path.join( assets, 'blueprints' ), { recursive: true } );
	fs.copyFileSync(
		blueprint,
		path.join( assets, 'blueprints', 'blueprint.json' )
	);
}

process.stdout.write(
	[
		`Staged Datelark ${ version }:`,
		`  trunk/ and tags/${ version }/: ${ plugin.size } files`,
		`  assets/: ${ pictures.length } pictures${
			fs.existsSync( blueprint ) ? ' and the Playground blueprint' : ''
		}`,
		'',
	].join( '\n' )
);
const missing = [ 'icon-', 'banner-' ].filter(
	( prefix ) => ! pictures.some( ( name ) => name.startsWith( prefix ) )
);
if ( missing.length ) {
	process.stdout.write(
		`Warning: no ${ missing
			.map( ( prefix ) => `${ prefix }*.png` )
			.join(
				' or '
			) } in .wordpress-org/. The store page will use the default ones.\n`
	);
}
process.stdout.write(
	'Next: in the checkout, run svn add --force trunk tags assets, svn rm each file svn status marks with "!", check svn status, then svn commit. See docs/release.md.\n'
);
