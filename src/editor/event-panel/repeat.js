/**
 * Repeat: how often the event repeats and when it stops.
 *
 * The fields write the same iCalendar rule text the engine reads
 * (_datelark_rrule). While a field is invalid (no day ticked, a count of 0)
 * the rule is left as it was and saving is locked, with the message under
 * the field. A rule the fields cannot show, for example one sent through the
 * REST API, is kept as it is and shown as "Custom repeat".
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import { useInstanceId } from '@wordpress/compose';
import {
	Button,
	CheckboxControl,
	RadioControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { getSettings } from '@wordpress/date';
import { useEffect, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { DateField } from './when';
import { formatLocal } from '../../shared/dates';
import {
	DAY_CODES,
	MAX_COUNT,
	MAX_INTERVAL,
	defaultFields,
	describeRule,
	fieldErrors,
	fieldsToRule,
	ruleToFields,
	startInfo,
} from '../../shared/rrule';

/**
 * Unit shown after the "Repeat every" number.
 *
 * @param {string} freq     FREQ value.
 * @param {number} interval Number typed.
 * @return {string} Unit, such as "weeks".
 */
function unitLabel( freq, interval ) {
	const one = 1 === ( Number( interval ) || 1 );
	switch ( freq ) {
		case 'DAILY':
			return one ? __( 'day', 'datelark' ) : __( 'days', 'datelark' );
		case 'WEEKLY':
			return one ? __( 'week', 'datelark' ) : __( 'weeks', 'datelark' );
		case 'MONTHLY':
			return one ? __( 'month', 'datelark' ) : __( 'months', 'datelark' );
		default:
			return one ? __( 'year', 'datelark' ) : __( 'years', 'datelark' );
	}
}

/**
 * The Repeat section.
 *
 * @param {Object}                    props          Props.
 * @param {Object}                    props.meta     Event meta.
 * @param {(changes: Object) => void} props.setMeta  Sets several meta keys at once.
 * @param {(errors: Object) => void}  props.onErrors Called with the current field errors.
 */
