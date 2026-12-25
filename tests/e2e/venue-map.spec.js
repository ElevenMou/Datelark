/**
 * Browser tests for the venue map: the position field in the venue editor,
 * nothing asked from outside before the click, the map after it, keyboard,
 * no JavaScript, right to left, small screens, accessibility, and which
 * stylesheets each type of page loads (bin/check-css-size.js counts on it).
 *
 * OpenStreetMap is always answered by a stand-in page.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const VENUES = '/wp/v2/datelark_venue';
const PAGES = '/wp/v2/pages';
const LINK =
	'https://www.openstreetmap.org/?mlat=33.5931&mlon=-7.6203#map=16/33.5931/-7.6203';

/**
 * Stands in for every outside address and lists what was asked for.
 *
 * @param {Object} context Browser context.
 * @return {Promise<string[]>} Addresses, filled in as requests come.
 */
async function watchOutside( context ) {
	const asked = [];
	await context.route(
		( url ) =>
			url.protocol.startsWith( 'http' ) && url.hostname !== 'localhost',
		( route ) => {
			asked.push( route.request().url() );
			return route.fulfill( {
				contentType: 'text/html',
				body: '<!doctype html><html lang="en"><title>Map</title><main><h1>Stand-in map</h1></main></html>',
			} );
		}
	);
	return asked;
}

