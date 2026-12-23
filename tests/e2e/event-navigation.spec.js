/**
 * Browser tests for the links to the events before and after an event: block
 * and classic theme, keyboard, small screens, right to left, accessibility,
 * and the sample in the editor.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';

test.describe( 'Event navigation', () => {
	const events = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		// Far ahead, so events of other tests are not in between.
		const year = new Date().getUTCFullYear() + 8;
		for ( const [ title, day, status ] of [
			[ 'Nav first', '01', 'scheduled' ],
			[ 'Nav middle', '02', 'scheduled' ],
			[ 'Nav last', '03', 'cancelled' ],
		] ) {
			events.push(
				await requestUtils.rest( {
					method: 'POST',
					path: EVENTS,
					data: {
						title,
						status: 'publish',
						content:
							'<!-- wp:paragraph --><p>About it.</p><!-- /wp:paragraph -->',
						meta: {
							_datelark_start: `${ year }-05-${ day } 19:00:00`,
							_datelark_end: `${ year }-05-${ day } 21:00:00`,
							_datelark_timezone: 'UTC',
							_datelark_status: status,
						},
					},
				} )
			);
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		for ( const { id } of events ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `${ EVENTS }/${ id }`,
				params: { force: true },
			} );
		}
	} );

	const nav = ( page ) =>
		page.getByRole( 'navigation', { name: 'Event navigation' } );

	for ( const theme of [ 'twentytwentyfive', 'twentytwentyone' ] ) {
		test( `links both ways in ${ theme }`, async ( {
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( theme );
			await page.goto( events[ 1 ].link );
			await expect( nav( page ) ).toHaveCount( 1 );
			const next = nav( page ).getByRole( 'link', {
				name: /^Next event Nav last .+ Cancelled$/,
			} );
			const previous = nav( page ).getByRole( 'link', {
				name: /^Previous event Nav first/,
			} );
			// By keyboard: one stop each, in reading order.
			await previous.focus();
			await page.keyboard.press( 'Tab' );
			await expect( next ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await expect( page ).toHaveURL( events[ 2 ].link );
			await expect(
				nav( page ).getByRole( 'link', { name: /Nav middle/ } )
			).toBeVisible();
		} );
	}

	test( 'has no accessibility problems', async ( { page, requestUtils } ) => {
		for ( const theme of [ 'twentytwentyone', 'twentytwentyfive' ] ) {
			await requestUtils.activateTheme( theme );
			await page.goto( events[ 1 ].link );
			await expect( nav( page ) ).toBeVisible();
			const { violations } = await new AxeBuilder( { page } )
				.include( '.datelark-nav' )
				.analyze();
			expect( violations ).toEqual( [] );
		}
	} );

	test( 'sits side by side, mirrors, and stacks on a phone', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await page.goto( events[ 1 ].link );
		const boxes = async () => [
			await nav( page ).locator( '.is-previous' ).boundingBox(),
			await nav( page ).locator( '.is-next' ).boundingBox(),
		];
		let [ previous, next ] = await boxes();
		expect( next.x ).toBeGreaterThanOrEqual( previous.x + previous.width );
		expect( Math.abs( next.y - previous.y ) ).toBeLessThan( 2 );

		await page.evaluate( () => {
			document.documentElement.dir = 'rtl';
		} );
		[ previous, next ] = await boxes();
		expect( previous.x ).toBeGreaterThanOrEqual( next.x + next.width );

		await page.setViewportSize( { width: 320, height: 700 } );
		[ previous, next ] = await boxes();
		expect( next.y ).toBeGreaterThanOrEqual( previous.y + previous.height );
		const wide = await nav( page ).evaluate(
			( el ) => el.scrollWidth > el.clientWidth
		);
		expect( wide ).toBe( false );
	} );

	test( 'shows a sample in the editor', async ( { admin, editor } ) => {
		await admin.createNewPost( { postType: 'datelark_event' } );
		await editor.insertBlock( { name: 'datelark/event-navigation' } );
		const block = editor.canvas.locator(
			'[data-type="datelark/event-navigation"]'
		);
		await expect( block ).toContainText( 'Previous event' );
		await expect( block ).toContainText( 'Next event' );
	} );
} );
