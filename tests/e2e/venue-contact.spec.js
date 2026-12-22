/**
 * Browser tests for the venue's directions link, phone and website in the
 * Event Details block: nothing goes to Google before a click, link names,
 * settings, right to left, no JavaScript and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const VENUES = '/wp/v2/datelark_venue';

test.describe( 'Venue contact details', () => {
	const trash = [];
	let event = null;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const make = async ( path, data ) => {
			const post = await requestUtils.rest( {
				method: 'POST',
				path,
				data: { status: 'publish', ...data },
			} );
			trash.push( `${ path }/${ post.id }` );
			return post;
		};
		const venue = await make( VENUES, {
			title: 'Salle Élan',
			meta: {
				_datelark_address: '5 rue de l’Église',
				_datelark_city: 'Besançon',
				_datelark_phone: '+33 (0)3 81 00 00 00',
				_datelark_website: 'https://salle.example/',
			},
		} );
		const next = new Date( Date.now() + 40 * 86400000 )
			.toISOString()
			.slice( 0, 10 );
		event = await make( EVENTS, {
			title: 'Concert at Salle Élan',
			content: '<!-- wp:paragraph --><p>Come.</p><!-- /wp:paragraph -->',
			meta: {
				_datelark_start: `${ next } 19:00:00`,
				_datelark_end: `${ next } 21:00:00`,
				_datelark_timezone: 'UTC',
				_datelark_venue_id: venue.id,
			},
		} );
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

	test( 'shows links, and asks Google for nothing', async ( { page } ) => {
		const outside = [];
		page.on( 'request', ( request ) => {
			if ( /google|gstatic/.test( new URL( request.url() ).hostname ) ) {
				outside.push( request.url() );
			}
		} );
		await page.goto( event.link, { waitUntil: 'networkidle' } );
		const details = page.locator( '.datelark-details' );
		await expect(
			details.getByRole( 'link', {
				name: 'Get directions to Salle Élan (opens in a new tab)',
			} )
		).toBeVisible();
		const link = new URL(
			await details
				.locator( '.datelark-details__directions' )
				.getAttribute( 'href' )
		);
		expect( link.origin + link.pathname ).toBe(
			'https://www.google.com/maps/dir/'
		);
		expect( link.searchParams.get( 'api' ) ).toBe( '1' );
		expect( link.searchParams.get( 'destination' ) ).toBe(
			'Salle Élan, 5 rue de l’Église, Besançon'
		);
		await expect(
			details.getByRole( 'link', { name: '+33 (0)3 81 00 00 00' } )
		).toHaveAttribute( 'href', 'tel:+33381000000' );
		await expect(
			details.getByRole( 'link', { name: 'salle.example' } )
		).toHaveAttribute( 'href', 'https://salle.example/' );

		expect( outside ).toEqual( [] );
		await expect(
			page.locator( 'link[href*="google"], link[href*="gstatic"]' )
		).toHaveCount( 0 );
	} );

	test( 'passes axe, fits a phone and reads right to left', async ( {
		page,
	} ) => {
		await page.goto( event.link );
		for ( const [ width, dir ] of [
			[ 1280, 'ltr' ],
			[ 320, 'ltr' ],
			[ 320, 'rtl' ],
		] ) {
			await page.setViewportSize( { width, height: 800 } );
			await page.evaluate( ( value ) => {
				document.documentElement.dir = value;
			}, dir );
			const results = await new AxeBuilder( { page } )
				.include( '.datelark-details' )
				.analyze();
			expect( results.violations ).toEqual( [] );
			// Nothing makes the page scroll sideways, "Add to calendar" included.
			await expect(
				page.locator( '.datelark-details__calendar a' )
			).toHaveCount( 4 );
			expect(
				await page.evaluate( () => {
					const root = document.documentElement;
					return root.scrollWidth - root.clientWidth;
				} )
			).toBeLessThanOrEqual( 0 );
			const rows = page.locator( '.datelark-details__item dd' );
			for ( const row of await rows.all() ) {
				expect(
					await row.evaluate( ( e ) => e.scrollWidth - e.clientWidth )
				).toBeLessThanOrEqual( 0 );
			}
		}
	} );

	test( 'settings hide each part in the editor preview', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.editPost( event.id );
		await editor.insertBlock( { name: 'datelark/event-details' } );
		const block = editor.canvas.locator(
			'[data-type="datelark/event-details"]'
		);
		const server = { timeout: 30000 };
		await expect( block ).toContainText( 'Get directions', server );
		await editor.openDocumentSettingsSidebar();
		for ( const [ label, text ] of [
			[ 'Show directions link', 'Get directions' ],
			[ 'Show venue phone', 'Venue phone' ],
			[ 'Show venue website', 'Venue website' ],
		] ) {
			await page.getByRole( 'checkbox', { name: label } ).uncheck();
			await expect( block ).not.toContainText( text, server );
			await expect( block ).toContainText( 'Salle Élan', server );
		}
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'shows the same links', async ( { page } ) => {
			await page.goto( event.link );
			const details = page.locator( '.datelark-details' );
			await expect( details ).toContainText( 'Get directions' );
			await expect( details.locator( 'a[href^="tel:"]' ) ).toBeVisible();
		} );
	} );
} );
