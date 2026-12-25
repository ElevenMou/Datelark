/**
 * The editor side of the "datelark/event" block bindings source, and
 * ready-made blocks bound to it (Event Date, Event Venue...).
 *
 * Values come from the server (same code as the page), through a small data
 * store, so the editor shows exactly what visitors will see.
 */
import { __ } from '@wordpress/i18n';
import {
	registerBlockBindingsSource,
	registerBlockVariation,
} from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { store as fieldsStore } from './store';
import { attributeValues, contextEventId } from './values';

const config = window.datelarkBindings || { fields: [] };
const SOURCE = config.source || 'datelark/event';
const { fields } = config;

registerBlockBindingsSource( {
	name: SOURCE,
	label: config.label,
	getValues( { select, context, bindings } ) {
		const eventId = contextEventId( context );
		const version = eventId
			? select( coreStore ).getEntityRecord(
					'postType',
					'datelark_event',
					eventId
				)?.modified || ''
			: 'sample';
		const values = select( fieldsStore ).getValues( eventId, version );
		return attributeValues( bindings, values, fields );
	},
	// Values are changed in the Event details panel, never in the block.
	canUserEditValue: () => false,
	getFieldsList() {
		return fields.map( ( item ) => ( {
			label: item.label,
			type: 'string',
			args: { field: item.field },
		} ) );
	},
} );

/**
 * Binding metadata for one field.
 *
 * @param {string} attribute Attribute name.
 * @param {string} field     Field key.
 * @param {string} name      Name shown in the list view.
 * @return {Object} Metadata attribute.
 */
function bound( attribute, field, name ) {
	const metadata = {
		bindings: { [ attribute ]: { source: SOURCE, args: { field } } },
	};
	if ( name ) {
		metadata.name = name;
	}
	return metadata;
}

const PARAGRAPHS = [
	[ 'datetime', __( 'Event Date and Time', 'datelark' ), 'calendar-alt' ],
	[ 'date', __( 'Event Date', 'datelark' ), 'calendar-alt' ],
	[ 'time', __( 'Event Time', 'datelark' ), 'clock' ],
	[ 'venue', __( 'Event Venue', 'datelark' ), 'location' ],
	[
		'venue_address',
		__( 'Event Venue Address', 'datelark' ),
		'location-alt',
	],
	[ 'organizers', __( 'Event Organizer', 'datelark' ), 'groups' ],
	[ 'event_series', __( 'Event Series', 'datelark' ), 'portfolio' ],
	[ 'cost', __( 'Event Cost', 'datelark' ), 'tickets-alt' ],
];

PARAGRAPHS.forEach( ( [ field, title, icon ] ) => {
	registerBlockVariation( 'core/paragraph', {
		name: `datelark-event-${ field.replace( '_', '-' ) }`,
		title,
		description: __(
			'Shows this from the event. It takes the style of a normal paragraph.',
			'datelark'
		),
		category: 'widgets',
		icon,
		keywords: [ __( 'event', 'datelark' ) ],
		attributes: { metadata: bound( 'content', field, title ) },
		scope: [ 'inserter' ],
		isActive: ( attributes ) =>
			attributes?.metadata?.bindings?.content?.source === SOURCE &&
			attributes.metadata.bindings.content.args?.field === field,
	} );
} );

/**
 * Whether a buttons block carries one of our class names.
 *
 * @param {Object} attributes Block attributes.
 * @param {string} className  Class name.
 * @return {boolean} Match.
 */
function hasClass( attributes, className ) {
	return ( attributes?.className || '' ).split( ' ' ).includes( className );
}

registerBlockVariation( 'core/buttons', {
	name: 'datelark-calendar-buttons',
	title: __( 'Add to Calendar Buttons', 'datelark' ),
	description: __(
		'Google Calendar, Outlook and .ics buttons for the event date shown.',
		'datelark'
	),
	category: 'widgets',
	icon: 'calendar',
	keywords: [ __( 'event', 'datelark' ), 'ics', 'google', 'outlook' ],
	attributes: {
		className: 'datelark-calendar-buttons',
		metadata: { name: __( 'Add to calendar', 'datelark' ) },
	},
	innerBlocks: [
		[
			'core/button',
			{
				text: __( 'Google Calendar', 'datelark' ),
				rel: 'nofollow',
				metadata: bound( 'url', 'google' ),
			},
		],
		[
			'core/button',
			{
				text: __( 'Outlook (Microsoft 365)', 'datelark' ),
				rel: 'nofollow',
				className: 'is-style-outline',
				metadata: bound( 'url', 'outlook_365' ),
			},
		],
		[
			'core/button',
			{
				text: __( 'Outlook.com', 'datelark' ),
				rel: 'nofollow',
				className: 'is-style-outline',
				metadata: bound( 'url', 'outlook_com' ),
			},
		],
		[
			'core/button',
			{
				text: __( 'Download .ics', 'datelark' ),
				rel: 'nofollow',
				className: 'is-style-outline',
				metadata: bound( 'url', 'ics' ),
			},
		],
	],
	scope: [ 'inserter' ],
	isActive: ( attributes ) =>
		hasClass( attributes, 'datelark-calendar-buttons' ),
} );

registerBlockVariation( 'core/buttons', {
	name: 'datelark-website-button',
	title: __( 'Event Website Button', 'datelark' ),
	description: __( "A button to the event's own website.", 'datelark' ),
	category: 'widgets',
	icon: 'admin-links',
	keywords: [ __( 'event', 'datelark' ), __( 'tickets', 'datelark' ) ],
	attributes: {
		className: 'datelark-website-button',
		metadata: { name: __( 'Event website', 'datelark' ) },
	},
	innerBlocks: [
		[
			'core/button',
			{
				text: __( 'Event website', 'datelark' ),
				metadata: bound( 'url', 'website' ),
			},
		],
	],
	scope: [ 'inserter' ],
	isActive: ( attributes ) =>
		hasClass( attributes, 'datelark-website-button' ),
} );
