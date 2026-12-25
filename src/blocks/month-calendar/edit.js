import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	useBlockProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	BaseControl,
	CheckboxControl,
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
 * The views the calendar can show, in switch order.
 *
 * @return {Array<{value: string, label: string}>} Views.
 */
function viewOptions() {
	return [
		{ value: 'month', label: __( 'Month', 'datelark' ) },
		{ value: 'list', label: __( 'List', 'datelark' ) },
		{ value: 'day', label: __( 'Day', 'datelark' ) },
		{ value: 'summary', label: __( 'Summary', 'datelark' ) },
	];
}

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
		views,
		listShows,
		listCount,
		layout,
		showPast,
		showColors,
		showSearch,
		showDateField,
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

	const all = viewOptions();
	const shown = all.filter(
		( option ) => ! Array.isArray( views ) || views.includes( option.value )
	);

	/**
	 * Ticks or unticks a view; the last one left stays ticked.
	 *
	 * @param {string}  value   View.
	 * @param {boolean} checked Ticked.
	 */
	const toggleView = ( value, checked ) => {
		const next = all
			.map( ( option ) => option.value )
			.filter( ( key ) =>
				key === value
					? checked
					: shown.some( ( option ) => option.value === key )
			);
		if ( ! next.length ) {
			return;
		}
		const changes = { views: next };
		if ( ! next.includes( defaultView ) ) {
			changes.defaultView = next[ 0 ];
		}
		setAttributes( changes );
	};

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Calendar settings', 'datelark' ) }>
					<BaseControl
						id={ `datelark-views-${ clientId }` }
						label={ __( 'Views to show', 'datelark' ) }
						help={ __(
							'Visitors switch between these views above the calendar.',
							'datelark'
						) }
						__nextHasNoMarginBottom
					>
						{ all.map( ( option ) => {
							const checked = shown.some(
								( item ) => item.value === option.value
							);
							return (
								<CheckboxControl
									key={ option.value }
									label={ option.label }
									checked={ checked }
									disabled={ checked && shown.length === 1 }
									onChange={ ( value ) =>
										toggleView( option.value, value )
									}
									__nextHasNoMarginBottom
								/>
							);
						} ) }
					</BaseControl>
					<SelectControl
						label={ __( 'Layout', 'datelark' ) }
						help={ __(
							'Open has photos and short texts in the list, and the search and views in one bar.',
							'datelark'
						) }
						value={ layout }
						options={ [
							{
								value: 'open',
								label: __( 'Open', 'datelark' ),
							},
							{
								value: 'compact',
								label: __( 'Compact', 'datelark' ),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<SelectControl
						label={ __( 'Default view', 'datelark' ) }
						value={ defaultView }
						options={ shown }
						onChange={ ( value ) =>
							setAttributes( { defaultView: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					{ shown.some( ( option ) => option.value === 'list' ) && (
						<SelectControl
							label={ __( 'List shows', 'datelark' ) }
							value={ listShows }
							options={ [
								{
									value: 'upcoming',
									label: __( 'The next events', 'datelark' ),
								},
								{
									value: 'month',
									label: __( 'One month', 'datelark' ),
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { listShows: value } )
							}
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					) }
					{ shown.some( ( option ) => option.value === 'list' ) &&
						listShows === 'upcoming' && (
							<RangeControl
								label={ __(
									'Events per list page',
									'datelark'
								) }
								value={ listCount }
								min={ 1 }
								max={ 50 }
								onChange={ ( value ) =>
									setAttributes( { listCount: value } )
								}
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
						) }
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
						label={ __( 'Show search box', 'datelark' ) }
						help={ __(
							'Visitors can search events by title, description, venue or city.',
							'datelark'
						) }
						checked={ !! showSearch }
						onChange={ ( value ) =>
							setAttributes( { showSearch: value } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show date field', 'datelark' ) }
						help={ __(
							'Visitors can pick a date and go straight to its month or day.',
							'datelark'
						) }
						checked={ !! showDateField }
						onChange={ ( value ) =>
							setAttributes( { showDateField: value } )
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
