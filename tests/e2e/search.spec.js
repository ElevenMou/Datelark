/**
 * Browser tests for the search box of the Event Calendar and Upcoming Events
 * blocks: searching in place in every view, keyboard use, Back, clearing,
 * several blocks on a page, no JavaScript, and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const VENUES = '/wp/v2/datelark_venue';
const PAGES = '/wp/v2/pages';

// In-place changes wait for the server's page; the local Docker site can
// take a few seconds under load.
const SERVER = { timeout: 15000 };

/**
 * A month some months from now, as Y-m.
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

const SUBSCRIBE_OFF = '"showSubscribe":false';
const CALENDAR = `<!-- wp:datelark/month-calendar {"calendarId":"srch","showSearch":true,${ SUBSCRIBE_OFF }} /-->`;
const LIST = `<!-- wp:datelark/upcoming-list {"listId":"one","count":2,"showSearch":true,${ SUBSCRIBE_OFF }} /-->`;
const PLAIN = `<!-- wp:datelark/upcoming-list {"listId":"two","count":20,${ SUBSCRIBE_OFF }} /-->`;

test.describe( 'Search box', () => {
	const next = monthAhead( 1 );
	const later = monthAhead( 3 );
	const trash = [];
	const urls = {};

	/**
	 * A page's address with extra query arguments.
	 *
	 * @param {string} page Page key.
	 * @param {string} args Query string without "?".
	 * @return {string} Address.
	 */
	const at = ( page, args ) =>
		`${ urls[ page ] }${ urls[ page ].includes( '?' ) ? '&' : '?' }${ args }`;

	const MONTH = `datelark_month_srch=${ next }`;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( {
			timezone_string: 'UTC',
			start_of_week: 1,
		} );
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
			title: 'Quayside Zorbhall',
			meta: { _datelark_city: 'Zorbville' },
		} );
		const event = ( title, day, meta = {} ) =>
			make( EVENTS, {
				title,
				meta: {
					_datelark_start: `${ day } 19:00:00`,
					_datelark_end: `${ day } 21:00:00`,
					_datelark_timezone: 'UTC',
					...meta,
				},
			} );
		await event( 'Zorbjazz evening', `${ next }-10` );
		await event( 'Zorbjazz brunch', `${ next }-11` );
		await event( 'Zorbjazz picnic', `${ next }-12` );
		await event( 'Zorbchess club', `${ next }-10`, {
			_datelark_venue_id: venue.id,
		} );
		await event( 'Zorbopera gala', `${ later }-15` );
		for ( const [ key, content ] of Object.entries( {
			calendar: CALENDAR,
			list: LIST,
			both: CALENDAR + LIST + PLAIN,
		} ) ) {
			const page = await make( PAGES, {
				title: `Search ${ key }`,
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

	for ( const [ view, args ] of Object.entries( {
		month: MONTH,
		list: `${ MONTH }&datelark_view_srch=list`,
		summary: `${ MONTH }&datelark_view_srch=summary`,
		day: `datelark_view_srch=day&datelark_day_srch=${ next }-10`,
	} ) ) {
		test( `searches in place in the ${ view } view, by keyboard`, async ( {
			page,
		} ) => {
			await page.goto( at( 'calendar', args ) );
			const calendar = page.locator( '.datelark-month' );
			const chess = calendar
				.getByRole( 'link', { name: /Zorbchess club/ } )
				.first();
			const jazz = calendar
				.getByRole( 'link', { name: /Zorbjazz evening/ } )
				.first();
			await expect( chess ).toBeVisible();
			await page.evaluate( () => ( window.datelarkMark = true ) );

			const field = calendar.getByLabel( 'Search events' );
			await field.focus();
			await page.keyboard.type( 'zorbjazz' );
			await page.keyboard.press( 'Enter' );
			await expect( chess ).toHaveCount( 0, SERVER );
			await expect( jazz ).toBeVisible();
			await expect( page ).toHaveURL( /datelark_search=zorbjazz/ );
			await expect( field ).toBeFocused();
			await expect( calendar.getByRole( 'status' ) ).toContainText(
				view === 'day'
					? '1 event matches “zorbjazz”.'
					: '3 events match “zorbjazz”.'
			);
			// Still in the same view and month or day.
			for ( const part of args.split( '&' ) ) {
				expect( page.url() ).toContain( part );
			}

			// Enter, Tab to the button, Tab to the clear link.
			await page.keyboard.press( 'Tab' );
			await expect(
				calendar.getByRole( 'button', { name: 'Search' } )
			).toBeFocused();
			await page.keyboard.press( 'Tab' );
			const clear = calendar.getByRole( 'link', {
				name: 'Clear search',
			} );
			await expect( clear ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await expect( chess ).toBeVisible( SERVER );
			await expect( field ).toBeFocused();
			await expect( field ).toHaveValue( '' );
			await expect( clear ).toBeHidden();
			expect( page.url() ).not.toContain( 'datelark_search' );
			expect( await page.evaluate( () => window.datelarkMark ) ).toBe(
				true
			);
		} );
	}

	test( 'finds events by venue and city', async ( { page } ) => {
		for ( const term of [ 'quayside', 'zorbville' ] ) {
			await page.goto(
				at( 'calendar', `${ MONTH }&datelark_search=${ term }` )
			);
			const grid = page.locator( '.datelark-month__grid' );
			await expect( grid.getByText( 'Zorbchess club' ) ).toBeVisible();
			await expect( grid.getByText( /Zorbjazz/ ) ).toHaveCount( 0 );
		}
	} );

	test( 'keeps the search between months, and Back restores it', async ( {
		page,
	} ) => {
		await page.goto( at( 'calendar', MONTH ) );
		const calendar = page.locator( '.datelark-month' );
		const field = calendar.getByLabel( 'Search events' );
		await field.fill( 'zorbopera' );
		await calendar.getByRole( 'button', { name: 'Search' } ).click();
		const more = calendar
			.locator( '.datelark-month__grid-note' )
			.getByRole( 'link', { name: /^Next match/ } );
		await expect( more ).toBeVisible( SERVER );
		await more.click();
		await expect(
			calendar.locator( '.datelark-month__grid' )
		).toContainText( 'Zorbopera gala', SERVER );
		expect( page.url() ).toContain( `datelark_month_srch=${ later }` );
		await expect( field ).toHaveValue( 'zorbopera' );

		// A new search stays on the month now shown.
		await field.fill( 'zorbjazz' );
		await field.press( 'Enter' );
		await expect( page ).toHaveURL( /datelark_search=zorbjazz/, SERVER );
		await expect( calendar.getByRole( 'status' ) ).toContainText(
			'no events match “zorbjazz”.',
			SERVER
		);
		expect( page.url() ).toContain( `datelark_month_srch=${ later }` );

		await page.goBack();
		await expect( field ).toHaveValue( 'zorbopera', SERVER );
		await page.goBack();
		await page.goBack();
		await expect( field ).toHaveValue( '', SERVER );
	} );

	test( 'list: searches in place and starts on page one', async ( {
		page,
	} ) => {
		await page.goto( at( 'list', 'datelark_list_one=2' ) );
		const list = page.locator( '.datelark-list' );
		await page.evaluate( () => ( window.datelarkMark = true ) );
		const field = list.getByLabel( 'Search events' );
		await field.fill( 'zorbjazz' );
		await field.press( 'Enter' );
		await expect( list.getByRole( 'status' ) ).toHaveText(
			'3 upcoming events match “zorbjazz”.',
			SERVER
		);
		await expect( list ).toContainText( 'Zorbjazz evening' );
		await expect( list ).not.toContainText( 'Zorbjazz picnic' );
		await expect( field ).toBeFocused();
		expect( page.url() ).not.toContain( 'datelark_list' );

		await field.fill( 'nothing like zorb' );
		await field.press( 'Enter' );
		await expect( list.getByRole( 'status' ) ).toHaveText(
			'No upcoming events match “nothing like zorb”.',
			SERVER
		);
		await list.getByRole( 'link', { name: 'Clear search' } ).click();
		await expect( list.getByRole( 'status' ) ).toHaveText( '', SERVER );
		expect( await page.evaluate( () => window.datelarkMark ) ).toBe( true );
	} );

	test( 'every block with a box follows one search', async ( { page } ) => {
		await page.goto( at( 'both', MONTH ) );
		const boxes = page.getByLabel( 'Search events' );
		await expect( boxes ).toHaveCount( 2 );
		await boxes.first().fill( 'zorbopera' );
		await boxes.first().press( 'Enter' );
		const lists = page.locator( '.datelark-list' );
		await expect( lists.first().getByRole( 'status' ) ).toHaveText(
			'1 upcoming event matches “zorbopera”.',
			SERVER
		);
		await expect( boxes.last() ).toHaveValue( 'zorbopera' );
		await expect( lists.first() ).not.toContainText( 'Zorbjazz' );
		// The list without a box shows everything.
		await expect( lists.last() ).toContainText( 'Zorbjazz evening' );
		await page.reload();
		await expect( lists.last() ).toContainText( 'Zorbjazz evening' );
	} );

	test( 'hides behind the Pro filter bar search field', async ( {
		page,
	} ) => {
		await page.goto( at( 'calendar', MONTH ) );
		const form = page.locator( '.datelark-search' );
		await expect( form ).toBeVisible();
		await page.evaluate( () =>
			document.body.insertAdjacentHTML(
				'afterbegin',
				'<form class="datelark-filter"><p class="is-search"></p></form>'
			)
		);
		await expect( form ).toBeHidden();
	} );

	test( 'has no accessibility problems and fits a phone', async ( {
		page,
	} ) => {
		await page.goto(
			at( 'both', `${ MONTH }&datelark_search=nothing-like-zorb` )
		);
		for ( const width of [ 1280, 320 ] ) {
			await page.setViewportSize( { width, height: 800 } );
			const results = await new AxeBuilder( { page } )
				.include( '.datelark-month' )
				.include( '.datelark-list' )
				.analyze();
			expect( results.violations ).toEqual( [] );
			const overflow = await page
				.locator( '.datelark-search' )
				.first()
				.evaluate( ( form ) => form.scrollWidth - form.clientWidth );
			expect( overflow ).toBeLessThanOrEqual( 0 );
		}
	} );

	test( 'new blocks start with the search box', async ( {
		admin,
		editor,
		page,
	} ) => {
		// A post, not a page: a moment after a new page opens, WordPress covers
		// the editor with its "Choose a pattern" window.
		await admin.createNewPost( { postType: 'post' } );
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.click();
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( '/upcoming events' );
		await page.getByRole( 'option', { name: 'Upcoming Events' } ).click();
		await expect
			.poll( async () => ( await editor.getBlocks() )[ 0 ] )
			.toMatchObject( {
				name: 'datelark/upcoming-list',
				attributes: { showSearch: true },
			} );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'the form loads the searched page', async ( { page } ) => {
			await page.goto(
				at( 'both', `${ MONTH }&datelark_list_one=2&lang=x` )
			);
			const calendar = page.locator( '.datelark-month' );
			await calendar.getByLabel( 'Search events' ).fill( 'zorbopera' );
			await calendar.getByRole( 'button', { name: 'Search' } ).click();
			await expect( page ).toHaveURL( /datelark_search=zorbopera/ );
			expect( page.url() ).toContain( MONTH );
			expect( page.url() ).toContain( 'lang=x' );
			expect( page.url() ).not.toContain( 'datelark_list_one' );
			await expect(
				calendar.locator( '.datelark-month__grid-note' )
			).toContainText( 'no events match “zorbopera”.' );
			await expect(
				page.locator( '.datelark-list' ).first()
			).toContainText( '1 upcoming event matches “zorbopera”.' );

			await calendar
				.getByRole( 'link', { name: 'Clear search' } )
				.click();
			await expect( page ).not.toHaveURL( /datelark_search/ );
			await expect( calendar ).toContainText( 'Zorbjazz evening' );
		} );
	} );
} );