export default function RepeatSection( { meta, setMeta, onErrors } ) {
	const id = useInstanceId( RepeatSection, 'datelark-repeat' );
	const dateSettings = getSettings();
	const startOfWeek = Number( dateSettings.l10n.startOfWeek ) || 0;
	const start = meta._datelark_start || '';
	const rule = meta._datelark_rrule || '';
	const info = startInfo( start );

	const read = () => ruleToFields( rule, start, startOfWeek );
	const [ draft, setDraft ] = useState( () => read() );

	// Undo, a start change or a save from elsewhere changed the rule: show it.
	useEffect( () => {
		const draftIsValid =
			draft.kind !== 'simple' ||
			! Object.keys( fieldErrors( draft.fields, start ) ).length;
		const fromDraft =
			draft.kind === 'custom'
				? rule
				: fieldsToRule( draft.fields, start, startOfWeek );
		// An invalid draft never wrote the rule, so any rule change (Undo) replaces it.
		if ( ! draftIsValid || fromDraft !== rule ) {
			setDraft( read() );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ rule, start ] );

	const errors =
		draft.kind === 'simple' ? fieldErrors( draft.fields, start ) : {};
	const errorKey = Object.keys( errors ).join( ',' );
	useEffect( () => {
		onErrors( errors );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ errorKey ] );
	// Never leave saving locked once the section is gone.
	useEffect( () => () => onErrors( {} ), [ onErrors ] );

	const update = ( changes ) => {
		const fields = { ...draft.fields, ...changes };
		const kind = fields.freq ? 'simple' : 'none';
		setDraft( { kind, fields } );
		if ( ! Object.keys( fieldErrors( fields, start ) ).length ) {
			setMeta( {
				_datelark_rrule: fieldsToRule( fields, start, startOfWeek ),
			} );
		}
	};

	const changeFreq = ( freq ) => {
		if ( freq === 'custom' ) {
			return;
		}
		const fields = freq
			? {
					...defaultFields( freq, start ),
					ends: draft.fields.ends,
					until: draft.fields.until,
					count: draft.fields.count,
				}
			: defaultFields( '', start );
		setDraft( { kind: freq ? 'simple' : 'none', fields } );
		// Like update(): an invalid end (an empty count) is never written.
		if ( ! Object.keys( fieldErrors( fields, start ) ).length ) {
			setMeta( {
				_datelark_rrule: fieldsToRule( fields, start, startOfWeek ),
			} );
		}
	};

	const { fields, kind } = draft;
	// Whether the start date is one of the dates the chosen day or month makes.
	const startMatches =
		! info ||
		( ( fields.freq !== 'YEARLY' || fields.month === info.month ) &&
			( fields.monthly === 'weekday'
				? fields.weekday === info.code &&
					( fields.position === info.nth ||
						( fields.position === -1 && info.isLastWeek ) )
				: fields.monthDay === info.day ||
					( fields.monthDay === -1 && info.isLastDay ) ) );
	const summary = describeRule( rule, start, dateSettings );
	const weekdays = dateSettings.l10n.weekdays;
	const dayOrder = [
		...DAY_CODES.slice( startOfWeek ),
		...DAY_CODES.slice( 0, startOfWeek ),
	];

	const frequencyOptions = [
		{ value: '', label: __( 'Does not repeat', 'datelark' ) },
		{ value: 'DAILY', label: __( 'Daily', 'datelark' ) },
		{ value: 'WEEKLY', label: __( 'Weekly', 'datelark' ) },
		{ value: 'MONTHLY', label: __( 'Monthly', 'datelark' ) },
		{ value: 'YEARLY', label: __( 'Yearly', 'datelark' ) },
		...( kind === 'custom'
			? [ { value: 'custom', label: __( 'Custom repeat', 'datelark' ) } ]
			: [] ),
	];

	const errorProps = ( key ) =>
		errors[ key ]
			? { help: errors[ key ], className: 'datelark-has-error' }
			: {};

	return (
		<>
			<SelectControl
				label={ __( 'Repeats', 'datelark' ) }
				value={ kind === 'custom' ? 'custom' : fields.freq }
				options={ frequencyOptions }
				onChange={ changeFreq }
				disabled={ ! info }
				help={
					! info
						? __(
								'Choose when the event starts first.',
								'datelark'
							)
						: undefined
				}
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>

			{ kind === 'custom' && (
				<div className="datelark-repeat__custom">
					<p>
						{ __(
							'This event uses a repeat pattern these settings cannot show. It is kept as it is.',
							'datelark'
						) }
					</p>
					<Button
						variant="secondary"
						onClick={ () =>
							changeFreq(
								ruleToFields( rule, start ).fields.freq
							)
						}
						__next40pxDefaultSize
					>
						{ __( 'Replace with a simple repeat', 'datelark' ) }
					</Button>
				</div>
			) }

			{ kind === 'simple' && (
				<>
					<div className="datelark-repeat__interval">
						<TextControl
							type="number"
							min={ 1 }
							max={ MAX_INTERVAL }
							label={ __( 'Repeat every', 'datelark' ) }
							value={ String( fields.interval ) }
							onChange={ ( value ) =>
								update( { interval: value } )
							}
							aria-describedby={ `${ id }-unit` }
							{ ...errorProps( 'interval' ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
						<span
							id={ `${ id }-unit` }
							className="datelark-repeat__unit"
						>
							{ unitLabel( fields.freq, fields.interval ) }
						</span>
					</div>

					{ fields.freq === 'WEEKLY' && (
						<fieldset
							className={
								errors.days
									? 'datelark-repeat__days datelark-has-error'
									: 'datelark-repeat__days'
							}
							aria-describedby={
								errors.days ? `${ id }-days-error` : undefined
							}
						>
							<legend className="datelark-date-field__label">
								{ __( 'On these days', 'datelark' ) }
							</legend>
							{ dayOrder.map( ( code ) => (
								<CheckboxControl
									key={ code }
									label={
										weekdays[ DAY_CODES.indexOf( code ) ]
									}
									checked={ fields.days.includes( code ) }
									onChange={ ( checked ) =>
										update( {
											days: checked
												? [ ...fields.days, code ]
												: fields.days.filter(
														( day ) => day !== code
													),
										} )
									}
									__nextHasNoMarginBottom
								/>
							) ) }
							{ errors.days && (
								<p
									id={ `${ id }-days-error` }
									className="datelark-field-error"
								>
									{ errors.days }
								</p>
							) }
							{ info &&
								fields.days.length > 0 &&
								! fields.days.includes( info.code ) && (
									<p className="datelark-repeat__note">
										{ sprintf(
											/* translators: %s: the event's first date. */
											__(
												'The first date, %s, is also kept.',
												'datelark'
											),
											formatLocal(
												start,
												dateSettings.formats.date
											)
										) }
									</p>
								) }
						</fieldset>
					) }

					{ fields.freq === 'YEARLY' && (
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Month', 'datelark' ) }
							value={ String( fields.month ) }
							options={ dateSettings.l10n.months.map(
								( name, index ) => ( {
									value: String( index + 1 ),
									label: name,
								} )
							) }
							onChange={ ( month ) =>
								update( { month: Number( month ) } )
							}
						/>
					) }

					{ [ 'MONTHLY', 'YEARLY' ].includes( fields.freq ) && (
						<RadioControl
							label={ __( 'On', 'datelark' ) }
							selected={ fields.monthly }
							options={ [
								{
									value: 'day',
									label: __(
										'A day of the month',
										'datelark'
									),
								},
								{
									value: 'weekday',
									label: __(
										'A week day of the month',
										'datelark'
									),
								},
							] }
							onChange={ ( monthly ) => update( { monthly } ) }
						/>
					) }

					{ [ 'MONTHLY', 'YEARLY' ].includes( fields.freq ) &&
						fields.monthly === 'weekday' && (
							<div className="datelark-repeat__weekday">
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Which', 'datelark' ) }
									value={ String( fields.position ) }
									options={ [
										{
											value: '1',
											label: _x(
												'First',
												'which week day of the month',
												'datelark'
											),
										},
										{
											value: '2',
											label: _x(
												'Second',
												'which week day of the month',
												'datelark'
											),
										},
										{
											value: '3',
											label: _x(
												'Third',
												'which week day of the month',
												'datelark'
											),
										},
										{
											value: '4',
											label: _x(
												'Fourth',
												'which week day of the month',
												'datelark'
											),
										},
										{
											value: '-1',
											label: _x(
												'Last',
												'which week day of the month',
												'datelark'
											),
										},
									] }
									onChange={ ( position ) =>
										update( {
											position: Number( position ),
										} )
									}
								/>
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Week day', 'datelark' ) }
									value={ fields.weekday }
									options={ dayOrder.map( ( code ) => ( {
										value: code,
										label: weekdays[
											DAY_CODES.indexOf( code )
										],
									} ) ) }
									onChange={ ( weekday ) =>
										update( { weekday } )
									}
								/>
							</div>
						) }

					{ [ 'MONTHLY', 'YEARLY' ].includes( fields.freq ) &&
						fields.monthly === 'day' && (
							<SelectControl
								__next40pxDefaultSize
								label={ __( 'Day', 'datelark' ) }
								value={ String( fields.monthDay ) }
								options={ [
									...Array.from(
										{ length: 31 },
										( _, index ) => ( {
											value: String( index + 1 ),
											label: String( index + 1 ),
										} )
									),
									{
										value: '-1',
										label: __( 'Last day', 'datelark' ),
									},
								] }
								onChange={ ( monthDay ) =>
									update( { monthDay: Number( monthDay ) } )
								}
								{ ...errorProps( 'monthDay' ) }
								help={
									errors.monthDay ||
									( fields.freq === 'MONTHLY' &&
									fields.monthDay > 28
										? sprintf(
												/* translators: %d: day of the month, 29 to 31. */
												__(
													'Months without a day %d are skipped.',
													'datelark'
												),
												fields.monthDay
											)
										: undefined )
								}
							/>
						) }

					{ info &&
						[ 'MONTHLY', 'YEARLY' ].includes( fields.freq ) &&
						! startMatches && (
							<p className="datelark-repeat__note">
								{ sprintf(
									/* translators: %s: the event's start date. */
									__(
										'The event still takes place on its start date, %s. The repeats follow the day you chose.',
										'datelark'
									),
									formatLocal(
										start,
										dateSettings.formats.date
									)
								) }
							</p>
						) }

					<RadioControl
						label={ __( 'Ends', 'datelark' ) }
						selected={ fields.ends }
						options={ [
							{
								value: 'never',
								label: __( 'Never', 'datelark' ),
							},
							{
								value: 'until',
								label: __( 'On a date', 'datelark' ),
							},
							{
								value: 'count',
								label: __(
									'After a number of times',
									'datelark'
								),
							},
						] }
						onChange={ ( ends ) => update( { ends } ) }
					/>
					{ fields.ends === 'until' && (
						<DateField
							label={ __( 'Last date', 'datelark' ) }
							value={
								fields.until ? `${ fields.until } 00:00:00` : ''
							}
							allDay
							onChange={ ( value ) =>
								update( { until: value.slice( 0, 10 ) } )
							}
							error={ errors.until }
						/>
					) }
					{ fields.ends === 'count' && (
						<TextControl
							type="number"
							min={ 1 }
							max={ MAX_COUNT }
							label={ __( 'Number of times', 'datelark' ) }
							value={ String( fields.count ) }
							onChange={ ( value ) => update( { count: value } ) }
							{ ...errorProps( 'count' ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					) }
				</>
			) }

			{ /* Always in the page, so screen readers hear each new summary. */ }
			<p className="datelark-repeat__summary" aria-live="polite">
				{ summary }
			</p>
		</>
	);
}
