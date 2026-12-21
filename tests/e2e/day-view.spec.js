/**
 * Browser tests for the Event Calendar block's day view: switching to it in
 * place, previous and next day, keyboard focus, the grid's day links, the
 * empty-day link and addresses that work without JavaScript.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';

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

test.describe( 'Day view', () => {
	const ids = [];
	let pageId = 0;
	let pageUrl = '';
	const next = monthAhead( 1 );

	/**
	 * The calendar page with extra query arguments.
	 *
	 * @param {string} args Query string without "?".
	 * @return {string} Address.
	 */
	const at = ( args ) =>
		`${ pageUrl }${ pageUrl.includes( '?' ) ? '&' : '?' }${ args }`;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( {
			timezone_string: 'UTC',
			start_of_week: 1,
		} );
		const make = async ( title, start, end, meta = {} ) => {
			const event = await requestUtils.rest( {
				method: 'POST',
				path: EVENTS,
				data: {
					title,
					status: 'publish',
					meta: {
						_datelark_start: start,
						_datelark_end: end,
						_datelark_timezone: 'UTC',
						...meta,
					},
				},
			} );
			ids.push( event.id );
		};
		await make(
			'Day evening talk',
			`${ next }-10 19:00:00`,
			`${ next }-10 20:00:00`
		);
		await make(
			'Day morning run',
			`${ next }-10 08:00:00`,
			`${ next }-10 09:00:00`
		);
		await make(
			'Day street fair',
			`${ next }-10 00:00:00`,
			`${ next }-10 23:59:59`,
			{ _datelark_all_day: true }
		);
		await make(
			'Day retreat',
			`${ next }-11 18:00:00`,
			`${ next }-13 12:00:00`
		);
		await make(
			'Day late show',
			`${ next }-20 21:00:00`,
			`${ next }-20 22:00:00`
		);

		const calendar = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Day view test',
				status: 'publish',
				content:
					'<!-- wp:datelark/month-calendar {"calendarId":"dv"} /-->',
			},
		} );
		pageId = calendar.id;
		pageUrl = calendar.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const [ path, id ] of [
			...ids.map( ( eventId ) => [ EVENTS, eventId ] ),
			[ '/wp/v2/pages', pageId ],
		] ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `${ path }/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
	} );

	test( 'a grid day opens the day view in place', async ( { page } ) => {
		await page.goto( at( `datelark_month_dv=${ next }` ) );
		await page.evaluate( () => ( window.datelarkMark = true ) );
		const calendar = page.locator( '.datelark-month' );

		// Other tests may leave events on the site: find the day by its address.
		const dayLink = calendar.locator(
			`a.datelark-month__date[href*="datelark_day_dv=${ next }-10"]`
		);
		await expect( dayLink ).toHaveAttribute(
			'aria-label',
			/, \d+ events$/
		);
		await dayLink.click();
		await expect( page ).toHaveURL(
			new RegExp( `datelark_view_dv=day.*datelark_day_dv=${ next }-10` ),
			SERVER
		);
		await expect( calendar ).toHaveClass( /is-view-day/ );
		// All-day first, then by start time.
		const names = (
			await calendar.locator( '.datelark-day__name' ).allTextContents()
		).filter( ( name ) => name.startsWith( 'Day ' ) );
		expect( names ).toEqual( [
			'Day street fair',
			'Day morning run',
			'Day evening talk',
		] );
		await expect( calendar.getByRole( 'status' ) ).toHaveText(
			/^Now showing /
		);
		// The link pressed is gone: focus moves to the heading.
		await expect(
			calendar.locator( '.datelark-month__title' )
		).toBeFocused();
		await expect(
			calendar.getByRole( 'link', { name: 'Day', exact: true } )
		).toHaveAttribute( 'aria-current', 'page' );
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );

		const axe = await new AxeBuilder( { page } )
			.include( '.datelark-month' )
			.analyze();
		expect( axe.violations ).toEqual( [] );
	} );

	test( 'previous and next day keep focus on the button', async ( {
		page,
	} ) => {
		await page.goto(
			at( `datelark_view_dv=day&datelark_day_dv=${ next }-10` )
		);
		const calendar = page.locator( '.datelark-month' );
		const nextButton = calendar.locator( '.datelark-month__nav.is-next' );
		await nextButton.focus();
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL(
			new RegExp( `datelark_day_dv=${ next }-11` ),
			SERVER
		);
		await expect( nextButton ).toBeFocused();
		await expect( calendar ).toContainText( 'Day retreat' );

		// The multi-day event is on its middle day too, with its end.
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL(
			new RegExp( `datelark_day_dv=${ next }-12` ),
			SERVER
		);
		await expect( calendar.locator( '.datelark-day__when' ) ).toHaveText(
			/^until /
		);

		const prevButton = calendar.locator( '.datelark-month__nav.is-prev' );
		await prevButton.focus();
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL(
			new RegExp( `datelark_day_dv=${ next }-11` ),
			SERVER
		);
		await expect( prevButton ).toBeFocused();

		// Month goes back to the grid of the day's month.
		await calendar
			.getByRole( 'link', { name: 'Month', exact: true } )
			.click();
		await expect(
			calendar.locator( '.datelark-month__grid' )
		).toBeVisible();
		await expect( page ).toHaveURL(
			new RegExp( `datelark_month_dv=${ next }` ),
			SERVER
		);
	} );

	test( 'an empty day links to the next day with events', async ( {
		page,
	} ) => {
		await page.goto(
			at( `datelark_view_dv=day&datelark_day_dv=${ next }-15` )
		);
		const calendar = page.locator( '.datelark-month' );
		await expect( calendar ).toContainText( 'No events on this day.' );
		// Other tests may leave events on the site: the next day is after the
		// 15th and no later than the 20th, where this test put one.
		const nextLink = calendar.getByRole( 'link', {
			name: /^Next day with events: /,
		} );
		const href = await nextLink.getAttribute( 'href' );
		const day = href.match( /datelark_day_dv=(\d{4}-\d{2}-\d{2})/ )[ 1 ];
		expect( day > `${ next }-15` && day <= `${ next }-20` ).toBe( true );
		await nextLink.click();
		await expect( page ).toHaveURL(
			new RegExp( `datelark_day_dv=${ day }` ),
			SERVER
		);
		await expect( calendar ).not.toContainText( 'No events on this day.' );
		await expect(
			calendar.locator( '.datelark-month__title' )
		).toBeFocused();
	} );

	test( 'day addresses work with JavaScript switched off', async ( {
		browser,
	} ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
		} );
		const page = await context.newPage();
		await page.goto( at( `datelark_month_dv=${ next }` ) );
		await page.getByRole( 'link', { name: 'Day', exact: true } ).click();
		await expect( page ).toHaveURL( /datelark_view_dv=day/, SERVER );
		await expect( page.locator( '.datelark-month' ) ).toHaveClass(
			/is-view-day/
		);
		await page
			.goto( at( `datelark_view_dv=day&datelark_day_dv=${ next }-10` ) )
			.then( () =>
				page.locator( '.datelark-month__nav.is-next' ).click()
			);
		await expect( page ).toHaveURL(
			new RegExp( `datelark_day_dv=${ next }-11` ),
			SERVER
		);
		await expect( page.locator( '.datelark-month' ) ).toContainText(
			'Day retreat'
		);
		await context.close();
	} );
} );
