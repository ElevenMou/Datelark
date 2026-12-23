/**
 * Venue map: shows the map in the page when its link is clicked.
 *
 * The link is a plain link to the map service and works with no JavaScript.
 * The frame is already in the page but has no address, so nothing is asked
 * from the map service before the click.
 */
import { store, getContext, withSyncEvent } from '@wordpress/interactivity';

store( 'datelark/map', {
	actions: {
		show: withSyncEvent( ( event ) => {
			const context = getContext();
			if ( context.src ) {
				// Now a link to the larger map. The second click of a double
				// click must not open it.
				if ( event.detail > 1 ) {
					event.preventDefault();
				}
				return;
			}
			if (
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			event.preventDefault();
			// Focus stays on the link; screen readers hear where the map is.
			context.hint = context.tab;
			context.label = context.larger;
			context.message = context.shown;
			context.src = context.embed;
		} ),
	},
	callbacks: {
		// With JavaScript the link opens nothing new, so it must not say so.
		ready() {
			const context = getContext();
			context.tab = context.hint;
			context.hint = context.here;
		},
	},
} );
