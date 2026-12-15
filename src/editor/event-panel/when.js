/**
 * When: start, end and the all-day switch.
 *
 * Each date is a button showing the date in the site's own format; it opens
 * the WordPress date picker, the same pattern as the post's Publish date.
 * The picker has typed day, month, year, hour and minute boxes, so it works
 * by keyboard alone.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useInstanceId } from '@wordpress/compose';
import {
	Button,
	DatePicker,
	DateTimePicker,
	Dropdown,
	ToggleControl,
} from '@wordpress/components';
import { getSettings } from '@wordpress/date';

/**
 * Internal dependencies
 */
import { formatLocal } from '../../shared/dates';
import { followStart } from '../../shared/rrule';
import {
	fromPicker,
	pickerSettings,
	shiftEnd,
	toPicker,
	wholeDay,
} from '../../shared/date-settings';

/**
 * One date button with its picker.
 *
 * @param {Object}                  props          Props.
 * @param {string}                  props.label    Visible label, such as "Starts".
 * @param {string}                  props.value    Stored value, "Y-m-d H:i:s".
 * @param {boolean}                 props.allDay   Pick a day only.
 * @param {(value: string) => void} props.onChange Called with the new stored value.
 * @param {string}                  props.error    Error message to show under the field.
 */
export function DateField( { label, value, allDay, onChange, error } ) {
	const id = useInstanceId( DateField, 'datelark-date-field' );
	const dateSettings = getSettings();
	const picker = pickerSettings( dateSettings );
	const format = allDay
		? dateSettings.formats.date
		: sprintf(
				/* translators: 1: date format, 2: time format. Change the order or the word between them if your language needs it. */
				__( '%1$s %2$s', 'datelark' ),
				dateSettings.formats.date,
				dateSettings.formats.time
			);
	const text = value
		? formatLocal( value, format )
		: __( 'Not set', 'datelark' );

	return (
		<div className="datelark-date-field">
			<span id={ `${ id }-label` } className="datelark-date-field__label">
				{ label }
			</span>
			<Dropdown
				popoverProps={ { placement: 'left-start', offset: 36 } }
				focusOnMount
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						variant="tertiary"
						className="datelark-date-field__toggle"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						aria-labelledby={ `${ id }-label ${ id }-value` }
						aria-describedby={ error ? `${ id }-error` : undefined }
						aria-invalid={ error ? true : undefined }
						__next40pxDefaultSize
					>
						<span id={ `${ id }-value` }>{ text }</span>
					</Button>
				) }
				renderContent={ () => (
					<div className="datelark-date-field__picker">
						{ allDay ? (
							<DatePicker
								currentDate={ toPicker( value ) }
								startOfWeek={ picker.startOfWeek }
								onChange={ ( next ) =>
									onChange( fromPicker( next ) )
								}
							/>
						) : (
							<DateTimePicker
								currentDate={ toPicker( value ) }
								is12Hour={ picker.is12Hour }
								dateOrder={ picker.dateOrder }
								startOfWeek={ picker.startOfWeek }
								onChange={ ( next ) =>
									onChange( fromPicker( next ) )
								}
							/>
						) }
					</div>
				) }
			/>
			{ error && (
				<p id={ `${ id }-error` } className="datelark-field-error">
					{ error }
				</p>
			) }
		</div>
	);
}

/**
 * The When section.
 *
 * @param {Object}                    props         Props.
 * @param {Object}                    props.meta    Event meta.
 * @param {(changes: Object) => void} props.setMeta Sets several meta keys at once.
 * @param {string}                    props.error   Range error, if any.
 */
export default function WhenSection( { meta, setMeta, error } ) {
	const allDay = !! meta._datelark_all_day;
	const start = meta._datelark_start || '';
	const end = meta._datelark_end || '';

	const changeStart = ( next ) => {
		const changes = { _datelark_start: allDay ? wholeDay( next ) : next };
		// "Day 15 of each month" follows the start to "day 16", and so on.
		if ( meta._datelark_rrule && start ) {
			changes._datelark_rrule = followStart(
				meta._datelark_rrule,
				start,
				changes._datelark_start,
				Number( getSettings().l10n.startOfWeek ) || 0
			);
		}
		if ( start && end ) {
			const moved = shiftEnd( start, next, end );
			changes._datelark_end = allDay ? wholeDay( moved, 'end' ) : moved;
		}
		setMeta( changes );
	};

	const changeAllDay = ( value ) => {
		setMeta( {
			_datelark_all_day: value,
			...( value && start && { _datelark_start: wholeDay( start ) } ),
			...( value && end && { _datelark_end: wholeDay( end, 'end' ) } ),
		} );
	};

	return (
		<>
			<ToggleControl
				label={ __( 'All-day event', 'datelark' ) }
				checked={ allDay }
				onChange={ changeAllDay }
				__nextHasNoMarginBottom
			/>
			<DateField
				label={ __( 'Starts', 'datelark' ) }
				value={ start }
				allDay={ allDay }
				onChange={ changeStart }
			/>
			<DateField
				label={ __( 'Ends', 'datelark' ) }
				value={ end }
				allDay={ allDay }
				onChange={ ( next ) =>
					setMeta( {
						_datelark_end: allDay ? wholeDay( next, 'end' ) : next,
					} )
				}
				error={ error }
			/>
		</>
	);
}
