// Takes the screenshots used in the user guide and saves them as compressed
// PNG files in docs-site/src/assets/screens/.
//
// Needs `npm ci` in the repo root (Playwright, wp-env) and in docs-site
// (sharp), a build of the plugin, and a running wp-env site. It adds sample
// events with tests/fixtures/docs-seed.php and removes them when it is done.
//
//   node docs-site/bin/take-screens.mjs                  all pictures
//   node docs-site/bin/take-screens.mjs panel-when view-day  only these
//
// Settings (environment): WP_BASE_URL (http://localhost:8889),
// WP_ENV_CONFIG (.wp-env.test.json), WP_USERNAME and WP_PASSWORD (admin,
// password: wp-env's defaults), SCREENS_OUT (another folder).
//
// screenshot-1.png to screenshot-5.png are the store's; `npm run screenshots`
// takes those.
/* eslint-disable no-console -- a command-line tool: it reports as it goes. */
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
// eslint-disable-next-line import/no-extraneous-dependencies -- listed in the package.json of the repository's root.
import { chromium } from '@playwright/test';
import sharp from 'sharp';

const HERE = dirname( fileURLToPath( import.meta.url ) );
const ROOT = resolve( HERE, '..', '..' );
const OUT =
	process.env.SCREENS_OUT || join( HERE, '..', 'src', 'assets', 'screens' );
const BASE = ( process.env.WP_BASE_URL || 'http://localhost:8889' ).replace(
	/\/$/,
	''
);
const CONFIG = process.env.WP_ENV_CONFIG || '.wp-env.test.json';
const only = process.argv.slice( 2 );

const WIDTH = 1280;
// The editor sidebar is 280 px wide. Pictures of a panel show only the right
// part of the window, so its text is readable in the guide.
const PANEL_WIDTH = 640;

/*
 * Runs the seed file on the site and returns the JSON it prints, if any.
 */
function seed( ...args ) {
	const cli = join(
		ROOT,
		'node_modules',
		'@wordpress',
		'env',
		'bin',
		'wp-env'
	);
	const out = execFileSync(
		process.execPath,
		[
			cli,
			`--config=${ CONFIG }`,
			'run',
			'cli',
			'wp',
			'eval-file',
			'wp-content/plugins/datelark/tests/fixtures/docs-seed.php',
			...args,
		],
		{ cwd: ROOT, encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] }
	);
	const line = out
		.split( /\r?\n/ )
		.filter( ( text ) => text.trim().startsWith( '{' ) )
		.pop();
	return line ? JSON.parse( line ) : null;
}

/*
 * Saves a picture with a small palette: screens have few colors.
 */
async function save( page, name, options = {} ) {
	const png = await page.screenshot( {
		animations: 'disabled',
		caret: 'hide',
		...options,
	} );
	await sharp( png )
		.png( { palette: true, quality: 90, effort: 10 } )
		.toFile( join( OUT, `${ name }.png` ) );
}

/*
 * The full width of the page, from just above one element to just below
 * another, at most `max` pixels high.
 */
async function saveAround(
	page,
	name,
	first,
	last = first,
	{ max = 900, pad = 24 } = {}
) {
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	const top = await first.boundingBox();
	const bottom = await last.boundingBox();
	const y = Math.max( 0, Math.floor( top.y - pad ) );
	const height = Math.min(
		max,
		Math.ceil( bottom.y + bottom.height + pad - y )
	);
	await save( page, name, {
		fullPage: true,
		clip: { x: 0, y, width: page.viewportSize().width, height },
	} );
}

/*
 * Opens a post in the editor with its document sidebar and one panel open.
 */
async function openEditor( page, id, panel ) {
	await page.goto( `${ BASE }/wp-admin/post.php?post=${ id }&action=edit` );
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( ( name ) => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/preferences' ).set( 'core', 'welcomeGuide', false );
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/interface' ).enableComplementaryArea(
			'core',
			'edit-post/document'
		);
		if ( name && ! select( 'core/editor' ).isEditorPanelOpened( name ) ) {
			dispatch( 'core/editor' ).toggleEditorPanelOpened( name );
		}
	}, panel );
	await page
		.locator( '.editor-post-title, iframe[name="editor-canvas"]' )
		.first()
		.waitFor();
	await settled( page );
}

