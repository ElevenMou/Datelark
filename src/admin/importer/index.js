/**
 * The importer screen: scan, dry run, import, report, next steps.
 *
 * Each step talks to /datelark/v1/import/tec. The import and the undo run in
 * batches, one request each, so a slow host never times out; the server keeps
 * the progress, so a closed tab can carry on with "Continue".
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Notice,
	ProgressBar,
	Spinner,
} from '@wordpress/components';
import {
	createRoot,
	useCallback,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	actionLabel,
	calendarNote,
	countNoPosition,
	reportCsv,
	sumCounts,
	sumSeo,
	typeLabel,
} from './helpers';

const PATH = '/datelark/v1/import/tec';
const settings = window.datelarkImporter || {};

/**
 * A live region read out by screen readers, and shown on screen.
 *
 * @param {Object} props         Props.
 * @param {string} props.message Text.
 * @return {Element} Region.
 */
function Status( { message } ) {
	return (
		<p
			className="datelark-importer__status"
			role="status"
			aria-live="polite"
		>
			{ message }
		</p>
	);
}

/**
 * Counts per type and action, as a table.
 *
 * @param {Object} props        Props.
 * @param {Object} props.counts Type => action => count.
 * @return {Element} Table.
 */
function CountsTable( { counts } ) {
	const rows = [];
	Object.keys( counts ).forEach( ( type ) => {
		Object.keys( counts[ type ] ).forEach( ( action ) => {
			rows.push( [ type, action, counts[ type ][ action ] ] );
		} );
	} );
	if ( ! rows.length ) {
		return <p>{ __( 'Nothing to copy.', 'datelark' ) }</p>;
	}
	return (
		<table className="widefat striped">
			<thead>
				<tr>
					<th scope="col">{ __( 'Item', 'datelark' ) }</th>
					<th scope="col">{ __( 'What happens', 'datelark' ) }</th>
					<th scope="col">{ __( 'Number', 'datelark' ) }</th>
				</tr>
			</thead>
			<tbody>
				{ rows.map( ( [ type, action, count ] ) => (
					<tr key={ type + action }>
						<td>{ typeLabel( type ) }</td>
						<td>{ actionLabel( action ) }</td>
						<td>{ count }</td>
					</tr>
				) ) }
			</tbody>
		</table>
	);
}

/**
 * Items with warnings, kept copies and skips.
 *
 * @param {Object} props       Props.
 * @param {Array}  props.items Report items.
 * @return {Element|null} List.
 */
function ItemsToCheck( { items } ) {
	const shown = items.filter(
		( item ) =>
			item.warnings.length || [ 'kept', 'skip' ].includes( item.action )
	);
	if ( ! shown.length ) {
		return null;
	}
	return (
		<>
			<h3>{ __( 'Worth a look', 'datelark' ) }</h3>
			<ul className="datelark-importer__check">
				{ shown.slice( 0, 200 ).map( ( item ) => (
					<li key={ item.type + item.old_id }>
						<strong>
							{ typeLabel( item.type ) }: { item.title }
						</strong>{ ' ' }
						({ actionLabel( item.action ) })
						{ item.warnings.length > 0 && (
							<ul>
								{ item.warnings.map( ( warning, index ) => (
									<li key={ index }>{ warning.message }</li>
								) ) }
							</ul>
						) }
					</li>
				) ) }
			</ul>
			{ shown.length > 200 && (
				<p>
					{ __(
						'More items are listed in the CSV file.',
						'datelark'
					) }
				</p>
			) }
		</>
	);
}

/**
 * Repeating series: whether each one keeps its rule, and why not.
 *
 * @param {Object} props       Props.
 * @param {Array}  props.items Report items.
 * @return {Element|null} List.
 */
function RepeatingSeries( { items } ) {
	const series = items.filter( ( item ) => item.repeat );
	if ( ! series.length ) {
		return null;
	}
	return (
		<>
			<h3>{ __( 'Repeating series', 'datelark' ) }</h3>
			<ul className="datelark-importer__check">
				{ series.slice( 0, 200 ).map( ( item ) => (
					<li key={ item.old_id }>
						<strong>{ item.title }</strong>: { item.repeat.message }
					</li>
				) ) }
			</ul>
			{ series.length > 200 && (
				<p>
					{ __(
						'More items are listed in the CSV file.',
						'datelark'
					) }
				</p>
			) }
		</>
	);
}