test.describe( 'Venue map', () => {
	const trash = [];
	let event = null;
	let venue = null;
	let addressed = null;
	let calendar = null;
	let list = null;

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
		venue = await make( VENUES, {
			title: 'Salle Élan',
			meta: { _datelark_lat: 33.5931, _datelark_lng: -7.6203 },
		} );
		const next = new Date( Date.now() + 40 * 86400000 )
			.toISOString()
			.slice( 0, 10 );
		event = await make( EVENTS, {
			title: 'Concert on the map',
			meta: {
				_datelark_start: `${ next } 19:00:00`,
				_datelark_end: `${ next } 21:00:00`,
				_datelark_timezone: 'UTC',
				_datelark_venue_id: venue.id,
			},
		} );
		const hall = await make( VENUES, {
			title: 'Village hall',
			meta: { _datelark_city: 'Reims', _datelark_postcode: '51100' },
		} );
		addressed = await make( EVENTS, {
			title: 'Concert at an address',
			meta: {
				_datelark_start: `${ next } 17:00:00`,
				_datelark_end: `${ next } 18:00:00`,
				_datelark_timezone: 'UTC',
				_datelark_venue_id: hall.id,
			},
		} );
		// So the event page always has an event to link to, and its stylesheet.
		await make( EVENTS, {
			title: 'Concert without a map',
			meta: {
				_datelark_start: `${ next } 22:00:00`,
				_datelark_end: `${ next } 23:00:00`,
				_datelark_timezone: 'UTC',
			},
		} );
		calendar = await make( PAGES, {
			title: 'Map test calendar',
			content: '<!-- wp:datelark/month-calendar /-->',
		} );
		list = await make( PAGES, {
			title: 'Map test list',
			content: '<!-- wp:datelark/upcoming-list /-->',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		for ( const path of trash ) {
			await requestUtils
				.rest( { method: 'DELETE', path, params: { force: true } } )
				.catch( () => {} );
		}
	} );

	for ( const theme of [ 'twentytwentyfive', 'twentytwentyone' ] ) {
		test( `loads only after a click, in ${ theme }`, async ( {
			context,
			page,
			requestUtils,
		} ) => {
			await requestUtils.activateTheme( theme );
			const asked = await watchOutside( context );
			await page.goto( event.link, { waitUntil: 'networkidle' } );
			const map = page.locator( '.datelark-details__map' );
			const link = map.getByRole( 'link' );
			// The script has taken over: no new tab any more.
			await expect( link ).toHaveAccessibleName(
				'Show map of Salle Élan'
			);
			await expect( link ).toHaveAttribute( 'href', LINK );
			await expect( map ).toContainText(
				'The map comes from OpenStreetMap'
			);
			await expect( map.locator( 'iframe' ) ).toBeHidden();
			expect(
				asked.filter( ( url ) => /openstreetmap/.test( url ) )
			).toEqual( [] );
			await expect(
				page.locator( 'link[href*="openstreetmap"]' )
			).toHaveCount( 0 );

			// A double click must not open the second address.
			await link.dblclick();
			const frame = map.locator( 'iframe' );
			await expect( frame ).toBeVisible();
			await expect( frame ).toHaveAttribute(
				'title',
				'Map of Salle Élan'
			);
			await expect( frame ).toHaveAttribute(
				'src',
				/^https:\/\/www\.openstreetmap\.org\/export\/embed\.html\?bbox=.+&marker=33\.5931%2C-7\.6203$/
			);
			await expect(
				frame.contentFrame().getByText( 'Stand-in map' )
			).toBeVisible();
			await expect( link ).toHaveAccessibleName(
				'Open larger map of Salle Élan (opens in a new tab)'
			);
			await expect( map.getByRole( 'status' ) ).toHaveText(
				'The map is shown below.'
			);
			await expect( map.locator( 'small' ) ).toBeHidden();
			expect( context.pages() ).toHaveLength( 1 );
			expect( page.url() ).toBe( event.link );

			// Now it is a link to the larger map.
			const popup = context.waitForEvent( 'page' );
			await link.click();
			expect( ( await popup ).url() ).toBe( LINK );
		} );
	}

	// OpenStreetMap refuses map images when the browser does not say which page
	// asks for them, and a sandboxed frame without an origin never says it.
	test( 'the map in the frame says where its images are asked from', async ( {
		context,
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await watchOutside( context );
		await context.route( 'https://www.openstreetmap.org/**', ( route ) =>
			route.fulfill( {
				contentType: 'text/html',
				headers: {
					'Referrer-Policy': 'strict-origin-when-cross-origin',
				},
				body: '<!doctype html><html lang="en"><title>Map</title><img alt="" src="https://tile.openstreetmap.org/16/1/1.png"></html>',
			} )
		);
		await page.goto( event.link );
		const link = page.locator( '.datelark-details__map-link' );
		await expect( link ).toHaveAccessibleName( 'Show map of Salle Élan' );
		const tile = page.waitForRequest( 'https://tile.openstreetmap.org/**' );
		await link.click();
		const { referer } = await ( await tile ).allHeaders();
		expect( referer ).toMatch( /^https:\/\/www\.openstreetmap\.org\// );
	} );

	test( 'a venue with only an address opens Google Maps in a new tab', async ( {
		context,
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const asked = await watchOutside( context );
		await page.goto( addressed.link, { waitUntil: 'networkidle' } );
		const map = page.locator( '.datelark-details__map' );
		const link = map.getByRole( 'link' );
		await expect( link ).toHaveAccessibleName(
			'Show map of Village hall (opens in a new tab)'
		);
		await expect( map ).toContainText( 'Google Maps opens in a new tab.' );
		expect( asked.filter( ( url ) => /google/.test( url ) ) ).toEqual( [] );
		const results = await new AxeBuilder( { page } )
			.include( '.datelark-details' )
			.analyze();
		expect( results.violations ).toEqual( [] );

		const popup = context.waitForEvent( 'page' );
		await link.click();
		expect( ( await popup ).url() ).toBe(
			'https://www.google.com/maps/search/?api=1&query=Village%20hall%2C%20Reims%2C%2051100'
		);
		expect( page.url() ).toBe( addressed.link );
	} );

	test( 'works by keyboard, and a click with Ctrl stays a link', async ( {
		context,
		page,
		requestUtils,
	} ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await watchOutside( context );
		await page.goto( event.link );
		const map = page.locator( '.datelark-details__map' );
		const link = map.getByRole( 'link' );
		await expect( link ).toHaveAccessibleName( 'Show map of Salle Élan' );

		const popup = context.waitForEvent( 'page' );
		await link.click( { modifiers: [ 'ControlOrMeta' ] } );
		await ( await popup ).close();
		await expect( map.locator( 'iframe' ) ).toBeHidden();

		await link.focus();
		await page.keyboard.press( 'Enter' );
		await expect( map.locator( 'iframe' ) ).toBeVisible();
		await expect( link ).toBeFocused();
	} );

	test( 'passes axe, fits a phone and reads right to left', async ( {
		context,
		page,
	} ) => {
		await watchOutside( context );
		for ( const [ width, dir ] of [
			[ 1280, 'ltr' ],
			[ 320, 'ltr' ],
			[ 320, 'rtl' ],
		] ) {
			await page.setViewportSize( { width, height: 800 } );
			await page.goto( event.link );
			await page.evaluate( ( value ) => {
				document.documentElement.dir = value;
			}, dir );
			const link = page.locator( '.datelark-details__map-link' );
			await expect( link ).toHaveAccessibleName(
				'Show map of Salle Élan'
			);
			for ( const shown of [ false, true ] ) {
				if ( shown ) {
					await link.click();
					const frame = page.locator(
						'.datelark-details__map iframe'
					);
					await expect( frame ).toBeVisible();
					// Wide enough to use, also on the smallest phone.
					expect(
						( await frame.boundingBox() ).width
					).toBeGreaterThan( 200 );
				}
				const results = await new AxeBuilder( { page } )
					.include( '.datelark-details' )
					.analyze();
				expect( results.violations ).toEqual( [] );
				expect(
					await page.evaluate( () => {
						const root = document.documentElement;
						return root.scrollWidth - root.clientWidth;
					} )
				).toBeLessThanOrEqual( 0 );
			}
		}
	} );

	test( 'the venue editor reads links and refuses what is not a position', async ( {
		admin,
		context,
		editor,
		page,
		requestUtils,
	} ) => {
		const asked = await watchOutside( context );
		await admin.createNewPost( {
			postType: 'datelark_venue',
			title: 'Position hall',
		} );
		await page.evaluate( () => {
			const { dispatch, select } = window.wp.data;
			const panel = 'datelark-contact-details/datelark-contact-details';
			dispatch( 'core/interface' ).enableComplementaryArea(
				'core',
				'edit-post/document'
			);
			if ( ! select( 'core/editor' ).isEditorPanelOpened( panel ) ) {
				dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
			}
		} );
		const field = page.getByRole( 'textbox', { name: 'Map position' } );
		// The link to look the address up follows what is typed.
		const find = page.getByRole( 'link', { name: /^Find on the map/ } );
		await expect( field ).toBeVisible();
		await expect( find ).toBeHidden();
		await page.getByRole( 'textbox', { name: 'City' } ).fill( 'Reims' );
		await expect( find ).toHaveAttribute(
			'href',
			'https://www.google.com/maps/search/?api=1&query=Position+hall%2C+Reims'
		);
		const isLocked = () =>
			page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).isPostSavingLocked()
			);

		for ( const [ text, error ] of [
			[ 'https://maps.app.goo.gl/AbC', 'This is a short link.' ],
			[ '33,5931, -7,6203', 'Use a point for decimals' ],
			[ '133, 5', 'The latitude goes from -90 to 90' ],
		] ) {
			await field.fill( text );
			await expect( page.getByText( error ) ).toBeVisible();
			await expect( field ).toHaveAttribute( 'aria-invalid', 'true' );
			await field.blur();
			await expect( field ).toHaveValue( text );
			await expect.poll( isLocked ).toBe( true );
		}

		await field.fill(
			'https://www.google.com/maps/place/Hall/@33.6,-7.7,17z/data=!3d33.5931!4d-7.6203'
		);
		await expect( field ).toHaveValue( '33.5931, -7.6203' );
		await expect.poll( isLocked ).toBe( false );
		const id = await editor.publishPost();
		trash.push( `${ VENUES }/${ id }` );
		const saved = async () => {
			const { meta } = await requestUtils.rest( {
				path: `${ VENUES }/${ id }`,
				params: { context: 'edit' },
			} );
			return [ meta._datelark_lat, meta._datelark_lng ];
		};
		expect( await saved() ).toEqual( [ 33.5931, -7.6203 ] );
		await admin.visitAdminPage( 'edit.php', 'post_type=datelark_venue' );
		await expect(
			page.locator( `#post-${ id } .column-datelark_map` )
		).toHaveText( 'Yes' );

		// Emptied: both numbers go.
		await admin.editPost( id );
		await field.fill( '' );
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await expect.poll( saved ).toEqual( [ 0, 0 ] );
		expect(
			asked.filter( ( url ) => /google|goo\.gl/.test( url ) )
		).toEqual( [] );
	} );

	test( 'each type of page loads only its own stylesheets', async ( {
		page,
		requestUtils,
	} ) => {
		for ( const theme of [ 'twentytwentyone', 'twentytwentyfive' ] ) {
			await requestUtils.activateTheme( theme );
			for ( const [ url, ...blocks ] of [
				[ event.link, 'event-details', 'event-navigation' ],
				[ calendar.link, 'month-calendar' ],
				[ list.link, 'upcoming-list' ],
				[ venue.link, 'event-details', 'upcoming-list' ],
			] ) {
				await page.goto( url );
				const loaded = await page.evaluate( () =>
					[
						...document.querySelectorAll(
							'link[rel="stylesheet"], style'
						),
					]
						.map( ( tag ) => tag.id )
						.filter( ( id ) => id.startsWith( 'datelark-' ) )
						.map( ( id ) =>
							id
								.replace( /^datelark-/, '' )
								.replace( /-style(-inline)?-css$/, '' )
						)
				);
				expect( loaded.sort(), `${ theme } ${ url }` ).toEqual(
					blocks
				);
			}
		}
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'the link opens the map in a new tab', async ( { page } ) => {
			await page.goto( event.link );
			const link = page.locator( '.datelark-details__map-link' );
			await expect( link ).toHaveAccessibleName(
				'Show map of Salle Élan (opens in a new tab)'
			);
			await expect( link ).toHaveAttribute( 'href', LINK );
			await expect( link ).toHaveAttribute( 'target', '_blank' );
			await expect(
				page.locator( '.datelark-details__map iframe' )
			).toBeHidden();
		} );
	} );
} );