const EVENT_PANEL = 'datelark-event-details/datelark-event-details';
const CONTACT_PANEL = 'datelark-contact-details/datelark-contact-details';

/*
 * Waits until the sidebar has loaded its names and dates.
 */
async function settled( page ) {
	const sidebar = page.locator( '.interface-complementary-area' );
	await sidebar.waitFor();
	// The editor keeps polling the server, so there is no quiet network to wait for.
	await page.waitForTimeout( 1500 );
	await page.waitForFunction(
		() =>
			! document.querySelector(
				'.interface-complementary-area .components-spinner'
			)
	);
	await page.waitForTimeout( 300 );
}

/*
 * Scrolls the sidebar so an element is at its top.
 */
async function scrollPanel( page, element ) {
	await element.evaluate( ( node ) => {
		node.scrollIntoView( { block: 'start' } );
		// Out from under the sidebar's own tabs.
		node.closest( '.interface-complementary-area' ).scrollTop -= 60;
	} );
	await page.waitForTimeout( 200 );
}

const savePanel = ( page, name ) => {
	const { width, height } = page.viewportSize();
	return save( page, name, {
		clip: { x: width - PANEL_WIDTH, y: 0, width: PANEL_WIDTH, height },
	} );
};

const part = ( page, name ) =>
	page
		.locator( '.datelark-event-details__fields' )
		.getByRole( 'heading', { name, exact: true } );

/*
 * Leaves room for the event columns, as unticking these in Screen Options does.
 */
const hideColumns = ( page ) =>
	page.addStyleTag( {
		content:
			'.wp-list-table :is(.column-author, .column-tags, .column-comments) { display: none; }',
	} );

/*
 * Selects the first Datelark block of a page and shows the Block tab.
 */
async function openBlock( page, id, blockName ) {
	await openEditor( page, id );
	await page.evaluate( ( name ) => {
		const { dispatch, select } = window.wp.data;
		const block = select( 'core/block-editor' )
			.getBlocks()
			.find( ( item ) => item.name === name );
		dispatch( 'core/block-editor' ).selectBlock( block.clientId );
		dispatch( 'core/interface' ).enableComplementaryArea(
			'core',
			'edit-post/block'
		);
	}, blockName );
	await settled( page );
}

const IMPORT = `${ BASE }/wp-admin/edit.php?post_type=datelark_event&page=datelark-import`;