/**
 * How many events get their search title and description copied.
 *
 * @param {Object} props        Props.
 * @param {Object} props.counts SEO plugin => events.
 * @return {Element|null} Lines.
 */
function SeoTexts( { counts } ) {
	const names = { yoast: 'Yoast SEO', rank_math: 'Rank Math' };
	const plugins = Object.keys( counts || {} );
	if ( ! plugins.length ) {
		return null;
	}
	return (
		<ul className="datelark-importer__seo">
			{ plugins.map( ( plugin ) => (
				<li key={ plugin }>
					{ sprintf(
						/* translators: 1: SEO plugin name, 2: number of events. */
						_n(
							'Search titles and descriptions from %1$s: %2$d event',
							'Search titles and descriptions from %1$s: %2$d events',
							counts[ plugin ],
							'datelark'
						),
						names[ plugin ] || plugin,
						counts[ plugin ]
					) }
				</li>
			) ) }
		</ul>
	);
}

/**
 * How many venues have no map position, and what to do about it.
 *
 * @param {Object} props       Props.
 * @param {number} props.count Venues.
 * @return {Element|null} Line.
 */
function NoPosition( { count } ) {
	return count ? (
		<p>
			{ sprintf(
				/* translators: %d: number of venues. */
				_n(
					'%d venue has no map position. If it has an address, its event pages link to Google Maps. To show the map in the page, add a position in the venue editor.',
					'%d venues have no map position. If they have an address, their event pages link to Google Maps. To show the map in the page, add a position in the venue editor.',
					count,
					'datelark'
				),
				count
			) }
		</p>
	) : null;
}

/**
 * Where the old calendar's own address leads, and the page to put there.
 *
 * @param {Object}     props           Props.
 * @param {Object}     props.calendar  The scan's "calendar".
 * @param {boolean}    props.redirects Whether old addresses are redirected.
 * @param {boolean}    props.busy      Whether a request is running.
 * @param {() => void} props.onCreate  Makes the draft page.
 * @return {Element|null} Text and button.
 */
function CalendarAddress( { calendar, redirects, busy, onCreate } ) {
	if ( ! calendar ) {
		return null;
	}
	const { page } = calendar;
	return (
		<div className="datelark-importer__calendar">
			<h3>{ __( 'Your old calendar address', 'datelark' ) }</h3>
			<p>
				<code>{ calendar.url }</code>
			</p>
			<p>{ calendarNote( calendar, redirects ) }</p>
			{ page?.edit && (
				<p>
					<a href={ page.edit }>
						{ sprintf(
							/* translators: %s: page title. */
							__( 'Edit the page “%s”', 'datelark' ),
							page.title || __( '(no title)', 'datelark' )
						) }
					</a>
				</p>
			) }
			{ calendar.can_create && (
				<p>
					<Button
						variant="secondary"
						onClick={ onCreate }
						disabled={ busy }
						accessibleWhenDisabled
					>
						{ __( 'Create the calendar page', 'datelark' ) }
					</Button>
				</p>
			) }
		</div>
	);
}

/**
 * Links to pages, each with what to check on it.
 *
 * @param {Object} props       Props.
 * @param {Array}  props.pages Pages.
 * @return {Element} List.
 */
function PageLinks( { pages } ) {
	return (
		<ul>
			{ pages.map( ( page ) => (
				<li key={ page.id }>
					<a href={ page.edit }>
						{ page.title || __( '(no title)', 'datelark' ) }
					</a>
					{ page.notes.length > 0 && ': ' + page.notes.join( ' ' ) }
				</li>
			) ) }
		</ul>
	);
}

/**
 * Pages holding the old plugin's blocks or shortcodes: those that need a
 * change, and those Datelark keeps working.
 *
 * @param {Object} props       Props.
 * @param {Array}  props.pages Pages from the scan.
 * @return {Element|null} Lists.
 */
