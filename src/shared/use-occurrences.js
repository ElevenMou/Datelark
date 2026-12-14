import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { useEffect, useState } from '@wordpress/element';

/**
 * Loads occurrences from GET /datelark/v1/occurrences for an editor preview.
 *
 * @param {Object}   query            Query args.
 * @param {string}   query.start      Range start, Y-m-d (site time zone).
 * @param {string}   query.end        Range end, Y-m-d, exclusive.
 * @param {number[]} query.categories Category term IDs; empty for all.
 * @param {number}   query.perPage    Max rows.
 * @return {{ occurrences: Object[], isLoading: boolean, error: string }} State.
 */
export default function useOccurrences( { start, end, categories, perPage } ) {
	const [ state, setState ] = useState( {
		occurrences: [],
		isLoading: true,
		error: '',
	} );
	const categoryKey = categories.join( ',' );

	useEffect( () => {
		let cancelled = false;
		setState( ( previous ) => ( { ...previous, isLoading: true } ) );

		apiFetch( {
			path: addQueryArgs( '/datelark/v1/occurrences', {
				start,
				end,
				cat: categoryKey ? categoryKey.split( ',' ) : undefined,
				per_page: perPage,
			} ),
		} )
			.then( ( occurrences ) => {
				if ( ! cancelled ) {
					setState( { occurrences, isLoading: false, error: '' } );
				}
			} )
			.catch( ( error ) => {
				if ( ! cancelled ) {
					setState( {
						occurrences: [],
						isLoading: false,
						error: error?.message || 'Error',
					} );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [ start, end, categoryKey, perPage ] );

	return state;
}