// Each picture: the page to use (visitor or admin) and how to get there.
const visitor = {
	'view-list': async ( page, site ) => {
		await page.goto(
			`${ site.calendar }?datelark_view_shots=list&datelark_month_shots=${ site.month }`
		);
		await saveAround(
			page,
			'view-list',
			page.locator( '.datelark-month' )
		);
	},
	'view-day': async ( page, site ) => {
		await page.goto(
			`${ site.calendar }?datelark_view_shots=day&datelark_day_shots=${ site.month }-14`
		);
		await saveAround( page, 'view-day', page.locator( '.datelark-month' ) );
	},
	'view-summary': async ( page, site ) => {
		await page.goto(
			`${ site.calendar }?datelark_view_shots=summary&datelark_month_shots=${ site.month }`
		);
		await saveAround(
			page,
			'view-summary',
			page.locator( '.datelark-month' )
		);
	},
	'subscribe-menu': async ( page, site ) => {
		await page.goto(
			`${ site.calendar }?datelark_view_shots=day&datelark_day_shots=${ site.month }-16`
		);
		const menu = page.locator( '.datelark-subscribe' );
		await menu.locator( 'summary' ).click();
		await menu.locator( 'summary' ).blur();
		// The guide's example address instead of the test site's.
		await menu.locator( 'input' ).evaluate( ( input ) => {
			input.value = input.value.replace(
				/^https?:\/\/[^/]+/,
				'https://yoursite.com'
			);
		} );
		await saveAround( page, 'subscribe-menu', menu, menu, { pad: 12 } );
	},
	'events-archive': async ( page, site ) => {
		await page.goto( site.archive );
		await saveAround(
			page,
			'events-archive',
			page.locator( 'h1' ).first(),
			page.locator( 'main' )
		);
	},
	'upcoming-compact': async ( page, site ) => {
		await page.goto( site.compact );
		await saveAround(
			page,
			'upcoming-compact',
			page.locator( 'h1' ).first(),
			page.locator( '.entry-content' )
		);
	},
	'upcoming-summary': async ( page, site ) => {
		await page.goto( site.summary );
		await saveAround(
			page,
			'upcoming-summary',
			page.locator( 'h1' ).first(),
			page.locator( '.entry-content' )
		);
	},
	'upcoming-day-numbers': async ( page, site ) => {
		await page.goto( site.dayNumbers );
		await saveAround(
			page,
			'upcoming-day-numbers',
			page.locator( 'h1' ).first(),
			page.locator( '.entry-content' )
		);
	},
	'featured-list': async ( page, site ) => {
		await page.goto( site.featured );
		await saveAround(
			page,
			'featured-list',
			page.locator( 'h1' ).first(),
			page.locator( '.entry-content' )
		);
	},
	'event-navigation': async ( page, site ) => {
		await page.goto( site.fairUrl );
		await saveAround(
			page,
			'event-navigation',
			page.locator( '.datelark-nav' ).first(),
			undefined,
			{ pad: 12 }
		);
	},
	'event-cancelled': async ( page, site ) => {
		await page.goto( site.cancelledUrl );
		await saveAround(
			page,
			'event-cancelled',
			page.locator( 'h1' ).first(),
			page.locator( '.datelark-details' ).first()
		);
	},
	'event-online': async ( page, site ) => {
		await page.goto( site.onlineUrl );
		await saveAround(
			page,
			'event-online',
			page.locator( 'h1' ).first(),
			page.locator( '.datelark-details' ).first()
		);
	},
	'event-repeating': async ( page, site ) => {
		await page.goto( site.seriesUrl );
		await saveAround(
			page,
			'event-repeating',
			page.locator( 'h1' ).first(),
			page.locator( '.datelark-details' ).first()
		);
	},
	'event-featured': async ( page, site ) => {
		await page.goto( site.fairUrl );
		await saveAround(
			page,
			'event-featured',
			page.locator( 'h1' ).first(),
			page.locator( '.datelark-details' ).first()
		);
	},
	'event-summary-pattern': async ( page, site ) => {
		await page.goto( site.summaryUrl );
		const summary = page
			.locator( '.entry-content > .wp-block-group' )
			.first();
		await saveAround( page, 'event-summary-pattern', summary, summary, {
			pad: 12,
		} );
	},
};

