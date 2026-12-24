/**
 * Browser tests for a List view that shows the next events: paging in place,
 * the change of year, "Go to date", search, "+2 more", two calendars, Back,
 * no JavaScript, the editor's settings and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const PAGES = '/wp/v2/pages';

// In-place changes wait for the server's page; the local Docker site can
// take a few seconds under load.
const SERVER = { timeout: 15000 };

/**
 * A day some days from today, as Y-m-d.
 *
 * @param {number} days Days from today.
 * @return {string} Y-m-d.
 */
const dayAhead = ( days ) =>
	new Date( Date.now() + days * 86400000 ).toISOString().slice( 0, 10 );

const block = ( id, more = '' ) =>
	`<!-- wp:datelark/month-calendar {"calendarId":"${ id }","keyword":"Lantern","listShows":"upcoming","listCount":3,"showDateField":true,"showSearch":true,"showSubscribe":false${ more }} /-->`;

test.describe( 'List of the next events', () => {
	const trash = [];
	const urls = {};
	// Two a week, then one more than a year away.
	const days = [ 3, 6, 10, 13, 17, 20, 24, 400 ].map( dayAhead );
	const names = days.map( ( day, i ) => `Lantern walk ${ i + 1 }` );

	const at = ( page, args ) =>
		`${ urls[ page ] }${ urls[ page ].includes( '?' ) ? '&' : '?' }${ args }`;
	const titles = ( calendar ) => calendar.locator( '.datelark-month__name' );
	const heading = ( calendar ) =>
		calendar.locator( '.datelark-month__title' );

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( { timezone_string: 'UTC' } );
		const make = async ( path, data ) => {
			const post = await requestUtils.rest( {
				method: 'POST',
				path,
				data: { status: 'publish', ...data },
			} );
			trash.push( `${ path }/${ post.id }` );
			return post;
		};
		const event = ( title, day, hour = 18 ) =>
			make( EVENTS, {
				title,
				meta: {
					_datelark_start: `${ day } ${ hour }:00:00`,
					_datelark_end: `${ day } ${ hour }:30:00`,
					_datelark_timezone: 'UTC',
				},
			} );
		for ( const [ i, day ] of days.entries() ) {
			await event( names[ i ], day );
		}
		for ( const hour of [ 10, 11, 12 ] ) {
			await event( `Lampion ${ hour }`, days[ 1 ], hour );
		}
		for ( const [ key, content ] of Object.entries( {
			list: block( 'uno', ',"defaultView":"list"' ),
			two:
				block( 'uno', ',"defaultView":"list"' ) +
				block( 'dos', ',"defaultView":"list"' ),
			month: block( 'uno', ',"maxPerDay":1' ).replace(
				'Lantern',
				'Lampion'
			),
		} ) ) {
			const page = await make( PAGES, {
				title: `Next events ${ key }`,
				content,
			} );
			urls[ key ] = page.link;
		}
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

	test( 'turns pages in place, up to next year', async ( { page } ) => {
		await page.goto( urls.list );
		const calendar = page.locator( '.datelark-month' );
		await page.evaluate( () => ( window.datelarkMark = true ) );
		const later = calendar.getByRole( 'link', { name: 'Later events' } );
		const sooner = calendar.getByRole( 'link', { name: 'Sooner events' } );
		await expect( heading( calendar ) ).toHaveText( 'Upcoming events' );
		await expect( titles( calendar ) ).toHaveText( names.slice( 0, 3 ) );
		await expect( sooner ).toHaveAttribute( 'aria-disabled', 'true' );

		await later.click();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 3, 6 ),
			SERVER
		);
		await expect( heading( calendar ) ).toHaveText(
			'Upcoming events, page 2'
		);
		await expect( calendar.getByRole( 'status' ) ).toContainText(
			'Now showing: Upcoming events, page 2'
		);
		await expect( later ).toBeFocused();

		await later.click();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 6 ),
			SERVER
		);
		await expect( later ).toHaveAttribute( 'aria-disabled', 'true' );
		// More than a year away: the heading has its year.
		await expect(
			calendar.locator( '.datelark-month__list-date' ).last()
		).toContainText( days[ 7 ].slice( 0, 4 ) );

		await page.goBack();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 3, 6 ),
			SERVER
		);
		await sooner.click();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 0, 3 ),
			SERVER
		);
		expect( page.url() ).toBe( urls.list );
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );
	} );

	test( '"Go to date" starts the list on that day', async ( { page } ) => {
		await page.goto( at( 'list', 'datelark_listpage_uno=2' ) );
		const calendar = page.locator( '.datelark-month' );
		const field = calendar.getByLabel( 'Go to date' );
		const go = calendar.getByRole( 'button', { name: 'Go', exact: true } );
		await field.fill( days[ 2 ] );
		await go.click();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 2, 5 ),
			SERVER
		);
		await expect( heading( calendar ) ).toContainText( 'Events from' );
		const args = new URL( page.url() ).searchParams;
		expect( args.get( 'datelark_day_uno' ) ).toBe( days[ 2 ] );
		expect( args.get( 'datelark_listpage_uno' ) ).toBeNull();

		// Later pages keep the day; the List link leads back to now.
		await calendar.getByRole( 'link', { name: 'Later events' } ).click();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 5 ),
			SERVER
		);
		await calendar
			.getByRole( 'link', { name: 'List', exact: true } )
			.click();
		await expect( titles( calendar ) ).toHaveText(
			names.slice( 0, 3 ),
			SERVER
		);
		expect( page.url() ).toBe( urls.list );
	} );

	test( 'a search covers every month and starts on page one', async ( {
		page,
	} ) => {
		await page.goto( at( 'list', 'datelark_listpage_uno=2' ) );
		const calendar = page.locator( '.datelark-month' );
		await calendar.getByLabel( 'Search events' ).fill( 'walk 8' );
		await calendar.getByLabel( 'Search events' ).press( 'Enter' );
		await expect( titles( calendar ) ).toHaveText( [ names[ 7 ] ], SERVER );
		await expect( calendar.getByRole( 'status' ) ).toContainText(
			'1 upcoming event matches “walk 8”.'
		);
		expect( page.url() ).not.toContain( 'datelark_listpage' );
	} );

	test( '"+2 more" opens the list on that day', async ( { page } ) => {
		await page.goto(
			at( 'month', `datelark_month_uno=${ days[ 1 ].slice( 0, 7 ) }` )
		);
		const calendar = page.locator( '.datelark-month' );
		await calendar
			.getByRole( 'link', { name: /2 more events on/ } )
			.click();
		await expect( titles( calendar ) ).toHaveText(
			[ 'Lampion 10', 'Lampion 11', 'Lampion 12' ],
			SERVER
		);
		await expect(
			page.locator( `#datelark-uno-${ days[ 1 ] }` )
		).toBeFocused();
		// And back to the month of that day.
		await calendar
			.getByRole( 'link', { name: 'Month', exact: true } )
			.click();
		await expect( calendar ).toHaveClass( /is-view-month/, SERVER );
		await expect(
			calendar.getByRole( 'link', { name: /2 more events on/ } )
		).toBeVisible();
	} );

	test( 'two calendars turn pages on their own', async ( { page } ) => {
		await page.goto( urls.two );
		const [ first, second ] = [ 0, 1 ].map( ( n ) =>
			page.locator( '.datelark-month' ).nth( n )
		);
		await second.getByRole( 'link', { name: 'Later events' } ).click();
		await expect( titles( second ) ).toHaveText(
			names.slice( 3, 6 ),
			SERVER
		);
		await expect( titles( first ) ).toHaveText( names.slice( 0, 3 ) );
	} );

	test( 'has no accessibility problems and fits a phone', async ( {
		page,
	} ) => {
		await page.goto( at( 'list', 'datelark_listpage_uno=2' ) );
		for ( const width of [ 1280, 320 ] ) {
			await page.setViewportSize( { width, height: 800 } );
			const results = await new AxeBuilder( { page } )
				.include( '.datelark-month' )
				.analyze();
			expect( results.violations ).toEqual( [] );
			const header = page.locator( '.datelark-month__header' );
			expect(
				await header.evaluate(
					( row ) => row.scrollWidth - row.clientWidth
				)
			).toBeLessThanOrEqual( 0 );
		}
	} );

	test( 'a new calendar lists the next events, a saved one keeps its month', async ( {
		admin,
		editor,
		page,
	} ) => {
		// A post: WordPress covers a new page with its "Choose a pattern" window.
		await admin.createNewPost( { postType: 'post' } );
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.click();
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( '/event calendar' );
		await page
			.getByRole( 'option', { name: 'Event Calendar (Month)' } )
			.click();
		await expect( editor.canvas.locator( '.datelark-month' ) ).toBeVisible(
			SERVER
		);
		const [ inserted ] = await editor.getBlocks();
		expect( inserted.attributes.listShows ).toBe( 'upcoming' );

		await editor.openDocumentSettingsSidebar();
		const panel = page.getByRole( 'region', { name: 'Editor settings' } );
		await expect( panel.getByLabel( 'List shows' ) ).toHaveValue(
			'upcoming'
		);
		const count = panel.getByRole( 'spinbutton', {
			name: 'Events per list page',
		} );
		await expect( count ).toHaveValue( '10' );
		await panel.getByLabel( 'List shows' ).selectOption( 'month' );
		await expect( count ).toHaveCount( 0 );

		await editor.setContent(
			'<!-- wp:datelark/month-calendar {"calendarId":"old"} /-->'
		);
		const [ saved ] = await editor.getBlocks();
		expect( saved.attributes.listShows ).toBe( 'month' );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'pages and the date field are normal addresses', async ( {
			page,
		} ) => {
			await page.goto( urls.list );
			const calendar = page.locator( '.datelark-month' );
			await calendar
				.getByRole( 'link', { name: 'Later events' } )
				.click();
			await expect( titles( calendar ) ).toHaveText(
				names.slice( 3, 6 )
			);
			await expect(
				page.locator( 'meta[name="robots"]' )
			).toHaveAttribute( 'content', /noindex/ );

			await calendar.getByLabel( 'Go to date' ).fill( days[ 5 ] );
			await calendar
				.getByRole( 'button', { name: 'Go', exact: true } )
				.click();
			await expect( titles( calendar ) ).toHaveText( names.slice( 5 ) );
		} );
	} );
} );
