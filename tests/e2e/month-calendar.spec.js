/**
 * Browser tests for Part 7: the month calendar changes month without a
 * reload, keeps focus on the pressed button, announces the new month, works
 * without JavaScript, and passes axe at desktop and phone widths, in English
 * and Arabic.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';

/**
 * The first day of a month some months from now, as Y-m.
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
 * Runs axe on the calendar and returns its violations.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function axeViolations( page ) {
	const results = await new AxeBuilder( { page } )
		.include( '.datelark-month' )
		.analyze();
	return results.violations.map(
		( violation ) =>
			`${ violation.id }: ${ violation.nodes
				.map( ( node ) => node.target.join( ' ' ) )
				.join( ', ' ) }`
	);
}

test.describe( 'Month calendar', () => {
	const ids = [];
	let pageId = 0;
	let pageUrl = '';
	const next = monthAhead( 1 );
	const later = monthAhead( 2 );

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( {
			timezone_string: 'UTC',
			start_of_week: 1,
		} );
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
			'Spring concert',
			`${ next }-10 19:00:00`,
			`${ next }-10 21:00:00`
		);
		await make(
			'Weekend retreat',
			`${ next }-12 09:00:00`,
			`${ next }-14 16:00:00`
		);
		for ( let i = 0; i < 4; i++ ) {
			await make(
				`Workshop ${ i + 1 }`,
				`${ next }-20 1${ i }:00:00`,
				`${ next }-20 1${ i }:45:00`
			);
		}
		await make(
			'Summer fair',
			`${ later }-05 10:00:00`,
			`${ later }-05 18:00:00`
		);

		const calendar = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Month calendar test',
				status: 'publish',
				content:
					'<!-- wp:datelark/month-calendar {"calendarId":"e2e","maxPerDay":2} /-->',
			},
		} );
		pageId = calendar.id;
		pageUrl = calendar.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils
			.updateSiteSettings( { language: '' } )
			.catch( () => {} );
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

	test( 'next month loads in place, keeps focus and is announced', async ( {
		page,
	} ) => {
		await page.goto( pageUrl );
		const calendar = page.locator( '.datelark-month' );
		const title = calendar.locator( '.datelark-month__title' );
		const firstTitle = await title.textContent();

		// Mark the document: a full reload would lose the mark.
		await page.evaluate( () => ( window.datelarkMark = true ) );

		const nextButton = calendar.locator( '.datelark-month__nav.is-next' );
		await nextButton.focus();
		await page.keyboard.press( 'Enter' );

		await expect( page ).toHaveURL(
			new RegExp( `datelark_month_e2e=${ next }` )
		);
		await expect( title ).not.toHaveText( firstTitle );
		await expect( calendar.getByRole( 'status' ) ).toHaveText(
			/^Now showing /
		);
		await expect( calendar ).toContainText( 'Spring concert' );
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );
		await expect( nextButton ).toBeFocused();

		// The multi-day event is on each of its three days.
		await expect(
			calendar.locator( '.datelark-month__grid .datelark-month__event', {
				hasText: 'Weekend retreat',
			} )
		).toHaveCount( 3 );

		// Back returns to the first month.
		await page.goBack();
		await expect( title ).toHaveText( firstTitle );
	} );

	test( '"+2 more" opens that day in the list', async ( { page } ) => {
		await page.goto(
			`${ pageUrl }${
				pageUrl.includes( '?' ) ? '&' : '?'
			}datelark_month_e2e=${ next }`
		);
		const calendar = page.locator( '.datelark-month' );
		await calendar.locator( '.datelark-month__more' ).first().click();
		await expect( page ).toHaveURL( /datelark_view_e2e=list/ );
		await expect( calendar.locator( '.datelark-month__grid' ) ).toHaveCount(
			0
		);
		await expect(
			page.locator( `#datelark-e2e-${ next }-20` )
		).toBeFocused();
		await expect(
			calendar.getByRole( 'link', { name: 'List' } )
		).toHaveAttribute( 'aria-current', 'page' );
	} );

	test( 'previous and next stop where the events stop', async ( {
		page,
	} ) => {
		await page.goto(
			`${ pageUrl }${
				pageUrl.includes( '?' ) ? '&' : '?'
			}datelark_month_e2e=${ later }`
		);
		await expect(
			page.locator( '.datelark-month__nav.is-next' )
		).toHaveAttribute( 'aria-disabled', 'true' );
		await expect(
			page.locator( '.datelark-month__nav.is-next' )
		).not.toHaveAttribute( 'href' );
	} );

	test( 'works with JavaScript switched off', async ( { browser } ) => {
		const context = await browser.newContext( {
			javaScriptEnabled: false,
		} );
		const page = await context.newPage();
		await page.goto( pageUrl );
		await page.locator( '.datelark-month__nav.is-next' ).click();
		await expect( page ).toHaveURL(
			new RegExp( `datelark_month_e2e=${ next }` )
		);
		await expect( page.locator( '.datelark-month' ) ).toContainText(
			'Spring concert'
		);
		await context.close();
	} );

	test( 'passes axe in the grid and the list', async ( { page } ) => {
		await page.goto(
			`${ pageUrl }${
				pageUrl.includes( '?' ) ? '&' : '?'
			}datelark_month_e2e=${ next }`
		);
		expect( await axeViolations( page ) ).toEqual( [] );

		await page.getByRole( 'link', { name: 'List', exact: true } ).click();
		await expect( page ).toHaveURL( /datelark_view_e2e=list/ );
		expect( await axeViolations( page ) ).toEqual( [] );
	} );

	test.describe( 'on a phone', () => {
		test.use( { viewport: { width: 390, height: 844 } } );

		const url = ( args ) =>
			`${ pageUrl }${ pageUrl.includes( '?' ) ? '&' : '?' }${ args }`;
		const cell = ( page, day ) =>
			page.locator( `td[data-wp-context*="${ day }"] a` ).first();
		const shown = ( page ) =>
			page.locator( '.datelark-month__list-day:visible' );

		test( 'a tapped day shows its events below the grid', async ( {
			page,
		} ) => {
			await page.goto( url( `datelark_month_e2e=${ next }` ) );
			const address = page.url();
			// The month opens on its first day with events.
			await expect( shown( page ) ).toHaveCount( 1 );
			await expect( shown( page ) ).toContainText( 'Spring concert' );

			await cell( page, `${ next }-20` ).click();
			await expect( shown( page ) ).toHaveCount( 1 );
			await expect( shown( page ) ).toContainText( 'Workshop 4' );
			await expect(
				page.locator( `#datelark-e2e-${ next }-20` )
			).toBeFocused();
			await expect( page.locator( 'td.is-picked' ) ).toHaveCount( 1 );

			// A day without events says so.
			const empty = cell( page, `${ next }-21` );
			const name = await empty.getAttribute( 'aria-label' );
			expect( name ).toContain( 'no events' );
			await empty.click();
			await expect( shown( page ) ).toHaveCount( 0 );
			const note = page.locator(
				'.datelark-month__list > p.datelark-month__list-date'
			);
			await expect( note ).toHaveText( name );
			await expect( note ).toBeFocused();
			expect( await axeViolations( page ) ).toEqual( [] );

			await cell( page, `${ next }-13` ).click();
			await expect( note ).toBeHidden();
			await expect( shown( page ) ).toContainText( 'Weekend retreat' );
			expect( page.url() ).toBe( address );
		} );

		test( 'every month starts on its own day', async ( { page } ) => {
			await page.goto( url( `datelark_month_e2e=${ next }` ) );
			await cell( page, `${ next }-20` ).click();
			await expect( shown( page ) ).toContainText( 'Workshop 1' );

			await page.locator( '.datelark-month__nav.is-next' ).click();
			await expect( shown( page ) ).toContainText( 'Summer fair' );
			await expect( shown( page ) ).toHaveCount( 1 );
			await expect( page.locator( 'td.is-picked' ) ).toHaveCount( 1 );

			await page.goBack();
			await expect( shown( page ) ).toContainText( 'Spring concert' );
			await expect( page.locator( 'td.is-picked' ) ).toHaveCount( 1 );

			// The List view still shows every day.
			await page
				.getByRole( 'link', { name: 'List', exact: true } )
				.click();
			await expect( page ).toHaveURL( /datelark_view_e2e=list/ );
			await expect( shown( page ) ).toHaveCount( 5 );
		} );

		test( 'without JavaScript a day opens its own page', async ( {
			browser,
		} ) => {
			const context = await browser.newContext( {
				javaScriptEnabled: false,
				viewport: { width: 390, height: 844 },
			} );
			const page = await context.newPage();
			await page.goto( url( `datelark_month_e2e=${ next }` ) );
			await expect( shown( page ) ).toContainText( 'Spring concert' );
			await cell( page, `${ next }-20` ).click();
			await expect( page ).toHaveURL(
				new RegExp( `datelark_day_e2e=${ next }-20` )
			);
			await context.close();
		} );

		test( 'two calendars on a page keep their own day', async ( {
			page,
			requestUtils,
		} ) => {
			const two = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: {
					title: 'Two calendars',
					status: 'publish',
					content:
						`<!-- wp:datelark/month-calendar {"calendarId":"one","startDate":"${ next }-01"} /-->` +
						`<!-- wp:datelark/month-calendar {"calendarId":"two","startDate":"${ next }-01","views":["month"]} /-->`,
				},
			} );
			try {
				await page.goto( two.link );
				const [ one, other ] = [ 0, 1 ].map( ( n ) =>
					page.locator( '.datelark-month' ).nth( n )
				);
				// The second has no Day view: only its days with events are links.
				await other
					.locator( `td[data-wp-context*="${ next }-20"] a` )
					.first()
					.click();
				await expect(
					other.locator( '.datelark-month__list-day:visible' )
				).toContainText( 'Workshop 1' );
				await expect(
					one.locator( '.datelark-month__list-day:visible' )
				).toContainText( 'Spring concert' );
			} finally {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/pages/${ two.id }`,
					params: { force: true },
				} );
			}
		} );
	} );

	for ( const locale of [ 'en_US', 'ar' ] ) {
		test( `fits 320 px wide in ${ locale }`, async ( {
			page,
			requestUtils,
		} ) => {
			if ( locale !== 'en_US' ) {
				const settings = await requestUtils
					.updateSiteSettings( { language: locale } )
					.catch( () => ( {} ) );
				test.skip(
					settings.language !== locale,
					`The ${ locale } language pack is not installed on this site.`
				);
			}
			await page.setViewportSize( { width: 320, height: 800 } );
			await page.goto(
				`${ pageUrl }${
					pageUrl.includes( '?' ) ? '&' : '?'
				}datelark_month_e2e=${ next }`
			);
			const calendar = page.locator( '.datelark-month' );
			// Narrow screens get a small grid, and one day of the list below it.
			await expect(
				calendar.locator( '.datelark-month__grid' )
			).toBeVisible();
			await expect(
				calendar.locator( '.datelark-month__events' ).first()
			).toBeHidden();
			await expect(
				calendar.locator( '.datelark-month__list-day:visible' )
			).toHaveCount( 1 );
			// Every day is a fair target for a finger.
			const day = await calendar
				.locator( 'a.datelark-month__date' )
				.first()
				.boundingBox();
			expect( day.width ).toBeGreaterThanOrEqual( 24 );
			expect( day.height ).toBeGreaterThanOrEqual( 44 );
			const overflow = await page.evaluate(
				() =>
					document.documentElement.scrollWidth >
					document.documentElement.clientWidth
			);
			expect( overflow ).toBe( false );
			expect( await axeViolations( page ) ).toEqual( [] );
			if ( locale === 'ar' ) {
				await expect( page.locator( 'html' ) ).toHaveAttribute(
					'dir',
					'rtl'
				);
				// The browser mirrors the arrow characters; a flip in the styles would undo that.
				for ( const arrow of await calendar
					.locator( '.datelark-month__arrow' )
					.all() ) {
					await expect( arrow ).toHaveCSS( 'transform', 'none' );
				}
				await requestUtils.updateSiteSettings( { language: '' } );
			}
		} );
	}
} );
