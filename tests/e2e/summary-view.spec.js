/**
 * Browser tests for the summary view of the Event Calendar block and the
 * summary layout of the Upcoming Events block.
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

test.describe( 'Summary view', () => {
	const ids = [];
	const pages = [];
	let calendarUrl = '';
	let listUrl = '';
	const next = monthAhead( 1 );

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( { timezone_string: 'UTC' } );
		const make = async ( title, start, end ) => {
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
					},
				},
			} );
			ids.push( event.id );
		};
		await make(
			'Summary concert',
			`${ next }-08 19:00:00`,
			`${ next }-08 21:00:00`
		);
		await make(
			'Summary camp',
			`${ next }-09 09:00:00`,
			`${ next }-11 16:00:00`
		);

		for ( const [ title, content ] of [
			[
				'Summary calendar test',
				'<!-- wp:datelark/month-calendar {"calendarId":"sv"} /-->',
			],
			[
				'Summary list test',
				'<!-- wp:datelark/upcoming-list {"listId":"sl","layout":"summary","count":1,"showSubscribe":false} /-->',
			],
		] ) {
			const page = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title, status: 'publish', content },
			} );
			pages.push( page );
		}
		calendarUrl = pages[ 0 ].link;
		listUrl = pages[ 1 ].link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const [ path, id ] of [
			...ids.map( ( eventId ) => [ EVENTS, eventId ] ),
			...pages.map( ( page ) => [ '/wp/v2/pages', page.id ] ),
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

	test( 'the calendar switches to Summary in place', async ( { page } ) => {
		await page.goto(
			`${ calendarUrl }${
				calendarUrl.includes( '?' ) ? '&' : '?'
			}datelark_month_sv=${ next }`
		);
		await page.evaluate( () => ( window.datelarkMark = true ) );
		const calendar = page.locator( '.datelark-month' );
		const summary = calendar.getByRole( 'link', {
			name: 'Summary',
			exact: true,
		} );
		await summary.focus();
		await page.keyboard.press( 'Enter' );
		await expect( page ).toHaveURL( /datelark_view_sv=summary/, SERVER );
		await expect( calendar ).toHaveClass( /is-view-summary/ );
		await expect( summary ).toHaveAttribute( 'aria-current', 'page' );
		await expect( summary ).toBeFocused();
		await expect( calendar.getByRole( 'status' ) ).toHaveText(
			/ as a summary$/
		);
		// The camp runs three days but is listed once, with its dates.
		await expect(
			calendar.locator( '.datelark-summary__name', {
				hasText: 'Summary camp',
			} )
		).toHaveCount( 1 );
		await expect(
			calendar.locator( '.datelark-summary__event', {
				hasText: 'Summary camp',
			} )
		).toContainText( ' to ' );
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );

		const axe = await new AxeBuilder( { page } )
			.include( '.datelark-month' )
			.analyze();
		expect( axe.violations ).toEqual( [] );
	} );

	test( 'the upcoming list summary pages through events', async ( {
		page,
	} ) => {
		await page.goto( listUrl );
		const list = page.locator( '.datelark-list' );
		await expect( list ).toHaveClass( /is-layout-summary/ );
		await expect(
			list.locator( '.datelark-list__day' ).first()
		).toBeVisible();
		// One event a page, and the test makes two: there is always a page 2.
		await expect( list.locator( '.datelark-summary__event' ) ).toHaveCount(
			1
		);
		await list.getByRole( 'link', { name: 'Later events' } ).click();
		await expect( page ).toHaveURL( /datelark_list_sl=2/, SERVER );
		await expect( list.locator( '.datelark-summary__event' ) ).toHaveCount(
			1
		);
		await expect(
			list.getByRole( 'link', { name: 'Sooner events' } )
		).toBeVisible();
	} );
} );
