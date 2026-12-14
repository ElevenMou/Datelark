/**
 * Starter "Event details" panel in the event editor sidebar.
 *
 * Reads and writes the registered post meta through the core editor store,
 * so no custom REST endpoint is needed. The full panel (venue and organizer
 * pickers, recurrence UI with a plain-language summary) is weeks 2 and 4.
 */
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import {
	ComboboxControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

const POST_TYPE = 'datelark_event';

// Stored as "Y-m-d H:i:s"; <input type="datetime-local"> wants "Y-m-dTH:i".
const toInput = ( value ) =>
	value ? value.slice( 0, 16 ).replace( ' ', 'T' ) : '';
const fromInput = ( value ) =>
	value ? `${ value.replace( 'T', ' ' ) }:00` : '';

function EventDetailsPanel() {
	const { postType, postId } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postType: editor.getCurrentPostType(),
			postId: editor.getCurrentPostId(),
		};
	}, [] );
	// Reads and writes the registered meta; saved with the post.
	const [ meta = {}, setMetaObject ] = useEntityProp(
		'postType',
		POST_TYPE,
		'meta',
		postId
	);

	const venues = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords(
				'postType',
				'datelark_venue',
				{
					per_page: 100,
					orderby: 'title',
					order: 'asc',
					status: 'publish,draft',
					_fields: 'id,title',
				}
			),
		[]
	);

	if ( postType !== POST_TYPE ) {
		return null;
	}

	const setMeta = ( key, value ) =>
		setMetaObject( { ...meta, [ key ]: value } );
	const settings = window.datelarkEditor || {
		siteTimezone: '',
		timezones: [],
	};
	const timezoneOptions = settings.timezones.map( ( tz ) => ( {
		label: tz,
		value: tz,
	} ) );
	const allDay = !! meta._datelark_all_day;

	const venueOptions = [
		{ label: __( 'No venue', 'datelark' ), value: 0 },
		...( venues || [] ).map( ( venue ) => ( {
			label: venue.title?.rendered || __( '(no title)', 'datelark' ),
			value: venue.id,
		} ) ),
	];

	return (
		<PluginDocumentSettingPanel
			name="datelark-event-details"
			title={ __( 'Event details', 'datelark' ) }
			className="datelark-event-details"
		>
			<div
				className="datelark-event-details__fields"
				style={ { display: 'grid', gap: '16px' } }
			>
				<ToggleControl
					label={ __( 'All-day event', 'datelark' ) }
					checked={ allDay }
					onChange={ ( value ) =>
						setMeta( '_datelark_all_day', value )
					}
					__nextHasNoMarginBottom
				/>
				<TextControl
					label={ __( 'Starts', 'datelark' ) }
					type="datetime-local"
					value={ toInput( meta._datelark_start ) }
					onChange={ ( value ) =>
						setMeta( '_datelark_start', fromInput( value ) )
					}
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				<TextControl
					label={ __( 'Ends', 'datelark' ) }
					type="datetime-local"
					value={ toInput( meta._datelark_end ) }
					onChange={ ( value ) =>
						setMeta( '_datelark_end', fromInput( value ) )
					}
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				<ComboboxControl
					label={ __( 'Time zone', 'datelark' ) }
					help={
						settings.siteTimezone
							? /* translators: %s: site time zone. */
								__(
									'Leave empty to use the site time zone.',
									'datelark'
								) + ` (${ settings.siteTimezone })`
							: undefined
					}
					value={ meta._datelark_timezone || '' }
					options={ timezoneOptions }
					onChange={ ( value ) =>
						setMeta( '_datelark_timezone', value || '' )
					}
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				<SelectControl
					label={ __( 'Venue', 'datelark' ) }
					value={ meta._datelark_venue_id || 0 }
					options={ venueOptions }
					onChange={ ( value ) =>
						setMeta(
							'_datelark_venue_id',
							parseInt( value, 10 ) || 0
						)
					}
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				<TextControl
					label={ __( 'Cost', 'datelark' ) }
					value={ meta._datelark_cost || '' }
					onChange={ ( value ) => setMeta( '_datelark_cost', value ) }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				<TextControl
					label={ __( 'Event website', 'datelark' ) }
					type="url"
					value={ meta._datelark_url || '' }
					onChange={ ( value ) => setMeta( '_datelark_url', value ) }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
			</div>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'datelark-event-details', { render: EventDetailsPanel } );
