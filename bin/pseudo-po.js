/**
 * Turns a POT file into a pseudo-translation, for finding words that never
 * reach the translation functions: every translated string is wrapped in
 * "⟦" and "⟧", so English text left on a page is easy to spot.
 *
 * Usage: node bin/pseudo-po.js languages/datelark.pot out/datelark-fr_FR.po
 * Then make the .mo and JSON files with `wp i18n make-mo` and
 * `wp i18n make-json` (see docs/testing.md).
 */
const fs = require( 'fs' );

const [ , , input, output ] = process.argv;
if ( ! input || ! output ) {
	process.stderr.write( 'Usage: node bin/pseudo-po.js <in.pot> <out.po>\n' );
	process.exit( 1 );
}

/**
 * Wraps one PO string, keeping placeholders such as %s, %1$d and HTML tags.
 *
 * @param {string} text String.
 * @return {string} Wrapped body.
 */
const wrap = ( text ) => ( text === '' ? '' : `⟦${ text }⟧` );

const lines = fs.readFileSync( input, 'utf8' ).split( /\r?\n/ );
const out = [];
let id = [];
let plural = null;
let mode = '';

const flush = () => {
	const single = id.join( '' );
	if ( mode === 'msgid' || mode === 'msgid_plural' ) {
		if ( plural === null ) {
			out.push( `msgstr ${ JSON.stringify( wrap( single ) ) }` );
		} else {
			out.push( `msgstr[0] ${ JSON.stringify( wrap( single ) ) }` );
			out.push( `msgstr[1] ${ JSON.stringify( wrap( plural ) ) }` );
		}
	}
};

for ( let i = 0; i < lines.length; i++ ) {
	const line = lines[ i ];
	if ( line.startsWith( 'msgid_plural ' ) ) {
		mode = 'msgid_plural';
		plural = JSON.parse( line.slice( 13 ) );
		out.push( line );
		continue;
	}
	if ( line.startsWith( 'msgid ' ) ) {
		mode = 'msgid';
		id = [ JSON.parse( line.slice( 6 ) ) ];
		plural = null;
		out.push( line );
		continue;
	}
	if ( line.startsWith( 'msgstr' ) ) {
		// The header (empty msgid) keeps its own value, with French plural rules.
		if ( id.join( '' ) === '' ) {
			out.push( line );
			out.push( '"Language: fr_FR\\n"' );
			out.push( '"Plural-Forms: nplurals=2; plural=(n > 1);\\n"' );
			mode = 'header';
			continue;
		}
		flush();
		mode = 'skip';
		continue;
	}
	if ( line.startsWith( '"' ) ) {
		if ( mode === 'msgid' ) {
			id.push( JSON.parse( line ) );
		} else if ( mode === 'msgid_plural' ) {
			plural += JSON.parse( line );
		}
		if ( mode !== 'skip' ) {
			out.push( line );
		}
		continue;
	}
	out.push( line );
}

fs.writeFileSync( output, out.join( '\n' ) );
