/**
 * Month calendar: changes month and view without a page reload.
 *
 * Every link is a real address the server renders, so with no JavaScript (or
 * if the router fails) the browser simply loads it. With JavaScript, the
 * Interactivity API router fetches that address and swaps only this
 * calendar's router region. The header stays, so focus stays on the pressed
 * button; its links and labels follow the server state of the newest page,
 * including after Back and Forward.
 */
import {
	store,
	getContext,
	getElement,
	getServerState,
	withSyncEvent,
} from '@wordpress/interactivity';

// The markup reads state.calendars.<id>.*, filled in by the server.

/**
 * Whether a click should be left to the browser: a new tab, a download, or
 * anything but a plain left click.
 *
 * @param {MouseEvent} event Click.
 * @return {boolean} True to leave it alone.
 */
const isSpecialClick = ( event ) =>
	event.button !== 0 ||
	event.metaKey ||
	event.ctrlKey ||
	event.shiftKey ||
	event.altKey;

const { state } = store( 'datelark/month', {
	actions: {
		go: withSyncEvent( function* ( event ) {
			const link = event.currentTarget;
			if ( link.getAttribute( 'aria-disabled' ) === 'true' ) {
				event.preventDefault();
				return;
			}
			if ( ! link.href || isSpecialClick( event ) ) {
				return;
			}
			event.preventDefault();

			const context = getContext();
			const url = new URL( link.href, window.location.href );
			// A link inside the swapped region (a day number, "Next day with
			// events") is gone after the swap: focus then goes to the heading.
			// Read now, while the link is still on the page.
			const heading = link.closest( '[data-wp-router-region]' )
				? link
						.closest( '.datelark-month' )
						?.querySelector( '.datelark-month__title' )
				: null;
			context.loading = true;
			try {
				const { actions } =
					yield import( '@wordpress/interactivity-router' );
				// The calendar makes its own announcement ("Now showing …").
				yield actions.navigate( url.href, {
					screenReaderAnnouncement: false,
				} );
			} catch {
				window.location.assign( url.href );
				return;
			} finally {
				context.loading = false;
			}

			if ( ! url.hash && ! heading ) {
				return;
			}
			// Move focus once the new region is on the page (the router
			// renders it a frame later): "+2 more" leads to a day in the list.
			yield new Promise( ( resolve ) =>
				window.requestAnimationFrame( () =>
					window.setTimeout( resolve )
				)
			);
			const target = url.hash
				? document.getElementById(
						decodeURIComponent( url.hash.slice( 1 ) )
					)
				: heading;
			target?.focus();
		} ),
		*prefetch() {
			const { ref } = getElement();
			if ( ! ref?.href ) {
				return;
			}
			const { actions } =
				yield import( '@wordpress/interactivity-router' );
			yield actions.prefetch( ref.href );
		},
	},
	callbacks: {
		/**
		 * After every navigation the server state is replaced with the new
		 * page's. Copies this calendar's part into the client state, and
		 * announces the change once.
		 */
		sync() {
			const context = getContext();
			const fresh = getServerState()?.calendars?.[ context.id ];
			if ( ! fresh ) {
				return;
			}
			state.calendars[ context.id ] = { ...fresh };
			if ( fresh.announce !== context.lastAnnounce ) {
				context.lastAnnounce = fresh.announce;
				context.announcement = fresh.announce;
			}
		},
	},
} );
