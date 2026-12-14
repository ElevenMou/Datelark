import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { CheckboxControl, Spinner } from '@wordpress/components';

/**
 * Checkbox list of event categories. An empty value means "all categories".
 *
 * @param {Object}                  props          Component props.
 * @param {number[]}                props.value    Selected term IDs.
 * @param {(ids: number[]) => void} props.onChange Called with the new list of term IDs.
 */
export default function CategoryPicker( { value = [], onChange } ) {
	const terms = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords(
				'taxonomy',
				'datelark_event_cat',
				{
					per_page: 100,
					orderby: 'name',
					order: 'asc',
					_fields: 'id,name',
				}
			),
		[]
	);

	if ( ! terms ) {
		return <Spinner />;
	}
	if ( ! terms.length ) {
		return <p>{ __( 'No event categories yet.', 'datelark' ) }</p>;
	}

	const toggle = ( id, checked ) =>
		onChange(
			checked ? [ ...value, id ] : value.filter( ( item ) => item !== id )
		);

	return (
		<>
			<p>
				{ __(
					'Leave all unchecked to show every category.',
					'datelark'
				) }
			</p>
			{ terms.map( ( term ) => (
				<CheckboxControl
					key={ term.id }
					label={ term.name }
					checked={ value.includes( term.id ) }
					onChange={ ( checked ) => toggle( term.id, checked ) }
					__nextHasNoMarginBottom
				/>
			) ) }
		</>
	);
}
