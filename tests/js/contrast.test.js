/**
 * Unit tests for the contrast helper used by the category color check.
 */
import { describe, expect, it } from 'vitest';

import { contrast, luminance } from '../../src/shared/contrast';

describe( 'contrast', () => {
	it( 'gives 21:1 for black on white and 1:1 for a color on itself', () => {
		expect( contrast( '#000000', '#ffffff' ) ).toBeCloseTo( 21, 5 );
		expect( contrast( '#1e73be', '#1e73be' ) ).toBeCloseTo( 1, 5 );
	} );

	it( 'matches known WCAG values', () => {
		// #767676 is the lightest grey that reaches 4.5:1 on white.
		expect( contrast( '#767676', '#ffffff' ) ).toBeGreaterThanOrEqual(
			4.5
		);
		expect( contrast( '#777777', '#ffffff' ) ).toBeLessThan( 4.5 );
	} );

	it( 'is the same both ways round', () => {
		expect( contrast( '#ffcc00', '#000000' ) ).toBeCloseTo(
			contrast( '#000000', '#ffcc00' ),
			10
		);
	} );

	it( 'reads upper and lower case alike', () => {
		expect( luminance( '#ABCDEF' ) ).toBe( luminance( '#abcdef' ) );
	} );
} );
