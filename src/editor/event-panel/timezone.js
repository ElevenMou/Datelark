/**
 * Time zone: a searchable list of cities in the site's language.
 */
import { __, sprintf } from '@wordpress/i18n';
import { ComboboxControl, Notice } from '@wordpress/components';

// ComboboxControl needs a non-empty value for "use the site time zone".
const SITE = 'site';

/**
 * The time zone section.
 *
 * @param {Object}                    props         Props.
 * @param {Object}                    props.meta    Event meta.
 * @param {(changes: Object) => void} props.setMeta Sets several meta keys at once.
 */
export default function TimezoneSection( { meta, setMeta } ) {
	const settings = window.datelarkEditor || {};
	const siteTimezone = settings.siteTimezone || 'UTC';

	const options = [
		{
			value: SITE,
			label: sprintf(
				/* translators: %s: the site's time zone, such as Europe/Paris. */
				__( 'Site time zone (%s)', 'datelark' ),
				siteTimezone
			),
		},
		...( settings.timezones || [] ),
	];
	const value = meta._datelark_timezone || SITE;

	return (
		<>
			<ComboboxControl
				label={ __( 'Time zone', 'datelark' ) }
				value={ value }
				options={ options }
				allowReset={ false }
				onChange={ ( next ) =>
					setMeta( {
						_datelark_timezone: next && next !== SITE ? next : '',
					} )
				}
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			{ value === SITE && settings.siteTimezoneIsOffset && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Your site uses a UTC offset, which does not follow daylight saving. Pick a city here, or in Settings > General, so times stay right all year.',
						'datelark'
					) }
				</Notice>
			) }
		</>
	);
}
