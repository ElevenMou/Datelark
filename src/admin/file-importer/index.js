/**
 * Import events from a file: choose it, match its columns (a calendar file has
 * none), dry run, import, report. Past imports below, each with its own undo.
 *
 * Each step talks to /datelark/v1/import/file. The check, the import and the
 * undo run in parts, one request each. The server keeps the progress, so an
 * import can go on after the tab was closed.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	DropZone,
	FormFileUpload,
	Notice,
	ProgressBar,
	RadioControl,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import {
	createRoot,
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	assignColumn,
	countActions,
	fieldsByColumn,
	fileActionLabel,
	fileProblem,
	fileReportCsv,
	megabytes,
	missingFields,
	readBothWays,
	refusedLabel,
	runSummary,
} from './helpers';

const PATH = '/datelark/v1/import/file';
const PAGE = 100;
const settings = window.datelarkImporter || {};

/**
 * Sends a step to the server.
 *
 * @param {string} step Path after PATH.
 * @param {Object} data Body.
 * @return {Promise<Object>} Answer.
 */
const post = ( step, data = {} ) =>
	apiFetch( { path: PATH + step, method: 'POST', data } );

/**
 * Hands a text to the browser as a download.
 *
 * @param {string} text Contents.
 * @param {string} name File name.
 */
function download( text, name ) {
	const link = document.createElement( 'a' );
	link.href = window.URL.createObjectURL(
		new window.Blob( [ text ], { type: 'text/csv;charset=utf-8' } )
	);
	link.download = name;
	document.body.appendChild( link );
	link.click();
	link.remove();
	window.URL.revokeObjectURL( link.href );
}

/**
 * A step in a card. Its heading takes the focus when the step opens, so
 * keyboard and screen reader users go on from there.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.title    Heading.
 * @param {boolean} props.focus    Take the focus.
 * @param {Element} props.children Contents.
 * @return {Element} Card.
 */
function Step( { title, focus, children } ) {
	const heading = useRef();
	useEffect( () => {
		if ( focus && heading.current ) {
			heading.current.focus();
		}
	}, [ focus ] );
	return (
		<Card style={ { marginBottom: 16 } }>
			<CardHeader>
				<h2 ref={ heading } tabIndex={ -1 } style={ { margin: 0 } }>
					{ title }
				</h2>
			</CardHeader>
			<CardBody>{ children }</CardBody>
		</Card>
	);
}

/**
 * Buttons in a row, with room between them.
 *
 * @param {Object}  props          Props.
 * @param {Element} props.children Buttons.
 * @return {Element} Row.
 */
function Actions( { children } ) {
	return (
		<div
			style={ {
				display: 'flex',
				flexWrap: 'wrap',
				gap: 12,
				marginTop: 16,
			} }
		>
			{ children }
		</div>
	);
}

/**
 * Step 1: a button to choose the file. Dropping one on the card works too.
 *
 * @param {Object}               props        Props.
 * @param {(file: File) => void} props.onFile Called with the file.
 * @param {boolean}              props.busy   Whether something runs.
 * @return {Element} Contents.
 */
function ChooseFile( { onFile, busy } ) {
	return (
		<div style={ { position: 'relative' } }>
			<p style={ { marginTop: 0 } }>
				{ sprintf(
					/* translators: 1: number of megabytes, 2: number of events. */
					__(
						'A CSV file from a spreadsheet, or a calendar file (.ics) from Google Calendar, Outlook or Apple Calendar, up to %1$s MB and %2$d events. In a CSV file the first row holds the column names, and each row after it one event.',
						'datelark'
					),
					megabytes( settings.maxBytes ),
					settings.maxRows
				) }
			</p>
			<Actions>
				<FormFileUpload
					accept=".csv,text/csv,.ics,text/calendar"
					onChange={ ( event ) =>
						onFile( event.currentTarget.files[ 0 ] )
					}
					onClick={ ( event ) => {
						// Lets the same file be chosen again after a correction.
						event.currentTarget.value = '';
					} }
					render={ ( { openFileDialog } ) => (
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ openFileDialog }
							disabled={ busy }
							accessibleWhenDisabled
						>
							{ __(
								'Choose a CSV file or an .ics file',
								'datelark'
							) }
						</Button>
					) }
				/>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () =>
						download( settings.template, 'datelark-events.csv' )
					}
				>
					{ __( 'Download a template', 'datelark' ) }
				</Button>
			</Actions>
			{ ! busy && (
				<DropZone
					label={ __( 'Drop the CSV or .ics file here', 'datelark' ) }
					onFilesDrop={ ( files ) => onFile( files[ 0 ] ) }
				/>
			) }
		</div>
	);
}

