/**
 * Browser tests for the Venue details and Organizer details panels, and for
 * venues and organizers added from the event panel.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const EVENTS = '/wp/v2/datelark_event';
const VENUES = '/wp/v2/datelark_venue';
const ORGANIZERS = '/wp/v2/datelark_organizer';

/**
 * Opens the settings sidebar and one panel, through the editor's data stores.
 *
 * @param {Object} page  Page.
 * @param {string} name  Plugin and panel name.
 * @param {string} field CSS selector of the panel's content.
 */
async function openPanel( page, name, field ) {
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( ( panel ) => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/interface' ).enableComplementaryArea(
			'core',
			'edit-post/document'
		);
		if ( ! select( 'core/editor' ).isEditorPanelOpened( panel ) ) {
			dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
		}
	}, name );
	await page.locator( field ).waitFor( { state: 'visible' } );
}

const openContactPanel = ( page ) =>
	openPanel(
		page,
		'datelark-contact-details/datelark-contact-details',
		'.datelark-contact-details__fields'
	);

const openEventPanel = ( page ) =>
	openPanel(
		page,
		'datelark-event-details/datelark-event-details',
		'.datelark-event-details__fields'
	);

const isLocked = ( page ) =>
	page.evaluate( () =>
		window.wp.data.select( 'core/editor' ).isPostSavingLocked()
	);

/**
 * Types a new name in a picker of the event panel and picks "Add …".
 *
 * @param {Object} page  Page.
 * @param {string} label Picker label.
 * @param {string} add   Text of the "Add" choice.
 * @param {string} name  New name.
 */
async function addFromPicker( page, label, add, name ) {
	await page.getByRole( 'combobox', { name: label } ).click();
	await page.keyboard.press( 'ControlOrMeta+A' );
	await page.keyboard.type( name );
	await page.getByRole( 'option', { name: `${ add }: ${ name }` } ).click();
}

