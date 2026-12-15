import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

function Edit() {
	return (
		<p { ...useBlockProps() }>
			{ /* Shown as a link on the front end only. */ }
			<span>{ __( 'Past events', 'datelark' ) }</span>
		</p>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	// Rendered on the server by render.php.
	save: () => null,
} );
