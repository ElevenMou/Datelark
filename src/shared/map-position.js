/**
 * Reads a map position from text: "latitude, longitude", or a full link
 * copied from OpenStreetMap or Google Maps. Only the text is read; no link is
 * ever opened. The server checks the numbers again (VenueMap::pair()).
 */

const NUMBER = '[-+]?\\d{1,3}(?:\\.\\d+)?';
const PAIR = new RegExp( `^(${ NUMBER })\\s*(?:[,;]\\s*|\\s)(${ NUMBER })$` );
// "33,5931, -7,6203": decimal commas.
const COMMAS =
	/^[-+]?\d{1,3},\d+(?:\s*[;,]\s*|\s+)[-+]?\d{1,3},\d+$|^[-+]?\d{1,3},\d+$/;

/**
 * A position from two numbers.
 *
 * @param {string|number} lat Latitude.
 * @param {string|number} lng Longitude.
 * @return {{lat: number, lng: number}|{error: string}} Position, or "range" or "format".
 */
function position( lat, lng ) {
	// 6 decimals are about 10 cm. Adding 0 turns -0 into 0.
	const round = ( value ) => Math.round( Number( value ) * 1e6 ) / 1e6 + 0;
	const result = { lat: round( lat ), lng: round( lng ) };
	if ( Math.abs( result.lat ) > 90 || Math.abs( result.lng ) > 180 ) {
		return { error: 'range' };
	}
	// 0, 0 is a point in the sea, and what an empty position reads as.
	return result.lat || result.lng ? result : { error: 'format' };
}

/**
 * A position from "latitude, longitude", or null when the text is not that.
 *
 * @param {?string} text Text.
 * @return {?Object} From position().
 */
function pair( text ) {
	const match = PAIR.exec( ( text || '' ).trim() );
	return match && position( match[ 1 ], match[ 2 ] );
}

/**
 * Decodes "%2C" and the like, leaving broken codes as they are.
 *
 * @param {string} text Text.
 * @return {string} Decoded text.
 */
function decode( text ) {
	try {
		return decodeURIComponent( text );
	} catch {
		return text;
	}
}

/**
 * The position in an OpenStreetMap address: its marker, else the map's middle.
 *
 * @param {URL} url Address.
 * @return {?Object} From position().
 */
function fromOpenStreetMap( url ) {
	const query = url.searchParams;
	if ( query.has( 'mlat' ) && query.has( 'mlon' ) ) {
		return pair( `${ query.get( 'mlat' ) },${ query.get( 'mlon' ) }` );
	}
	// "Show address" in the map's own menu.
	if ( query.has( 'lat' ) && query.has( 'lon' ) ) {
		return pair( `${ query.get( 'lat' ) },${ query.get( 'lon' ) }` );
	}
	if ( query.has( 'marker' ) ) {
		return pair( query.get( 'marker' ) );
	}
	const middle = new RegExp(
		`[#&]map=[\\d.]+/(${ NUMBER })/(${ NUMBER })(?=&|$)`
	).exec( decode( url.hash ) );
	return middle && position( middle[ 1 ], middle[ 2 ] );
}

/**
 * The position in a Google Maps address: the place's own, else a searched
 * position, else the map's middle.
 *
 * @param {URL} url Address.
 * @return {?Object} From position().
 */
function fromGoogle( url ) {
	const path = decode( url.pathname.replace( /\+/g, ' ' ) );
	// The last place in the link is the open one; earlier ones are the search
	// it was found with.
	const place = [
		...path.matchAll(
			new RegExp( `!3d(${ NUMBER })!4d(${ NUMBER })(?![\\d.])`, 'g' )
		),
	].pop();
	if ( place ) {
		return position( place[ 1 ], place[ 2 ] );
	}
	for ( const key of [ 'q', 'query' ] ) {
		const found = pair( url.searchParams.get( key ) );
		if ( found ) {
			return found;
		}
	}
	const searched = /\/maps\/(?:place|search)\/([^/]+)/.exec( path );
	const middle = new RegExp( `/@(${ NUMBER }),(${ NUMBER }),` ).exec( path );
	return (
		pair( searched?.[ 1 ] ) ||
		( middle && position( middle[ 1 ], middle[ 2 ] ) ) ||
		pair( url.searchParams.get( 'll' ) ) ||
		pair( url.searchParams.get( 'center' ) )
	);
}

