/**
 * Tests for the importer screen's helpers: counts and the CSV report.
 */
import { describe, expect, it } from 'vitest';

import {
	actionLabel,
	calendarNote,
	countNoPosition,
	csvCell,
	notes,
	reportCsv,
	sumCounts,
	sumSeo,
} from '../../src/admin/importer/helpers';

describe( 'sumCounts', () => {
	it( 'counts items per type and action', () => {
		expect(
			sumCounts( [
				{ type: 'event', action: 'create' },
				{ type: 'event', action: 'create' },
				{ type: 'event', action: 'kept' },
				{ type: 'venue', action: 'unchanged' },
			] )
		).toEqual( {
			event: { create: 2, kept: 1 },
			venue: { unchanged: 1 },
		} );
	} );
} );

describe( 'sumSeo', () => {
	it( 'counts events per SEO plugin', () => {
		expect(
			sumSeo( [
				{ seo: [ 'yoast' ] },
				{ seo: [ 'yoast', 'rank_math' ] },
				{ seo: [] },
				{},
			] )
		).toEqual( { yoast: 2, rank_math: 1 } );
	} );
} );

describe( 'countNoPosition', () => {
	it( 'counts venues with no map position', () => {
		expect(
			countNoPosition( [
				{ no_position: true },
				{ no_position: false },
				{},
			] )
		).toBe( 1 );
	} );
} );

describe( 'notes', () => {
	it( 'puts the repeat rule before the warnings', () => {
		expect(
			notes( {
				repeat: { kept: true, message: 'Repeat rule kept.' },
				warnings: [ { message: 'One' } ],
			} )
		).toEqual( [ 'Repeat rule kept.', 'One' ] );
		expect( notes( { repeat: null, warnings: [] } ) ).toEqual( [] );
	} );
} );

describe( 'csvCell', () => {
	it( 'quotes cells and doubles quotes', () => {
		expect( csvCell( 'Say "hi", all' ) ).toBe( '"Say ""hi"", all"' );
	} );

	it( 'stops spreadsheet formulas', () => {
		expect( csvCell( '=HYPERLINK("x")' ) ).toBe( '"\'=HYPERLINK(""x"")"' );
		expect( csvCell( '+1' ) ).toBe( '"\'+1"' );
	} );

	it( 'writes empty values as empty cells', () => {
		expect( csvCell( undefined ) ).toBe( '""' );
		expect( csvCell( 0 ) ).toBe( '"0"' );
	} );
} );

describe( 'reportCsv', () => {
	it( 'has a header and one row per copy, with notes joined', () => {
		const csv = reportCsv( [
			{
				type: 'event',
				old_id: 12,
				new_id: 40,
				title: 'Summer fair',
				status: 'publish',
				action: 'imported',
				link: 'https://example.com/events/summer-fair/',
				edit: 'https://example.com/wp-admin/post.php?post=40',
				warnings: [ { message: 'One' }, { message: 'Two' } ],
			},
		] );
		const lines = csv.trim().split( '\r\n' );
		expect( lines ).toHaveLength( 2 );
		expect( lines[ 0 ] ).toBe(
			'"type","old_id","new_id","title","status","action","link","edit","notes"'
		);
		expect( lines[ 1 ] ).toContain( '"Summer fair"' );
		expect( lines[ 1 ] ).toContain( '"One | Two"' );
	} );
} );

describe( 'actionLabel', () => {
	it( 'names the kept-your-changes case plainly', () => {
		expect( actionLabel( 'kept' ) ).toBe( 'Kept your changes' );
		expect( actionLabel( 'something-new' ) ).toBe( 'something-new' );
	} );
} );

describe( 'calendarNote', () => {
	const none = { listed: false, page: null };

	it( 'says what the old address shows when nothing is there', () => {
		expect( calendarNote( none, true ) ).toContain( 'the list of events' );
		expect( calendarNote( none, false ) ).toContain( 'is not found' );
		expect( calendarNote( { listed: true, page: null }, false ) ).toContain(
			'the list of events'
		);
	} );

	it( 'tells a published page from a draft', () => {
		expect(
			calendarNote( { ...none, page: { published: true } }, true )
		).toContain( 'Your own page' );
		expect(
			calendarNote( { ...none, page: { published: false } }, true )
		).toContain( 'Publish it' );
	} );
} );
