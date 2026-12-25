import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { ServerSideRender } from '@wordpress/server-side-render';

/**
 * Shown while the server has nothing to show: no event yet.
 */
function Empty() {
	return (
		<p className="datelark-details__placeholder">
			{ __(
				'Event details appear here: date, time, venue and more.',
				'datelark'
			) }
		</p>
	);
}

/**
 * The editor shows the markup the server renders for the page, so the
 * preview matches the front end. Block supports (colors, spacing) stay on
 * this wrapper only, so they are not applied twice. In a template, with no
 * event in context, the server shows the newest event, or the newest venue or
 * organizer in the template of their pages.
 *
 * @param {Object}                       props               Block props.
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Attribute setter.
 * @param {Object}                       props.context       Block context (postId, postType).
 */
export default function Edit( { attributes, setAttributes, context } ) {
	const blockProps = useBlockProps();
	const hasDetails =
		context?.postId &&
		[ 'datelark_event', 'datelark_venue', 'datelark_organizer' ].includes(
			context?.postType
		);
	// Such as "twentytwentyfive//single-datelark_venue" in the Site Editor.
	const editedId = useSelect(
		( select ) => String( select( editorStore )?.getCurrentPostId() ?? '' ),
		[]
	);
	const templateFor = editedId.match(
		/single-(datelark_venue|datelark_organizer)/
	)?.[ 1 ];
	// In a template, the server previews the newest event.
	const isTemplate =
		! context?.postType ||
		[ 'wp_template', 'wp_template_part' ].includes( context.postType );
	let urlQueryArgs = {};
	if ( hasDetails ) {
		urlQueryArgs = { post_id: context.postId };
	} else if ( isTemplate ) {
		urlQueryArgs = { datelark_preview: templateFor || 1 };
	}

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody title={ __( 'Details settings', 'datelark' ) }>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Layout', 'datelark' ) }
						value={ attributes.layout }
						options={ [
							{
								label: __( 'Full', 'datelark' ),
								value: 'full',
							},
							{
								label: __( 'Date and venue only', 'datelark' ),
								value: 'compact',
							},
						] }
						onChange={ ( layout ) => setAttributes( { layout } ) }
					/>
					{ attributes.layout === 'compact' && (
						<ToggleControl
							label={ __( 'Show how it repeats', 'datelark' ) }
							help={ __(
								'For lists that show a repeating event once, such as "Every Tuesday".',
								'datelark'
							) }
							checked={ !! attributes.showRepeat }
							onChange={ ( showRepeat ) =>
								setAttributes( { showRepeat } )
							}
						/>
					) }
					{ attributes.layout === 'full' && (
						<>
							<ToggleControl
								label={ __(
									'Show directions link',
									'datelark'
								) }
								help={ __(
									'Opens Google Maps in a new tab. Shown when the venue has an address or a map position.',
									'datelark'
								) }
								checked={ attributes.showDirections }
								onChange={ ( showDirections ) =>
									setAttributes( { showDirections } )
								}
							/>
							<ToggleControl
								label={ __( 'Show map', 'datelark' ) }
								help={ __(
									'With a map position, a map from OpenStreetMap loads in the page when a visitor clicks. With only an address, Google Maps opens in a new tab.',
									'datelark'
								) }
								checked={ attributes.showMap }
								onChange={ ( showMap ) =>
									setAttributes( { showMap } )
								}
							/>
							<ToggleControl
								label={ __( 'Show venue phone', 'datelark' ) }
								checked={ attributes.showVenuePhone }
								onChange={ ( showVenuePhone ) =>
									setAttributes( { showVenuePhone } )
								}
							/>
							<ToggleControl
								label={ __( 'Show venue website', 'datelark' ) }
								checked={ attributes.showVenueWebsite }
								onChange={ ( showVenueWebsite ) =>
									setAttributes( { showVenueWebsite } )
								}
							/>
							<ToggleControl
								label={ __( 'Show categories', 'datelark' ) }
								help={ __(
									'The "Single event" template already shows them below the content.',
									'datelark'
								) }
								checked={ !! attributes.showCategories }
								onChange={ ( showCategories ) =>
									setAttributes( { showCategories } )
								}
							/>
							<ToggleControl
								label={ __(
									'Show "Add to calendar" links',
									'datelark'
								) }
								help={ __(
									'Shown for dates that have not ended yet.',
									'datelark'
								) }
								checked={ attributes.showCalendarLinks }
								onChange={ ( showCalendarLinks ) =>
									setAttributes( { showCalendarLinks } )
								}
							/>
						</>
					) }
				</PanelBody>
			</InspectorControls>
			<ServerSideRender
				block="datelark/event-details"
				attributes={ attributes }
				skipBlockSupportAttributes
				urlQueryArgs={ urlQueryArgs }
				EmptyResponsePlaceholder={ Empty }
			/>
		</div>
	);
}
