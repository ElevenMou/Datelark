/**
 * Takes the five screenshots listed under "== Screenshots ==" in readme.txt
 * and saves them as .wordpress-org/screenshot-1.png to screenshot-5.png.
 *
 * Run with `npm run screenshots` (tests site on port 8889). It seeds sample
 * content with tests/fixtures/screenshot-seed.php, takes the pictures at
 * 1280 px wide (the phone one at 390 px), then removes the content again.
 */
const { execFileSync } = require( 'node:child_process' );
const path = require( 'node:path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const ROOT = path.join( __dirname, '..', '..' );
const OUT = path.join( ROOT, '.wordpress-org' );
const DESKTOP = { width: 1280, height: 800 };

/**
 * Runs the seed script on the tests site and returns the JSON it prints.
 *
 * @param {string} arg Month (Y-m), `clean`, or empty for next month.
 * @return {Object|null} Seed details.
 */
function seed( arg = '' ) {
	const out = execFileSync(
		'npx',
		[
			'wp-env',
			'--config=.wp-env.test.json',
			'run',
			'cli',
			'wp',
			'eval-file',
			'wp-content/plugins/datelark/tests/fixtures/screenshot-seed.php',
			...( arg ? [ arg ] : [] ),
		],
		{ cwd: ROOT, encoding: 'utf8', shell: process.platform === 'win32' }
	);
	const line = out
		.split( /\r?\n/ )
		.find( ( text ) => text.trim().startsWith( '{' ) );
	return line ? JSON.parse( line ) : null;
}

/**
 * A logged-out page, so the front end shows no admin bar.
 *
 * @param {import('@playwright/test').Browser} browser  Browser.
 * @param {Object}                             viewport Size.
 */
async function visitorPage( browser, viewport ) {
	const context = await browser.newContext( {
		viewport,
		deviceScaleFactor: 1,
		storageState: { cookies: [], origins: [] },
	} );
	return context.newPage();
}

test.describe( 'Store screenshots', () => {
	let site;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'datelark' );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( {
			timezone_string: 'Europe/London',
			date_format: 'F j, Y',
			time_format: 'g:i a',
			start_of_week: 1,
			language: '',
		} );
		site = seed();
		expect( site ).not.toBeNull();
	} );

	test.afterAll( () => {
		seed( 'clean' );
	} );

	test( '1: month calendar', async ( { browser } ) => {
		const page = await visitorPage( browser, {
			width: 1280,
			height: 1040,
		} );
		await page.goto(
			`${ site.calendar }?datelark_month_shots=${ site.month }`
		);
		const calendar = page.locator( '.datelark-month' );
		await calendar.scrollIntoViewIfNeeded();
		await page.evaluate( () =>
			window.scrollTo(
				0,
				document
					.querySelector( '.datelark-month' )
					.getBoundingClientRect().top +
					window.scrollY -
					24
			)
		);
		await page.screenshot( {
			path: path.join( OUT, 'screenshot-1.png' ),
		} );
		await page.context().close();
	} );

	test( '2: upcoming events list', async ( { browser } ) => {
		const page = await visitorPage( browser, {
			width: 1280,
			height: 1080,
		} );
		await page.goto( site.upcoming );
		// Open the subscribe links under the list.
		await page
			.locator( 'summary', { hasText: 'Subscribe to calendar' } )
			.click();
		await page.locator( 'summary' ).first().blur();
		await page.locator( 'h1' ).first().scrollIntoViewIfNeeded();
		await page.evaluate( () =>
			window.scrollTo(
				0,
				document.querySelector( 'h1' ).getBoundingClientRect().top +
					window.scrollY -
					24
			)
		);
		await page.screenshot( {
			path: path.join( OUT, 'screenshot-2.png' ),
		} );
		await page.context().close();
	} );

	test( '3: event details panel with a weekly repeat', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 1280, height: 900 } );
		await admin.editPost( site.series );
		await page.waitForFunction( () =>
			window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
		);
		await page.evaluate( () => {
			const { dispatch, select } = window.wp.data;
			dispatch( 'core/preferences' ).set( 'core', 'welcomeGuide', false );
			dispatch( 'core/interface' ).enableComplementaryArea(
				'core',
				'edit-post/document'
			);
			const panel = 'datelark-event-details/datelark-event-details';
			if ( ! select( 'core/editor' ).isEditorPanelOpened( panel ) ) {
				dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
			}
		} );
		const fields = page.locator( '.datelark-event-details__fields' );
		await fields.waitFor( { state: 'visible' } );
		// Wait for the next dates and the venue to load, then show the
		// Repeat section from its top.
		const sidebar = page.locator( '.interface-complementary-area' );
		await expect( sidebar.locator( '.components-spinner' ) ).toHaveCount(
			0
		);
		await page
			.getByRole( 'combobox', { name: 'Repeats' } )
			.evaluate( ( select ) =>
				select.scrollIntoView( { block: 'start' } )
			);
		await page.screenshot( {
			path: path.join( OUT, 'screenshot-3.png' ),
		} );
	} );

	test( '4: event page', async ( { browser } ) => {
		const page = await visitorPage( browser, DESKTOP );
		const event = await page.request.get(
			`/?rest_route=/wp/v2/datelark_event/${ site.event }`
		);
		const { link } = await event.json();
		await page.goto( link );
		await page.locator( 'h1' ).first().scrollIntoViewIfNeeded();
		await page.evaluate( () =>
			window.scrollTo(
				0,
				document.querySelector( 'h1' ).getBoundingClientRect().top +
					window.scrollY -
					24
			)
		);
		await page.screenshot( {
			path: path.join( OUT, 'screenshot-4.png' ),
		} );
		await page.context().close();
	} );

	test( '5: month calendar as a list on a phone', async ( { browser } ) => {
		const page = await visitorPage( browser, {
			width: 390,
			height: 844,
		} );
		await page.goto(
			`${ site.calendar }?datelark_month_shots=${ site.month }`
		);
		const calendar = page.locator( '.datelark-month' );
		await calendar.scrollIntoViewIfNeeded();
		await page.evaluate( () =>
			window.scrollTo(
				0,
				document
					.querySelector( '.datelark-month' )
					.getBoundingClientRect().top +
					window.scrollY -
					16
			)
		);
		await page.screenshot( {
			path: path.join( OUT, 'screenshot-5.png' ),
		} );
		await page.context().close();
	} );
} );
