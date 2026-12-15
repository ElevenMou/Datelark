import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

/**
 * The editor shows the same markup as the front end, rendered by the server,
 * so templates look right in the Site Editor.
 *
 * @param {Object}                       props               Block props.
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Attribute setter.
 * @param {Object}                       props.context       Block context (postId, postType).
 */
export default function Edit( { attributes, setAttributes, context } ) {
	const blockProps = useBlockProps();
	const isEvent = context?.postType === 'datelark_event' && context?.postId;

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
				</PanelBody>
			</InspectorControls>
			{ isEvent ? (
				<ServerSideRender
					block="datelark/event-details"
					attributes={ attributes }
					urlQueryArgs={ { post_id: context.postId } }
				/>
			) : (
				<p className="datelark-details__placeholder">
					{ __(
						'Event details appear here: date, time, venue and more.',
						'datelark'
					) }
				</p>
			) }
		</div>
	);
}
