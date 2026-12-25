/**
 * Browser tests for the pages of venues and organizers: with and without
 * JavaScript, past events, links from event pages, the setting that shows an
 * organizer's email and phone, right to left, and classic themes.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const VENUES = '/wp/v2/datelark_venue';
const ORGANIZERS = '/wp/v2/datelark_organizer';

const day = ( days ) =>
	new Date( Date.now() + days * 86400000 ).toISOString().slice( 0, 10 );

test.describe( 'Venue and organizer pages', () => {
	const made = [];
	let venue;
	let organizer;
	let talk;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( { timezone_string: 'UTC' } );
		const make = async ( path, data ) => {
			const item = await requestUtils.rest( {
				method: 'POST',
				path,
				data: { status: 'publish', ...data },
			} );
			made.push( `${ path }/${ item.id }` );
			return item;
		};
		venue = await make( VENUES, {
			title: 'Kiln house',
			slug: 'kiln-house',
			content:
				'<!-- wp:paragraph --><p>A pottery built in 1902.</p><!-- /wp:paragraph -->',
			meta: {
				_datelark_address: '4 Clay Lane',
				_datelark_city: 'Limoges',
				_datelark_phone: '555 0100',
				_datelark_website: 'https://kiln.example',
				_datelark_lat: 45.83,
				_datelark_lng: 1.26,
			},
		} );
		organizer = await make( ORGANIZERS, {
			title: 'Glaze guild',
			slug: 'glaze-guild',
			meta: {
				_datelark_email: 'hello@guild.example',
				_datelark_phone: '555 0199',
				_datelark_website: 'https://guild.example',
			},
		} );
		const event = ( title, days, rule = '', own = true ) =>
			make( EVENTS, {
				title,
				meta: {
					_datelark_start: `${ day( days ) } 18:00:00`,
					_datelark_end: `${ day( days ) } 19:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_rrule: rule,
					_datelark_venue_id: own ? venue.id : 0,
					_datelark_organizer_ids: own ? [ organizer.id ] : [],
				},
			} );
		await event( 'Throwing class', 1, 'FREQ=DAILY;COUNT=11' );
		talk = await event( 'Glaze talk', 20 );
		await event( 'Kiln opening', -20 );
		await event( 'Unrelated market', 2, '', false );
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
		test( `both pages list their events, ${
			javaScriptEnabled ? 'with' : 'without'
		} JavaScript`, async ( { browser } ) => {
			const context = await browser.newContext( {
				javaScriptEnabled,
				storageState: undefined,
			} );
			const page = await context.newPage();
			for ( const [ contact, name, website ] of [
				[ venue, 'Kiln house', 'kiln.example' ],
				[ organizer, 'Glaze guild', 'guild.example' ],
			] ) {
				const response = await page.goto( contact.link );
				expect( response.status() ).toBe( 200 );
				const main = page.locator( 'main' );
				await expect( main.locator( 'h1' ) ).toHaveText( name );
				await expect(
					main.getByRole( 'link', { name: website } )
				).toBeVisible();
				await expect( main.locator( 'h2' ) ).toHaveText(
					'Upcoming events'
				);
				const items = page.locator( '.datelark-list__item' );
				await expect( items ).toHaveCount( 10 );
				await expect( main ).not.toContainText( 'Unrelated market' );
				await page
					.getByRole( 'link', { name: 'Later events' } )
					.click();
				await expect( items ).toHaveCount( 2 );
				await expect( items.last() ).toContainText( 'Glaze talk' );

				await page.goto( contact.link );
				await page.getByRole( 'link', { name: 'Past events' } ).click();
				await expect( page ).toHaveURL( `${ contact.link }past/` );
				await expect( main.locator( 'h2' ) ).toHaveText(
					'Past events'
				);
				await expect( items ).toHaveCount( 1 );
				await expect( items ).toContainText( 'Kiln opening' );
				await expect(
					page.locator( 'link[rel="canonical"]' )
				).toHaveAttribute( 'href', `${ contact.link }past/` );
				await main
					.getByRole( 'link', { name: 'Upcoming events' } )
					.click();
				await expect( page ).toHaveURL( contact.link );
			}
			await context.close();
		} );
	}

	test( 'the venue page has the way there, and the map loads on a click', async ( {
		page,
	} ) => {
		await page.route( /openstreetmap\.org/, ( route ) =>
			route.fulfill( { contentType: 'text/html', body: 'map' } )
		);
		await page.goto( venue.link );
		const details = page.locator( '.datelark-details' );
		await expect( details ).toContainText( '4 Clay Lane, Limoges' );
		await expect(
			details.getByRole( 'link', { name: '555 0100' } )
		).toHaveAttribute( 'href', 'tel:5550100' );
		await expect(
			details.getByRole( 'link', { name: /^Get directions to Kiln/ } )
		).toBeVisible();
		await expect( details.locator( 'iframe' ) ).toBeHidden();
		await details.getByRole( 'link', { name: /^Show map/ } ).click();
		await expect( details.locator( 'iframe' ) ).toBeVisible();
	} );

	test( 'the pages have no accessibility problems and fit a phone, also right to left', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 320, height: 700 } );
		for ( const contact of [ venue, organizer ] ) {
			for ( const dir of [ 'ltr', 'rtl' ] ) {
				await page.goto( contact.link );
				await page.evaluate( ( value ) => {
					document.documentElement.dir = value;
				}, dir );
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
			}
		}
	} );

	test( 'an event links to its venue and organizer', async ( { page } ) => {
		for ( const [ name, contact ] of [
			[ 'Kiln house', venue ],
			[ 'Glaze guild', organizer ],
		] ) {
			await page.goto( talk.link );
			await page
				.locator( '.wp-block-datelark-event-details' )
				.getByRole( 'link', { name, exact: true } )
				.focus();
			await page.keyboard.press( 'Enter' );
			await expect( page ).toHaveURL( contact.link );
		}
	} );

	test( 'email and phone show once the owner turns them on', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await page.goto( organizer.link );
		await expect( page.locator( 'main' ) ).not.toContainText( '555 0199' );
		await admin.editPost( organizer.id );
		await editor.openDocumentSettingsSidebar();
		const show = page.getByRole( 'checkbox', {
			name: 'Show phone and email to visitors',
		} );
		if ( ! ( await show.isVisible() ) ) {
			await page
				.getByRole( 'button', { name: 'Organizer details' } )
				.click();
		}
		await expect( show ).not.toBeChecked();
		await show.check();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await expect
			.poll( async () => {
				const { meta } = await requestUtils.rest( {
					path: `${ ORGANIZERS }/${ organizer.id }`,
					params: { context: 'edit' },
				} );
				return meta._datelark_show_contact;
			} )
			.toBe( true );
		const response = await page.goto( organizer.link );
		expect( await response.text() ).not.toContain( 'hello@guild.example' );
		await expect(
			page.getByRole( 'link', { name: 'hello@guild.example' } )
		).toHaveAttribute( 'href', 'mailto:hello@guild.example' );
		await expect(
			page.getByRole( 'link', { name: '555 0199' } )
		).toBeVisible();
	} );

	test( 'a text from before the update shows once the owner turns it on', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const setHidden = ( hidden ) =>
			requestUtils.rest( {
				method: 'POST',
				path: `${ VENUES }/${ venue.id }`,
				data: { meta: { _datelark_hide_text: hidden } },
			} );
		// As the upgrade leaves it.
		await setHidden( true );
		const response = await page.goto( venue.link );
		expect( await response.text() ).not.toContain( 'built in 1902' );
		await expect( page.locator( '.datelark-details' ) ).toContainText(
			'4 Clay Lane, Limoges'
		);

		await admin.editPost( venue.id );
		await expect(
			editor.canvas.getByText( 'built in 1902' )
		).toBeVisible();
		const notice = page
			.getByRole( 'region', { name: 'Editor content' } )
			.getByText( 'Visitors do not see this text and picture.' );
		await expect( notice ).toBeVisible();
		await editor.openDocumentSettingsSidebar();
		const show = page.getByRole( 'checkbox', {
			name: 'Show this text and picture on the page',
		} );
		if ( ! ( await show.isVisible() ) ) {
			await page.getByRole( 'button', { name: 'Venue details' } ).click();
		}
		await expect( show ).not.toBeChecked();
		await show.check();
		await expect( notice ).toBeHidden();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await expect
			.poll( async () => {
				const { meta } = await requestUtils.rest( {
					path: `${ VENUES }/${ venue.id }`,
					params: { context: 'edit' },
				} );
				return meta._datelark_hide_text;
			} )
			.toBe( false );
		await page.goto( venue.link );
		await expect( page.locator( 'main' ) ).toContainText(
			'A pottery built in 1902.'
		);
	} );

	for ( const theme of [ 'twentytwentyone', 'astra' ] ) {
		test( `the classic theme ${ theme } shows the same`, async ( {
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( theme );
			await page.goto( venue.link );
			await expect(
				page.getByRole( 'heading', { level: 1, name: 'Kiln house' } )
			).toBeVisible();
			const article = page.locator( 'article' ).first();
			await expect( article ).toContainText( 'A pottery built in 1902.' );
			await expect( page.locator( '.datelark-details' ) ).toHaveCount(
				1
			);
			await expect( page.locator( '.datelark-list' ) ).toHaveCount( 1 );
			await expect( page.locator( '.datelark-list__item' ) ).toHaveCount(
				10
			);
			const { violations } = await new AxeBuilder( { page } )
				.include( '.datelark-details' )
				.include( '.datelark-list' )
				.analyze();
			expect( violations ).toEqual( [] );
			await page.getByRole( 'link', { name: 'Past events' } ).click();
			await expect( page.locator( '.datelark-list__item' ) ).toHaveCount(
				1
			);
			await requestUtils.activateTheme( 'twentytwentyfive' );
		} );
	}
} );
