/**
 * Subscribe links: the "Copy feed address" button.
 *
 * The links themselves are plain links and work with no JavaScript; the feed
 * address is also shown in a read-only field. This only adds the copy button,
 * which stays hidden without JavaScript.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

/**
 * The feed address field next to a button.
 *
 * @param {HTMLElement} button Copy button.
 * @return {HTMLInputElement|null} Field.
 */
const fieldFor = ( button ) =>
	button.closest( '.datelark-subscribe' )?.querySelector( 'input' ) ?? null;

store( 'datelark/subscribe', {
	actions: {
		*copy() {
			const context = getContext();
			const { ref } = getElement();
			// A new message each time, so screen readers say it again: clear
			// it and let the page update before writing it.
			context.message = '';
			yield new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
			try {
				yield window.navigator.clipboard.writeText( context.url );
				context.message = context.copied;
			} catch {
				// Some browsers refuse the clipboard API (in a frame, say); the
				// older copy command still works there. Either way the address
				// stays selected, ready for Ctrl+C.
				const field = fieldFor( ref );
				field?.select();
				let copied = false;
				try {
					copied = !! field && window.document.execCommand( 'copy' );
				} catch {}
				context.message = copied ? context.copied : context.failed;
			}
		},
	},
	callbacks: {
		show() {
			const { ref } = getElement();
			ref.hidden = false;
		},
	},
} );
