/**
 * The "Event details" panel in the event editor sidebar.
 *
 * Reads and writes the registered post meta through the editor's own data
 * store, so values save with the post and Undo works as usual. Invalid dates
 * or web addresses lock saving until they are fixed; the server checks the
 * same rules again (Meta::validate_rest_event()).
 */
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import { useEffect, useRef } from '@wordpress/element';

/**
 * Internal dependencies
 */
import WhenSection from './when';
import TimezoneSection from './timezone';
import PeoplePlacesSection from './people-places';
import DetailsSection from './details';
import {
	defaultTimes,
	isValidRange,
	isValidWebAddress,
} from '../../shared/date-settings';
import './style.scss';

const POST_TYPE = 'datelark_event';
const LOCK = 'datelark-event-details';

/**
 * Section heading inside the panel.
 *
 * @param {Object} props          Props.
 * @param {string} props.children Heading text.
 */
function Heading( { children } ) {
	return <h3 className="datelark-event-details__heading">{ children }</h3>;
}

function EventDetailsPanel() {
	const { postType, postId, isNew } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postType: editor.getCurrentPostType(),
			postId: editor.getCurrentPostId(),
			isNew: editor.isEditedPostNew(),
		};
	}, [] );
	const [ meta = {}, setMetaObject ] = useEntityProp(
		'postType',
		POST_TYPE,
		'meta',
		postId
	);
	const { lockPostSaving, unlockPostSaving } = useDispatch( editorStore );

	const setMeta = ( changes ) => setMetaObject( { ...meta, ...changes } );

	// A new event starts at the next whole hour and lasts one hour.
	const filledDefaults = useRef( false );
	useEffect( () => {
		if (
			postType === POST_TYPE &&
			isNew &&
			! filledDefaults.current &&
			! meta._datelark_start
		) {
			filledDefaults.current = true;
			const { start, end } = defaultTimes( new Date() );
			setMetaObject( {
				...meta,
				_datelark_start: start,
				_datelark_end: end,
			} );
		}
	} );

	const rangeError = isValidRange(
		meta._datelark_start || '',
		meta._datelark_end || '',
		!! meta._datelark_all_day
	)
		? ''
		: __( 'The event cannot end before it starts.', 'datelark' );
	const addressError = __(
		'Enter a full web address, starting with https://',
		'datelark'
	);
	const linkError = isValidWebAddress( meta._datelark_online_url )
		? ''
		: addressError;
	const urlError = isValidWebAddress( meta._datelark_url )
		? ''
		: addressError;
	const hasErrors = !! ( rangeError || linkError || urlError );

	useEffect( () => {
		if ( hasErrors ) {
			lockPostSaving( LOCK );
		} else {
			unlockPostSaving( LOCK );
		}
	}, [ hasErrors, lockPostSaving, unlockPostSaving ] );

	// Never leave saving locked once the panel is gone.
	useEffect( () => () => unlockPostSaving( LOCK ), [ unlockPostSaving ] );

	if ( postType !== POST_TYPE ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="datelark-event-details"
			title={ __( 'Event details', 'datelark' ) }
			className="datelark-event-details"
		>
			<div className="datelark-event-details__fields">
				<Heading>{ __( 'When', 'datelark' ) }</Heading>
				<WhenSection
					meta={ meta }
					setMeta={ setMeta }
					error={ rangeError }
				/>
				<TimezoneSection meta={ meta } setMeta={ setMeta } />

				<Heading>{ __( 'Where and who', 'datelark' ) }</Heading>
				<PeoplePlacesSection
					meta={ meta }
					setMeta={ setMeta }
					linkError={ linkError }
				/>

				<Heading>
					{ __( 'Status, tickets and links', 'datelark' ) }
				</Heading>
				<DetailsSection
					meta={ meta }
					setMeta={ setMeta }
					urlError={ urlError }
				/>
			</div>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'datelark-event-details', { render: EventDetailsPanel } );
