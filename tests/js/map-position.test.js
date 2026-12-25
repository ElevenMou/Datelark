/**
 * Tests for reading a venue's map position from typed text and map links.
 */
import { describe, expect, it } from 'vitest';

import {
	formatPosition,
	mapSearchUrl,
	parsePosition,
} from '../../src/shared/map-position';

const HALL = { lat: 33.5931, lng: -7.6203 };
const OSM = 'https://www.openstreetmap.org';
const GOOGLE = 'https://www.google.com/maps';

describe( 'parsePosition', () => {
	it.each( [
		'33.5931, -7.6203',
		'33.5931,-7.6203',
		'  33.5931   -7.6203 ',
		'33.5931; -7.6203',
		'(33.5931, -7.6203)',
		'+33.5931, \u22127.6203',
		'\u200e33.5931, -7.6203\u200f',
		'33.59310000004, -7.62030000001',
		// OpenStreetMap: marker, "Show address", address bar, embed code.
		`${ OSM }/?mlat=33.5931&mlon=-7.6203#map=19/48.1/2.2`,
		`${ OSM }/search?lat=33.5931&lon=-7.6203&zoom=17#map=17/33.6/-7.7`,
		`${ OSM }/#map=17/33.5931/-7.6203`,
		`${ OSM }/#map=17/33.5931/-7.6203&layers=N`,
		`${ OSM }/#layers=N&map=17.5/33.5931/-7.6203`,
		`${ OSM }/node/123456#map=19/33.5931/-7.6203`,
		`${ OSM }/export/embed.html?bbox=-7.7%2C33.5%2C-7.6%2C33.6&layer=mapnik&marker=33.5931%2C-7.6203`,
		'openstreetmap.org/#map=17/33.5931/-7.6203',
		'https://osm.org/?mlat=33.5931&mlon=-7.6203',
		// Google Maps: the place wins over the middle of the map.
		`${ GOOGLE }/place/City+Hall/@33.6,-7.7,17z/data=!3m1!4b1!4m6!3m5!1s0xda7d:0x1!8m2!3d33.5931!4d-7.6203!16s%2Fg%2F1x?entry=ttu`,
		`${ GOOGLE }/place/City+Hall/data=!4m2!3m1!3d1.5!4d2.5!3m2!3d33.5931!4d-7.6203`,
		`${ GOOGLE }/place/33.5931,-7.6203/@33.6,-7.7,17z`,
		`${ GOOGLE }/search/33.5931,+-7.6203?sa=X`,
		`${ GOOGLE }/@33.5931,-7.6203,17z`,
		`${ GOOGLE }/@33.5931,-7.6203,3a,75y,90t/data=!3m6`,
		`${ GOOGLE }?q=33.5931,-7.6203`,
		`${ GOOGLE }/search/?api=1&query=33.5931%2C-7.6203`,
		`${ GOOGLE }?ll=33.5931,-7.6203&z=12`,
		'https://maps.google.com/?q=33.5931,-7.6203',
		'https://maps.google.co.uk/maps?ll=33.5931,-7.6203',
		'https://www.google.co.ma/maps/@33.5931,-7.6203,17z',
		'www.google.fr/maps/@33.5931,-7.6203,17z?hl=fr',
	] )( 'reads %s', ( text ) => {
		expect( parsePosition( text ) ).toEqual( HALL );
	} );

	it( 'reads whole numbers, the equator and both ends of the world', () => {
		for ( const [ text, lat, lng ] of [
			[ '33, -7', 33, -7 ],
			[ '0, 32.58', 0, 32.58 ],
			[ '51.4779, 0', 51.4779, 0 ],
			[ '-90, 180', -90, 180 ],
			[ '-33.8568, 151.2153', -33.8568, 151.2153 ],
		] ) {
			expect( parsePosition( text ) ).toEqual( { lat, lng } );
		}
		expect( Object.is( parsePosition( '-0, 5' ).lat, 0 ) ).toBe( true );
	} );

	it( 'takes nothing as no position', () => {
		expect( parsePosition( '' ) ).toBeNull();
		expect( parsePosition( ' \u200e ' ) ).toBeNull();
	} );

	it.each( [
		[ 'short', 'https://maps.app.goo.gl/AbCdEf123' ],
		[ 'short', 'maps.app.goo.gl/AbCdEf123' ],
		[ 'short', 'https://goo.gl/maps/AbCdEf123' ],
		[ 'short', 'https://osm.org/go/ebkZ9H--?m=' ],
		[ 'short', `${ OSM }/go/ebkZ9H--` ],
		[ 'place', OSM ],
		[ 'place', `${ OSM }/directions?from=1,2&to=3,4#map=12/33.5/-7.6` ],
		[ 'place', `${ GOOGLE }/dir/33.5,-7.6/33.6,-7.7/@33.55,-7.65,13z` ],
		[ 'place', `${ GOOGLE }?q=City+Hall+Casablanca` ],
		[ 'place', `${ GOOGLE }/place/City+Hall` ],
		[ 'comma', '33,5931, -7,6203' ],
		[ 'comma', '33,5931 -7,6203' ],
		[ 'comma', '33,5931; -7,6203' ],
		[ 'comma', '33,5931' ],
		[ 'range', '91, 5' ],
		[ 'range', '-7.6203, 181' ],
		[ 'range', '120.5, 14.6' ],
		[ 'format', '0, 0' ],
		[ 'format', '33.5931' ],
		[ 'format', '33.5931, -7.6203, 17' ],
		[ 'format', '33°35′35″N 7°37′13″W' ],
		[ 'format', '12 Park Lane, Casablanca' ],
		[ 'format', 'https://example.com/#map=17/33.5931/-7.6203' ],
		[ 'format', 'https://google.com.evil.example/maps/@33.5,-7.6,17z' ],
		[ 'format', 'https://www.google.com/search?q=33.5931,-7.6203' ],
		[ 'format', 'javascript:alert(1)' ],
	] )( 'refuses as %s: %s', ( error, text ) => {
		expect( parsePosition( text ) ).toEqual( { error } );
	} );

	it( 'survives a badly encoded link', () => {
		expect(
			parsePosition( `${ GOOGLE }/place/100%/@33.5931,-7.6203,17z` )
		).toEqual( HALL );
	} );
} );

