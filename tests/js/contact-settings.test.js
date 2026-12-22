/**
 * Tests for the web and email address checks. MetaTest.php checks the same
 * values against the server's rules.
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	isValidEmail,
	isValidWebAddress,
} from '../../src/shared/contact-settings';

describe( 'isValidWebAddress', () => {
	it.each( [
		[ '', true ],
		[ undefined, true ],
		[ 'https://example.com/meet', true ],
		[ 'http://example.com', true ],
		[ 'HTTPS://example.com?a=b', true ],
		[ 'example.com', false ],
		[ 'https:example.com', false ],
		[ 'https://', false ],
		[ 'https://exa mple.com', false ],
		[ 'ftp://example.com', false ],
		[ 'javascript:alert(1)', false ],
	] )( '%s gives %s', ( value, expected ) => {
		expect( isValidWebAddress( value ) ).toBe( expected );
	} );
} );

describe( 'isValidEmail', () => {
	it.each( [
		[ '', true ],
		[ undefined, true ],
		[ 'name@example.com', true ],
		[ 'first.last+tag@mail.example.co.uk', true ],
		[ 'a@b.c', false ],
		[ 'name', false ],
		[ 'name@example', false ],
		[ 'name@example..com', false ],
		[ 'name@-example.com', false ],
		[ 'na me@example.com', false ],
		[ 'a@b@example.com', false ],
	] )( '%s gives %s', ( value, expected ) => {
		expect( isValidEmail( value ) ).toBe( expected );
	} );
} );
