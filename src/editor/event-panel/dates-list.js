/**
 * The coming dates of a repeating event, before it is saved, with Skip,
 * "Edit only this date", "Change this and later dates", skipped dates, extra
 * dates and one-date edits.
 *
 * The dates come from POST /datelark/v1/preview, which runs the same server
 * code as a save, so this list always matches the calendar.
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { getSettings } from '@wordpress/date';
import { useEffect, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { DateField } from './when';
import { formatLocal } from '../../shared/dates';

const PAGE = 10;

/**
 * The site's date format with the week day in front.
 *
 * @return {string} PHP date format.
 */
function dayFormat() {
	return sprintf(
		/* translators: %s: the site's date format. "l" is the week day, as in PHP date formats; move it if your language needs it. */
		_x( 'l, %s', 'date format with the week day', 'datelark' ),
		getSettings().formats.date
	);
}

/**
 * A date written in full in the site's format, with the time unless all day.
 *
 * @param {string}  local  Stored local time.
 * @param {boolean} allDay All-day event.
 * @return {string} Text.
 */
function fullDate( local, allDay ) {
	const { formats } = getSettings();
	return formatLocal(
		local,
		allDay
			? dayFormat()
			: sprintf(
					/* translators: 1: date format, 2: time format. Change the order or the word between them if your language needs it. */
					__( '%1$s %2$s', 'datelark' ),
					dayFormat(),
					formats.time
				)
	);
}

/**
 * Loads the preview after the settings stop changing for 400 ms.
 *
 * @param {boolean} enabled Fetch at all: a one-off event has nothing to preview.
 * @param {Object}  request Preview request body.
 * @return {{dates: Object[], hasMore: boolean, severalTimes: boolean, isLoading: boolean, error: string, retry: () => void}} State.
 */
function usePreview( enabled, request ) {
	const [ state, setState ] = useState( {
		dates: [],
		hasMore: false,
		severalTimes: false,
		isLoading: true,
		error: '',
	} );
	const [ attempt, setAttempt ] = useState( 0 );
	const key = JSON.stringify( request );
	const [ debouncedKey, setDebouncedKey ] = useState( key );
	const settle = useDebounce( setDebouncedKey, 400 );

	useEffect( () => {
		settle( key );
	}, [ key, settle ] );

	useEffect( () => {
		if ( ! enabled ) {
			return;
		}
		let cancelled = false;
		setState( ( previous ) => ( { ...previous, isLoading: true } ) );
		apiFetch( {
			path: '/datelark/v1/preview',
			method: 'POST',
			data: JSON.parse( debouncedKey ),
		} )
			.then( ( response ) => {
				if ( ! cancelled ) {
					setState( {
						dates: response.dates || [],
						hasMore: !! response.has_more,
						severalTimes: !! response.several_times,
						isLoading: false,
						error: '',
					} );
				}
			} )
			.catch( ( error ) => {
				if ( ! cancelled ) {
					setState( {
						dates: [],
						hasMore: false,
						severalTimes: false,
						isLoading: false,
						error:
							error?.message ||
							__( 'Could not load the dates.', 'datelark' ),
					} );
				}
			} );
		return () => {
			cancelled = true;
		};
	}, [ enabled, debouncedKey, attempt ] );

	return { ...state, retry: () => setAttempt( ( n ) => n + 1 ) };
}

/**
 * The dates section.
 *
 * @param {Object}                    props         Props.
 * @param {Object}                    props.meta    Event meta.
 * @param {(changes: Object) => void} props.setMeta Sets several meta keys at once.
 * @param {number}                    props.postId  Event post ID.
 * @param {boolean}                   props.isSaved The event is saved with no pending changes.
 * @param {Object[]}                  props.edits   One-date edits of this series.
 * @param {boolean}                   props.hasRule The event repeats.
 */
