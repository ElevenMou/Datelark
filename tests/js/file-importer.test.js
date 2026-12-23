/**
 * Tests for the helpers of importing a file.
 */
import { describe, expect, it } from 'vitest';

import {
	assignColumn,
	countActions,
	fieldsByColumn,
	fileActionLabel,
	fileProblem,
	fileReportCsv,
	missingFields,
	readBothWays,
	refusedLabel,
	runSummary,
} from '../../src/admin/file-importer/helpers';

describe( 'column match', () => {
	it( 'shows the field of each column', () => {
		expect( fieldsByColumn( { title: 2, cost: 0 }, 3 ) ).toEqual( [
			'cost',
			'',
			'title',
		] );
	} );

	it( 'moves a field from one column to another', () => {
		const map = { title: 0, venue: 1 };
		expect( assignColumn( map, 1, 'title' ) ).toEqual( { title: 1 } );
		expect( assignColumn( map, 0, '' ) ).toEqual( { venue: 1 } );
		expect( map ).toEqual( { title: 0, venue: 1 } );
	} );

	it( 'names required fields without a column, also when it is column 0', () => {
		expect(
			missingFields( { title: 0 }, [ 'title', 'start_date' ] )
		).toEqual( [ 'start_date' ] );
	} );
} );

describe( 'readBothWays', () => {
	it( 'writes the same date with the day or the month first', () => {
		expect( readBothWays( '03/04/2027', 'en-GB' ) ).toEqual( {
			dmy: '3 April 2027',
			mdy: '4 March 2027',
		} );
		expect( readBothWays( '3.4.2027 19:00', 'en-GB' ).dmy ).toBe(
			'3 April 2027'
		);
	} );
} );

describe( 'fileProblem', () => {
	it( 'accepts a CSV file and refuses other types and sizes', () => {
		expect( fileProblem( { name: 'A.CSV', size: 10 }, 100 ) ).toBe( '' );
		expect( fileProblem( { name: 'a.xlsx', size: 10 }, 100 ) ).toContain(
			'.csv'
		);
		expect(
			fileProblem( { name: 'a.csv', size: 5242881 }, 5242880 )
		).toContain( '5 MB' );
	} );
} );

describe( 'results', () => {
	it( 'counts actions', () => {
		expect(
			countActions( [
				{ action: 'create' },
				{ action: 'kept' },
				{ action: 'create' },
			] )
		).toEqual( { create: 2, kept: 1 } );
	} );

	it( 'says what will happen and what happened', () => {
		expect( fileActionLabel( 'create' ) ).toBe( 'New' );
		expect( fileActionLabel( 'create', true ) ).toBe( 'Added' );
	} );

	it( 'sums up a past import', () => {
		expect( runSummary( { counts: { create: 1 }, refused_all: 0 } ) ).toBe(
			'1 event added'
		);
		expect( runSummary( { counts: { update: 2 }, refused_all: 3 } ) ).toBe(
			'0 events added, 2 updated, 3 rows refused'
		);
	} );

	it( 'writes a report in row order that no spreadsheet runs as a formula', () => {
		const csv = fileReportCsv(
			[
				{
					row: 3,
					title: '=HYPERLINK("x")',
					when: '1 May 2027',
					action: 'create',
					notes: [ 'One.', 'Two.' ],
					edit: '',
				},
			],
			[ { row: 2, title: '+1', reason: 'No date.' } ],
			false
		);
		const lines = csv.split( '\r\n' );
		expect( lines[ 1 ] ).toBe( '"2","\'+1","","Refused","No date.",""' );
		expect( lines[ 2 ] ).toBe(
			'"3","\'=HYPERLINK(""x"")","1 May 2027","New","One. Two.",""'
		);
	} );
} );

describe( 'calendar files', () => {
	it( 'are accepted, but not inside a .zip file', () => {
		expect( fileProblem( { name: 'Club.ICS', size: 10 }, 100 ) ).toBe( '' );
		expect( fileProblem( { name: 'a.ical', size: 10 }, 100 ) ).toBe( '' );
		expect( fileProblem( { name: 'all.ics.zip', size: 10 } ) ).toContain(
			'Unzip'
		);
	} );

	it( 'have events and lines where a CSV file has rows', () => {
		expect( refusedLabel( 1, true ) ).toBe( '1 event refused' );
		expect( refusedLabel( 2, false ) ).toBe( '2 rows refused' );
		expect(
			runSummary( {
				format: 'ics',
				counts: { create: 3 },
				refused_all: 2,
			} )
		).toBe( '3 events added, 2 events refused' );
		expect( fileReportCsv( [], [], false, true ) ).toContain( '"line"' );
		expect( fileReportCsv( [], [], false ) ).toContain( '"row"' );
	} );
} );
