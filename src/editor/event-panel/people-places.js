/**
 * Where and who: venue, online meeting link and organizers.
 *
 * Both pickers ask the server as you type, so they work with 5 venues or
 * 5,000, and can create a new venue or organizer without leaving the event.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { resolveSelect, useDispatch, useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { Button, ComboboxControl, TextControl } from '@wordpress/components';

const VENUE = 'datelark_venue';
const ORGANIZER = 'datelark_organizer';
const ADD = '__datelark_add__';
const NONE = '__datelark_none__';

/**
 * A post's title as plain text.
 *
 * @param {Object} record Post record.
 * @return {string} Title.
 */
function titleOf( record ) {
	const title =
		record?.title?.raw ?? decodeEntities( record?.title?.rendered || '' );
	return title || __( '(no title)', 'datelark' );
}

/**
 * The request behind a picker's list.
 *
 * @param {string} search Typed text.
 * @return {Object} Query.
 */
function queryFor( search ) {
	const query = {
		per_page: 20,
		status: 'publish,draft',
		orderby: 'title',
		order: 'asc',
		_fields: 'id,title,status',
	};
	return search ? { ...query, search } : query;
}

/**
 * Whether two names are the same, ignoring case and spaces around them.
 *
 * @param {string} a Name.
 * @param {string} b Name.
 * @return {boolean} True when the same.
 */
function isSameName( a, b ) {
	return a.trim().toLowerCase() === b.trim().toLowerCase();
}

/**
 * Searches venues or organizers, and loads the chosen ones by ID.
 *
 * @param {string}   postType Post type.
 * @param {string}   search   Typed text.
 * @param {number[]} chosen   Chosen IDs.
 * @return {{found: Object[], picked: Object[], isLoading: boolean}} Records.
 */
function usePosts( postType, search, chosen ) {
	const chosenKey = chosen.join( ',' );
	return useSelect(
		( select ) => {
			const { getEntityRecords, hasFinishedResolution } =
				select( coreStore );
			const query = queryFor( search );
			const ids = chosenKey ? chosenKey.split( ',' ).map( Number ) : [];
			const pickedQuery = {
				...queryFor( '' ),
				include: ids,
				per_page: Math.max( ids.length, 1 ),
			};
			return {
				found: getEntityRecords( 'postType', postType, query ) || [],
				picked: ids.length
					? getEntityRecords( 'postType', postType, pickedQuery ) ||
						[]
					: [],
				// Also true in the moment before the request starts.
				isLoading: ! hasFinishedResolution( 'getEntityRecords', [
					'postType',
					postType,
					query,
				] ),
			};
		},
		[ postType, search, chosenKey ]
	);
}

/**
 * Creates a venue or organizer with just a name: published when the user may
 * publish it, so it shows on the event page at once, a draft otherwise.
 *
 * Waits for the search first and uses one that already has the name. The
 * picker keeps "Add" selected while the next search runs, so Enter can ask to
 * add a name that the search is about to find.
 *
 * @param {string}  postType   Post type.
 * @param {boolean} canPublish Whether the user may publish this post type.
 * @return {{create: (search: string) => Promise<number>, isSaving: boolean, error: string}} Helper.
 */
function useCreate( postType, canPublish ) {
	const { saveEntityRecord } = useDispatch( coreStore );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const create = async ( search ) => {
		const title = search.trim();
		if ( ! title ) {
			return 0;
		}
		setIsSaving( true );
		setError( '' );
		try {
			const found = await resolveSelect( coreStore ).getEntityRecords(
				'postType',
				postType,
				queryFor( search )
			);
			const existing = found?.find( ( item ) =>
				isSameName( titleOf( item ), title )
			);
			if ( existing ) {
				return existing.id;
			}
			const record = await saveEntityRecord(
				'postType',
				postType,
				{ title, status: canPublish ? 'publish' : 'draft' },
				{ throwOnError: true }
			);
			return record?.id || 0;
		} catch ( e ) {
			setError(
				e?.message || __( 'It could not be created.', 'datelark' )
			);
			return 0;
		} finally {
			setIsSaving( false );
		}
	};
	return { create, isSaving, error };
}

/**
 * Text under a picker: an error, a note when a chosen one is still a draft
 * (drafts are left out of the event page), or how to use the field.
 *
 * @param {string}   error  Error from useCreate(), if any.
 * @param {Object[]} picked Chosen records.
 * @return {string} Help text.
 */
function helpFor( error, picked ) {
	if ( error ) {
		return error;
	}
	if ( picked.some( ( record ) => record.status === 'draft' ) ) {
		return __(
			'Saved as a draft. An editor needs to publish it before it shows on the event page.',
			'datelark'
		);
	}
	return __( 'Type to search, or type a new name to add it.', 'datelark' );
}

/**
 * Options for a picker, with an "Add" choice when the typed name is new.
 *
 * "Add" waits for the search to finish: offered earlier, a fast typist could
 * create a second copy of a venue or organizer that already exists.
 *
 * @param {Object[]} records   Records to list.
 * @param {string}   search    Typed text.
 * @param {string}   addLabel  Label pattern for the "Add" choice, with %s.
 * @param {boolean}  isLoading Whether the search is still running.
 * @return {Object[]} Options.
 */
