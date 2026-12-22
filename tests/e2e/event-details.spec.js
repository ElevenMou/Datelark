/**
 * Browser tests for the Event details panel and the events list.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const EVENTS = '/wp/v2/datelark_event';

/**
 * Deletes posts for good, ignoring ones already gone.
 *
 * @param {Object}   requestUtils Request helpers.
 * @param {string}   path         REST collection path.
 * @param {number[]} ids          Post IDs.
 */
async function removePosts( requestUtils, path, ids ) {
	for ( const id of ids ) {
		await requestUtils
			.rest( {
				method: 'DELETE',
				path: `${ path }/${ id }`,
				params: { force: true },
			} )
			.catch( () => {} );
	}
}

/**
 * Opens the settings sidebar and the Event details panel.
 *
 * Uses the editor's data stores rather than button labels, because the
 * labels are translated when the site is in French or Arabic.
 *
 * @param {Object} page Page.
 */
async function openPanel( page ) {
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/interface' ).enableComplementaryArea(
			'core',
			'edit-post/document'
		);
		const panel = 'datelark-event-details/datelark-event-details';
		if ( ! select( 'core/editor' ).isEditorPanelOpened( panel ) ) {
			dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
		}
	} );
	await page
		.locator( '.datelark-event-details__fields' )
		.waitFor( { state: 'visible' } );
}

/**
 * Replaces the text of a field using the keyboard only.
 *
 * @param {Object} page    Page.
 * @param {Object} locator Field.
 * @param {string} text    New text.
 */
async function typeInto( page, locator, text ) {
	await locator.focus();
	await page.keyboard.press( 'ControlOrMeta+A' );
	await page.keyboard.type( text );
}

test.describe( 'Event details panel', () => {
	const created = { events: [], venues: [], organizers: [] };

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'datelark' );
		// A 24 hour clock and a plain date format keep the checks simple.
		await requestUtils.updateSiteSettings( {
			date_format: 'Y-m-d',
			time_format: 'H:i',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await removePosts( requestUtils, EVENTS, created.events );
		await removePosts(
			requestUtils,
			'/wp/v2/datelark_venue',
			created.venues
		);
		await removePosts(
			requestUtils,
			'/wp/v2/datelark_organizer',
			created.organizers
		);
		await requestUtils.updateSiteSettings( {
			date_format: 'F j, Y',
			time_format: 'g:i a',
		} );
	} );

	test( 'fills every field by keyboard, saves and reloads', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const venue = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/datelark_venue',
			data: { title: 'Datelark Test Hall', status: 'publish' },
		} );
		const organizer = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/datelark_organizer',
			data: { title: 'Datelark Test Org', status: 'publish' },
		} );
		created.venues.push( venue.id );
		created.organizers.push( organizer.id );

		await admin.createNewPost( {
			postType: 'datelark_event',
			title: 'Keyboard event',
		} );
		await openPanel( page );

		// Start: typed boxes in the date picker. The end follows (+1 hour).
		const startButton = page.getByRole( 'button', { name: /^Starts/ } );
		await startButton.focus();
		await page.keyboard.press( 'Enter' );
		await typeInto(
			page,
			page.getByRole( 'spinbutton', { name: 'Day' } ),
			'10'
		);
		await page.keyboard.press( 'Tab' );
		await typeInto(
			page,
			page.getByRole( 'spinbutton', { name: 'Year' } ),
			'2031'
		);
		await page.keyboard.press( 'Tab' );
		await typeInto(
			page,
			page.getByRole( 'spinbutton', { name: 'Hours' } ),
			'19'
		);
		await page.keyboard.press( 'Tab' );
		await typeInto(
			page,
			page.getByRole( 'spinbutton', { name: 'Minutes' } ),
			'30'
		);
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Escape' );
		await expect( startButton ).toContainText( '2031-' );
		await expect( startButton ).toContainText( '-10 19:30' );

		// Time zone.
		await typeInto(
			page,
			page.getByRole( 'combobox', { name: 'Time zone' } ),
			'London'
		);
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Enter' );

		// Venue, found by search.
		await typeInto(
			page,
			page.getByRole( 'combobox', { name: 'Venue' } ),
			'Datelark Test Hall'
		);
		await expect(
			page.getByRole( 'option', {
				name: 'Datelark Test Hall',
				exact: true,
			} )
		).toBeVisible();
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Enter' );

		await typeInto(
			page,
			page.getByRole( 'textbox', { name: 'Online meeting link' } ),
			'https://example.com/meet'
		);

		// Organizer, found by search.
		await typeInto(
			page,
			page.getByRole( 'combobox', { name: 'Organizers' } ),
			'Datelark Test Org'
		);
		await expect(
			page.getByRole( 'option', {
				name: 'Datelark Test Org',
				exact: true,
			} )
		).toBeVisible();
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByRole( 'button', { name: 'Remove Datelark Test Org' } )
		).toBeVisible();

		// Status: one step down the list is "Cancelled".
		await page.getByRole( 'combobox', { name: 'Status' } ).focus();
		await page.keyboard.press( 'ArrowDown' );

		await typeInto(
			page,
			page.getByRole( 'textbox', { name: 'Cost' } ),
			'Free'
		);
		await typeInto(
			page,
			page.getByRole( 'textbox', { name: 'Event website' } ),
			'https://example.com/event'
		);

		const postId = await editor.publishPost();
		created.events.push( postId );

		const event = await requestUtils.rest( {
			path: `${ EVENTS }/${ postId }`,
			params: { context: 'edit' },
		} );
		const { meta } = event;
		expect( meta._datelark_start ).toMatch( /^2031-\d{2}-10 19:30:00$/ );
		expect( meta._datelark_end ).toMatch( /^2031-\d{2}-10 20:30:00$/ );
		expect( meta._datelark_timezone ).toBe( 'Europe/London' );
		expect( meta._datelark_venue_id ).toBe( venue.id );
		expect( meta._datelark_organizer_ids ).toEqual( [ organizer.id ] );
		expect( meta._datelark_online_url ).toBe( 'https://example.com/meet' );
		expect( meta._datelark_status ).toBe( 'cancelled' );
		expect( meta._datelark_cost ).toBe( 'Free' );
		expect( meta._datelark_url ).toBe( 'https://example.com/event' );

		// After a reload the panel shows the same values.
		await page.reload();
		await openPanel( page );
		await expect(
			page.getByRole( 'button', { name: /^Starts/ } )
		).toContainText( '-10 19:30' );
		await expect(
			page.getByRole( 'combobox', { name: 'Venue' } )
		).toHaveValue( 'Datelark Test Hall' );
		await expect(
			page.getByRole( 'combobox', { name: 'Status' } )
		).toHaveValue( 'cancelled' );
		await expect(
			page.getByRole( 'button', { name: 'Remove Datelark Test Org' } )
		).toBeVisible();
	} );

	test( 'an end before the start shows an error and locks saving', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( {
			postType: 'datelark_event',
			title: 'Backwards event',
		} );
		await openPanel( page );

		const endButton = page.getByRole( 'button', { name: /^Ends/ } );
		await endButton.focus();
		await page.keyboard.press( 'Enter' );
		await typeInto(
			page,
			page.getByRole( 'spinbutton', { name: 'Year' } ),
			'2001'
		);
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Escape' );

		await expect(
			page.getByText( 'The event cannot end before it starts.' )
		).toBeVisible();
		// The editor's own save lock: Save and Publish stay off until fixed.
		await expect
			.poll( () =>
				page.evaluate( () =>
					window.wp.data.select( 'core/editor' ).isPostSavingLocked()
				)
			)
			.toBe( true );
	} );
} );

