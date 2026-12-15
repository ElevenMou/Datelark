/**
 * Unit tests for turning server field values into bound block attributes.
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	attributeValues,
	contextEventId,
} from '../../src/editor/bindings/values';

const FIELDS = [
	{ field: 'venue', label: 'Venue name', kind: 'text' },
	{ field: 'cost', label: 'Cost', kind: 'text' },
	{ field: 'google', label: 'Add to Google Calendar link', kind: 'url' },
];

const bind = ( attribute, field ) => ( {
	[ attribute ]: { source: 'datelark/event', args: { field } },
} );

describe( 'attributeValues', () => {
	it( 'returns nothing while values load, so blocks keep their own text', () => {
		expect(
			attributeValues( bind( 'content', 'venue' ), undefined, FIELDS )
		).toEqual( {} );
	} );

	it( 'escapes text for rich text', () => {
		expect(
			attributeValues(
				bind( 'content', 'venue' ),
				{ venue: 'Tom & Jerry <b>' },
				FIELDS
			)
		).toEqual( { content: 'Tom &amp; Jerry &lt;b>' } );
	} );

	it( 'shows the field name when the event has no value', () => {
		expect(
			attributeValues( bind( 'content', 'cost' ), { cost: '' }, FIELDS )
		).toEqual( { content: 'Cost' } );
	} );

	it( 'passes links through and leaves an empty link empty', () => {
		const url =
			'https://calendar.google.com/calendar/render?action=TEMPLATE&text=A';
		expect(
			attributeValues( bind( 'url', 'google' ), { google: url }, FIELDS )
		).toEqual( { url } );
		expect(
			attributeValues( bind( 'url', 'google' ), { google: '' }, FIELDS )
		).toEqual( { url: '' } );
	} );

	it( 'ignores unknown fields', () => {
		expect(
			attributeValues( bind( 'content', 'nope' ), { nope: 'x' }, FIELDS )
		).toEqual( {} );
	} );
} );

describe( 'contextEventId', () => {
	it( 'uses the event in context, or 0 for the newest event', () => {
		expect(
			contextEventId( { postType: 'datelark_event', postId: 12 } )
		).toBe( 12 );
		expect( contextEventId( { postType: 'page', postId: 3 } ) ).toBeNull();
		expect( contextEventId( {} ) ).toBe( 0 );
	} );
} );

describe( 'links and places', () => {
	it( 'puts only link fields into links', () => {
		expect(
			attributeValues( bind( 'url', 'venue' ), { venue: 'Hall' }, FIELDS )
		).toEqual( { url: '' } );
	} );

	it( 'shows field names outside events and the newest event in templates', () => {
		expect( contextEventId( { postType: 'post', postId: 4 } ) ).toBeNull();
		expect(
			contextEventId( { postType: 'wp_template', postId: 'tt5//single' } )
		).toBe( 0 );
	} );
} );
