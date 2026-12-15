/**
 * WCAG 2.2 contrast between colors, matching Colors::contrast() in PHP.
 */

/**
 * Relative luminance of a #rrggbb color.
 *
 * @param {string} hex Color.
 * @return {number} Luminance from 0 to 1.
 */
export function luminance( hex ) {
	const [ r, g, b ] = [ 1, 3, 5 ].map( ( at ) => {
		const c = parseInt( hex.slice( at, at + 2 ), 16 ) / 255;
		return c <= 0.04045 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4;
	} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/**
 * Contrast ratio between two #rrggbb colors, from 1 to 21.
 *
 * @param {string} a First color.
 * @param {string} b Second color.
 * @return {number} Ratio.
 */
export function contrast( a, b ) {
	const la = luminance( a );
	const lb = luminance( b );
	return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
}