test.describe( 'Dates in other languages', () => {
	let eventId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		const event = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Language event',
				status: 'publish',
				meta: {
					_datelark_start: '2027-03-14 19:00:00',
					_datelark_end: '2027-03-14 21:00:00',
				},
			},
		} );
		eventId = event.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( {
			language: '',
			date_format: 'F j, Y',
			time_format: 'g:i a',
		} );
		await removePosts( requestUtils, EVENTS, [ eventId ] );
	} );

	for ( const [ locale, month ] of [
		[ 'fr_FR', 'mars' ],
		[ 'ar', 'مارس' ],
	] ) {
		test( `shows month names in ${ locale }`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const settings = await requestUtils
				.updateSiteSettings( {
					language: locale,
					date_format: 'j F Y',
					time_format: 'H:i',
				} )
				.catch( () => ( {} ) );
			// The tests site installs these languages when it starts (.wp-env.test.json).
			test.skip(
				settings.language !== locale,
				`The ${ locale } language pack is not installed on this site.`
			);

			await admin.editPost( eventId );
			await openPanel( page );
			// In French the button label is "Commence", in Arabic it is translated too,
			// so look for the date text inside the panel instead of the label.
			await expect(
				page.locator( '.datelark-date-field__toggle' ).first()
			).toContainText( month );
		} );
	}
} );

test.describe( 'Events list', () => {
	const ids = [];

	test.afterAll( async ( { requestUtils } ) => {
		await removePosts( requestUtils, EVENTS, ids );
	} );

	test( 'Upcoming shows future events and hides past ones', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		for ( const [ title, start, end ] of [
			[
				'List future event',
				'2031-05-01 10:00:00',
				'2031-05-01 12:00:00',
			],
			[ 'List past event', '2001-05-01 10:00:00', '2001-05-01 12:00:00' ],
		] ) {
			const event = await requestUtils.rest( {
				method: 'POST',
				path: EVENTS,
				data: {
					title,
					status: 'publish',
					meta: { _datelark_start: start, _datelark_end: end },
				},
			} );
			ids.push( event.id );
		}

		await admin.visitAdminPage(
			'edit.php',
			'post_type=datelark_event&datelark_when=upcoming'
		);
		await expect(
			page.getByRole( 'link', { name: 'Upcoming' } )
		).toHaveAttribute( 'aria-current', 'page' );
		await expect(
			page.locator( '#the-list .row-title', {
				hasText: 'List future event',
			} )
		).toBeVisible();
		await expect(
			page.locator( '#the-list .row-title', {
				hasText: 'List past event',
			} )
		).toHaveCount( 0 );
		await expect(
			page
				.locator( 'thead' )
				.getByRole( 'columnheader', { name: 'When' } )
		).toBeVisible();
	} );
} );
