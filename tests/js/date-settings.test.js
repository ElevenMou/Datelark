/**
 * Unit tests for the date picker settings and stored time helpers.
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	dateOrderFromFormat,
	defaultTimes,
	fromPicker,
	is12HourFormat,
	isValidRange,
	isValidWebAddress,
	pickerSettings,
	shiftEnd,
	toPicker,
	wholeDay,
} from '../../src/shared/date-settings';

describe( 'is12HourFormat', () => {
	it.each( [
		[ 'g:i a', true ], // English default.
		[ 'h:i A', true ],
		[ 'H:i', false ], // French and Arabic defaults.
		[ 'G \\h i \\m\\i\\n', false ], // French style with escaped letters.
		[ '', false ],
	] )( '%s gives %s', ( format, expected ) => {
		expect( is12HourFormat( format ) ).toBe( expected );
	} );
} );

describe( 'dateOrderFromFormat', () => {
	it.each( [
		[ 'F j, Y', 'mdy' ], // English default.
		[ 'j F Y', 'dmy' ], // French default.
		[ 'd/m/Y', 'dmy' ],
		[ 'Y-m-d', 'ymd' ],
		[ 'm/d/Y', 'mdy' ],
		[ 'j \\d\\e F \\d\\e Y', 'dmy' ], // Spanish style with escaped "de".
		[ 'l', 'dmy' ], // Unclear: falls back.
	] )( '%s gives %s', ( format, expected ) => {
		expect( dateOrderFromFormat( format ) ).toBe( expected );
	} );
} );

describe( 'pickerSettings', () => {
	it( 'reads the formats and the first day of the week', () => {
		expect(
			pickerSettings( {
				formats: { time: 'H:i', date: 'j F Y' },
				l10n: { startOfWeek: 6 },
			} )
		).toEqual( { is12Hour: false, dateOrder: 'dmy', startOfWeek: 6 } );
	} );

	it( 'has safe defaults', () => {
		expect( pickerSettings( undefined ) ).toEqual( {
			is12Hour: false,
			dateOrder: 'dmy',
			startOfWeek: 0,
		} );
	} );
} );

describe( 'toPicker and fromPicker', () => {
	it( 'convert between the stored and picker formats', () => {
		expect( toPicker( '2027-03-14 19:30:00' ) ).toBe(
			'2027-03-14T19:30:00'
		);
		expect( fromPicker( '2027-03-14T19:30:00' ) ).toBe(
			'2027-03-14 19:30:00'
		);
		expect( fromPicker( '2027-03-14T19:30' ) ).toBe(
			'2027-03-14 19:30:00'
		);
	} );

	it( 'handle empty and bad values', () => {
		expect( toPicker( '' ) ).toBeNull();
		expect( fromPicker( 'soon' ) ).toBe( '' );
	} );

	it( 'never shift the time on a daylight-saving night', () => {
		// 28 March 2027 02:30 does not exist in Paris; the wall time is kept anyway.
		expect( fromPicker( '2027-03-28T02:30:00' ) ).toBe(
			'2027-03-28 02:30:00'
		);
	} );
} );

describe( 'shiftEnd', () => {
	it( 'keeps the length of the event', () => {
		expect(
			shiftEnd(
				'2027-03-14 19:00:00',
				'2027-03-15 09:30:00',
				'2027-03-14 21:00:00'
			)
		).toBe( '2027-03-15 11:30:00' );
	} );

	it( 'crosses a month end', () => {
		expect(
			shiftEnd(
				'2027-03-14 22:00:00',
				'2027-03-31 23:00:00',
				'2027-03-15 01:00:00'
			)
		).toBe( '2027-04-01 02:00:00' );
	} );

	it( 'keeps the end when there is nothing to shift from', () => {
		expect( shiftEnd( '', '2027-03-15 09:30:00', '' ) ).toBe( '' );
	} );
} );

describe( 'defaultTimes', () => {
	it( 'starts at the next whole hour and lasts one hour', () => {
		expect( defaultTimes( new Date( 2027, 2, 14, 18, 25 ) ) ).toEqual( {
			start: '2027-03-14 19:00:00',
			end: '2027-03-14 20:00:00',
		} );
	} );

	it( 'rolls over midnight', () => {
		expect( defaultTimes( new Date( 2027, 11, 31, 23, 10 ) ) ).toEqual( {
			start: '2028-01-01 00:00:00',
			end: '2028-01-01 01:00:00',
		} );
	} );
} );

describe( 'wholeDay', () => {
	it( 'sets the start and end of the day', () => {
		expect( wholeDay( '2027-03-14 19:00:00', 'start' ) ).toBe(
			'2027-03-14 00:00:00'
		);
		expect( wholeDay( '2027-03-16 08:00:00', 'end' ) ).toBe(
			'2027-03-16 23:59:59'
		);
		expect( wholeDay( '', 'end' ) ).toBe( '' );
	} );
} );

describe( 'isValidRange', () => {
	it( 'matches the PHP check', () => {
		expect(
			isValidRange( '2027-03-10 19:00:00', '2027-03-10 18:00:00', false )
		).toBe( false );
		expect(
			isValidRange( '2027-03-10 19:00:00', '2027-03-10 19:00:00', false )
		).toBe( true );
		expect(
			isValidRange( '2027-03-10 10:00:00', '2027-03-10 08:00:00', true )
		).toBe( true );
		expect(
			isValidRange( '2027-03-10 00:00:00', '2027-03-09 23:59:59', true )
		).toBe( false );
		expect( isValidRange( '', '2027-03-09 23:59:59', false ) ).toBe( true );
	} );
} );

describe( 'isValidWebAddress', () => {
	it.each( [
		[ '', true ],
		[ 'https://example.com/meet', true ],
		[ 'http://example.com', true ],
		[ 'example.com', false ],
		[ 'javascript:alert(1)', false ],
	] )( '%s gives %s', ( value, expected ) => {
		expect( isValidWebAddress( value ) ).toBe( expected );
	} );
} );
