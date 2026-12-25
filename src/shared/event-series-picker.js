import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { useState } from '@wordpress/element';
import { useDebounce } from '@wordpress/compose';
import { CheckboxControl, SearchControl, Spinner } from '@wordpress/components';

/**
 * How many series are listed at once; the search finds the others.
 */
const PER_PAGE = 20;

/**
 * Searchable checkbox list of event series. An empty value means "every event".
 * The chosen ones are always listed first, whatever is searched for.
 *
 * @param {Object}                  props          Component props.
 * @param {number[]}                props.value    Selected term IDs.
 * @param {(ids: number[]) => void} props.onChange Called with the new list of term IDs.
 */
export default function EventSeriesPicker( { value = [], onChange } ) {
	const [ words, setWords ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const searchSoon = useDebounce( setSearch, 300 );

	const { chosen, found } = useSelect(
		( select ) => {
			const { getEntityRecords } = select( coreStore );
			const list = ( query ) =>
				getEntityRecords( 'taxonomy', 'datelark_event_series', {
					orderby: 'name',
					order: 'asc',
					_fields: 'id,name',
					...query,
				} );
			return {
				chosen: value.length
					? list( { include: value, per_page: 100 } )
					: [],
				found: list( { per_page: PER_PAGE, search } ),
			};
		},
		[ value, search ]
	);

	if ( found && ! found.length && ! search && ! value.length ) {
		return (
			<p>
				{ __(
					'No event series yet. Add one under Datelark > Series, or in the event editor.',
					'datelark'
				) }
			</p>
		);
	}

	const listed = [
		...( chosen || [] ),
		...( found || [] ).filter( ( { id } ) => ! value.includes( id ) ),
	];
	const toggle = ( id, checked ) =>
		onChange(
			checked ? [ ...value, id ] : value.filter( ( item ) => item !== id )
		);

	return (
		<>
			<p>
				{ __(
					'Leave all unchecked to show events of every series, and events without one.',
					'datelark'
				) }
			</p>
			<SearchControl
				label={ __( 'Search event series', 'datelark' ) }
				placeholder={ __( 'Search event series', 'datelark' ) }
				value={ words }
				onChange={ ( text ) => {
					setWords( text );
					searchSoon( text );
				} }
				__nextHasNoMarginBottom
			/>
			{ listed.map( ( term ) => (
				<CheckboxControl
					key={ term.id }
					label={ term.name }
					checked={ value.includes( term.id ) }
					onChange={ ( checked ) => toggle( term.id, checked ) }
					__nextHasNoMarginBottom
				/>
			) ) }
			{ ! found && <Spinner /> }
			{ found && ! found.length && search && (
				<p>{ __( 'No event series found.', 'datelark' ) }</p>
			) }
		</>
	);
}
