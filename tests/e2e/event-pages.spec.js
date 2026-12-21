/**
 * Browser tests for event pages: a page for each date, wrong dates, the
 * events list in classic themes, and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';

/**
 * A date some weeks ahead, as Y-m-d, on a Tuesday, so the series is upcoming.
 *
 * @param {number} weeks Weeks from the coming Tuesday.
 * @return {string} Day.
 */
function tuesday( weeks ) {
	const day = new Date();
	day.setUTCDate( day.getUTCDate() + ( ( 9 - day.getUTCDay() ) % 7 || 7 ) );
	day.setUTCDate( day.getUTCDate() + weeks * 7 );
	return day.toISOString().slice( 0, 10 );
}

/**
 * The dated page addresses of an event, from the occurrences route, so the
 * tests follow the site's permalink setting.
 *
 * @param {Object} requestUtils Request helpers.
 * @param {number} eventId      Event ID.
 * @return {Promise<Object<string, string>>} Address by day (Y-m-d).
 */
async function dateLinks( requestUtils, eventId ) {
	const rows = await requestUtils.rest( {
		path: '/datelark/v1/occurrences',
		params: { start: tuesday( 0 ), end: tuesday( 5 ), per_page: 100 },
	} );
	return Object.fromEntries(
		rows
			.filter( ( row ) => row.event_id === eventId )
			.map( ( row ) => [ row.start_local.slice( 0, 10 ), row.link ] )
	);
}

test.describe( 'Event pages', () => {
	const ids = [];
	const pages = [];
	let series;
	let theme;
	let links;

	test.beforeAll( async ( { requestUtils } ) => {
		const [ active ] = await requestUtils.rest( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );
		theme = active.stylesheet;
		const first = tuesday( 1 );
		series = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Pages Yoga',
				slug: 'pages-yoga',
				status: 'publish',
				content: 'Bring a mat.',
				meta: {
					_datelark_start: `${ first } 19:00:00`,
					_datelark_end: `${ first } 20:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_rrule: 'FREQ=WEEKLY;BYDAY=TU;COUNT=3',
				},
			},
		} );
		ids.push( series.id );
		links = await dateLinks( requestUtils, series.id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( theme );
		for ( const id of pages ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `/wp/v2/pages/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
		for ( const id of ids ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `${ EVENTS }/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
	} );

	test( 'every date of a series opens its own page', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		for ( const weeks of [ 1, 2, 3 ] ) {
			const day = tuesday( weeks );
			const response = await page.goto( links[ day ] );
			expect( response.status() ).toBe( 200 );
			await expect(
				page.getByRole( 'heading', { level: 1, name: 'Pages Yoga' } )
			).toBeVisible();
			await expect(
				page.locator(
					`.datelark-details time[datetime="${ day }T19:00"]`
				)
			).toBeVisible();
			await expect(
				page.locator( 'link[rel="canonical"]' )
			).toHaveAttribute( 'href', links[ day ] );
		}
	} );

	test( 'a date page offers four add to calendar links', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const day = tuesday( 2 );
		await page.goto( links[ day ] );
		const calendar = page.locator( '.datelark-details__calendar' );
		await expect( calendar.getByRole( 'link' ) ).toHaveCount( 4 );
		await expect(
			calendar.getByRole( 'link', { name: /^Google Calendar/ } )
		).toHaveAttribute( 'href', /^https:\/\/calendar\.google\.com\// );
		await expect(
			calendar.getByRole( 'link', { name: /^Outlook \(Microsoft 365\)/ } )
		).toHaveAttribute(
			'href',
			new RegExp(
				`^https://outlook\\.office\\.com/calendar/0/deeplink/compose\\?.*startdt=${ day }T19%3A00%3A00Z`
			)
		);
		await expect(
			calendar.getByRole( 'link', { name: /^Outlook\.com/ } )
		).toHaveAttribute(
			'href',
			/^https:\/\/outlook\.live\.com\/calendar\/0\/deeplink\/compose\?/
		);
		await expect(
			calendar.getByRole( 'link', { name: 'Download .ics' } )
		).toHaveAttribute( 'href', /datelark_ics=1/ );
	} );

	test( 'a wrong date returns the theme 404 page', async ( { page } ) => {
		// The Wednesday after the first date: not a date of the series.
		const next = new Date( `${ tuesday( 1 ) }T00:00:00Z` );
		next.setUTCDate( next.getUTCDate() + 1 );
		const wrongDay = next.toISOString().slice( 0, 10 );
		const response = await page.goto(
			links[ tuesday( 1 ) ].replace( tuesday( 1 ), wrongDay )
		);
		expect( response.status() ).toBe( 404 );
		expect( page.url() ).toContain( wrongDay );
	} );

	test( 'the upcoming list links to the date page', async ( {
		page,
		requestUtils,
	} ) => {
		const listPage = await requestUtils.createPage( {
			title: 'Coming up',
			status: 'publish',
			content: '<!-- wp:datelark/upcoming-list {"count":10} /-->',
		} );
		pages.push( listPage.id );
		await page.goto( listPage.link );
		const day = tuesday( 2 );
		await page.locator( `a[href="${ links[ day ] }"]` ).first().click();
		await expect( page ).toHaveURL( links[ day ] );
		await expect(
			page.locator( `.datelark-details time[datetime="${ day }T19:00"]` )
		).toBeVisible();
	} );

	for ( const classic of [ 'astra', 'kadence' ] ) {
		test( `the events list works in ${ classic }`, async ( {
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( classic );
			await page.goto( '/?post_type=datelark_event' );
			await expect(
				page.getByRole( 'link', { name: 'Pages Yoga' } ).first()
			).toBeVisible();
			await expect(
				page
					.locator( `time[datetime="${ tuesday( 1 ) }T19:00"]` )
					.first()
			).toBeVisible();
			await expect(
				page.getByRole( 'link', { name: 'Past events' } )
			).toBeVisible();
			await expect( page.locator( 'body' ) ).not.toContainText(
				/(Warning|Notice|Deprecated|Fatal error):/
			);

			await page.goto( links[ tuesday( 2 ) ] );
			await expect(
				page.locator( '.datelark-details__list' )
			).toHaveCount( 1 );
		} );
	}

	test( 'a date page has no accessibility errors', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await page.goto( links[ tuesday( 2 ) ] );
		const results = await new AxeBuilder( { page } )
			.include( '.wp-block-datelark-event-details' )
			.analyze();
		expect( results.violations ).toEqual( [] );
	} );
} );
