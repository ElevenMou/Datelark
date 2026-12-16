import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	useBlockProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { ServerSideRender } from '@wordpress/server-side-render';
import CategoryPicker from '../../shared/category-picker';

const WEEKDAYS = [
	{ label: __( 'Site setting', 'datelark' ), value: -1 },
	{ label: __( 'Sunday', 'datelark' ), value: 0 },
	{ label: __( 'Monday', 'datelark' ), value: 1 },
	{ label: __( 'Saturday', 'datelark' ), value: 6 },
];

/**
 * A short random ID that names this calendar's month in the address and its
 * router region.
 *
 * @return {string} ID.
 */
function newCalendarId() {
	return Math.random().toString( 36 ).slice( 2, 8 );
}

/**
 * The editor shows the server's own markup, so the preview matches the
 * page; block supports stay on this wrapper only.
 *
 * @param {Object}                       props               Block props.
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Attribute setter.
 * @param {string}                       props.clientId      Block client ID.
 */
export default function Edit( { attributes, setAttributes, clientId } ) {
	const {
		categories,
		startOfWeek,
		maxPerDay,
		defaultView,
		showPast,
		showColors,
		showSubscribe,
		calendarId,
	} = attributes;

	// A copied calendar keeps its source's ID; the later copy takes a new one,
	// so two calendars on one page never change month together.
	const isCopy = useSelect(
		( select ) => {
			if ( ! calendarId ) {
				return false;
			}
			const { getBlocksByName, getBlockAttributes } =
				select( blockEditorStore );
			const first = getBlocksByName( 'datelark/month-calendar' ).find(
				( id ) => getBlockAttributes( id )?.calendarId === calendarId
			);
			return first !== undefined && first !== clientId;
		},
		[ calendarId, clientId ]
	);

	useEffect( () => {
		if ( ! calendarId || isCopy ) {
			setAttributes( { calendarId: newCalendarId() } );
		}
	}, [ calendarId, isCopy, setAttributes ] );

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Calendar settings', 'datelark' ) }>
					<SelectControl
						label={ __( 'Default view', 'datelark' ) }
						value={ defaultView }
						options={ [
							{
								label: __( 'Month', 'datelark' ),
								value: 'month',
							},
							{ label: __( 'List', 'datelark' ), value: 'list' },
						] }
						onChange={ ( value ) =>
							setAttributes( { defaultView: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<SelectControl
						label={ __( 'Week starts on', 'datelark' ) }
						value={ startOfWeek }
						options={ WEEKDAYS }
						onChange={ ( value ) =>
							setAttributes( {
								startOfWeek: parseInt( value, 10 ),
							} )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<RangeControl
						label={ __( 'Events shown per day', 'datelark' ) }
						value={ maxPerDay }
						min={ 1 }
						max={ 10 }
						onChange={ ( value ) =>
							setAttributes( { maxPerDay: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<ToggleControl
						label={ __(
							'Show events that have ended',
							'datelark'
						) }
						checked={ showPast }
						onChange={ ( value ) =>
							setAttributes( { showPast: value } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show category colors', 'datelark' ) }
						checked={ showColors }
						onChange={ ( value ) =>
							setAttributes( { showColors: value } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show subscribe links', 'datelark' ) }
						help={ __(
							'Google Calendar, Apple Calendar and Outlook links, and the feed address. Nothing is sent to these services unless a visitor clicks.',
							'datelark'
						) }
						checked={ showSubscribe }
						onChange={ ( value ) =>
							setAttributes( { showSubscribe: value } )
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
				<PanelBody
					title={ __( 'Categories', 'datelark' ) }
					initialOpen={ false }
				>
					<CategoryPicker
						value={ categories }
						onChange={ ( value ) =>
							setAttributes( { categories: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<ServerSideRender
				block="datelark/month-calendar"
				attributes={ attributes }
				skipBlockSupportAttributes
			/>
		</div>
	);
}
