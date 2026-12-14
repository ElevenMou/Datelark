import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { getSettings } from '@wordpress/date';
import CategoryPicker from '../../shared/category-picker';
import useOccurrences from '../../shared/use-occurrences';
import { formatLocal, ymd } from '../../shared/dates';

export default function Edit( { attributes, setAttributes } ) {
	const { count, categories, layout, showExcerpt } = attributes;
	const now = new Date();
	const { occurrences, isLoading, error } = useOccurrences( {
		start: ymd( now ),
		end: ymd(
			new Date( now.getFullYear() + 2, now.getMonth(), now.getDate() )
		),
		categories,
		perPage: count,
	} );
	const dateFormat = getSettings().formats.date;

	return (
		<div
			{ ...useBlockProps( {
				className: `datelark-list is-layout-${ layout }`,
			} ) }
		>
			<InspectorControls>
				<PanelBody title={ __( 'List settings', 'datelark' ) }>
					<RangeControl
						label={ __( 'Number of events', 'datelark' ) }
						value={ count }
						min={ 1 }
						max={ 50 }
						onChange={ ( value ) =>
							setAttributes( { count: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<SelectControl
						label={ __( 'Layout', 'datelark' ) }
						value={ layout }
						options={ [
							{ label: __( 'List', 'datelark' ), value: 'list' },
							{
								label: __( 'Compact', 'datelark' ),
								value: 'compact',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<ToggleControl
						label={ __( 'Show excerpt', 'datelark' ) }
						help={ __(
							'Excerpts show on the site, not in this preview.',
							'datelark'
						) }
						checked={ showExcerpt }
						onChange={ ( value ) =>
							setAttributes( { showExcerpt: value } )
						}
						__nextHasNoMarginBottom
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

			{ isLoading && <Spinner /> }
			{ error && <p>{ error }</p> }
			{ ! isLoading && ! error && occurrences.length === 0 && (
				<p className="datelark-list__empty">
					{ __( 'No upcoming events.', 'datelark' ) }
				</p>
			) }
			{ occurrences.length > 0 && (
				<ul className="datelark-list__items">
					{ occurrences.map( ( event ) => (
						<li className="datelark-list__item" key={ event.id }>
							<span className="datelark-list__when">
								<span className="datelark-list__date">
									{ formatLocal(
										event.start_local,
										dateFormat
									) }
								</span>
								<span className="datelark-list__time">
									{ event.all_day
										? __( 'All day', 'datelark' )
										: `${ formatLocal(
												event.start_local
											) } – ${ formatLocal( event.end_local ) }` }
								</span>
							</span>
							<span className="datelark-list__title">
								{ event.title }
							</span>
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}