const admin = {
	'plugins-row': async ( page ) => {
		await page.goto( `${ BASE }/wp-admin/plugins.php` );
		await save( page, 'plugins-row', {
			clip: { x: 0, y: 0, width: WIDTH, height: 420 },
		} );
	},
	'events-list': async ( page ) => {
		await page.goto(
			`${ BASE }/wp-admin/edit.php?post_type=datelark_event&datelark_when=upcoming`
		);
		await hideColumns( page );
		await save( page, 'events-list' );
	},
	'duplicate-event': async ( page, site ) => {
		await page.goto(
			`${ BASE }/wp-admin/edit.php?post_type=datelark_event`
		);
		await hideColumns( page );
		const row = page.locator( `#post-${ site.fair }` );
		await row.scrollIntoViewIfNeeded();
		await row.hover();
		const box = await row.boundingBox();
		await save( page, 'duplicate-event', {
			clip: {
				x: 0,
				y: Math.max( 0, box.y - 140 ),
				width: WIDTH,
				height: box.height + 280,
			},
		} );
	},
	'category-color': async ( page, site ) => {
		await page.goto(
			`${ BASE }/wp-admin/term.php?taxonomy=datelark_event_cat&post_type=datelark_event&tag_ID=${ site.category }`
		);
		await save( page, 'category-color' );
	},
	'event-editor': async ( page, site ) => {
		await openEditor( page, site.fair, EVENT_PANEL );
		await scrollPanel(
			page,
			page.getByRole( 'button', { name: 'Event details' } )
		);
		await save( page, 'event-editor' );
	},
	'panel-when': async ( page, site ) => {
		await openEditor( page, site.fair, EVENT_PANEL );
		await scrollPanel(
			page,
			page.getByRole( 'button', { name: 'Event details' } )
		);
		await savePanel( page, 'panel-when' );
	},
	'panel-date-picker': async ( page, site ) => {
		await openEditor( page, site.fair, EVENT_PANEL );
		await scrollPanel(
			page,
			page.getByRole( 'button', { name: 'Event details' } )
		);
		await page
			.locator(
				'.datelark-event-details__fields .datelark-date-field button'
			)
			.first()
			.click();
		await page.locator( '.components-datetime' ).waitFor();
		await savePanel( page, 'panel-date-picker' );
	},
	'panel-time-zone': async ( page, site ) => {
		await openEditor( page, site.online, EVENT_PANEL );
		await scrollPanel( page, part( page, 'When' ) );
		const field = page.getByRole( 'combobox', { name: 'Time zone' } );
		await field.click();
		await page.keyboard.press( 'ControlOrMeta+A' );
		await page.keyboard.type( 'york' );
		await page.getByRole( 'option' ).first().waitFor();
		await savePanel( page, 'panel-time-zone' );
	},
	'panel-next-dates': async ( page, site ) => {
		await openEditor( page, site.series, EVENT_PANEL );
		await scrollPanel(
			page,
			page.getByText( 'Next dates', { exact: true } ).first()
		);
		await savePanel( page, 'panel-next-dates' );
	},
	'panel-skipped-extra': async ( page, site ) => {
		await openEditor( page, site.series, EVENT_PANEL );
		await scrollPanel(
			page,
			page.getByText( 'Skipped dates', { exact: true } )
		);
		await savePanel( page, 'panel-skipped-extra' );
	},
	'panel-one-date': async ( page, site ) => {
		await openEditor( page, site.edit, EVENT_PANEL );
		await scrollPanel( page, part( page, 'When' ) );
		await savePanel( page, 'panel-one-date' );
	},
	'panel-venue': async ( page, site ) => {
		await openEditor( page, site.fair, EVENT_PANEL );
		await scrollPanel( page, part( page, 'Where and who' ) );
		await page.getByRole( 'combobox', { name: 'Venue' } ).click();
		await page.keyboard.press( 'ControlOrMeta+A' );
		await page.keyboard.type( 'River' );
		await page
			.getByRole( 'option', { name: 'Add venue: River' } )
			.waitFor();
		await savePanel( page, 'panel-venue' );
	},
	'panel-organizers': async ( page, site ) => {
		await openEditor( page, site.fair, EVENT_PANEL );
		await scrollPanel( page, part( page, 'Where and who' ) );
		await savePanel( page, 'panel-organizers' );
	},
	'panel-status': async ( page, site ) => {
		await openEditor( page, site.fair, EVENT_PANEL );
		await scrollPanel( page, part( page, 'Status, tickets and links' ) );
		await savePanel( page, 'panel-status' );
	},
	'venue-details': async ( page, site ) => {
		await openEditor( page, site.venue, CONTACT_PANEL );
		await scrollPanel(
			page,
			page.getByRole( 'button', { name: 'Venue details' } )
		);
		await savePanel( page, 'venue-details' );
	},
	'venue-map-position': async ( page, site ) => {
		await openEditor( page, site.venue, CONTACT_PANEL );
		await scrollPanel( page, page.getByLabel( 'Map position' ).first() );
		await savePanel( page, 'venue-map-position' );
	},
	'organizer-details': async ( page, site ) => {
		await openEditor( page, site.organizer, CONTACT_PANEL );
		await scrollPanel(
			page,
			page.getByRole( 'button', { name: 'Organizer details' } )
		);
		await savePanel( page, 'organizer-details' );
	},
	'calendar-settings': async ( page, site ) => {
		await openBlock( page, site.calendarPage, 'datelark/month-calendar' );
		await save( page, 'calendar-settings' );
	},
	'upcoming-settings': async ( page, site ) => {
		await openBlock( page, site.upcomingPage, 'datelark/upcoming-list' );
		await save( page, 'upcoming-settings' );
	},
	patterns: async ( page, site ) => {
		await openEditor( page, site.upcomingPage );
		await page.getByRole( 'button', { name: 'Block Inserter' } ).click();
		await page.getByRole( 'tab', { name: 'Patterns' } ).click();
		await page.getByRole( 'tab', { name: 'Events', exact: true } ).click();
		// The preview is a thin strip until the blocks in it have loaded.
		await page.waitForFunction(
			() =>
				document.querySelector(
					'.block-editor-block-patterns-list__item'
				)?.offsetHeight > 80
		);
		await page.waitForTimeout( 1500 );
		await save( page, 'patterns' );
	},
};

