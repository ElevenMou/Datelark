/**
 * Unit tests for the shared date helpers.
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { formatLocal, ymd } from '../../src/shared/dates';

describe( 'formatLocal', () => {
	it( 'keeps the stored wall time, whatever the time zone', () => {
		expect( formatLocal( '2027-03-10 19:00:00', 'Y-m-d H:i' ) ).toBe(
			'2027-03-10 19:00'
		);
	} );

	it( 'does not shift times on a daylight-saving night', () => {
		// 28 March 2027: clocks change in Europe at 01:00 UTC.
		expect( formatLocal( '2027-03-28 01:30:00', 'H:i' ) ).toBe( '01:30' );
		expect( formatLocal( '2027-03-28 02:30:00', 'H:i' ) ).toBe( '02:30' );
	} );

	it( 'uses the site time format when no format is given', () => {
		expect( formatLocal( '2027-03-10 19:05:00' ) ).toMatch( /7:05|19:05/ );
	} );
} );

describe( 'ymd', () => {
	it( 'pads month and day', () => {
		expect( ymd( new Date( 2027, 0, 5 ) ) ).toBe( '2027-01-05' );
	} );

	it( 'uses the calendar date of the Date object', () => {
		expect( ymd( new Date( 2027, 11, 31, 23, 59 ) ) ).toBe( '2027-12-31' );
	} );
} );