/**
 * Step 2: which column holds what, with the first value of each, and how to
 * import. A calendar file has no columns, only the choices.
 *
 * @param {Object}                   props            Props.
 * @param {Object}                   props.job        Job from the server.
 * @param {Object}                   props.choices    Current choices.
 * @param {(change: Object) => void} props.onChange   Called with changed choices.
 * @param {string}                   props.example    A date that can be read two ways, or ''.
 * @param {boolean}                  props.canPublish Whether the user may publish.
 * @param {boolean}                  props.busy       Whether something runs.
 * @param {() => void}               props.onCheck    Starts the dry run.
 * @param {Element}                  props.children   More buttons.
 * @return {Element} Contents.
 */
function Columns( {
	job,
	choices,
	onChange,
	example,
	canPublish,
	busy,
	onCheck,
	children,
} ) {
	const fields = fieldsByColumn( choices.map, job.headers.length );
	const missing =
		job.format === 'ics'
			? []
			: missingFields( choices.map, settings.required );
	const options = [
		{ value: '', label: __( 'Leave out', 'datelark' ) },
		...Object.keys( settings.fields ).map( ( field ) => ( {
			value: field,
			label: settings.fields[ field ],
		} ) ),
	];
	const ways = example
		? readBothWays( example, document.documentElement.lang )
		: null;
	const question = useRef();
	useEffect( () => {
		const input = question.current?.querySelector( 'input' );
		if ( example && input ) {
			input.focus();
		}
	}, [ example ] );

	const calendar = job.format === 'ics';
	const columns = (
		<>
			<p style={ { marginTop: 0 } }>
				{ sprintf(
					/* translators: 1: file name, 2: number of rows. */
					_n(
						'%1$s has %2$d row with an event.',
						'%1$s has %2$d rows with events.',
						job.rows,
						'datelark'
					),
					job.file,
					job.rows
				) }{ ' ' }
				{ job.encoding.startsWith( 'Windows' ) &&
					__(
						'If letters look wrong below, save the file again as “CSV UTF-8” and choose it again.',
						'datelark'
					) }
			</p>
			<table className="widefat striped">
				<thead>
					<tr>
						<th scope="col">
							{ __( 'Column in your file', 'datelark' ) }
						</th>
						<th scope="col">{ __( 'First value', 'datelark' ) }</th>
						<th scope="col">{ __( 'Goes to', 'datelark' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ job.headers.map( ( header, column ) => {
						const name =
							header ||
							sprintf(
								/* translators: %d: column number. */
								__( 'Column %d', 'datelark' ),
								column + 1
							);
						return (
							<tr key={ column }>
								<th scope="row">{ name }</th>
								<td style={ { overflowWrap: 'anywhere' } }>
									{ job.sample[ column ] || '–' }
								</td>
								<td>
									<SelectControl
										__next40pxDefaultSize
										__nextHasNoMarginBottom
										hideLabelFromVision
										label={ sprintf(
											/* translators: %s: name of a column in the file. */
											__( '%s goes to', 'datelark' ),
											name
										) }
										value={ fields[ column ] }
										options={ options }
										onChange={ ( field ) =>
											onChange( {
												map: assignColumn(
													choices.map,
													column,
													field
												),
											} )
										}
									/>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
			{ missing.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: names of fields, such as "Title, Start date". */
						__( 'Choose which column goes to: %s.', 'datelark' ),
						missing
							.map( ( field ) => settings.fields[ field ] )
							.join( ', ' )
					) }
				</Notice>
			) }
			{ choices.map.timezone === undefined && (
				<p>
					{ sprintf(
						/* translators: %s: time zone, such as "Europe/Paris". */
						__(
							'The file has no time zone column, so times are read in this site’s time zone: %s.',
							'datelark'
						),
						settings.timezone
					) }
				</p>
			) }
			{ ways && (
				<div ref={ question } style={ { margin: '16px 0' } }>
					<RadioControl
						label={ sprintf(
							/* translators: %s: date as written in the file, such as "03/04/2027". */
							__( 'Which date is %s?', 'datelark' ),
							example
						) }
						help={ __(
							'No date in the file shows whether the day or the month comes first. Your answer is used for all of them.',
							'datelark'
						) }
						selected={ choices.order }
						options={ [
							{ value: 'dmy', label: ways.dmy },
							{ value: 'mdy', label: ways.mdy },
						] }
						onChange={ ( order ) => onChange( { order } ) }
					/>
				</div>
			) }
		</>
	);

	return (
		<>
			{ calendar ? (
				<p style={ { marginTop: 0 } }>
					{ sprintf(
						/* translators: 1: file name, 2: number of events. */
						_n(
							'%1$s has %2$d event.',
							'%1$s has %2$d events. A changed date of a repeating event counts as one.',
							job.rows,
							'datelark'
						),
						job.file,
						job.rows
					) }
				</p>
			) : (
				columns
			) }
			<div style={ { margin: '16px 0' } }>
				{ canPublish ? (
					<RadioControl
						label={ __( 'New events are', 'datelark' ) }
						selected={ choices.publish ? 'publish' : 'draft' }
						options={ [
							{
								value: 'publish',
								label: calendar
									? __(
											'Published, except events marked private',
											'datelark'
										)
									: __(
											'Published, except rows marked private',
											'datelark'
										),
							},
							{
								value: 'draft',
								label: __( 'Drafts', 'datelark' ),
							},
						] }
						onChange={ ( value ) =>
							onChange( { publish: value === 'publish' } )
						}
					/>
				) : (
					<p>
						{ __(
							'New events are saved as drafts, because you cannot publish events on this site.',
							'datelark'
						) }
					</p>
				) }
			</div>
			<CheckboxControl
				__nextHasNoMarginBottom
				label={ __( 'Skip events that are over', 'datelark' ) }
				help={ __(
					'A repeating event with dates to come is not over.',
					'datelark'
				) }
				checked={ ! choices.include_past }
				onChange={ ( skip ) => onChange( { include_past: ! skip } ) }
			/>
			<Actions>
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ onCheck }
					disabled={
						busy ||
						missing.length > 0 ||
						( !! ways && ! choices.order )
					}
					accessibleWhenDisabled
				>
					{ __( 'Start a dry run', 'datelark' ) }
				</Button>
				{ children }
			</Actions>
		</>
	);
}

/**
 * Rows of a table, a hundred at a time.
 *
 * @param {Object}                 props         Props.
 * @param {string}                 props.caption What the table holds.
 * @param {string[]}               props.head    Column names.
 * @param {Array}                  props.rows    Items.
 * @param {(row: Object) => Array} props.cells   Gives the cells of an item.
 * @return {Element} Table.
 */
function LongTable( { caption, head, rows, cells } ) {
	const [ shown, setShown ] = useState( PAGE );
	return (
		<>
			<table className="widefat striped">
				<caption className="screen-reader-text">{ caption }</caption>
				<thead>
					<tr>
						{ head.map( ( name ) => (
							<th scope="col" key={ name }>
								{ name }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ rows.slice( 0, shown ).map( ( row, number ) => (
						<tr key={ number }>
							{ cells( row ).map( ( cell, index ) => (
								<td
									key={ index }
									style={ { overflowWrap: 'anywhere' } }
								>
									{ cell }
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
			{ rows.length > shown && (
				<Actions>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () => setShown( shown + PAGE ) }
					>
						{ sprintf(
							/* translators: 1: rows shown, 2: all rows. */
							__( 'Show more (%1$d of %2$d shown)', 'datelark' ),
							shown,
							rows.length
						) }
					</Button>
				</Actions>
			) }
		</>
	);
}

/**
 * Refused rows, with their row number and why.
 *
 * @param {Object}  props          Props.
 * @param {Array}   props.rows     Rows.
 * @param {number}  props.total    All refused rows; the server remembers the first 200.
 * @param {boolean} props.calendar Whether the file is a calendar file.
 * @return {Element|null} Section.
 */
function Refused( { rows, total, calendar } ) {
	if ( ! total ) {
		return null;
	}
	return (
		<>
			<h3>{ refusedLabel( total, calendar ) }</h3>
			<p>
				{ calendar
					? __(
							'These are not imported. Correct them in your calendar, export it again and choose the new file, or add them by hand. Events already here are not added twice.',
							'datelark'
						)
					: __(
							'These are not imported. Correct them in your file and choose it again: events already here are not added twice.',
							'datelark'
						) }
			</p>
			<LongTable
				caption={
					calendar
						? __( 'Refused events', 'datelark' )
						: __( 'Refused rows', 'datelark' )
				}
				head={ [
					calendar
						? __( 'Line', 'datelark' )
						: __( 'Row', 'datelark' ),
					__( 'Title', 'datelark' ),
					__( 'Why', 'datelark' ),
				] }
				rows={ rows }
				cells={ ( row ) => [ row.row, row.title || '–', row.reason ] }
			/>
			{ rows.length < total && (
				<p>
					{ sprintf(
						/* translators: %d: number of rows. */
						__( 'The first %d are listed.', 'datelark' ),
						rows.length
					) }
				</p>
			) }
		</>
	);
}

/**
 * Events of the dry run or the report.
 *
 * @param {Object}  props          Props.
 * @param {Array}   props.items    Items.
 * @param {boolean} props.done     Whether the import ran.
 * @param {boolean} props.calendar Whether the file is a calendar file.
 * @return {Element} Table.
 */
function Events( { items, done, calendar } ) {
	return (
		<LongTable
			caption={ __( 'Events', 'datelark' ) }
			head={ [
				calendar ? __( 'Line', 'datelark' ) : __( 'Row', 'datelark' ),
				__( 'Title', 'datelark' ),
				__( 'Starts', 'datelark' ),
				done
					? __( 'What happened', 'datelark' )
					: __( 'What will happen', 'datelark' ),
				__( 'Notes', 'datelark' ),
			] }
			rows={ items }
			cells={ ( item ) => [
				item.row,
				item.edit ? (
					<a href={ item.edit }>{ item.title }</a>
				) : (
					item.title
				),
				item.when,
				fileActionLabel( item.action, done ),
				[
					...( item.draft
						? [ __( 'Private: a draft.', 'datelark' ) ]
						: [] ),
					...item.notes,
				].join( ' ' ),
			] }
		/>
	);
}

/**
 * How many events get which result.
 *
 * @param {Object}  props        Props.
 * @param {Object}  props.counts Action => count.
 * @param {number}  props.past   Events left out because they are over.
 * @param {boolean} props.done   Whether the import ran.
 * @return {Element} List.
 */
function Counts( { counts, past, done } ) {
	return (
		<ul style={ { marginTop: 0 } }>
			{ Object.keys( counts ).map( ( action ) => (
				<li key={ action }>
					{ fileActionLabel( action, done ) }: { counts[ action ] }
				</li>
			) ) }
			{ past > 0 && (
				<li>
					{ sprintf(
						/* translators: %d: number of events. */
						__( 'Skipped because they are over: %d', 'datelark' ),
						past
					) }
				</li>
			) }
		</ul>
	);
}

/**
 * One past import, with its undo.
 *
 * @param {Object}                                     props        Props.
 * @param {Object}                                     props.run    Run.
 * @param {boolean}                                    props.busy   Whether something runs.
 * @param {(run: Object, alsoEdited: boolean) => void} props.onUndo Called with the run and "also edited".
 * @return {Element} List item.
 */
function PastImport( { run, busy, onUndo } ) {
	const [ asking, setAsking ] = useState( false );
	const [ alsoEdited, setAlsoEdited ] = useState( false );
	const confirm = useRef();
	const opener = useRef();
	useEffect( () => {
		if ( asking && confirm.current ) {
			confirm.current.focus();
		}
	}, [ asking ] );

	const undone = run.status === 'undone';
	const kept = ( run.undo && run.undo.kept_all ) || 0;
	const reasons = {
		edited: __( 'you edited it', 'datelark' ),
		new_comments: __( 'it has comments', 'datelark' ),
		in_use: __( 'other events use it', 'datelark' ),
	};
	return (
		<li
			style={ {
				borderTop: '1px solid #dcdcde',
				margin: 0,
				padding: '12px 0',
			} }
		>
			<strong>{ run.file }</strong>
			<br />
			{ run.user
				? sprintf(
						/* translators: 1: date and time, 2: user name. */
						__( '%1$s by %2$s', 'datelark' ),
						run.date,
						run.user
					)
				: run.date }
			<br />
			{ runSummary( run ) }
			{ [ 'running', 'stopped' ].includes( run.status ) && (
				<>
					<br />
					{ __( 'It did not finish.', 'datelark' ) }
				</>
			) }
			{ undone && (
				<>
					<br />
					{ sprintf(
						/* translators: %d: number of items. */
						_n(
							'Undone: %d item removed.',
							'Undone: %d items removed.',
							run.undo.removed,
							'datelark'
						),
						run.undo.removed
					) }
				</>
			) }
			{ undone && kept > 0 && (
				<>
					<p>
						{ sprintf(
							/* translators: %d: number of items. */
							_n(
								'%d item was kept:',
								'%d items were kept:',
								kept,
								'datelark'
							),
							kept
						) }
					</p>
					<ul style={ { listStyle: 'disc', paddingLeft: 24 } }>
						{ run.undo.kept.slice( 0, 20 ).map( ( item ) => (
							<li key={ item.type + item.new_id }>
								{ item.title || item.type } (
								{ reasons[ item.reason ] || item.reason })
							</li>
						) ) }
					</ul>
				</>
			) }
			{ ( ! undone || kept > 0 ) && ! asking && (
				<Actions>
					<Button
						__next40pxDefaultSize
						ref={ opener }
						variant="secondary"
						isDestructive
						disabled={ busy }
						accessibleWhenDisabled
						onClick={ () => setAsking( true ) }
						aria-label={
							run.status === 'undoing'
								? sprintf(
										/* translators: 1: file name, 2: date and time. */
										__(
											'Continue the undo of %1$s, %2$s',
											'datelark'
										),
										run.file,
										run.date
									)
								: sprintf(
										/* translators: 1: file name, 2: date and time. */
										__(
											'Undo import of %1$s, %2$s',
											'datelark'
										),
										run.file,
										run.date
									)
						}
					>
						{ run.status === 'undoing'
							? __( 'Continue the undo', 'datelark' )
							: __( 'Undo import', 'datelark' ) }
					</Button>
				</Actions>
			) }
			{ asking && (
				<div
					role="group"
					aria-label={ __( 'Undo import', 'datelark' ) }
				>
					<p>
						{ __(
							'This deletes the events this import added, for good, and the venues, organizers, categories and tags it created that nothing else uses. Events it only updated stay as they are.',
							'datelark'
						) }
					</p>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Also delete events I edited, or that have comments',
							'datelark'
						) }
						checked={ alsoEdited }
						onChange={ setAlsoEdited }
					/>
					<Actions>
						<Button
							__next40pxDefaultSize
							ref={ confirm }
							variant="primary"
							isDestructive
							disabled={ busy }
							accessibleWhenDisabled
							onClick={ () => {
								setAsking( false );
								onUndo( run, alsoEdited );
							} }
						>
							{ __( 'Delete these events', 'datelark' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => {
								setAsking( false );
								window.requestAnimationFrame(
									() =>
										opener.current && opener.current.focus()
								);
							} }
						>
							{ __( 'Cancel', 'datelark' ) }
						</Button>
					</Actions>
				</div>
			) }
		</li>
	);
}

/**
 * The whole screen.
 *
 * @return {Element} Screen.
 */
function FileImporter() {
	const [ loaded, setLoaded ] = useState( false );
	const [ canPublish, setCanPublish ] = useState( false );
	const [ runs, setRuns ] = useState( [] );
	const [ job, setJob ] = useState( null );
	const [ step, setStep ] = useState( 'choose' );
	const [ moved, setMoved ] = useState( false );
	const [ choices, setChoices ] = useState( {} );
	const [ example, setExample ] = useState( '' );
	const [ result, setResult ] = useState( null );
	const [ report, setReport ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ message, setMessage ] = useState( '' );
	const [ progress, setProgress ] = useState( 0 );

	// Opens a step and lets its heading take the focus.
	const go = ( next ) => {
		setMoved( true );
		setStep( next );
	};

	const openJob = useCallback( ( next ) => {
		setJob( next );
		setChoices( {
			map: next.map,
			order: next.order,
			publish: next.publish,
			include_past: next.include_past,
		} );
		setExample( '' );
	}, [] );

	const refresh = useCallback( async () => {
		const data = await apiFetch( { path: PATH } );
		setRuns( data.runs );
		setCanPublish( data.can_publish );
		if ( ! data.job ) {
			setJob( null );
			setStep( 'choose' );
		} else {
			openJob( data.job );
			// A dry run that was not imported is started again: its list is not kept.
			setStep( data.job.step === 'importing' ? 'resume' : 'columns' );
		}
	}, [ openJob ] );

	useEffect( () => {
		refresh()
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setLoaded( true ) );
	}, [ refresh ] );

	/**
	 * Runs a piece of work with the buttons off. After an error the screen goes
	 * back to what the server knows.
	 *
	 * @param {() => Promise<void>} work    Async work.
	 * @param {boolean}             recover Ask the server where things are after an error.
	 */
	const run = async ( work, recover = true ) => {
		setBusy( true );
		setError( '' );
		setProgress( 0 );
		try {
			await work();
		} catch ( e ) {
			setMessage( '' );
			setError(
				( e && e.message ) ||
					__( 'Something went wrong. Try again.', 'datelark' )
			);
			if ( recover ) {
				await refresh().catch( () => {} );
			}
		}
		setBusy( false );
	};

	const upload = ( file ) => {
		if ( ! file ) {
			return;
		}
		const problem = fileProblem( file, settings.maxBytes );
		if ( problem ) {
			setError( problem );
			return;
		}
		run( async () => {
			setMessage( __( 'Reading the file.', 'datelark' ) );
			const body = new window.FormData();
			body.append( 'file', file );
			const next = await apiFetch( {
				path: PATH,
				method: 'POST',
				body,
			} );
			openJob( next );
			setResult( null );
			setReport( null );
			setMessage(
				next.format === 'ics'
					? __( 'File read. Choose how to import it.', 'datelark' )
					: __( 'File read. Check the columns.', 'datelark' )
			);
			go( 'columns' );
		}, false );
	};

	const check = () =>
		run( async () => {
			const all = { items: [], refused: [] };
			let part = { next: 0 };
			do {
				part = await post( '/check', {
					job: job.id,
					chunk: part.next,
					...choices,
				} );
				if ( part.question ) {
					setChoices( { ...choices, order: '' } );
					setExample( part.question.example );
					setMessage(
						__( 'One question about the dates first.', 'datelark' )
					);
					return;
				}
				all.items.push( ...part.items );
				all.refused.push( ...part.refused );
				setProgress( ( part.next / part.job.chunks ) * 100 );
				const checked =
					all.items.length + all.refused.length + part.job.past;
				setMessage(
					job.format === 'ics'
						? sprintf(
								/* translators: 1: events checked so far, 2: all events. */
								__(
									'Checked %1$d of %2$d events.',
									'datelark'
								),
								checked,
								part.job.rows
							)
						: sprintf(
								/* translators: 1: rows checked so far, 2: all rows. */
								__( 'Checked %1$d of %2$d rows.', 'datelark' ),
								checked,
								part.job.rows
							)
				);
			} while ( part.job.step !== 'checked' );
			setJob( part.job );
			setResult( all );
			setMessage(
				__( 'Dry run done. Nothing was written.', 'datelark' )
			);
			go( 'preview' );
		} );

	const importAll = () =>
		run( async () => {
			const resumed = job.step === 'importing';
			const items = [];
			let now = job;
			let last;
			while ( now ) {
				last = await post( '/batch', { job: job.id, chunk: now.next } );
				items.push( ...last.items );
				now = last.job;
				const done = Object.values( last.run.counts ).reduce(
					( sum, count ) => sum + count,
					0
				);
				setProgress( now ? ( now.next / now.chunks ) * 100 : 100 );
				setMessage(
					sprintf(
						/* translators: 1: events done so far, 2: all events. */
						__( 'Imported %1$d of %2$d events.', 'datelark' ),
						done,
						last.run.total
					)
				);
			}
			setReport( {
				run: last.run,
				items,
				resumed,
				refused: result ? result.refused : last.run.refused,
			} );
			setMessage( __( 'Import done.', 'datelark' ) );
			setJob( null );
			setResult( null );
			go( 'report' );
			setRuns( ( await apiFetch( { path: PATH } ) ).runs );
		} );

	const cancel = () =>
		run( async () => {
			setRuns( ( await post( '/cancel' ) ).runs );
			setJob( null );
			setResult( null );
			setReport( null );
			setMessage( __( 'The file was removed.', 'datelark' ) );
			go( 'choose' );
		} );

	const undo = ( past, alsoEdited ) =>
		run( async () => {
			let next;
			do {
				next = await post( '/undo', {
					run: past.id,
					also_edited: alsoEdited,
				} );
				const total = next.undo.total || 1;
				setProgress(
					( ( next.undo.removed + next.undo.kept.length ) / total ) *
						100
				);
				setMessage(
					sprintf(
						/* translators: %d: items removed so far. */
						__( 'Removed %d items.', 'datelark' ),
						next.undo.removed
					)
				);
			} while ( next.status === 'undoing' );
			setReport( null );
			await refresh();
			setMessage(
				sprintf(
					/* translators: 1: file name, 2: number of items. */
					__(
						'Import of %1$s undone. %2$d items removed.',
						'datelark'
					),
					next.file,
					next.undo.removed
				)
			);
		} );

	if ( ! loaded ) {
		return <Spinner />;
	}

	const calendar = ( job || report?.run )?.format === 'ics';
	const otherFile = (
		<Button
			__next40pxDefaultSize
			variant="tertiary"
			onClick={ cancel }
			disabled={ busy }
			accessibleWhenDisabled
		>
			{ __( 'Use another file', 'datelark' ) }
		</Button>
	);

	return (
		<div style={ { maxWidth: 1000 } }>
			{ error && (
				<div role="alert" style={ { marginBottom: 16 } }>
					<Notice
						status="error"
						politeness="assertive"
						onRemove={ () => setError( '' ) }
					>
						{ error }
					</Notice>
				</div>
			) }

			<div style={ { minHeight: 20, marginBottom: 12 } }>
				{ busy && (
					<ProgressBar
						value={
							progress ? Math.min( 100, progress ) : undefined
						}
						aria-label={ __( 'Progress', 'datelark' ) }
					/>
				) }
				<p role="status" style={ { margin: '4px 0 0' } }>
					{ message }
				</p>
			</div>

			{ step === 'resume' && job && (
				<Step
					title={ __( 'Finish the import', 'datelark' ) }
					focus={ false }
				>
					<p style={ { marginTop: 0 } }>
						{ sprintf(
							/* translators: %s: file name. */
							__(
								'The import of %s stopped before it finished. It goes on where it stopped, and no event is added twice.',
								'datelark'
							),
							job.file
						) }
					</p>
					<Actions>
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ importAll }
							disabled={ busy }
							accessibleWhenDisabled
						>
							{ __( 'Continue', 'datelark' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ cancel }
							disabled={ busy }
							accessibleWhenDisabled
						>
							{ __( 'Stop here', 'datelark' ) }
						</Button>
					</Actions>
				</Step>
			) }

			{ [ 'columns', 'preview' ].includes( step ) && job && (
				<Step
					title={
						calendar
							? __( '2. Choose how to import', 'datelark' )
							: __( '2. Check the columns', 'datelark' )
					}
					focus={ moved && step === 'columns' }
				>
					{ step === 'columns' ? (
						<Columns
							job={ job }
							choices={ choices }
							onChange={ ( change ) =>
								setChoices( { ...choices, ...change } )
							}
							example={ example }
							canPublish={ canPublish }
							busy={ busy }
							onCheck={ check }
						>
							{ otherFile }
						</Columns>
					) : (
						<Actions>
							<Button
								__next40pxDefaultSize
								variant="secondary"
								onClick={ () => go( 'columns' ) }
								disabled={ busy }
								accessibleWhenDisabled
							>
								{ calendar
									? __( 'Change the choices', 'datelark' )
									: __(
											'Change the columns or choices',
											'datelark'
										) }
							</Button>
							{ otherFile }
						</Actions>
					) }
				</Step>
			) }

			{ step === 'preview' && result && (
				<Step title={ __( '3. Dry run', 'datelark' ) } focus={ moved }>
					<Counts
						counts={ countActions( result.items ) }
						past={ job.past }
						done={ false }
					/>
					{ job.floating.length > 0 && (
						<p>
							{ sprintf(
								/* translators: %s: one or more time zones, such as "Europe/Paris". */
								__(
									'Some times in the file have no time zone. They are read as times in: %s.',
									'datelark'
								),
								job.floating.join( ', ' )
							) }
						</p>
					) }
					<Refused
						rows={ result.refused }
						total={ result.refused.length }
						calendar={ calendar }
					/>
					{ result.items.length > 0 ? (
						<>
							<h3>{ __( 'Events', 'datelark' ) }</h3>
							<Events
								items={ result.items }
								done={ false }
								calendar={ calendar }
							/>
						</>
					) : (
						<p>
							{ __(
								'There is no event to import in this file.',
								'datelark'
							) }
						</p>
					) }
					<Actions>
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ importAll }
							disabled={ busy || ! result.items.length }
							accessibleWhenDisabled
						>
							{ sprintf(
								/* translators: %d: number of events. */
								_n(
									'Import %d event',
									'Import %d events',
									result.items.length,
									'datelark'
								),
								result.items.length
							) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							onClick={ () =>
								download(
									fileReportCsv(
										result.items,
										result.refused,
										false,
										calendar
									),
									'datelark-dry-run.csv'
								)
							}
						>
							{ __( 'Download this list (CSV)', 'datelark' ) }
						</Button>
					</Actions>
				</Step>
			) }

			{ step === 'report' && report && (
				<Step title={ __( '4. Report', 'datelark' ) } focus={ moved }>
					<Counts
						counts={ report.run.counts }
						past={ report.run.past }
						done
					/>
					<Refused
						rows={ report.refused }
						total={ report.run.refused_all }
						calendar={ calendar }
					/>
					<h3>{ __( 'Events', 'datelark' ) }</h3>
					{ report.resumed && (
						<p>
							{ __(
								'This lists only the events imported since you continued.',
								'datelark'
							) }
						</p>
					) }
					<Events items={ report.items } done calendar={ calendar } />
					<Actions>
						<Button
							__next40pxDefaultSize
							variant="primary"
							href={ settings.eventsUrl }
						>
							{ __( 'See all events', 'datelark' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							onClick={ () =>
								download(
									fileReportCsv(
										report.items,
										report.refused,
										true,
										calendar
									),
									'datelark-import-report.csv'
								)
							}
						>
							{ __( 'Download the report (CSV)', 'datelark' ) }
						</Button>
					</Actions>
				</Step>
			) }

			{ [ 'choose', 'report' ].includes( step ) && (
				<Step
					title={
						step === 'report'
							? __( 'Import another file', 'datelark' )
							: __( '1. Choose a file', 'datelark' )
					}
					focus={ moved && step === 'choose' }
				>
					<ChooseFile onFile={ upload } busy={ busy } />
				</Step>
			) }

			{ runs.length > 0 && (
				<Step
					title={ __( 'Past imports', 'datelark' ) }
					focus={ false }
				>
					<ul style={ { margin: 0 } }>
						{ runs.map( ( past ) => (
							<PastImport
								key={ past.id }
								run={ past }
								busy={ busy }
								onUndo={ undo }
							/>
						) ) }
					</ul>
				</Step>
			) }
		</div>
	);
}

const root = document.getElementById( 'datelark-file-importer' );
if ( root ) {
	createRoot( root ).render( <FileImporter /> );
}