export default function DatesList( {
	meta,
	setMeta,
	postId,
	isSaved,
	edits,
	hasRule,
} ) {
	const [ limit, setLimit ] = useState( PAGE );
	// Which button is working, as "route day", and what went wrong.
	const [ opening, setOpening ] = useState( '' );
	const [ openError, setOpenError ] = useState( '' );
	const allDay = !! meta._datelark_all_day;
	const exdates = meta._datelark_exdates || [];
	const rdates = meta._datelark_rdates || [];

	const hasDates =
		!! meta._datelark_start && ( hasRule || rdates.length > 0 );
	const preview = usePreview( hasDates, {
		post_id: postId || 0,
		start: meta._datelark_start || '',
		end: meta._datelark_end || '',
		all_day: allDay,
		timezone: meta._datelark_timezone || '',
		rrule: meta._datelark_rrule || '',
		rdates,
		exdates,
		limit,
	} );

	if ( ! hasDates ) {
		return null;
	}

	const skip = ( day ) => {
		if ( ! exdates.includes( day ) ) {
			setMeta( { _datelark_exdates: [ ...exdates, day ].sort() } );
		}
	};
	const restore = ( day ) =>
		setMeta( { _datelark_exdates: exdates.filter( ( d ) => d !== day ) } );
	const addExtra = ( value ) => {
		const time = allDay
			? '00:00:00'
			: ( meta._datelark_start || '' ).slice( 11 ) || '00:00:00';
		const date = `${ value.slice( 0, 10 ) } ${ time }`;
		if ( ! rdates.includes( date ) ) {
			setMeta( { _datelark_rdates: [ ...rdates, date ].sort() } );
		}
	};
	const removeExtra = ( date ) =>
		setMeta( { _datelark_rdates: rdates.filter( ( d ) => d !== date ) } );

	// Creates the draft for one date ("detach") or for this and later dates ("split"), and opens it.
	const openDraft = ( route, day ) => {
		setOpening( `${ route } ${ day }` );
		setOpenError( '' );
		apiFetch( {
			path: `/datelark/v1/events/${ postId }/${ route }`,
			method: 'POST',
			data: { date: day },
		} )
			.then( ( response ) => {
				window.location.href = response.edit_link;
			} )
			.catch( ( error ) => {
				setOpening( '' );
				setOpenError(
					error?.message ||
						( route === 'split'
							? __( 'Could not prepare the change.', 'datelark' )
							: __(
									'Could not create the one-date edit.',
									'datelark'
								) )
				);
			} );
	};

	return (
		<div className="datelark-dates">
			<h4 className="datelark-date-field__label">
				{ __( 'Next dates', 'datelark' ) }
			</h4>
			{ preview.isLoading && <Spinner /> }
			{ preview.error && (
				<Notice status="error" isDismissible={ false }>
					{ preview.error }{ ' ' }
					<Button variant="link" onClick={ preview.retry }>
						{ __( 'Try again', 'datelark' ) }
					</Button>
				</Notice>
			) }
			{ openError && (
				<Notice status="error" isDismissible={ false }>
					{ openError }
				</Notice>
			) }
			{ ! preview.isLoading &&
				! preview.error &&
				! preview.dates.length && (
					<p>{ __( 'No dates from today on.', 'datelark' ) }</p>
				) }
			<ul className="datelark-dates__list">
				{ preview.dates.map( ( date ) => {
					const day = date.start_local.slice( 0, 10 );
					const text = fullDate( date.start_local, allDay );
					return (
						<li
							key={ date.start_local }
							className="datelark-dates__item"
						>
							<span>
								{ text }
								{ date.extra && (
									<span className="datelark-dates__tag">
										{ ' ' }
										{ __( '(extra date)', 'datelark' ) }
									</span>
								) }
							</span>
							<span className="datelark-dates__actions">
								{ ! date.extra && (
									<Button
										variant="link"
										onClick={ () => skip( day ) }
										label={ sprintf(
											/* translators: %s: a date, such as "Tuesday, 9 March 2027". */
											__( 'Skip %s', 'datelark' ),
											text
										) }
										showTooltip={ false }
									>
										{ __( 'Skip', 'datelark' ) }
									</Button>
								) }
								{ ! date.extra && hasRule && postId > 0 && (
									<Button
										variant="link"
										onClick={ () =>
											openDraft( 'detach', day )
										}
										disabled={ ! isSaved || !! opening }
										accessibleWhenDisabled
										isBusy={ opening === `detach ${ day }` }
										label={ sprintf(
											/* translators: %s: a date, such as "Tuesday, 9 March 2027". */
											__( 'Edit only %s', 'datelark' ),
											text
										) }
										showTooltip={ false }
									>
										{ __(
											'Edit only this date',
											'datelark'
										) }
									</Button>
								) }
								{ date.can_split && hasRule && postId > 0 && (
									<Button
										variant="link"
										onClick={ () =>
											openDraft( 'split', day )
										}
										disabled={ ! isSaved || !! opening }
										accessibleWhenDisabled
										isBusy={ opening === `split ${ day }` }
										label={ sprintf(
											/* translators: %s: a date, such as "Tuesday, 9 March 2027". */
											__(
												'Change this and later dates, from %s',
												'datelark'
											),
											text
										) }
										showTooltip={ false }
									>
										{ __(
											'Change this and later dates',
											'datelark'
										) }
									</Button>
								) }
							</span>
						</li>
					);
				} ) }
			</ul>
			{ preview.severalTimes && (
				<p className="datelark-repeat__note">
					{ __(
						'Some days have more than one time. Skipping a date or editing only that date changes the whole day, with all its times.',
						'datelark'
					) }
				</p>
			) }
			{ hasRule && postId > 0 && ! isSaved && (
				<p className="datelark-repeat__note">
					{ __(
						'Save the event first to edit a single date or to change later dates.',
						'datelark'
					) }
				</p>
			) }
			{ preview.hasMore && (
				<Button
					variant="secondary"
					onClick={ () =>
						setLimit( ( n ) => Math.min( n + PAGE, 50 ) )
					}
					disabled={ limit >= 50 }
					__next40pxDefaultSize
				>
					{ __( 'Show 10 more', 'datelark' ) }
				</Button>
			) }

			{ exdates.length > 0 && (
				<>
					<h4 className="datelark-date-field__label">
						{ __( 'Skipped dates', 'datelark' ) }
					</h4>
					<ul className="datelark-dates__list">
						{ exdates.map( ( day ) => {
							const text = formatLocal(
								`${ day } 00:00:00`,
								dayFormat()
							);
							return (
								<li
									key={ day }
									className="datelark-dates__item"
								>
									<span>{ text }</span>
									<Button
										variant="link"
										onClick={ () => restore( day ) }
										label={ sprintf(
											/* translators: %s: a date, such as "Tuesday, 9 March 2027". */
											__( 'Restore %s', 'datelark' ),
											text
										) }
										showTooltip={ false }
									>
										{ __( 'Restore', 'datelark' ) }
									</Button>
								</li>
							);
						} ) }
					</ul>
				</>
			) }

			{ rdates.length > 0 && (
				<>
					<h4 className="datelark-date-field__label">
						{ __( 'Extra dates', 'datelark' ) }
					</h4>
					<ul className="datelark-dates__list">
						{ rdates.map( ( date ) => {
							const text = fullDate( date, allDay );
							return (
								<li
									key={ date }
									className="datelark-dates__item"
								>
									<span>{ text }</span>
									<Button
										variant="link"
										onClick={ () => removeExtra( date ) }
										label={ sprintf(
											/* translators: %s: a date, such as "Tuesday, 9 March 2027". */
											__(
												'Remove the extra date %s',
												'datelark'
											),
											text
										) }
										showTooltip={ false }
									>
										{ __( 'Remove', 'datelark' ) }
									</Button>
								</li>
							);
						} ) }
					</ul>
				</>
			) }
			<DateField
				label={ __( 'Add an extra date', 'datelark' ) }
				value=""
				allDay
				onChange={ addExtra }
			/>

			{ edits.length > 0 && (
				<>
					<h4 className="datelark-date-field__label">
						{ __( 'Edited dates', 'datelark' ) }
					</h4>
					<ul className="datelark-dates__list">
						{ edits.map( ( edit ) => (
							<li
								key={ edit.id }
								className="datelark-dates__item"
							>
								<span>
									{ formatLocal(
										`${ edit.date } 00:00:00`,
										dayFormat()
									) }
									{ ! [
										'publish',
										'future',
										'private',
									].includes( edit.status ) && (
										<span className="datelark-dates__tag">
											{ ' ' }
											{ __(
												'(draft, not shown yet)',
												'datelark'
											) }
										</span>
									) }
									{ edit.fits === false && (
										<span className="datelark-dates__tag">
											{ ' ' }
											{ __(
												'(this event has no date on that day, so it stays as an event of its own)',
												'datelark'
											) }
										</span>
									) }
								</span>
								{ edit.edit_link && (
									<a href={ edit.edit_link }>
										{ __( 'Open', 'datelark' ) }
									</a>
								) }
							</li>
						) ) }
					</ul>
				</>
			) }
		</div>
	);
}
