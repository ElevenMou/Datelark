import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import './style.scss';

/**
 * A sample of both links. The real ones depend on the date a visitor opens,
 * so they are made on the server only.
 */
function Edit() {
	const sample = ( side, label ) => (
		<span className={ `datelark-nav__link is-${ side }` }>
			<span className="datelark-nav__label">{ label }</span>
			<span className="datelark-nav__title">
				{ __( 'Event title', 'datelark' ) }
			</span>
			<span className="datelark-nav__date">
				{ __( 'Event date', 'datelark' ) }
			</span>
		</span>
	);
	return (
		<div { ...useBlockProps( { className: 'datelark-nav' } ) }>
			{ sample( 'previous', __( 'Previous event', 'datelark' ) ) }
			{ sample( 'next', __( 'Next event', 'datelark' ) ) }
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	// Rendered on the server by render.php.
	save: () => null,
} );
