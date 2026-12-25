/**
 * Extends the default @wordpress/scripts config with the event sidebar, the
 * venue and organizer sidebar, the admin scripts (category color, importer)
 * and the shared subscribe, search and map modules. Blocks under src/blocks/
 * are still found automatically through their block.json.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

/**
 * Adds entries to a config, keeping the ones it finds itself.
 *
 * @param {Object} config Webpack config.
 * @param {Object} extra  Entry name => source file.
 * @return {Object} Config.
 */
const withEntries = ( config, extra ) => {
	const baseEntry = config.entry;
	return {
		...config,
		entry: async () => ( {
			...( typeof baseEntry === 'function'
				? await baseEntry()
				: baseEntry ),
			...extra,
		} ),
	};
};

const configs = Array.isArray( defaultConfig )
	? defaultConfig
	: [ defaultConfig ];

const [ scriptConfig, moduleConfig, ...rest ] = configs;

const scripts = withEntries( scriptConfig, {
	'editor/event-sidebar': './src/editor/event-panel/index.js',
	'editor/contact-sidebar': './src/editor/contact-panel/index.js',
	'editor/bindings': './src/editor/bindings/index.js',
	'admin/category-color': './src/admin/category-color.js',
	'admin/importer': './src/admin/importer/index.js',
	'admin/file-importer': './src/admin/file-importer/index.js',
	'styles/calendar-open': './src/blocks/month-calendar/open.scss',
} );

// Script modules are built only with --experimental-modules.
const modules = moduleConfig
	? withEntries( moduleConfig, {
			'shared/subscribe': './src/shared/subscribe-view.js',
			'shared/search': './src/shared/search-view.js',
			'shared/map': './src/shared/map-view.js',
	  } )
	: null;

module.exports = modules ? [ scripts, modules, ...rest ] : scripts;
