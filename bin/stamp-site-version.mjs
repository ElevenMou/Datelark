/**
 * Writes the version in package.json into the landing page, in the search data
 * and in every <span data-version>. The "Landing page" workflow runs it, so
 * the published page always names the current version.
 *
 * node bin/stamp-site-version.mjs
 */
import { readFileSync, writeFileSync } from 'node:fs';

const root = new URL( '../', import.meta.url );
const page = new URL( 'site/index.html', root );
const { version } = JSON.parse(
	readFileSync( new URL( 'package.json', root ), 'utf8' )
);

let html = readFileSync( page, 'utf8' );
for ( const place of [
	/("softwareVersion": ")[^"]*(")/g,
	/(<span data-version>)[^<]*(<\/span>)/g,
] ) {
	if ( ! html.match( place ) ) {
		throw new Error( `site/index.html has no place for ${ place }` );
	}
	html = html.replace(
		place,
		( all, before, after ) => before + version + after
	);
}
writeFileSync( page, html );
