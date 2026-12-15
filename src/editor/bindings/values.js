import { escapeHTML } from '@wordpress/escape-html';

/**
 * Turns the server's field values into bound attribute values.
 *
 * Text goes into rich text, so it is escaped; links go in as they are. A
 * field with no value shows its name in the editor (on the page the block is
 * left out), so the block never looks empty while someone builds a layout.
 *
 * @param {Object}           bindings Bound attributes: { attribute: { args: { field } } }.
 * @param {Object|undefined} values   Field values from the server; undefined while loading.
 * @param {Array<Object>}    fields   Field list: { field, label, kind }.
 * @return {Object} Attribute values.
 */
export function attributeValues( bindings, values, fields ) {
	const result = {};
	if ( ! values ) {
		return result;
	}
	for ( const [ attribute, binding ] of Object.entries( bindings || {} ) ) {
		const key = binding?.args?.field;
		const field = fields.find( ( item ) => item.field === key );
		if ( ! field ) {
			continue;
		}
		const value = typeof values[ key ] === 'string' ? values[ key ] : '';
		if ( attribute === 'url' ) {
			// A link only takes a link field.
			result[ attribute ] = field.kind === 'url' ? value : '';
		} else {
			result[ attribute ] = escapeHTML(
				value !== '' ? value : field.label
			);
		}
	}
	return result;
}

const TEMPLATE_TYPES = [ 'wp_template', 'wp_template_part' ];

/**
 * The event whose values a bound block shows: the event being edited or
 * listed; 0 (the newest event) in a template or with no post at all; null
 * in any other post, where the block shows nothing to visitors.
 *
 * @param {Object} context Block context.
 * @return {number|null} Event ID, 0, or null.
 */
export function contextEventId( context ) {
	if ( context?.postType === 'datelark_event' && context?.postId ) {
		return Number( context.postId );
	}
	if ( ! context?.postType || TEMPLATE_TYPES.includes( context.postType ) ) {
		return 0;
	}
	return null;
}
