/**
 * Search box: searches without a page reload.
 *
 * The form is a plain GET form, so with no JavaScript (or if the router
 * fails) the browser loads the page with the search in its address. With
 * JavaScript, the Interactivity API router loads that address and swaps the
 * results of every block with a search box. The form is outside the swapped
 * part, so focus stays in the field.
 */
import {
	store,
	getContext,
	getElement,
	getServerState,
	withSyncEvent,
} from '@wordpress/interactivity';

const ARG = 'datelark_search';

/**
 * Loads an address through the router, or normally if the router fails.
 *
 * @param {string} href Address.
 */
function* go( href ) {
	try {
		const { actions } = yield import( '@wordpress/interactivity-router' );
		// The blocks announce the number of matches themselves.
		yield actions.navigate( href, { screenReaderAnnouncement: false } );
	} catch {
		window.location.assign( href );
	}
}

const { state } = store( 'datelark/search', {
	actions: {
		submit: withSyncEvent( function* ( event ) {
			event.preventDefault();
			const field = event.target.elements[ ARG ];
			// The newest page's address: the month may have changed in place.
			const url = new URL( state.base, window.location.href );
			const term = field.value.trim();
			if ( term ) {
				url.searchParams.set( ARG, term );
			}
			// What was sent, so sync() leaves newer typing alone.
			getContext().sent = field.value;
			if ( url.href !== window.location.href ) {
				yield* go( url.href );
			}
		} ),
		clear: withSyncEvent( function* ( event ) {
			if (
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			const link = event.currentTarget;
			// The link goes away with the search: move focus to the field.
			const field = link.closest( 'form' ).elements[ ARG ];
			getContext().sent = '';
			field.value = '';
			field.focus();
			yield* go( link.href );
		} ),
	},
	callbacks: {
		/**
		 * After every navigation, Back and Forward included, the server state
		 * is the new page's: copies it, and shows its search in the field.
		 */
		sync() {
			const { term, base, lists } = getServerState();
			if ( base === undefined ) {
				return; // The new page has no search box.
			}
			const context = getContext();
			state.base = base;
			state.term = term;
			state.lists = { ...lists };
			if ( term === context.term ) {
				return;
			}
			const sent = context.sent ?? context.term;
			context.term = term;
			const field = getElement().ref.elements[ ARG ];
			if (
				field === field.ownerDocument.activeElement &&
				field.value !== sent
			) {
				return;
			}
			context.sent = term;
			field.value = term;
		},
	},
} );
