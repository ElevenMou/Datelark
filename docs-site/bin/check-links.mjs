// Fails when a page of the built docs links to a docs page or #anchor that does not exist.
// Usage: node docs-site/bin/check-links.mjs docs-site/dist
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

const BASE = '/Datelark/docs/';
const dist = process.argv[ 2 ] || 'dist';

const files = [];
const walk = ( dir ) => {
	for ( const name of readdirSync( dir ) ) {
		const path = join( dir, name );
		if ( statSync( path ).isDirectory() ) {
			walk( path );
		} else if ( name.endsWith( '.html' ) ) {
			files.push( path );
		}
	}
};
walk( dist );

const pages = new Map();
for ( const file of files ) {
	const url = BASE + relative( dist, file ).replace( /\\/g, '/' ).replace( /index\.html$/, '' );
	const ids = new Set( [ ...readFileSync( file, 'utf8' ).matchAll( /\sid="([^"]+)"/g ) ].map( ( m ) => m[ 1 ] ) );
	pages.set( url, ids );
}

const broken = [];
for ( const file of files ) {
	for ( const [ , href ] of readFileSync( file, 'utf8' ).matchAll( /href="(\/Datelark\/docs\/[^"]*)"/g ) ) {
		const [ path, anchor ] = href.replace( /&amp;/g, '&' ).split( '#' );
		if ( /\.\w+$/.test( path ) || path.includes( '/_astro/' ) || path.includes( '/pagefind/' ) ) {
			continue;
		}
		if ( ! pages.has( path ) || ( anchor && ! pages.get( path ).has( anchor ) ) ) {
			broken.push( `${ relative( dist, file ) } -> ${ href }` );
		}
	}
}

if ( broken.length ) {
	console.error( [ ...new Set( broken ) ].join( '\n' ) );
	console.error( `${ broken.length } broken link(s).` );
	process.exit( 1 );
}
console.log( `Checked ${ files.length } pages: no broken links.` );