/**
 * Reads what was typed or pasted.
 *
 * @param {string} text Text.
 * @return {?{lat: number, lng: number}|{error: string}} Position; null when
 * empty; or what is wrong: "short" (a short link), "place" (a map link
 * without a position), "comma" (decimal commas), "range" or "format".
 */
export function parsePosition( text ) {
	const clean = text
		// Invisible direction marks, copied along from right-to-left pages.
		.replace( /[\u200b\u200e\u200f\u202a-\u202e\u2066-\u2069\ufeff]/g, '' )
		.replace( /\u2212/g, '-' )
		.trim();
	if ( ! clean ) {
		return null;
	}
	if ( ! /[a-z]/i.test( clean ) ) {
		const numbers = clean.replace( /^\(\s*(.*?)\s*\)$/, '$1' );
		if ( COMMAS.test( numbers ) ) {
			return { error: 'comma' };
		}
		return pair( numbers ) || { error: 'format' };
	}

	let url;
	try {
		url = new URL(
			/^https?:\/\//i.test( clean ) ? clean : `https://${ clean }`
		);
	} catch {
		return { error: 'format' };
	}
	const host = url.hostname.replace( /^www\./, '' );
	const { pathname } = url;
	if (
		host === 'goo.gl' ||
		host === 'maps.app.goo.gl' ||
		host === 'g.co' ||
		host === 'share.google' ||
		( /^(?:osm|openstreetmap)\.org$/.test( host ) &&
			pathname.startsWith( '/go/' ) )
	) {
		return { error: 'short' };
	}

	// The way between two places is not the position of one.
	const isRoute = /^\/(?:maps\/)?dir(?:ections)?(?:\/|$)/.test( pathname );
	if ( /^(?:osm|openstreetmap)\.org$/.test( host ) ) {
		return ( ! isRoute && fromOpenStreetMap( url ) ) || { error: 'place' };
	}
	if (
		/^maps\.google\.[a-z]{2,3}(?:\.[a-z]{2})?$/.test( host ) ||
		( /^google\.[a-z]{2,3}(?:\.[a-z]{2})?$/.test( host ) &&
			/^\/maps(?:\/|$)/.test( pathname ) )
	) {
		return ( ! isRoute && fromGoogle( url ) ) || { error: 'place' };
	}
	return { error: 'format' };
}

/**
 * The address of a Google Maps search for a venue, to look its position up
 * by hand. It needs no key:
 * https://developers.google.com/maps/documentation/urls/get-started
 *
 * @param {string}  title Venue name.
 * @param {?Object} meta  Venue meta.
 * @return {string} Address, or an empty string when the venue has no street, city or postcode, or too long an address.
 */
export function mapSearchUrl( title, meta ) {
	const text = ( key ) =>
		String( meta?.[ `_datelark_${ key }` ] || '' ).trim();
	if ( ! text( 'address' ) && ! text( 'city' ) && ! text( 'postcode' ) ) {
		return '';
	}
	const address = [ 'address', 'city', 'region', 'postcode', 'country' ]
		.map( text )
		.filter( Boolean );
	const url = ( parts ) =>
		'https://www.google.com/maps/search/?' +
		new URLSearchParams( { api: 1, query: parts.join( ', ' ) } );
	const name = ( title || '' ).trim();
	return (
		[ [ name, ...address ].filter( Boolean ), address ]
			.map( url )
			.find( ( link ) => link.length <= 2048 ) || ''
	);
}

/**
 * A saved position as text, or an empty string. The REST API gives 0 for a
 * number that was never saved.
 *
 * @param {?number} lat Latitude.
 * @param {?number} lng Longitude.
 * @return {string} "latitude, longitude".
 */
export function formatPosition( lat, lng ) {
	return lat || lng ? `${ lat || 0 }, ${ lng || 0 }` : '';
}
