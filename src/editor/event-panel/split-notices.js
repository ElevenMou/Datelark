/**
 * Notes on events that continue one another ("Change this and later dates").
 *
 * The data is read-only and comes from the server (Continuation::describe()).
 */
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { store as editorStore } from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { getSettings } from '@wordpress/date';

/**
 * Internal dependencies
 */
import { formatLocal } from '../../shared/dates';

/**
 * A stored day in the site's date format.
 *
 * @param {string} day Y-m-d.
 * @return {string} Text.
 */
function dayText( day ) {
	return formatLocal( `${ day } 00:00:00`, getSettings().formats.date );
}

/**
 * On the later event: what it continues, and from when.
 *
 * @param {Object}      props       Props.
 * @param {Object|null} props.split The event's place in its group.
 */
export function ContinuesNotice( { split } ) {
	const isLive = useSelect(
		( select ) =>
			select( editorStore ).getCurrentPostAttribute( 'status' ) ===
			'publish',
		[]
	);
	if ( ! split?.from ) {
		return null;
	}
	const before = split.continues;
	return (
		<Notice status="info" isDismissible={ false }>
			{ before
				? sprintf(
						/* translators: 1: title of the event before this one, 2: a date. */
						__(
							'This event continues “%1$s” from %2$s.',
							'datelark'
						),
						before.title,
						dayText( split.from )
					)
				: sprintf(
						/* translators: %s: a date. */
						__(
							'This event continues an earlier event from %s.',
							'datelark'
						),
						dayText( split.from )
					) }{ ' ' }
			{ before && ! isLive && (
				<>
					{ __(
						'Publish it to make the change. Until then, visitors see the old dates.',
						'datelark'
					) }{ ' ' }
				</>
			) }
			{ before?.edit_link && (
				<a href={ before.edit_link }>
					{ __( 'Open the event before', 'datelark' ) }
				</a>
			) }
		</Notice>
	);
}

/**
 * On the earlier event: which event takes over, and from when.
 *
 * @param {Object}      props       Props.
 * @param {Object|null} props.split The event's place in its group.
 */
export function ContinuedByNotice( { split } ) {
	if ( ! split?.continued_by?.length ) {
		return null;
	}
	return (
		<Notice status="info" isDismissible={ false }>
			{ split.continued_by.map( ( part ) => (
				<div key={ part.id }>
					{ sprintf(
						/* translators: 1: a date, 2: title of the event that takes over. */
						__(
							'From %1$s this event continues as “%2$s”.',
							'datelark'
						),
						dayText( part.date ),
						part.title
					) }{ ' ' }
					{ part.status === 'future' && (
						<>{ __( '(scheduled, not shown yet)', 'datelark' ) } </>
					) }
					{ ! [ 'publish', 'future' ].includes( part.status ) && (
						<>{ __( '(draft, not shown yet)', 'datelark' ) } </>
					) }
					{ part.edit_link && (
						<a href={ part.edit_link }>
							{ __( 'Open', 'datelark' ) }
						</a>
					) }
				</div>
			) ) }
		</Notice>
	);
}
