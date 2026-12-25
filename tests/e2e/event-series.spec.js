/**
 * Browser tests for event series: the page of a series with and without
 * JavaScript, its past dates, the link on event pages, the editor settings
 * and a classic theme.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const SERIES = '/wp/v2/datelark_event_series';

const day = ( days ) =>
	new Date( Date.now() + days * 86400000 ).toISOString().slice( 0, 10 );

test.describe( 'Event series', () => {
	const made = [];
	let series;
	let lecture;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( { timezone_string: 'UTC' } );
		const make = async ( path, data ) => {
			const item = await requestUtils.rest( {
				method: 'POST',
				path,
				data,
			} );
			made.push( `${ path }/${ item.id }` );
			return item;
		};
		series = await make( SERIES, {
			name: 'Lantern course',
			slug: 'lantern-course',
			description: 'Six evenings with <strong>paper</strong> and light.',
		} );
		const event = ( title, days, rule = '', groups = [ series.id ] ) =>
			make( EVENTS, {
				title,
				status: 'publish',
				datelark_event_series: groups,
				meta: {
					_datelark_start: `${ day( days ) } 18:00:00`,
					_datelark_end: `${ day( days ) } 19:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_rrule: rule,
				},
			} );
		await event( 'Lantern workshop', 1, 'FREQ=DAILY;COUNT=11' );
		lecture = await event( 'Lantern lecture', 20 );
		await event( 'Lantern opening', -20 );
		await event( 'Unrelated market', 2, '', [] );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		for ( const path of made ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path,
				params: { force: true },
			} );
		}
	} );

	for ( const javaScriptEnabled of [ true, false ] ) {
		test( `the page lists the dates of its series, ${
			javaScriptEnabled ? 'with' : 'without'
		} JavaScript`, async ( { browser } ) => {
			const context = await browser.newContext( {
				javaScriptEnabled,
				storageState: undefined,
			} );
			const page = await context.newPage();
			const response = await page.goto( series.link );
			expect( response.status() ).toBe( 200 );
			await expect( page.locator( 'main h1' ) ).toHaveText(
				'Lantern course'
			);
			await expect(
				page.locator( '.wp-block-term-description strong' )
			).toHaveText( 'paper' );
			const items = page.locator( '.datelark-list__item' );
			await expect( items ).toHaveCount( 10 );
			await expect( page.locator( 'main' ) ).not.toContainText(
				'Unrelated market'
			);
			await page.getByRole( 'link', { name: 'Later events' } ).click();
			await expect( items ).toHaveCount( 2 );
			await expect( items.last() ).toContainText( 'Lantern lecture' );

			await page.goto( series.link );
			await page.getByRole( 'link', { name: 'Past events' } ).click();
			await expect( page ).toHaveURL( /lantern-course\/past\/$/ );
			await expect( items ).toHaveCount( 1 );
			await expect( items ).toContainText( 'Lantern opening' );
			await context.close();
		} );
	}

	test( 'the page has no accessibility problems and fits a phone', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 320, height: 700 } );
		await page.goto( series.link );
		const { violations } = await new AxeBuilder( { page } )
			.include( 'main' )
			.analyze();
		expect( violations ).toEqual( [] );
		expect(
			await page.evaluate(
				() =>
					document.documentElement.scrollWidth -
					document.documentElement.clientWidth
			)
		).toBeLessThanOrEqual( 0 );
	} );

	test( 'an event links to its series', async ( { page } ) => {
		await page.goto( lecture.link );
		await page
			.locator( '.wp-block-datelark-event-details' )
			.getByRole( 'link', { name: 'Lantern course' } )
			.click();
		await expect( page ).toHaveURL( series.link );
	} );

	test( 'the feed of the series is a calendar file', async ( {
		page,
		request,
	} ) => {
		await page.goto( series.link );
		await page.getByText( 'Subscribe to calendar' ).click();
		const address = await page
			.getByLabel( 'Feed address, for other calendar apps' )
			.inputValue();
		expect( address ).toContain( '/event-series/lantern-course/feed/' );
		const feed = await ( await request.get( address ) ).text();
		expect( feed ).toContain( 'SUMMARY:Lantern lecture' );
		expect( feed ).not.toContain( 'Unrelated market' );
	} );

	test( 'the list block shows a chosen series in the editor', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'post' } );
		await editor.insertBlock( {
			name: 'datelark/upcoming-list',
			attributes: { count: 50 },
		} );
		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'button', { name: 'Event series', exact: true } )
			.click();
		await page.getByLabel( 'Search event series' ).fill( 'Lantern' );
		await page.getByLabel( 'Lantern course', { exact: true } ).check();
		const list = editor.canvas.locator( '.datelark-list' );
		await expect( list ).toContainText( 'Lantern lecture', {
			timeout: 15000,
		} );
		await expect( list ).not.toContainText( 'Unrelated market', {
			timeout: 15000,
		} );
	} );

	test( 'an event is put in a series in the editor', async ( {
		admin,
		page,
		editor,
	} ) => {
		await admin.editPost( lecture.id );
		await editor.openDocumentSettingsSidebar();
		const panel = page.getByRole( 'button', {
			name: 'Series',
			exact: true,
		} );
		if ( 'true' !== ( await panel.getAttribute( 'aria-expanded' ) ) ) {
			await panel.click();
		}
		await expect(
			page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByText( 'Lantern course', { exact: true } )
				.first()
		).toBeVisible();
	} );

	test( 'a classic theme shows the series like a category', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyone' );
		await page.goto( series.link );
		await expect( page.locator( 'h1' ).first() ).toContainText(
			'Lantern course'
		);
		await expect( page.locator( 'article h2' ) ).toHaveText( [
			'Lantern workshop',
			'Lantern lecture',
		] );
		await page.getByRole( 'link', { name: 'Past events' } ).click();
		await expect( page.locator( 'article h2' ) ).toHaveText( [
			'Lantern opening',
		] );
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );
} );