function OldPages( { pages } ) {
	if ( ! pages.length ) {
		return null;
	}
	const change = pages.filter( ( page ) => ! page.works );
	const works = pages.filter( ( page ) => page.works );
	return (
		<>
			<h3>
				{ __( 'Pages that still show the old calendar', 'datelark' ) }
			</h3>
			{ change.length > 0 && (
				<>
					<p>
						{ __(
							'These need a change before you turn the old plugin off. Swap the old block or shortcode for Datelark’s calendar or list.',
							'datelark'
						) }
					</p>
					<PageLinks pages={ change } />
				</>
			) }
			{ works.length > 0 && (
				<>
					<p>
						{ __(
							'These keep working by themselves: after the import, Datelark shows its own calendar or list in place of the old shortcode once the old plugin is off.',
							'datelark'
						) }
					</p>
					<PageLinks pages={ works } />
				</>
			) }
		</>
	);
}

/**
 * The scan: what was found.
 *
 * @param {Object} props      Props.
 * @param {Object} props.scan Scan result.
 * @return {Element} Card body.
 */
function ScanSummary( { scan } ) {
	const { counts, pages } = scan;
	return (
		<>
			<ul className="datelark-importer__found">
				<li>
					{ sprintf(
						/* translators: 1: number of events, 2: upcoming events, 3: past events. */
						__(
							'%1$d events (%2$d upcoming, %3$d past)',
							'datelark'
						),
						counts.events,
						counts.upcoming,
						counts.past
					) }
				</li>
				<li>
					{ sprintf(
						/* translators: %d: number of repeating series. */
						_n(
							'%d repeating series',
							'%d repeating series',
							counts.series,
							'datelark'
						),
						counts.series
					) }
				</li>
				<li>
					{ sprintf(
						/* translators: %d: number of venues. */
						_n(
							'%d venue',
							'%d venues',
							counts.venues,
							'datelark'
						),
						counts.venues
					) }
				</li>
				<li>
					{ sprintf(
						/* translators: %d: number of organizers. */
						_n(
							'%d organizer',
							'%d organizers',
							counts.organizers,
							'datelark'
						),
						counts.organizers
					) }
				</li>
				<li>
					{ sprintf(
						/* translators: %d: number of event categories. */
						_n(
							'%d category',
							'%d categories',
							counts.categories,
							'datelark'
						),
						counts.categories
					) }
				</li>
				{ counts.event_series > 0 && (
					<li>
						{ sprintf(
							/* translators: %d: number of event series: pages that group different events. */
							_n(
								'%d event series page',
								'%d event series pages',
								counts.event_series,
								'datelark'
							),
							counts.event_series
						) }
					</li>
				) }
			</ul>
			{ counts.two_venues > 0 && (
				<Notice status="info" isDismissible={ false }>
					{ sprintf(
						/* translators: %d: number of events. */
						_n(
							'%d event has more than one venue. Its first venue is linked, and the others are named at the end of the event text.',
							'%d events have more than one venue. Their first venue is linked, and the others are named at the end of the event text.',
							counts.two_venues,
							'datelark'
						),
						counts.two_venues
					) }
				</Notice>
			) }
			{ counts.tickets > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %d: number of tickets and RSVPs. */
						_n(
							'%d ticket or RSVP was found. Tickets are not copied: keep the ticket plugin for events that sell them.',
							'%d tickets and RSVPs were found. Tickets are not copied: keep the ticket plugin for events that sell them.',
							counts.tickets,
							'datelark'
						),
						counts.tickets
					) }
				</Notice>
			) }
			<OldPages pages={ pages } />
		</>
	);
}

/**
 * The whole screen.
 *
 * @return {Element} Screen.
 */
