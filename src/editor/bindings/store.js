import apiFetch from '@wordpress/api-fetch';
import { createReduxStore, register } from '@wordpress/data';
import { addQueryArgs } from '@wordpress/url';

export const STORE_NAME = 'datelark/event-fields';

/**
 * Cache key for one event's values. The version changes after each save, so
 * the editor asks again for fresh values.
 *
 * @param {number} eventId Event ID; 0 for the newest event.
 * @param {string} version Saved version of the event.
 * @return {string} Key.
 */
export function valuesKey( eventId, version ) {
	return `${ eventId }|${ version }`;
}

export const store = createReduxStore( STORE_NAME, {
	reducer( state = {}, action ) {
		if ( action.type === 'RECEIVE_VALUES' ) {
			return { ...state, [ action.key ]: action.values };
		}
		return state;
	},
	actions: {
		receiveValues( key, values ) {
			return { type: 'RECEIVE_VALUES', key, values };
		},
	},
	selectors: {
		/**
		 * Field values worked out by the server, or undefined while loading.
		 *
		 * @param {Object} state   State.
		 * @param {number} eventId Event ID; 0 for the newest event.
		 * @param {string} version Saved version of the event.
		 * @return {Object|undefined} Field values by key.
		 */
		getValues( state, eventId, version ) {
			return state[ valuesKey( eventId, version ) ];
		},
	},
	resolvers: {
		getValues:
			( eventId, version ) =>
			async ( { dispatch } ) => {
				let values = {};
				try {
					const response = await apiFetch( {
						path: addQueryArgs( '/datelark/v1/fields', {
							event: eventId,
						} ),
					} );
					values = response?.values || {};
				} catch {
					// No values: blocks show the field names instead.
				}
				dispatch.receiveValues( valuesKey( eventId, version ), values );
			},
	},
} );

register( store );