// These follow one import, in this order, after all the others: once old
// events are found, Datelark's other screens show a notice.
const importer = {
	'import-found': async ( page ) => {
		seed( 'import' );
		await page.goto( IMPORT );
		await page.getByRole( 'button', { name: 'Start a dry run' } ).waitFor();
		await save( page, 'import-found' );
	},
	'import-dry-run': async ( page ) => {
		await page.getByRole( 'button', { name: 'Start a dry run' } ).click();
		await page
			.getByText( 'Dry run done. Nothing was written.' )
			.first()
			.waitFor();
		const heading = page.getByRole( 'heading', { name: '2. Dry run' } );
		await saveAround(
			page,
			'import-dry-run',
			heading,
			page.getByRole( 'button', { name: 'Import now' } )
		);
	},
	'import-report': async ( page ) => {
		await page.getByRole( 'button', { name: 'Import now' } ).click();
		await page.getByText( 'Import done.' ).first().waitFor();
		await page
			.locator( 'button:enabled', { hasText: 'Keep the import' } )
			.waitFor();
		const heading = page.getByRole( 'heading', { name: '3. Report' } );
		await saveAround(
			page,
			'import-report',
			heading,
			page.getByRole( 'button', { name: 'Keep the import' } ),
			{ max: 1100 }
		);
	},
	'import-undone': async ( page ) => {
		await page.getByRole( 'button', { name: 'Undo import' } ).click();
		const heading = page.getByRole( 'heading', { name: 'Import undone' } );
		await heading.waitFor();
		await saveAround(
			page,
			'import-undone',
			heading,
			page.getByText( /copied items? (was|were) removed/ ).last()
		);
	},
};

const names = [ visitor, admin, importer ].flatMap( Object.keys );
const unknown = only.filter( ( name ) => ! names.includes( name ) );
if ( unknown.length ) {
	console.error(
		`No such picture: ${ unknown.join( ', ' ) }. Choose from: ${ names.join( ', ' ) }`
	);
	process.exit( 1 );
}
// The import pictures need the steps before them.
const wantsImport = only.some( ( name ) => name.startsWith( 'import-' ) );
const wanted = ( name ) =>
	! only.length ||
	only.includes( name ) ||
	( wantsImport && name.startsWith( 'import-' ) );

mkdirSync( OUT, { recursive: true } );
const failed = [];
const site = seed();
const browser = await chromium.launch();
try {
	const options = {
		viewport: { width: WIDTH, height: 800 },
		deviceScaleFactor: 1,
		locale: 'en-US',
		reducedMotion: 'reduce',
	};
	const run = async ( page, shots ) => {
		page.setDefaultTimeout( 60000 );
		for ( const [ name, take ] of Object.entries( shots ) ) {
			if ( ! wanted( name ) ) {
				continue;
			}
			try {
				await take( page, site );
				console.log( `✓ ${ name }` );
			} catch ( error ) {
				failed.push( name );
				console.error(
					`✗ ${ name }: ${ error.message.split( '\n' ).slice( 0, 4 ).join( ' ' ) }`
				);
			}
		}
	};
	const signIn = async () => {
		const page = await ( await browser.newContext( options ) ).newPage();
		await page.goto( `${ BASE }/wp-login.php` );
		await page
			.locator( '#user_login' )
			.fill( process.env.WP_USERNAME || 'admin' );
		await page
			.locator( '#user_pass' )
			.fill( process.env.WP_PASSWORD || 'password' );
		await page.locator( '#wp-submit' ).click();
		await page.waitForURL( '**/wp-admin/**' );
		return page;
	};
	const adminPage = await signIn();
	const visitorPage = await ( await browser.newContext( options ) ).newPage();
	await Promise.all( [
		run( visitorPage, visitor ),
		run( adminPage, admin ),
	] );
	await run( adminPage, importer );
} finally {
	await browser.close();
	seed( 'clean' );
}
if ( failed.length ) {
	console.error(
		`${ failed.length } picture(s) failed: ${ failed.join( ', ' ) }`
	);
	process.exit( 1 );
}
