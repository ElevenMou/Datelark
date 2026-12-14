import { __, sprintf } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import CategoryPicker from '../../shared/category-picker';
import useOccurrences from '../../shared/use-occurrences';
import { formatLocal, ymd } from '../../shared/dates';

const WEEKDAYS = [
	{ label: __( 'Site setting', 'datelark' ), value: -1 },
	{ label: __( 'Sunday', 'datelark' ), value: 0 },
	{ label: __( 'Monday', 'datelark' ), value: 1 },
	{ label: __( 'Saturday', 'datelark' ), value: 6 },
];

/**
 * Builds the whole weeks that cover the current month.
 *
 * @param {number} weekStart 0 = Sunday ... 6 = Saturday.
 * @return {{ month: Date, days: Date[], start: string, end: string }} Grid.
 */
function buildGrid( weekStart ) {
	const now = new Date();
	const month = new Date( now.getFullYear(), now.getMonth(), 1 );
	const lead = ( month.getDay() - weekStart + 7 ) % 7;
	const first = new Date( month.getFullYear(), month.getMonth(), 1 - lead );
	const daysInMonth = new Date(
		month.getFullYear(),
		month.getMonth() + 1,
		0
	).getDate();
	const total = Math.ceil( ( lead + daysInMonth ) / 7 ) * 7;
	const days = Array.from(
		{ length: total },
		( _, i ) =>
			new Date(
				first.getFullYear(),
				first.getMonth(),
				first.getDate() + i
			)
	);
	const after = new Date(
		first.getFullYear(),
		first.getMonth(),
		first.getDate() + total
	);
	return { month, days, start: ymd( first ), end: ymd( after ) };
}

export default function Edit( { attributes, setAttributes } ) {
	const { categories, startOfWeek, maxPerDay } = attributes;
	const siteWeekStart = getSettings().l10n?.startOfWeek ?? 1;
	const weekStart = startOfWeek >= 0 ? startOfWeek : siteWeekStart;
	const grid = buildGrid( weekStart );
	const { occurrences, isLoading, error } = useOccurrences( {
		start: grid.start,
		end: grid.end,
		categories,
		perPage: 500,
	} );

	const byDay = {};
	occurrences.forEach( ( occurrence ) => {
		const key = occurrence.start_local.slice( 0, 10 );
		( byDay[ key ] = byDay[ key ] || [] ).push( occurrence );
	} );

	const today = ymd( new Date() );
	const weeks = [];
	for ( let i = 0; i < grid.days.length; i += 7 ) {
		weeks.push( grid.days.slice( i, i + 7 ) );
	}

	return (
		<div { ...useBlockProps( { className: 'datelark-month' } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Calendar settings', 'datelark' ) }>
					<SelectControl
						label={ __( 'Week starts on', 'datelark' ) }
						value={ startOfWeek }
						options={ WEEKDAYS }
						onChange={ ( value ) =>
							setAttributes( {
								startOfWeek: parseInt( value, 10 ),
							} )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<RangeControl
						label={ __( 'Events shown per day', 'datelark' ) }
						value={ maxPerDay }
						min={ 1 }
						max={ 10 }
						onChange={ ( value ) =>
							setAttributes( { maxPerDay: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
				</PanelBody>
				<PanelBody
					title={ __( 'Categories', 'datelark' ) }
					initialOpen={ false }
				>
					<CategoryPicker
						value={ categories }
						onChange={ ( value ) =>
							setAttributes( { categories: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div className="datelark-month__header">
				<span className="datelark-month__nav" aria-hidden="true">
					&larr;
				</span>
				<h2 className="datelark-month__title">
					{ dateI18n( 'F Y', grid.month ) }
				</h2>
				<span className="datelark-month__nav" aria-hidden="true">
					&rarr;
				</span>
			</div>
			{ isLoading && <Spinner /> }
			{ error && <p>{ error }</p> }
			<table className="datelark-month__grid">
				<thead>
					<tr>
						{ weeks[ 0 ].map( ( day ) => (
							<th scope="col" key={ ymd( day ) }>
								{ dateI18n( 'D', day ) }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ weeks.map( ( week ) => (
						<tr key={ ymd( week[ 0 ] ) }>
							{ week.map( ( day ) => {
								const key = ymd( day );
								const events = byDay[ key ] || [];
								const classes = [ 'datelark-month__day' ];
								if (
									day.getMonth() !== grid.month.getMonth()
								) {
									classes.push( 'is-other-month' );
								}
								if ( key === today ) {
									classes.push( 'is-today' );
								}
								return (
									<td
										key={ key }
										className={ classes.join( ' ' ) }
									>
										<span className="datelark-month__date">
											{ day.getDate() }
										</span>
										{ events.length > 0 && (
											<ul className="datelark-month__events">
												{ events
													.slice( 0, maxPerDay )
													.map( ( event ) => (
														<li key={ event.id }>
															{ ! event.all_day && (
																<time>
																	{ formatLocal(
																		event.start_local
																	) }
																</time>
															) }
															{ event.title }
														</li>
													) ) }
											</ul>
										) }
										{ events.length > maxPerDay && (
											<span className="datelark-month__more">
												{ sprintf(
													/* translators: %d: number of hidden events. */
													__(
														'+%d more',
														'datelark'
													),
													events.length - maxPerDay
												) }
											</span>
										) }
									</td>
								);
							} ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}
