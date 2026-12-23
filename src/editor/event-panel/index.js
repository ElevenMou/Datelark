/**
 * The "Event details" panel in the event editor sidebar.
 *
 * Reads and writes the registered post meta through the editor's own data
 * store, so values save with the post and Undo works as usual. Invalid dates
 * or web addresses lock saving until they are fixed; the server checks the
 * same rules again (Meta::validate_rest_event()).
 */
import { __, sprintf } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	PluginPostStatusInfo,
	store as editorStore,
} from '@wordpress/editor';
import { Button, Notice } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { getSettings } from '@wordpress/date';
import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import WhenSection from './when';
import TimezoneSection from './timezone';
import PeoplePlacesSection from './people-places';
import DetailsSection from './details';
import RepeatSection from './repeat';
import DatesList from './dates-list';
import { ContinuedByNotice, ContinuesNotice } from './split-notices';
import { formatLocal } from '../../shared/dates';
import { isValidWebAddress } from '../../shared/contact-settings';
import { defaultTimes, isValidRange } from '../../shared/date-settings';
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
	const { postType, postId, isNew, isSaved, series } = useSelect(
		( select ) => {
			const editor = select( editorStore );
			const id = editor.getCurrentPostId();
			return {
				postType: editor.getCurrentPostType(),
				postId: id,
				isNew: editor.isEditedPostNew(),
				isSaved:
					! editor.isEditedPostNew() && ! editor.isEditedPostDirty(),
				// Read-only link between a series and its one-date edits (Series::rest_value()).
				series:
					select( coreStore ).getEntityRecord(
						'postType',
						POST_TYPE,
						id
					)?.datelark_series || null,
			};
		},
		[]
	);
	const [ repeatErrors, setRepeatErrors ] = useState( {} );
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
	const hasErrors = !! (
		rangeError ||
		linkError ||
		urlError ||
		Object.keys( repeatErrors ).length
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

				{ series?.series ? (
					<Notice status="info" isDismissible={ false }>
						{ sprintf(
							/* translators: 1: a date, 2: title of the repeating event. */
							__(
								'This is the %1$s date of “%2$s”. Changes here affect only this date.',
								'datelark'
							),
							formatLocal(
								`${ series.date } 00:00:00`,
								getSettings().formats.date
							),
							series.series.title
						) }{ ' ' }
						{ series.series.edit_link && (
							<a href={ series.series.edit_link }>
								{ __( 'Open the whole series', 'datelark' ) }
							</a>
						) }
					</Notice>
				) : (
					<>
						<ContinuesNotice split={ series?.split } />
						<ContinuedByNotice split={ series?.split } />
						<Heading>{ __( 'Repeat', 'datelark' ) }</Heading>
						<RepeatSection
							meta={ meta }
							setMeta={ setMeta }
							onErrors={ setRepeatErrors }
						/>
						<DatesList
							meta={ meta }
							setMeta={ setMeta }
							postId={ isNew ? 0 : postId }
							isSaved={ isSaved }
							edits={ series?.edits || [] }
							hasRule={ !! meta._datelark_rrule }
						/>
					</>
				) }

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

/**
 * "Duplicate event" in the post summary panel, for saved events.
 */
function DuplicateButton() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const url = window.datelarkEditor?.duplicateUrl;
	if ( postType !== POST_TYPE || ! url ) {
		return null;
	}
	return (
		<PluginPostStatusInfo>
			<Button variant="secondary" href={ url } __next40pxDefaultSize>
				{ __( 'Duplicate event', 'datelark' ) }
			</Button>
		</PluginPostStatusInfo>
	);
}

registerPlugin( 'datelark-event-details', { render: EventDetailsPanel } );
registerPlugin( 'datelark-duplicate', { render: DuplicateButton } );
