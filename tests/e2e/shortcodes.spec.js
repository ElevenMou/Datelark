/**
 * Browser tests for [datelark_calendar] and [datelark_events]: several on one
 * page beside a block, changing month, searching and paging in place, no
 * JavaScript, and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const PAGES = '/wp/v2/pages';

// In-place changes wait for the server's page; the local Docker site can
// take a few seconds under load.
const SERVER = { timeout: 15000 };

/**
 * A month some months from now, as Y-m.
 *
 * @param {number} months Months from this month.
 * @return {string} Y-m.
 */
function monthAhead( months ) {
	const day = new Date();
	day.setUTCDate( 1 );
	day.setUTCMonth( day.getUTCMonth() + months );
	return day.toISOString().slice( 0, 7 );
}

/**
 * A month's heading, such as "March 2027".
 *
 * @param {string} month Y-m.
 * @return {string} Heading.
 */
const heading = ( month ) =>
	new Date( `${ month }-01T00:00:00Z` ).toLocaleDateString( 'en-US', {
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	} );

test.describe( 'Shortcodes', () => {
	const next = monthAhead( 1 );
	const later = monthAhead( 2 );
	const trash = [];
	// Events a stopped run left behind must not count here.
	const word = 'vex' + Math.random().toString( 36 ).slice( 2, 10 );
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( {
			timezone_string: 'UTC',
			start_of_week: 1,
		} );
		const make = async ( path, data ) => {
			const post = await requestUtils.rest( {
				method: 'POST',
				path,
				data: { status: 'publish', ...data },
			} );
			trash.push( `${ path }/${ post.id }` );
			return post;
		};
		for ( const [ title, day ] of [
			[ `${ word } alpha`, `${ next }-10` ],
			[ `${ word } beta`, `${ next }-11` ],
			[ `${ word } gamma`, `${ next }-12` ],
			[ `${ word } delta`, `${ later }-15` ],
		] ) {
			await make( EVENTS, {
				title,
				meta: {
					_datelark_start: `${ day } 19:00:00`,
					_datelark_end: `${ day } 21:00:00`,
					_datelark_timezone: 'UTC',
				},
			} );
		}
		// Two calendars and a list by shortcode, then a block.
		const page = await make( PAGES, {
			title: 'Shortcodes',
			content: [
				`<!-- wp:shortcode -->[datelark_calendar date="${ next }" subscribe="no"]<!-- /wp:shortcode -->`,
				`<!-- wp:shortcode -->[datelark_calendar date="${ next }" views="list" view="list" search="no" subscribe="no"]<!-- /wp:shortcode -->`,
				`<!-- wp:shortcode -->[datelark_events number="2" keyword="${ word }" subscribe="no"]<!-- /wp:shortcode -->`,
				'<!-- wp:datelark/month-calendar {"calendarId":"blk","showSubscribe":false} /-->',
			].join( '\n' ),
		} );
		url = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const path of trash ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path,
				params: { force: true },
			} );
		}
	} );

	test( 'a month change moves one calendar only', async ( { page } ) => {
		await page.goto( url );
		const titles = page.locator( '.datelark-month__title' );
		const block = heading( monthAhead( 0 ) );
		await expect( titles ).toHaveText( [
			heading( next ),
			heading( next ),
			block,
		] );
		await page.evaluate( () => ( window.datelarkMark = true ) );

		const first = page.locator( '.datelark-month' ).first();
		await first.getByRole( 'link', { name: /^Next month/ } ).click();
		await expect( titles ).toHaveText(
			[ heading( later ), heading( next ), block ],
			SERVER
		);
		await expect( first ).toContainText( `${ word } delta` );

		// The other shortcode keeps its own view, and its events.
		const second = page.locator( '.datelark-month' ).nth( 1 );
		await expect( second ).toContainText( `${ word } alpha` );
		await second.getByRole( 'link', { name: /^Next month/ } ).click();
		await expect( titles ).toHaveText(
			[ heading( later ), heading( later ), block ],
			SERVER
		);
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );

		// The address holds both, so a reload shows the same page.
		await page.reload();
		await expect( titles ).toHaveText( [
			heading( later ),
			heading( later ),
			block,
		] );
	} );

	test( 'search and pages work in place', async ( { page } ) => {
		await page.goto( url );
		const list = page.locator( '.datelark-list' );
		await expect( list ).toContainText( `${ word } alpha` );
		await expect( list ).not.toContainText( `${ word } gamma` );
		await list.getByRole( 'link', { name: 'Later events' } ).click();
		await expect( list ).toContainText( `${ word } gamma`, SERVER );
		await expect( list ).not.toContainText( `${ word } alpha` );

		await page.evaluate( () => ( window.datelarkMark = true ) );
		const field = list.getByLabel( 'Search events' );
		await field.fill( `${ word } beta` );
		await field.press( 'Enter' );
		await expect( list.getByRole( 'status' ) ).toHaveText(
			`1 upcoming event matches “${ word } beta”.`,
			SERVER
		);
		await expect( list ).toContainText( `${ word } beta` );
		// The calendar with a search box follows; the one without does not.
		const calendars = page.locator( '.datelark-month' );
		await expect( calendars.first().getByRole( 'status' ) ).toContainText(
			`1 event matches “${ word } beta”.`
		);
		await expect( calendars.nth( 1 ) ).toContainText( `${ word } alpha` );
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );
	} );

	test( 'has no accessibility problems', async ( { page } ) => {
		await page.goto( url );
		const results = await new AxeBuilder( { page } )
			.include( '.entry-content' )
			.analyze();
		expect( results.violations ).toEqual( [] );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'links and the search form load the page', async ( { page } ) => {
			await page.goto( url );
			const first = page.locator( '.datelark-month' ).first();
			await first.getByRole( 'link', { name: /^Next month/ } ).click();
			const titles = page.locator( '.datelark-month__title' );
			await expect( titles.first() ).toHaveText( heading( later ) );
			await expect( titles.nth( 1 ) ).toHaveText( heading( next ) );

			await first.getByLabel( 'Search events' ).fill( `${ word } delta` );
			await first.getByRole( 'button', { name: 'Search' } ).click();
			await expect( page ).toHaveURL( /datelark_search=vex/ );
			await expect( titles.first() ).toHaveText( heading( later ) );
			await expect( first ).toContainText( `${ word } delta` );
			await expect( page.locator( '.datelark-list' ) ).toContainText(
				`1 upcoming event matches “${ word } delta”.`
			);
		} );
	} );
} );