test.describe( 'Venue and organizer details', () => {
	const created = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'datelark' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const path of created ) {
			await requestUtils
				.rest( { method: 'DELETE', path, params: { force: true } } )
				.catch( () => {} );
		}
		await requestUtils.deleteAllUsers();
	} );

	test( 'the venue panel saves, and the event page shows the address', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: 'datelark_venue',
			title: 'Panel Hall',
		} );
		await openContactPanel( page );

		const values = {
			Address: '12 Test Street',
			City: 'Testville',
			'State or region': 'Testshire',
			Postcode: 'TE5 7ED',
			Country: 'Testland',
			Phone: '+44 20 7946 0000',
			Website: 'https://example.com/hall',
		};
		for ( const [ label, value ] of Object.entries( values ) ) {
			await page
				.getByRole( 'textbox', { name: label, exact: true } )
				.fill( value );
		}
		const venueId = await editor.publishPost();
		created.push( `${ VENUES }/${ venueId }` );

		const venue = await requestUtils.rest( {
			path: `${ VENUES }/${ venueId }`,
			params: { context: 'edit' },
		} );
		expect( venue.meta ).toMatchObject( {
			_datelark_address: '12 Test Street',
			_datelark_city: 'Testville',
			_datelark_region: 'Testshire',
			_datelark_postcode: 'TE5 7ED',
			_datelark_country: 'Testland',
			_datelark_phone: '+44 20 7946 0000',
			_datelark_website: 'https://example.com/hall',
		} );

		await page.reload();
		await openContactPanel( page );
		await expect(
			page.getByRole( 'textbox', { name: 'City', exact: true } )
		).toHaveValue( 'Testville' );

		const event = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Panel Hall event',
				status: 'publish',
				meta: {
					_datelark_start: '2031-03-14 19:00:00',
					_datelark_end: '2031-03-14 21:00:00',
					_datelark_venue_id: venueId,
				},
			},
		} );
		created.push( `${ EVENTS }/${ event.id }` );
		await page.goto( event.link );
		await expect(
			page.getByText(
				'12 Test Street, Testville, Testshire, TE5 7ED, Testland'
			)
		).toBeVisible();
	} );

	test( 'a wrong website locks saving until it is fixed', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'datelark_venue',
			title: 'Wrong address hall',
		} );
		await openContactPanel( page );

		const website = page.getByRole( 'textbox', { name: 'Website' } );
		const error = page.getByText(
			'Enter a full web address, starting with https://'
		);
		await website.fill( 'example.com' );
		await expect( error ).toBeVisible();
		await expect.poll( () => isLocked( page ) ).toBe( true );

		await website.fill( 'https://example.com' );
		await expect( error ).toBeHidden();
		await expect.poll( () => isLocked( page ) ).toBe( false );
	} );

	test( 'the organizer panel checks the email and saves', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: 'datelark_organizer',
			title: 'Panel Org',
		} );
		await openContactPanel( page );

		const email = page.getByRole( 'textbox', { name: 'Email' } );
		const error = page.getByText(
			'Enter an email address, such as name@example.com.'
		);
		await email.fill( 'name@example' );
		await expect( error ).toBeVisible();
		await expect.poll( () => isLocked( page ) ).toBe( true );

		await email.fill( 'name@example.com' );
		await expect( error ).toBeHidden();
		await expect.poll( () => isLocked( page ) ).toBe( false );
		await page.getByRole( 'textbox', { name: 'Phone' } ).fill( '0123' );
		await page
			.getByRole( 'textbox', { name: 'Website' } )
			.fill( 'https://example.com/org' );

		const organizerId = await editor.publishPost();
		created.push( `${ ORGANIZERS }/${ organizerId }` );
		const organizer = await requestUtils.rest( {
			path: `${ ORGANIZERS }/${ organizerId }`,
			params: { context: 'edit' },
		} );
		expect( organizer.meta ).toMatchObject( {
			_datelark_phone: '0123',
			_datelark_email: 'name@example.com',
			_datelark_website: 'https://example.com/org',
		} );
	} );

	test( 'a venue and organizer added from an event are published and shown', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: 'datelark_event',
			title: 'Quick add event',
		} );
		await openEventPanel( page );
		await addFromPicker( page, 'Venue', 'Add venue', 'Quick Add Hall' );
		await expect(
			page.getByRole( 'combobox', { name: 'Venue' } )
		).toHaveValue( 'Quick Add Hall' );
		await addFromPicker(
			page,
			'Organizers',
			'Add organizer',
			'Quick Add Org'
		);
		await expect(
			page.getByRole( 'button', { name: 'Remove Quick Add Org' } )
		).toBeVisible();

		const eventId = await editor.publishPost();
		created.push( `${ EVENTS }/${ eventId }` );
		const event = await requestUtils.rest( {
			path: `${ EVENTS }/${ eventId }`,
			params: { context: 'edit' },
		} );
		const venuePath = `${ VENUES }/${ event.meta._datelark_venue_id }`;
		const organizerPath = `${ ORGANIZERS }/${ event.meta._datelark_organizer_ids[ 0 ] }`;
		created.push( venuePath, organizerPath );
		for ( const path of [ venuePath, organizerPath ] ) {
			const record = await requestUtils.rest( { path } );
			expect( record.status ).toBe( 'publish' );
		}

		await page.goto( event.link );
		await expect( page.getByText( 'Quick Add Hall' ) ).toBeVisible();
		await expect( page.getByText( 'Quick Add Org' ) ).toBeVisible();
	} );

	test( 'adding a name while its search runs uses the existing venue', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const name = 'Slow Search Hall';
		const venue = await requestUtils.rest( {
			method: 'POST',
			path: VENUES,
			data: { title: name, status: 'publish' },
		} );
		created.push( `${ VENUES }/${ venue.id }` );

		await admin.createNewPost( { postType: 'datelark_event' } );
		await openEventPanel( page );

		// Hold the answer to the search for the full name.
		let release;
		const held = new Promise( ( resolve ) => {
			release = resolve;
		} );
		await page.route(
			( url ) => url.searchParams.get( 'search' ) === name,
			async ( route ) => {
				await held;
				await route.continue();
			}
		);

		// Another name first, so "Add venue" is offered and selected.
		const picker = page.getByRole( 'combobox', { name: 'Venue' } );
		await picker.click();
		await page.keyboard.press( 'ControlOrMeta+A' );
		await page.keyboard.type( 'Slow Search Hallx' );
		await expect(
			page.getByRole( 'option', { name: 'Add venue: Slow Search Hallx' } )
		).toBeVisible();

		// Then the existing name, and Enter before its search has answered.
		// The list is hidden by now, but Enter still picks "Add venue".
		await page.keyboard.press( 'Backspace' );
		await page.keyboard.press( 'Enter' );
		release();

		await expect( picker ).toHaveValue( name );
		const venues = await requestUtils.rest( {
			path: VENUES,
			params: { search: name, status: 'publish,draft' },
		} );
		venues.forEach( ( { id } ) => created.push( `${ VENUES }/${ id }` ) );
		expect( venues.map( ( { id } ) => id ) ).toEqual( [ venue.id ] );
	} );

	test( 'a contributor gets a draft venue and a note', async ( {
		browser,
		baseURL,
		requestUtils,
	} ) => {
		// A throwaway account on the local tests site, removed in afterAll.
		const login = {
			username: 'datelark-contributor',
			password: `test-${ Date.now() }`,
		};
		await requestUtils.createUser( {
			...login,
			email: 'contributor@example.com',
			roles: [ 'contributor' ],
		} );

		const context = await browser.newContext( {
			baseURL,
			storageState: undefined,
		} );
		const page = await context.newPage();
		await page.goto( '/wp-login.php' );
		await page.locator( '#user_login' ).fill( login.username );
		await page.locator( '#user_pass' ).fill( login.password );
		await page.locator( '#wp-submit' ).click();
		await page.waitForURL( /wp-admin/ );
		await page.goto( '/wp-admin/post-new.php?post_type=datelark_event' );
		await openEventPanel( page );
		await addFromPicker( page, 'Venue', 'Add venue', 'Draft Hall' );
		await expect(
			page
				.locator( '.datelark-event-details__fields' )
				.getByText(
					'Saved as a draft. An editor needs to publish it before it shows on the event page.'
				)
		).toBeVisible();
		await context.close();

		const drafts = await requestUtils.rest( {
			path: VENUES,
			params: { status: 'draft', search: 'Draft Hall' },
		} );
		expect( drafts ).toHaveLength( 1 );
		created.push( `${ VENUES }/${ drafts[ 0 ].id }` );
	} );
} );
