/**
 * The "Venue details" and "Organizer details" panels in the editor sidebar.
 *
 * Both read and write the registered post meta through the editor's own data
 * store, like the Event details panel. A wrong web or email address, or map
 * position, locks saving until it is fixed; the server checks the same rules
 * again (Meta::validate_rest_contact()).
 */
import { __, sprintf } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import {
	ExternalLink,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import { useEffect, useState } from '@wordpress/element';
import { store as noticesStore } from '@wordpress/notices';

/**
 * Internal dependencies
 */
import { isValidEmail, isValidWebAddress } from '../../shared/contact-settings';
import {
	formatPosition,
	mapSearchUrl,
	parsePosition,
} from '../../shared/map-position';
import './style.scss';

const LOCK = 'datelark-contact-details';
const HIDDEN_NOTICE = 'datelark-hidden-text';

function showTextLabel() {
	return __( 'Show this text and picture on the page', 'datelark' );
}

/**
 * Title and fields of the panel for a post type. Keys match
 * Meta::venue_fields() and Meta::organizer_fields() in PHP.
 *
 * @param {string} postType Post type.
 * @return {?{title: string, fields: Array<{key: string, label: string, type?: string}>, hasPosition?: boolean, hasShowContact?: boolean}} Panel, or null for other post types.
 */
function panelFor( postType ) {
	const phone = {
		key: '_datelark_phone',
		label: __( 'Phone', 'datelark' ),
		type: 'tel',
	};
	const website = {
		key: '_datelark_website',
		label: __( 'Website', 'datelark' ),
		type: 'url',
	};
	if ( postType === 'datelark_venue' ) {
		return {
			title: __( 'Venue details', 'datelark' ),
			hasPosition: true,
			fields: [
				{
					key: '_datelark_address',
					label: __( 'Address', 'datelark' ),
				},
				{ key: '_datelark_city', label: __( 'City', 'datelark' ) },
				{
					key: '_datelark_region',
					label: __( 'State or region', 'datelark' ),
				},
				{
					key: '_datelark_postcode',
					label: __( 'Postcode', 'datelark' ),
				},
				{
					key: '_datelark_country',
					label: __( 'Country', 'datelark' ),
				},
				phone,
				website,
			],
		};
	}
	if ( postType === 'datelark_organizer' ) {
		return {
			title: __( 'Organizer details', 'datelark' ),
			hasShowContact: true,
			fields: [
				phone,
				{
					key: '_datelark_email',
					label: __( 'Email', 'datelark' ),
					type: 'email',
				},
				website,
			],
		};
	}
	return null;
}

/**
 * What is wrong with a value, in words, or an empty string.
 *
 * @param {string} type  Field type.
 * @param {string} value Value.
 * @return {string} Error.
 */
function errorFor( type, value ) {
	if ( type === 'url' && ! isValidWebAddress( value ) ) {
		return __(
			'Enter a full web address, starting with https://',
			'datelark'
		);
	}
	if ( type === 'email' && ! isValidEmail( value ) ) {
		return __(
			'Enter an email address, such as name@example.com.',
			'datelark'
		);
	}
	return '';
}

/**
 * What is wrong with a map position, in words, or an empty string.
 *
 * @param {string} code Error from parsePosition(), or an empty string.
 * @return {string} Error.
 */
function positionError( code ) {
	const errors = {
		short: __(
			'This is a short link. Open it in your browser, then copy the full link from the address bar.',
			'datelark'
		),
		place: __(
			'This link has no single position in it. Open the place on the map, then copy the link from the address bar.',
			'datelark'
		),
		comma: __(
			'Use a point for decimals, and a comma between the two numbers: 33.5931, -7.6203',
			'datelark'
		),
		range: __(
			'The latitude goes from -90 to 90 and the longitude from -180 to 180. Latitude comes first.',
			'datelark'
		),
		format: __(
			'Enter a latitude and a longitude, such as 33.5931, -7.6203, or a full link from OpenStreetMap or Google Maps.',
			'datelark'
		),
	};
	return errors[ code ] || '';
}

/**
 * The venue's map position. It is saved as two numbers, only when the text
 * can be read; until then the text is kept as typed.
 *
 * @param {Object}                  props          Props.
 * @param {Object}                  props.meta     Post meta.
 * @param {Function}                props.setMeta  Saves post meta.
 * @param {?string}                 props.draft    Text being typed; null shows the saved position.
 * @param {(text: ?string) => void} props.setDraft Changes the text.
 * @param {string}                  props.error    What is wrong with the text.
 */
function PositionControl( { meta, setMeta, draft, setDraft, error } ) {
	const title = useSelect(
		( select ) => select( editorStore ).getEditedPostAttribute( 'title' ),
		[]
	);
	const search = mapSearchUrl( title, meta );
	return (
		<>
			<TextControl
				label={ __( 'Map position', 'datelark' ) }
				value={
					draft ??
					formatPosition( meta._datelark_lat, meta._datelark_lng )
				}
				onChange={ ( next ) => {
					const position = parsePosition( next );
					if ( position?.error ) {
						setDraft( next );
						return;
					}
					setMeta( {
						...meta,
						_datelark_lat: position ? position.lat : null,
						_datelark_lng: position ? position.lng : null,
					} );
					// A link gives way to its position at once.
					setDraft( /[a-z]/i.test( next ) ? null : next );
				} }
				onBlur={ () => ! error && setDraft( null ) }
				help={
					error ||
					__(
						'Shows a map on the pages of the venue and its events. Without it, a venue with an address links to Google Maps. Paste a link from OpenStreetMap or Google Maps, or type the latitude and longitude.',
						'datelark'
					)
				}
				className={ error ? 'datelark-has-error' : undefined }
				aria-invalid={ error ? true : undefined }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			{ search && (
				<ExternalLink href={ search }>
					{ __( 'Find on the map', 'datelark' ) }
				</ExternalLink>
			) }
		</>
	);
}

/**
 * The panel's fields.
 *
 * @param {Object}   props                Props.
 * @param {string}   props.postType       Post type.
 * @param {number}   props.postId         Post ID.
 * @param {string}   props.title          Panel title.
 * @param {Object[]} props.fields         Fields from panelFor().
 * @param {boolean}  props.hasPosition    Whether there is a map position field.
 * @param {boolean}  props.hasShowContact Whether showing the phone and email is a choice.
 */
function ContactPanel( {
	postType,
	postId,
	title,
	fields,
	hasPosition,
	hasShowContact,
} ) {
	const [ meta = {}, setMeta ] = useEntityProp(
		'postType',
		postType,
		'meta',
		postId
	);
	const { lockPostSaving, unlockPostSaving } = useDispatch( editorStore );
	const { createWarningNotice, removeNotice } = useDispatch( noticesStore );
	const isTextHidden = !! meta._datelark_hide_text;
	// Kept here, as a closed panel drops its fields.
	const [ position, setPosition ] = useState( null );
	const wrongPosition = positionError(
		position === null ? '' : parsePosition( position )?.error
	);

	const hasErrors =
		!! wrongPosition ||
		fields.some( ( { key, type } ) => errorFor( type, meta[ key ] || '' ) );

	useEffect( () => {
		if ( hasErrors ) {
			lockPostSaving( LOCK );
		} else {
			unlockPostSaving( LOCK );
		}
	}, [ hasErrors, lockPostSaving, unlockPostSaving ] );

	// Never leave saving locked once the panel is gone.
	useEffect( () => () => unlockPostSaving( LOCK ), [ unlockPostSaving ] );

	// Above the text itself: this panel may be closed.
	useEffect( () => {
		if ( isTextHidden ) {
			createWarningNotice(
				sprintf(
					/* translators: 1: name of a setting. 2: name of the panel it is in. */
					__(
						'Visitors do not see this text and picture. To show them, turn on “%1$s” under %2$s.',
						'datelark'
					),
					showTextLabel(),
					title
				),
				{ id: HIDDEN_NOTICE, isDismissible: false }
			);
		} else {
			removeNotice( HIDDEN_NOTICE );
		}
	}, [ isTextHidden, title, createWarningNotice, removeNotice ] );

	return (
		<PluginDocumentSettingPanel
			name="datelark-contact-details"
			title={ title }
			className="datelark-contact-details"
		>
			<div className="datelark-contact-details__fields">
				{ fields.map( ( { key, label, type = 'text' } ) => {
					const value = meta[ key ] || '';
					const error = errorFor( type, value );
					return (
						<TextControl
							key={ key }
							label={ label }
							type={ type }
							value={ value }
							onChange={ ( next ) =>
								setMeta( {
									...meta,
									[ key ]:
										type === 'url' || type === 'email'
											? next.trim()
											: next,
								} )
							}
							help={ error || undefined }
							className={
								error ? 'datelark-has-error' : undefined
							}
							aria-invalid={ error ? true : undefined }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					);
				} ) }
				{ hasShowContact && (
					<ToggleControl
						label={ __(
							'Show phone and email to visitors',
							'datelark'
						) }
						help={ __(
							"On this organizer's page. When off, only editors see them.",
							'datelark'
						) }
						checked={ !! meta._datelark_show_contact }
						onChange={ ( next ) =>
							setMeta( { ...meta, _datelark_show_contact: next } )
						}
						__nextHasNoMarginBottom
					/>
				) }
				<ToggleControl
					label={ showTextLabel() }
					help={ __(
						'The text and featured image in this editor. When off, only editors see them.',
						'datelark'
					) }
					checked={ ! isTextHidden }
					onChange={ ( next ) =>
						setMeta( { ...meta, _datelark_hide_text: ! next } )
					}
					__nextHasNoMarginBottom
				/>
				{ hasPosition && (
					<PositionControl
						meta={ meta }
						setMeta={ setMeta }
						draft={ position }
						setDraft={ setPosition }
						error={ wrongPosition }
					/>
				) }
			</div>
		</PluginDocumentSettingPanel>
	);
}

function ContactDetails() {
	const { postType, postId } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postType: editor.getCurrentPostType(),
			postId: editor.getCurrentPostId(),
		};
	}, [] );
	const panel = panelFor( postType );
	return panel ? (
		<ContactPanel
			key={ postId }
			{ ...panel }
			postType={ postType }
			postId={ postId }
		/>
	) : null;
}

registerPlugin( 'datelark-contact-details', { render: ContactDetails } );