describe( 'formatPosition', () => {
	it( 'shows a position, and nothing for one never saved', () => {
		expect( formatPosition( 33.5931, -7.6203 ) ).toBe( '33.5931, -7.6203' );
		expect( formatPosition( 0, 32.58 ) ).toBe( '0, 32.58' );
		expect( formatPosition( 0, 0 ) ).toBe( '' );
		expect( formatPosition( null, null ) ).toBe( '' );
		expect( formatPosition( undefined, undefined ) ).toBe( '' );
	} );
} );

describe( 'mapSearchUrl', () => {
	const query = ( title, meta ) => {
		const url = mapSearchUrl( title, meta );
		return url && new URL( url ).searchParams.get( 'query' );
	};

	it( 'looks for the name and the whole address', () => {
		expect( mapSearchUrl( 'City Hall', { _datelark_city: 'Reims' } ) ).toBe(
			'https://www.google.com/maps/search/?api=1&query=City+Hall%2C+Reims'
		);
		expect(
			query( ' Salle Élan ', {
				_datelark_address: "12 Rue d'Été & Co #3",
				_datelark_city: ' Reims ',
				_datelark_region: '',
				_datelark_postcode: '51100',
				_datelark_country: 'France',
			} )
		).toBe( "Salle Élan, 12 Rue d'Été & Co #3, Reims, 51100, France" );
		expect( query( '', { _datelark_postcode: '51100' } ) ).toBe( '51100' );
		expect( query( undefined, { _datelark_city: 'Reims' } ) ).toBe(
			'Reims'
		);
	} );

	it( 'has no link without a place to look for', () => {
		expect( mapSearchUrl( 'City Hall', {} ) ).toBe( '' );
		expect( mapSearchUrl( 'City Hall', undefined ) ).toBe( '' );
		expect(
			mapSearchUrl( 'City Hall', {
				_datelark_city: ' ',
				_datelark_country: 'France',
			} )
		).toBe( '' );
	} );

	it( 'never cuts a long address', () => {
		const street = 'é'.repeat( 330 );
		expect(
			query( 'The long name of a hall', { _datelark_address: street } )
		).toBe( street );
		expect(
			mapSearchUrl( '', { _datelark_address: 'é'.repeat( 400 ) } )
		).toBe( '' );
	} );
} );
