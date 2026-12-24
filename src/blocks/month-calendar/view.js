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

/**
 * Shows an address in place through the router, or loads it if that fails.
 *
 * @param {string} href    Address.
 * @param {Object} context The calendar's context.
 * @return {boolean} True when the calendar changed in place.
 */
function* visit( href, context ) {
	context.loading = true;
	try {
		const { actions } = yield import( '@wordpress/interactivity-router' );
		// The calendar makes its own announcement ("Now showing …").
		yield actions.navigate( href, { screenReaderAnnouncement: false } );
		return true;
	} catch {
		window.location.assign( href );
		return false;
	} finally {
		context.loading = false;
	}
}

/**
 * Waits until the router has put the new region on the page, a frame later.
 *
 * @return {Promise<void>} Resolves after the next frame.
 */
const nextFrame = () =>
	new Promise( ( resolve ) =>
		window.requestAnimationFrame( () => window.setTimeout( resolve ) )
	);

const { state, actions: own } = store( 'datelark/month', {
	state: {
		/**
		 * Whether this grid cell, or this day of the list, is the chosen day.
		 * MonthView::is_picked() is the same for the first render.
		 */
		get isPicked() {
			const { day, picked } = getContext();
			return day === picked;
		},
	},
	actions: {
		/**
		 * A day number. On a phone, where the list sits below the grid, it
		 * shows that day's events there; elsewhere it opens its address.
		 */
		pick: withSyncEvent( function* ( event ) {
			const link = event.currentTarget;
			const list = link
				.closest( '.datelark-month__body' )
				.querySelector( '.datelark-month__list' );
			if ( isSpecialClick( event ) || ! list?.offsetParent ) {
				yield own.go( event );
				return;
			}
			event.preventDefault();
			const context = getContext();
			const heading = list.querySelector( `[id$="-${ context.day }"]` );
			context.picked = context.day;
			// A day without events: its name says so.
			context.note = heading ? '' : link.getAttribute( 'aria-label' );
			yield nextFrame();
			( heading ?? list.firstElementChild ).focus();
		} ),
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
			const changed = yield* visit( url.href, context );
			if ( ! changed || ( ! url.hash && ! heading ) ) {
				return;
			}
			// Move focus once the new region is on the page: "+2 more" leads
			// to a day in the list.
			yield nextFrame();
			const target = url.hash
				? document.getElementById(
						decodeURIComponent( url.hash.slice( 1 ) )
					)
				: heading;
			target?.focus();
		} ),
		/**
		 * "Go to date": opens the date's month, or its day in the day view
		 * and in a list of the next events.
		 * The browser checks the date before this runs, unless the page turned
		 * that off or the browser shows a text field: then only a date counts.
		 */
		goToDate: withSyncEvent( function* ( event ) {
			event.preventDefault();
			const form = event.target;
			const context = getContext();
			// The newest page's: the view or month may have changed in place.
			const { base, arg, home, now } = state.calendars[ context.id ].goto;
			// The month of the date, or the whole date where the view takes a day.
			const target = form
				.querySelector( '[type="date"]' )
				.value.slice( 0, now.length );
			if ( ! /^\d{4}-\d\d/.test( target ) ) {
				return;
			}
			// Empty again, so it never disagrees with the calendar.
			form.reset();
			if ( target === now ) {
				// Already there: say so again.
				context.announcement = '';
				yield nextFrame();
				context.announcement = context.lastAnnounce;
				return;
			}
			const url = new URL( base, window.location.href );
			if ( target !== home ) {
				url.searchParams.set( arg, target );
			}
			yield* visit( url.href, context );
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
