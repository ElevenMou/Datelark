/**
 * Status and its reason, featured, hide from lists, cost and event website.
 */
import { __ } from '@wordpress/i18n';
import {
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

/**
 * Status choices. Values match Meta::STATUSES in PHP.
 *
 * @return {Array<{value: string, label: string}>} Options.
 */
export function statusOptions() {
	return [
		{ value: 'scheduled', label: __( 'Scheduled', 'datelark' ) },
		{ value: 'cancelled', label: __( 'Cancelled', 'datelark' ) },
		{ value: 'postponed', label: __( 'Postponed', 'datelark' ) },
		{ value: 'moved_online', label: __( 'Moved online', 'datelark' ) },
		{ value: 'sold_out', label: __( 'Sold out', 'datelark' ) },
	];
}

/**
 * The Status, tickets and links section.
 *
 * @param {Object}                    props          Props.
 * @param {Object}                    props.meta     Event meta.
 * @param {(changes: Object) => void} props.setMeta  Sets several meta keys at once.
 * @param {string}                    props.urlError Website error, if any.
 */
export default function DetailsSection( { meta, setMeta, urlError } ) {
	const status = meta._datelark_status || 'scheduled';
	return (
		<>
			<SelectControl
				label={ __( 'Status', 'datelark' ) }
				value={ status }
				options={ statusOptions() }
				onChange={ ( value ) => setMeta( { _datelark_status: value } ) }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			{ /* A reason typed before is kept while the event is scheduled, but not shown to anyone. */ }
			{ status !== 'scheduled' && (
				<TextControl
					label={ __( 'Reason', 'datelark' ) }
					value={ meta._datelark_status_reason || '' }
					onChange={ ( value ) =>
						setMeta( { _datelark_status_reason: value } )
					}
					help={ __(
						'Optional. Shown after the status, for example "the teacher is ill".',
						'datelark'
					) }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
			) }
			<ToggleControl
				label={ __( 'Featured event', 'datelark' ) }
				help={ __(
					'Marked "Featured" in lists and calendars.',
					'datelark'
				) }
				checked={ !! meta._datelark_featured }
				onChange={ ( value ) =>
					setMeta( { _datelark_featured: value } )
				}
				__nextHasNoMarginBottom
			/>
			<ToggleControl
				label={ __( 'Hide from lists', 'datelark' ) }
				help={ __(
					'Leaves the event out of calendars, lists and feeds. Its page still works for anyone with the link, and search engines can still find it. To keep an event private, protect it with a password instead.',
					'datelark'
				) }
				checked={ !! meta._datelark_hidden }
				onChange={ ( value ) => setMeta( { _datelark_hidden: value } ) }
				__nextHasNoMarginBottom
			/>
			<TextControl
				label={ __( 'Cost', 'datelark' ) }
				value={ meta._datelark_cost || '' }
				onChange={ ( value ) => setMeta( { _datelark_cost: value } ) }
				help={ __(
					'Shown as typed, for example "Free" or "€10".',
					'datelark'
				) }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			<TextControl
				label={ __( 'Event website', 'datelark' ) }
				type="url"
				value={ meta._datelark_url || '' }
				onChange={ ( value ) =>
					setMeta( { _datelark_url: value.trim() } )
				}
				help={ urlError || undefined }
				className={ urlError ? 'datelark-has-error' : undefined }
				aria-invalid={ urlError ? true : undefined }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
		</>
	);
}
