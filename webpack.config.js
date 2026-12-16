/**
 * Extends the default @wordpress/scripts config with the event sidebar entry.
 * Blocks under src/blocks/ are still found automatically through their block.json.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const base = Array.isArray( defaultConfig ) ? defaultConfig[ 0 ] : defaultConfig;
const baseEntry = base.entry;

const scriptConfig = {
	...base,
	entry: async () => ( {
		...( typeof baseEntry === 'function' ? await baseEntry() : baseEntry ),
		'editor/event-sidebar': './src/editor/event-panel/index.js',
		'editor/bindings': './src/editor/bindings/index.js',
		'admin/category-color': './src/admin/category-color.js',
	} ),
};

module.exports = Array.isArray( defaultConfig )
	? [ scriptConfig, ...defaultConfig.slice( 1 ) ]
	: scriptConfig;
