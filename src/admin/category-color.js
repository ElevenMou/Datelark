/**
 * Live contrast check beside the category color field.
 */
import { __, sprintf } from '@wordpress/i18n';
import { contrast } from '../shared/contrast';

const MIN = window.datelarkMinContrast || 3;

/**
 * Formats a ratio with one decimal in the page's language.
 *
 * @param {number} value Ratio.
 * @return {string} Text.
 */
const ratio = ( value ) =>
	new Intl.NumberFormat( document.documentElement.lang || undefined, {
		maximumFractionDigits: 1,
	} ).format( Math.floor( value * 10 ) / 10 );

/**
 * The warning for a color, or ''.
 *
 * @param {string} color #rrggbb color.
 * @return {string} Warning.
 */
function warning( color ) {
	const onLight = contrast( color, '#ffffff' );
	if ( onLight < MIN ) {
		return sprintf(
			/* translators: 1: contrast ratio such as 2.1, 2: needed ratio such as 3. */
			__(
				'This color is hard to see on light backgrounds (%1$s:1, needs %2$s:1).',
				'datelark'
			),
			ratio( onLight ),
			ratio( MIN )
		);
	}
	const onDark = contrast( color, '#000000' );
	if ( onDark < MIN ) {
		return sprintf(
			/* translators: 1: contrast ratio such as 2.1, 2: needed ratio such as 3. */
			__(
				'This color is hard to see on dark backgrounds (%1$s:1, needs %2$s:1).',
				'datelark'
			),
			ratio( onDark ),
			ratio( MIN )
		);
	}
	return '';
}

function setUp() {
	const input = document.getElementById( 'datelark-color' );
	const none = document.querySelector( 'input[name="datelark_color_none"]' );
	const message = document.getElementById( 'datelark-color-warning' );
	if ( ! input || ! none || ! message ) {
		return;
	}
	const update = () => {
		input.disabled = none.checked;
		const text = none.checked ? '' : warning( input.value );
		message.textContent = text;
		message.hidden = text === '';
	};
	input.addEventListener( 'input', update );
	none.addEventListener( 'change', update );
	update();
}

setUp();
