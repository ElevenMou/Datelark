/**
 * Browser tests for Part 8: the subscribe links under the calendar and the
 * list, the copy button, the feed itself and the event data on event pages.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';

/**
 * A day some days from today, as Y-m-d.
 *
 * @param {number} days Days from today.
 * @return {string} Day.
 */
function daysAhead( days ) {
	const day = new Date();
	day.setUTCDate( day.getUTCDate() + days );
	return day.toISOString().slice( 0, 10 );
}

test.describe( 'Subscribe and event data', () => {
	let eventId = 0;
	let eventUrl = '';
	let pageId = 0;
	let pageUrl = '';
	let feedUrl = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( { timezone_string: 'UTC' } );
		const day = daysAhead( 5 );
		const event = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Feed test concert',
				status: 'publish',
				meta: {
					_datelark_start: `${ day } 19:00:00`,
					_datelark_end: `${ day } 21:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_cost: '€12',
				},
			},
		} );
		eventId = event.id;
		eventUrl = event.link;

		const created = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Subscribe test',
				status: 'publish',
				content:
					'<!-- wp:datelark/month-calendar {"calendarId":"sub"} /--><!-- wp:datelark/upcoming-list {"listId":"sub","showSubscribe":false} /-->',
			},
		} );
		pageId = created.id;
		pageUrl = created.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const [ path, id ] of [
			[ EVENTS, eventId ],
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

	test( 'subscribe links open, copy the address and pass axe', async ( {
		page,
		context,
	} ) => {
		await context.grantPermissions( [
			'clipboard-read',
			'clipboard-write',
		] );
		await page.goto( pageUrl );
		const subscribe = page.locator( '.datelark-subscribe' );
		await expect( subscribe ).toHaveCount( 1 );

		await subscribe.getByText( 'Subscribe to calendar' ).click();
		const apple = subscribe.getByRole( 'link', { name: 'Apple Calendar' } );
		// /events/feed/datelark-ics/, or ?feed=datelark-ics with plain permalinks.
		await expect( apple ).toHaveAttribute(
			'href',
			/^webcal:\/\/.+datelark-ics/
		);
		feedUrl = await subscribe.locator( 'input' ).inputValue();
		await expect(
			subscribe.getByRole( 'link', { name: 'Google Calendar' } )
		).toHaveAttribute( 'href', /calendar\.google\.com\/calendar\/r\?cid=/ );
		await expect(
			subscribe.getByRole( 'link', { name: 'Outlook (Microsoft 365)' } )
		).toHaveAttribute(
			'href',
			/^https:\/\/outlook\.office\.com\/calendar\/0\/addfromweb\?url=/
		);

		await subscribe
			.getByRole( 'button', { name: 'Copy feed address' } )
			.click();
		await expect( subscribe.getByRole( 'status' ) ).toHaveText(
			'Feed address copied.'
		);

		const results = await new AxeBuilder( { page } )
			.include( '.datelark-subscribe' )
			.analyze();
		expect( results.violations.map( ( v ) => v.id ) ).toEqual( [] );
	} );

	test( 'the feed lists the event as a calendar file', async ( {
		request,
	} ) => {
		expect( feedUrl ).toContain( 'datelark-ics' );
		const response = await request.get( feedUrl );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain(
			'text/calendar'
		);
		const body = await response.text();
		expect( body ).toContain( 'BEGIN:VCALENDAR' );
		expect( body ).toContain( 'SUMMARY:Feed test concert' );
		expect( body ).toContain( 'REFRESH-INTERVAL;VALUE=DURATION:PT6H' );
	} );

	test( 'the event page describes the event for search engines', async ( {
		page,
	} ) => {
		await page.goto( eventUrl );
		const json = await page
			.locator( 'script.datelark-schema' )
			.textContent();
		const data = JSON.parse( json );
		expect( data[ '@type' ] ).toBe( 'Event' );
		expect( data.name ).toBe( 'Feed test concert' );
		expect( data.startDate ).toMatch( /T19:00:00\+00:00$/ );
		expect( data.offers.priceCurrency ).toBe( 'EUR' );
	} );
} );
