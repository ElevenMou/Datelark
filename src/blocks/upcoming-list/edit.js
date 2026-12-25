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
import EventSeriesPicker from '../../shared/event-series-picker';

/**
 * A short random ID that names this list's page number in the address.
 *
 * @return {string} ID.
 */
function newListId() {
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
		count,
		categories,
		eventSeries,
		followSeriesPage,
		layout,
		showExcerpt,
		showDayNumbers,
		showVenue,
		showImage,
		showAllLink,
		showSearch,
		showSubscribe,
		onlyFeatured,
		repeatsOnce,
		listId,
	} = attributes;

	// A copied list keeps its source's ID; the later copy takes a new one, so
	// two lists on one page never page together.
	const isCopy = useSelect(
		( select ) => {
			if ( ! listId ) {
				return false;
			}
			const { getBlocksByName, getBlockAttributes } =
				select( blockEditorStore );
			const first = getBlocksByName( 'datelark/upcoming-list' ).find(
				( id ) => getBlockAttributes( id )?.listId === listId
			);
			return first !== undefined && first !== clientId;
		},
		[ listId, clientId ]
	);

	// Give each new list its own page argument.
	useEffect( () => {
		if ( ! listId || isCopy ) {
			setAttributes( { listId: newListId() } );
		}
	}, [ listId, isCopy, setAttributes ] );

	const isFull = layout === 'list';

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'List settings', 'datelark' ) }>
					<RangeControl
						label={ __( 'Events per page', 'datelark' ) }
						value={ count }
						min={ 1 }
						max={ 50 }
						onChange={ ( value ) =>
							setAttributes( { count: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<SelectControl
						label={ __( 'Layout', 'datelark' ) }
						value={ layout }
						options={ [
							{ label: __( 'List', 'datelark' ), value: 'list' },
							{
								label: __( 'Compact', 'datelark' ),
								value: 'compact',
							},
							{
								label: __( 'Summary', 'datelark' ),
								value: 'summary',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					{ isFull && (
						<>
							<ToggleControl
								label={ __(
									'Show featured image',
									'datelark'
								) }
								checked={ showImage }
								onChange={ ( value ) =>
									setAttributes( { showImage: value } )
								}
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={ __( 'Show venue', 'datelark' ) }
								checked={ showVenue }
								onChange={ ( value ) =>
									setAttributes( { showVenue: value } )
								}
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={ __( 'Show excerpt', 'datelark' ) }
								checked={ showExcerpt }
								onChange={ ( value ) =>
									setAttributes( { showExcerpt: value } )
								}
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={ __(
									'Show day numbers and month headings',
									'datelark'
								) }
								checked={ !! showDayNumbers }
								onChange={ ( value ) =>
									setAttributes( { showDayNumbers: value } )
								}
								__nextHasNoMarginBottom
							/>
						</>
					) }
					<ToggleControl
						label={ __( 'Only featured events', 'datelark' ) }
						help={ __(
							'For a highlights box: lists only events marked "Featured event".',
							'datelark'
						) }
						checked={ !! onlyFeatured }
						onChange={ ( value ) =>
							setAttributes( { onlyFeatured: value } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show repeating events once', 'datelark' ) }
						help={ __(
							'Lists only the next date of an event that repeats, instead of every date.',
							'datelark'
						) }
						checked={ !! repeatsOnce }
						onChange={ ( value ) =>
							setAttributes( { repeatsOnce: value } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show "See all events" link', 'datelark' ) }
						checked={ showAllLink }
						onChange={ ( value ) =>
							setAttributes( { showAllLink: value } )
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
				<PanelBody
					title={ __( 'Event series', 'datelark' ) }
					initialOpen={ false }
				>
					<ToggleControl
						label={ __(
							'On the page of a series, venue or organizer, list its events',
							'datelark'
						) }
						help={ __(
							'For the "Event series", "Venue" and "Organizer" templates. Everywhere else the list follows the choice below.',
							'datelark'
						) }
						checked={ !! followSeriesPage }
						onChange={ ( value ) =>
							setAttributes( { followSeriesPage: value } )
						}
						__nextHasNoMarginBottom
					/>
					<EventSeriesPicker
						value={ eventSeries }
						onChange={ ( value ) =>
							setAttributes( { eventSeries: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<ServerSideRender
				block="datelark/upcoming-list"
				attributes={ attributes }
				skipBlockSupportAttributes
			/>
		</div>
	);
}
