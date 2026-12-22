/**
 * The "Venue details" and "Organizer details" panels in the editor sidebar.
 *
 * Both read and write the registered post meta through the editor's own data
 * store, like the Event details panel. A wrong web or email address locks
 * saving until it is fixed; the server checks the same rules again
 * (Meta::validate_rest_contact()).
 */
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { TextControl } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import { useEffect } from '@wordpress/element';

/**
 * Internal dependencies
 */
import {
	isValidEmail,
	isValidWebAddress,
} from '../../shared/contact-settings';
import './style.scss';

const LOCK = 'datelark-contact-details';

/**
 * Title and fields of the panel for a post type. Keys match
 * Meta::venue_fields() and Meta::organizer_fields() in PHP.
 *
 * @param {string} postType Post type.
 * @return {?{title: string, fields: Array<{key: string, label: string, type?: string}>}} Panel, or null for other post types.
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
 * The panel's fields.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.postType Post type.
 * @param {number}   props.postId   Post ID.
 * @param {string}   props.title    Panel title.
 * @param {Object[]} props.fields   Fields from panelFor().
 */
function ContactPanel( { postType, postId, title, fields } ) {
	const [ meta = {}, setMeta ] = useEntityProp(
		'postType',
		postType,
		'meta',
		postId
	);
	const { lockPostSaving, unlockPostSaving } = useDispatch( editorStore );

	const hasErrors = fields.some( ( { key, type } ) =>
		errorFor( type, meta[ key ] || '' )
	);

	useEffect( () => {
		if ( hasErrors ) {
			lockPostSaving( LOCK );
		} else {
			unlockPostSaving( LOCK );
		}
	}, [ hasErrors, lockPostSaving, unlockPostSaving ] );

	// Never leave saving locked once the panel is gone.
	useEffect( () => () => unlockPostSaving( LOCK ), [ unlockPostSaving ] );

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
		<ContactPanel { ...panel } postType={ postType } postId={ postId } />
	) : null;
}

registerPlugin( 'datelark-contact-details', { render: ContactDetails } );
