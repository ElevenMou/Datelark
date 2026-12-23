/**
 * Browser tests for "Change this and later dates": split a weekly event by
 * keyboard, change the time, publish, look at the calendar, and undo it.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const DAY = 24 * 60 * 60 * 1000;

/**
 * Y-m-d of the day a number of weeks after tomorrow.
 *
 * @param {number} weeks Weeks.
 * @return {string} Y-m-d.
 */
const week = ( weeks ) =>
	new Date( Date.now() + DAY + weeks * 7 * DAY ).toISOString().slice( 0, 10 );

/**
 * Opens the settings sidebar and the Event details panel.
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

test.describe( 'Change this and later dates', () => {
	const days = [ 0, 1, 2, 3 ].map( week );
	let event;
	let part = 0;
	let post;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( {
			date_format: 'Y-m-d',
			time_format: 'H:i',
			timezone_string: 'UTC',
		} );
		event = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Split Test Choir',
				status: 'publish',
				meta: {
					_datelark_start: `${ days[ 0 ] } 19:00:00`,
					_datelark_end: `${ days[ 0 ] } 20:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_rrule: 'FREQ=WEEKLY;COUNT=4',
				},
			},
		} );
		post = await requestUtils.createPost( {
			title: 'Split list test',
			status: 'publish',
			content:
				'<!-- wp:datelark/upcoming-list {"listId":"split","count":50} /-->',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( {
			date_format: 'F j, Y',
			time_format: 'g:i a',
		} );
		for ( const path of [
			`${ EVENTS }/${ event.id }`,
			...( part ? [ `${ EVENTS }/${ part }` ] : [] ),
			`/wp/v2/posts/${ post.id }`,
		] ) {
			await requestUtils
				.rest( { method: 'DELETE', path, params: { force: true } } )
				.catch( () => {} );
		}
	} );

	test( 'splits by keyboard, changes the time, publishes and undoes it', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Starts of the choir's dates, as visitors get them.
		const starts = async () =>
			(
				await requestUtils.rest( {
					path: '/datelark/v1/occurrences',
					params: {
						start: week( -1 ),
						end: week( 5 ),
						search: 'Split Test Choir',
						per_page: 50,
					},
				} )
			).map( ( row ) => row.start_local.slice( 0, 16 ) );
		const old = days.map( ( day ) => `${ day } 19:00` );
		expect( await starts() ).toEqual( old );

		await admin.editPost( event.id );
		await openPanel( page );
		const buttons = page.getByRole( 'button', {
			name: /^Change this and later dates, from /,
		} );
		// Offered on every date but the first.
		await expect( buttons ).toHaveCount( 3 );
		const button = page.getByRole( 'button', {
			name: new RegExp(
				`^Change this and later dates, from .*${ days[ 2 ] }`
			),
		} );
		await button.focus();
		await expect( button ).toBeFocused();
		await Promise.all( [
			page.waitForURL(
				( url ) =>
					url.searchParams.has( 'post' ) &&
					url.searchParams.get( 'post' ) !== String( event.id )
			),
			page.keyboard.press( 'Enter' ),
		] );
		part = Number( new URL( page.url() ).searchParams.get( 'post' ) );

		await openPanel( page );
		const note = page
			.locator( '.datelark-event-details .components-notice__content' )
			.filter( { hasText: 'This event continues' } );
		await expect( note ).toContainText(
			`This event continues “Split Test Choir” from ${ days[ 2 ] }.`
		);
		await expect( note ).toContainText(
			'Until then, visitors see the old dates.'
		);
		await expect(
			note.getByRole( 'link', { name: 'Open the event before' } )
		).toHaveAttribute( 'href', new RegExp( `post=${ event.id }&` ) );
		expect( await starts() ).toEqual( old );

		// Accessibility of the panel with the note and the three buttons per date.
		await expect( buttons ).toHaveCount( 1 );
		const axe = await new AxeBuilder( { page } )
			.include( '.datelark-event-details' )
			.withTags( [
				'wcag2a',
				'wcag2aa',
				'wcag21a',
				'wcag21aa',
				'wcag22aa',
			] )
			.analyze();
		expect(
			axe.violations.map(
				( { id, nodes } ) => `${ id }: ${ nodes[ 0 ].html }`
			)
		).toEqual( [] );

		// The later dates move to 18:00.
		await page.evaluate( ( day ) => {
			const { dispatch, select } = window.wp.data;
			dispatch( 'core/editor' ).editPost( {
				meta: {
					...select( 'core/editor' ).getEditedPostAttribute( 'meta' ),
					_datelark_start: `${ day } 18:00:00`,
					_datelark_end: `${ day } 19:00:00`,
				},
				status: 'publish',
			} );
			return dispatch( 'core/editor' ).savePost();
		}, days[ 2 ] );
		await expect
			.poll( starts )
			.toEqual( [
				old[ 0 ],
				old[ 1 ],
				`${ days[ 2 ] } 18:00`,
				`${ days[ 3 ] } 18:00`,
			] );
		await expect( note ).not.toContainText( 'Until then' );

		// Visitors see four dates, two at the new time.
		await page.goto( post.link );
		const list = page.locator( '.datelark-list' ).first();
		await expect( list.getByText( 'Split Test Choir' ) ).toHaveCount( 4 );
		await expect( list.getByText( /18:00/ ) ).toHaveCount( 2 );

		// An old address of a later date leads to the new event, with pretty and plain permalinks.
		const dated = new URL( event.link );
		if ( dated.search ) {
			dated.searchParams.set( 'datelark_date', days[ 3 ] );
		} else {
			dated.pathname += `${ days[ 3 ] }/`;
		}
		const response = await page.goto( dated.href );
		expect( response.status() ).toBe( 200 );
		expect( page.url() ).toContain( days[ 3 ] );
		expect( page.url() ).not.toBe( dated.href );

		// The first event's page leads to it as well.
		await page.goto( event.link );
		const row = page
			.locator( '.datelark-details__item' )
			.filter( { hasText: 'Continues' } );
		await expect( row ).toContainText( `From ${ days[ 2 ] }: ` );
		await row.getByRole( 'link', { name: 'Split Test Choir' } ).click();
		await expect( page.locator( `.postid-${ part }` ) ).toHaveCount( 1 );

		// The first event says how it goes on, and shows its two dates only.
		await admin.editPost( event.id );
		await openPanel( page );
		await expect(
			page.locator(
				'.datelark-event-details .components-notice__content'
			)
		).toContainText(
			`From ${ days[ 2 ] } this event continues as “Split Test Choir”.`
		);
		await expect(
			page
				.locator( '.datelark-dates__list' )
				.first()
				.getByRole( 'listitem' )
		).toHaveCount( 2 );

		// In the Trash, the change is gone.
		await requestUtils.rest( {
			method: 'DELETE',
			path: `${ EVENTS }/${ part }`,
		} );
		expect( await starts() ).toEqual( old );
	} );
} );