function optionsFor( records, search, addLabel, isLoading ) {
	const seen = new Set();
	const options = [];
	records.forEach( ( record ) => {
		if ( ! seen.has( record.id ) ) {
			seen.add( record.id );
			options.push( {
				value: String( record.id ),
				label: titleOf( record ),
			} );
		}
	} );
	const typed = search.trim();
	const exists = options.some( ( option ) =>
		isSameName( option.label, typed )
	);
	if ( typed && ! exists && ! isLoading ) {
		options.push( { value: ADD, label: sprintf( addLabel, typed ) } );
	}
	return options;
}

/**
 * Venue picker.
 *
 * @param {Object}                    props         Props.
 * @param {Object}                    props.meta    Event meta.
 * @param {(changes: Object) => void} props.setMeta Sets several meta keys at once.
 */
function VenueField( { meta, setMeta } ) {
	const [ search, setSearch ] = useState( '' );
	const venueId = Number( meta._datelark_venue_id ) || 0;
	const { found, picked, isLoading } = usePosts(
		VENUE,
		search,
		venueId ? [ venueId ] : []
	);
	const { create, isSaving, error } = useCreate(
		VENUE,
		!! window.datelarkEditor?.canPublishVenues
	);

	const options = [
		{ value: NONE, label: __( 'No venue', 'datelark' ) },
		...optionsFor(
			[ ...picked, ...found ],
			search,
			/* translators: %s: venue name typed by the user. */
			__( 'Add venue: %s', 'datelark' ),
			isLoading
		),
	];

	const onChange = async ( value ) => {
		if ( value === ADD ) {
			const id = await create( search );
			if ( id ) {
				setMeta( { _datelark_venue_id: id } );
			}
			return;
		}
		setMeta( {
			_datelark_venue_id: value && value !== NONE ? Number( value ) : 0,
		} );
	};

	return (
		<ComboboxControl
			label={ __( 'Venue', 'datelark' ) }
			value={ venueId ? String( venueId ) : NONE }
			options={ options }
			onChange={ onChange }
			onFilterValueChange={ setSearch }
			isLoading={ isLoading || isSaving }
			allowReset={ false }
			help={ helpFor( error, picked ) }
			__nextHasNoMarginBottom
			__next40pxDefaultSize
		/>
	);
}

/**
 * Organizers picker: pick several, each listed with a Remove button.
 *
 * @param {Object}                    props         Props.
 * @param {Object}                    props.meta    Event meta.
 * @param {(changes: Object) => void} props.setMeta Sets several meta keys at once.
 */
function OrganizersField( { meta, setMeta } ) {
	const [ search, setSearch ] = useState( '' );
	const chosen = ( meta._datelark_organizer_ids || [] ).map( Number );
	const { found, picked, isLoading } = usePosts( ORGANIZER, search, chosen );
	const { create, isSaving, error } = useCreate(
		ORGANIZER,
		!! window.datelarkEditor?.canPublishOrganizers
	);

	const byId = new Map( picked.map( ( record ) => [ record.id, record ] ) );
	const options = optionsFor(
		found.filter( ( record ) => ! chosen.includes( record.id ) ),
		search,
		/* translators: %s: organizer name typed by the user. */
		__( 'Add organizer: %s', 'datelark' ),
		isLoading
	);

	const add = async ( value ) => {
		if ( ! value ) {
			return;
		}
		const id = value === ADD ? await create( search ) : Number( value );
		if ( id && ! chosen.includes( id ) ) {
			setMeta( { _datelark_organizer_ids: [ ...chosen, id ] } );
		}
	};

	return (
		<div className="datelark-organizers">
			<ComboboxControl
				label={ __( 'Organizers', 'datelark' ) }
				value={ null }
				options={ options }
				onChange={ add }
				onFilterValueChange={ setSearch }
				isLoading={ isLoading || isSaving }
				help={ helpFor( error, picked ) }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			{ chosen.length > 0 && (
				<ul className="datelark-organizers__list">
					{ chosen.map( ( id ) => {
						const name = byId.has( id )
							? titleOf( byId.get( id ) )
							: __( 'Loading…', 'datelark' );
						return (
							<li
								key={ id }
								className="datelark-organizers__item"
							>
								<span>{ name }</span>
								<Button
									variant="link"
									isDestructive
									size="small"
									label={ sprintf(
										/* translators: %s: organizer name. */
										__( 'Remove %s', 'datelark' ),
										name
									) }
									onClick={ () =>
										setMeta( {
											_datelark_organizer_ids:
												chosen.filter(
													( other ) => other !== id
												),
										} )
									}
								>
									{ __( 'Remove', 'datelark' ) }
								</Button>
							</li>
						);
					} ) }
				</ul>
			) }
		</div>
	);
}

/**
 * The Where and Who section.
 *
 * @param {Object}                    props           Props.
 * @param {Object}                    props.meta      Event meta.
 * @param {(changes: Object) => void} props.setMeta   Sets several meta keys at once.
 * @param {string}                    props.linkError Online link error, if any.
 */
export default function PeoplePlacesSection( { meta, setMeta, linkError } ) {
	return (
		<>
			<VenueField meta={ meta } setMeta={ setMeta } />
			<TextControl
				label={ __( 'Online meeting link', 'datelark' ) }
				type="url"
				value={ meta._datelark_online_url || '' }
				onChange={ ( value ) =>
					setMeta( { _datelark_online_url: value.trim() } )
				}
				help={
					linkError ||
					__( 'Zoom, Meet, Teams or a live stream.', 'datelark' )
				}
				className={ linkError ? 'datelark-has-error' : undefined }
				aria-invalid={ linkError ? true : undefined }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			<OrganizersField meta={ meta } setMeta={ setMeta } />
		</>
	);
}