function Importer() {
	const [ scan, setScan ] = useState( null );
	const [ step, setStep ] = useState( 'scan' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ message, setMessage ] = useState( '' );
	const [ preview, setPreview ] = useState( null );
	const [ progress, setProgress ] = useState( { done: 0, total: 0 } );
	const [ state, setState ] = useState( null );
	const [ report, setReport ] = useState( [] );
	const [ alsoEdited, setAlsoEdited ] = useState( false );
	const [ redirects, setRedirects ] = useState( true );

	const loadReport = useCallback( async () => {
		setReport( await apiFetch( { path: `${ PATH }/report` } ) );
	}, [] );

	// Reads what the server knows: what was found, and where the last run stopped.
	const refresh = useCallback( async () => {
		const result = await apiFetch( { path: PATH } );
		setScan( result );
		setState( result.state );
		setRedirects( result.redirects );
		if ( result.state.status === 'done' ) {
			setStep( 'report' );
			await loadReport();
		} else {
			setStep( 'scan' );
		}
	}, [ loadReport ] );

	useEffect( () => {
		refresh().catch( ( e ) => setError( e.message ) );
	}, [ refresh ] );

	// A failed request leaves the work where the server last saved it; going
	// back to the first card offers "Continue" from there.
	const fail = ( e ) => {
		setError(
			e && e.message
				? e.message
				: __( 'Something went wrong. Try again.', 'datelark' )
		);
		setBusy( false );
		refresh().catch( () => {} );
	};

	const runPreview = async () => {
		setBusy( true );
		setError( '' );
		setStep( 'preview' );
		const items = [];
		let cursor = {};
		try {
			for (;;) {
				const result = await apiFetch( {
					path: `${ PATH }/preview`,
					method: 'POST',
					data: cursor,
				} );
				items.push( ...result.items );
				setProgress( { done: items.length, total: result.total } );
				setMessage(
					sprintf(
						/* translators: 1: items checked so far, 2: all items. */
						__( 'Checked %1$d of %2$d items.', 'datelark' ),
						items.length,
						result.total
					)
				);
				if ( result.done ) {
					break;
				}
				cursor = result.cursor;
			}
			setPreview( { items, counts: sumCounts( items ) } );
			setMessage(
				__( 'Dry run done. Nothing was written.', 'datelark' )
			);
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	const runImport = async ( restart ) => {
		setBusy( true );
		setError( '' );
		setStep( 'import' );
		try {
			let next = await apiFetch( {
				path: `${ PATH }/batch`,
				method: 'POST',
				data: { restart },
			} );
			for (;;) {
				setState( next );
				setProgress( { done: next.processed, total: next.total } );
				setMessage(
					sprintf(
						/* translators: 1: items copied so far, 2: all items. */
						__( 'Copied %1$d of %2$d items.', 'datelark' ),
						next.processed,
						next.total
					)
				);
				if ( next.status !== 'running' ) {
					break;
				}
				next = await apiFetch( {
					path: `${ PATH }/batch`,
					method: 'POST',
				} );
			}
			setMessage( __( 'Import done.', 'datelark' ) );
			setStep( 'report' );
			setRedirects( next.redirects );
			await loadReport();
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	const runUndo = async () => {
		setBusy( true );
		setError( '' );
		try {
			let next;
			do {
				next = await apiFetch( {
					path: `${ PATH }/undo`,
					method: 'POST',
					data: { also_edited: alsoEdited },
				} );
				setState( next );
				setProgress( {
					done: next.undo.removed + next.undo.kept.length,
					total: next.undo.total,
				} );
				setMessage(
					sprintf(
						/* translators: %d: items removed so far. */
						__( 'Removed %d items.', 'datelark' ),
						next.undo.removed
					)
				);
			} while ( next.status === 'undoing' );
			setRedirects( next.redirects );
			setReport( [] );
			setStep( 'undone' );
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	const keep = async () => {
		setBusy( true );
		try {
			setState(
				await apiFetch( { path: `${ PATH }/keep`, method: 'POST' } )
			);
			setMessage( __( 'The import is kept.', 'datelark' ) );
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	const toggleRedirects = async ( enabled ) => {
		setRedirects( enabled );
		try {
			const result = await apiFetch( {
				path: `${ PATH }/redirects`,
				method: 'POST',
				data: { enabled },
			} );
			setRedirects( result.redirects );
		} catch ( e ) {
			fail( e );
		}
	};

	const createPage = async () => {
		setBusy( true );
		setError( '' );
		try {
			const calendar = await apiFetch( {
				path: `${ PATH }/page`,
				method: 'POST',
			} );
			setScan( { ...scan, calendar } );
			setMessage( __( 'The draft page is ready.', 'datelark' ) );
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	const downloadCsv = () => {
		const blob = new window.Blob( [ reportCsv( report ) ], {
			type: 'text/csv;charset=utf-8',
		} );
		const link = document.createElement( 'a' );
		link.href = window.URL.createObjectURL( blob );
		link.download = 'datelark-import-report.csv';
		document.body.appendChild( link );
		link.click();
		link.remove();
	};

	if ( ! scan ) {
		return error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const running = state && state.status === 'running';
	const undoing = state && state.status === 'undoing';
	const percent = progress.total
		? Math.min(
				100,
				Math.round( ( progress.done / progress.total ) * 100 )
			)
		: 0;

	return (
		<div className="datelark-importer">
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			<Card>
				<CardHeader>
					<h2>{ __( '1. What was found', 'datelark' ) }</h2>
				</CardHeader>
				<CardBody>
					{ scan.has_data ? (
						<ScanSummary scan={ scan } />
					) : (
						<p>
							{ __(
								'No events from The Events Calendar were found on this site.',
								'datelark'
							) }
						</p>
					) }
					<p>
						{ __(
							'The old events are only read. Nothing in The Events Calendar is changed, whether it is active or not.',
							'datelark'
						) }
					</p>
					{ undoing && step === 'scan' && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'An undo was stopped before it finished.',
								'datelark'
							) }{ ' ' }
							<Button
								variant="primary"
								onClick={ runUndo }
								disabled={ busy }
							>
								{ __( 'Continue the undo', 'datelark' ) }
							</Button>
						</Notice>
					) }
					{ running && step === 'scan' && (
						<Notice status="info" isDismissible={ false }>
							{ __(
								'An import was stopped before it finished.',
								'datelark'
							) }{ ' ' }
							<Button
								variant="primary"
								onClick={ () => runImport( false ) }
								disabled={ busy }
							>
								{ __( 'Continue', 'datelark' ) }
							</Button>
						</Notice>
					) }
					{ scan.has_data &&
						step === 'scan' &&
						! running &&
						! undoing && (
							<Button
								variant="primary"
								onClick={ runPreview }
								disabled={ busy }
							>
								{ __( 'Start a dry run', 'datelark' ) }
							</Button>
						) }
				</CardBody>
			</Card>

			{ ( busy || message ) && (
				<div className="datelark-importer__progress">
					{ busy && (
						<ProgressBar
							value={ percent }
							aria-label={ __( 'Progress', 'datelark' ) }
						/>
					) }
					<Status message={ message } />
				</div>
			) }

			{ preview && step === 'preview' && (
				<Card>
					<CardHeader>
						<h2>{ __( '2. Dry run', 'datelark' ) }</h2>
					</CardHeader>
					<CardBody>
						<CountsTable counts={ preview.counts } />
						<SeoTexts counts={ sumSeo( preview.items ) } />
						<NoPosition
							count={ countNoPosition( preview.items ) }
						/>
						<RepeatingSeries items={ preview.items } />
						<ItemsToCheck items={ preview.items } />
						<Button
							variant="primary"
							onClick={ () => runImport( true ) }
							disabled={ busy }
						>
							{ __( 'Import now', 'datelark' ) }
						</Button>
					</CardBody>
				</Card>
			) }

			{ step === 'report' && state && (
				<Card>
					<CardHeader>
						<h2>{ __( '3. Report', 'datelark' ) }</h2>
					</CardHeader>
					<CardBody>
						<CountsTable counts={ state.counts } />
						<SeoTexts counts={ state.seo } />
						<NoPosition count={ state.no_position } />
						<RepeatingSeries items={ state.items } />
						<ItemsToCheck items={ state.items } />
						{ report.length > 0 && (
							<>
								<h3>{ __( 'New events', 'datelark' ) }</h3>
								<ul className="datelark-importer__events">
									{ report
										.filter( ( row ) => row.link )
										.slice( 0, 100 )
										.map( ( row ) => (
											<li key={ row.new_id }>
												<a href={ row.link }>
													{ row.title }
												</a>{ ' ' }
												(
												<a href={ row.edit }>
													{ __( 'edit', 'datelark' ) }
												</a>
												)
											</li>
										) ) }
								</ul>
								<Button
									variant="secondary"
									onClick={ downloadCsv }
								>
									{ __(
										'Download the report (CSV)',
										'datelark'
									) }
								</Button>
							</>
						) }
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __(
								'Send old event addresses to the new pages (permanent redirects)',
								'datelark'
							) }
							help={ __(
								'Takes effect once The Events Calendar is turned off. While it is active, it keeps serving its own pages, including the events list at the shared address.',
								'datelark'
							) }
							checked={ redirects }
							onChange={ toggleRedirects }
						/>
					</CardBody>
				</Card>
			) }

			{ step === 'report' && state && (
				<Card>
					<CardHeader>
						<h2>{ __( '4. Next steps', 'datelark' ) }</h2>
					</CardHeader>
					<CardBody>
						<ol>
							<li>
								<a href={ settings.eventsUrl }>
									{ __(
										'Check a few of the new events.',
										'datelark'
									) }
								</a>
							</li>
							<li>
								<a href={ settings.pluginsUrl }>
									{ __(
										'Deactivate The Events Calendar by hand when you are happy. Datelark never turns it off or deletes it.',
										'datelark'
									) }
								</a>
							</li>
							<li>
								{ __(
									'Run the import again at any time: new old events are added, untouched copies updated, and your edits kept.',
									'datelark'
								) }
							</li>
						</ol>
						<CalendarAddress
							calendar={ scan.calendar }
							redirects={ redirects }
							busy={ busy }
							onCreate={ createPage }
						/>
						{ ! state.kept && (
							<div className="datelark-importer__undo">
								<CheckboxControl
									__nextHasNoMarginBottom
									label={ __(
										'Also remove events I edited since the import',
										'datelark'
									) }
									checked={ alsoEdited }
									onChange={ setAlsoEdited }
								/>
								<Button
									variant="secondary"
									isDestructive
									onClick={ runUndo }
									disabled={ busy }
								>
									{ __( 'Undo import', 'datelark' ) }
								</Button>{ ' ' }
								<Button
									variant="primary"
									onClick={ keep }
									disabled={ busy }
								>
									{ __( 'Keep the import', 'datelark' ) }
								</Button>
							</div>
						) }
						<Button
							variant="tertiary"
							onClick={ () => runImport( true ) }
							disabled={ busy }
						>
							{ __( 'Run the import again', 'datelark' ) }
						</Button>
					</CardBody>
				</Card>
			) }

			{ step === 'undone' && state && (
				<Card>
					<CardHeader>
						<h2>{ __( 'Import undone', 'datelark' ) }</h2>
					</CardHeader>
					<CardBody>
						<p>
							{ sprintf(
								/* translators: %d: number of removed items. */
								_n(
									'%d copied item was removed.',
									'%d copied items were removed.',
									state.undo.removed,
									'datelark'
								),
								state.undo.removed
							) }
						</p>
						{ state.undo.kept.length > 0 && (
							<>
								<p>
									{ __(
										'These were kept, because you edited them, visitors commented on them since the import, or other events still use them:',
										'datelark'
									) }
								</p>
								<ul>
									{ state.undo.kept.map( ( item ) => (
										<li key={ item.type + item.new_id }>
											{ typeLabel( item.type ) }:{ ' ' }
											{ item.title || item.new_id }
										</li>
									) ) }
								</ul>
							</>
						) }
					</CardBody>
				</Card>
			) }
		</div>
	);
}

const root = document.getElementById( 'datelark-importer' );
if ( root ) {
	createRoot( root ).render( <Importer /> );
}
