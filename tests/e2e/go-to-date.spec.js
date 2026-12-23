/**
 * Browser tests for the calendar's "Go to date" field: every view, by mouse
 * and keyboard, with a search, two calendars on a page, Back, no JavaScript,
 * a browser in another language, right to left, and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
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

/**
 * A month as the calendar's heading shows it.
 *
 * @param {string} month Y-m.
 * @return {string} For example "March 2027".
 */
const heading = ( month ) =>
	new Date( `${ month }-01T00:00:00Z` ).toLocaleDateString( 'en-US', {
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	} );

const block = ( id, more = '' ) =>
	`<!-- wp:datelark/month-calendar {"calendarId":"${ id }","showDateField":true,"showSearch":true,"showSubscribe":false${ more }} /-->`;

test.describe( 'Go to date', () => {
	const now = monthAhead( 0 );
	const next = monthAhead( 1 );
	const later = monthAhead( 3 );
	const last = monthAhead( 5 );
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
		for ( const [ title, month ] of [
			[ 'Kiteflying morning', next ],
			[ 'Kiteflying gala', later ],
			[ 'Kiteflying finals', last ],
		] ) {
			await make( EVENTS, {
				title,
				meta: {
					_datelark_start: `${ month }-15 19:00:00`,
					_datelark_end: `${ month }-15 21:00:00`,
					_datelark_timezone: 'UTC',
				},
			} );
		}
		for ( const [ key, content ] of Object.entries( {
			one: block( 'uno' ),
			two: block( 'uno' ) + block( 'dos' ),
		} ) ) {
			const page = await make( PAGES, {
				title: `Date field ${ key }`,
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

	for ( const view of [ 'month', 'list', 'summary' ] ) {
		test( `opens the month in the ${ view } view`, async ( { page } ) => {
			await page.goto( at( 'one', `datelark_view_uno=${ view }` ) );
			const calendar = page.locator( '.datelark-month' );
			const title = calendar.locator( '.datelark-month__title' );
			await page.evaluate( () => ( window.datelarkMark = true ) );
			const field = calendar.getByLabel( 'Go to date' );
			const go = calendar.getByRole( 'button', {
				name: 'Go',
				exact: true,
			} );

			// Choosing a date does not move the calendar yet.
			await field.fill( `${ later }-20` );
			await expect( title ).toHaveText( heading( now ) );
			await go.click();
			await expect( title ).toHaveText( heading( later ), SERVER );
			await expect( calendar.getByRole( 'status' ) ).toContainText(
				`Now showing ${ heading( later ) }`
			);
			await expect(
				calendar
					.getByRole( 'link', { name: /Kiteflying gala/ } )
					.first()
			).toBeVisible();
			await expect( go ).toBeFocused();
			await expect( field ).toHaveValue( '' );
			// The month's normal address, still in the same view.
			const args = new URL( page.url() ).searchParams;
			expect( args.get( 'datelark_month_uno' ) ).toBe( later );
			expect( args.get( 'datelark_view_uno' ) ).toBe(
				view === 'month' ? null : view
			);

			// This month needs no argument.
			await field.fill( `${ now }-10` );
			await go.click();
			await expect( title ).toHaveText( heading( now ), SERVER );
			expect( page.url() ).not.toContain( 'datelark_month' );

			await page.goBack();
			await expect( title ).toHaveText( heading( later ), SERVER );
			await expect( field ).toHaveValue( '' );
			expect( await page.evaluate( () => window.datelarkMark ) ).toBe(
				true
			);
		} );
	}

	test( 'opens the day in the day view, also after a view change', async ( {
		page,
	} ) => {
		await page.goto( urls.one );
		const calendar = page.locator( '.datelark-month' );
		await calendar
			.getByRole( 'link', { name: 'Day', exact: true } )
			.click();
		await expect( calendar ).toHaveClass( /is-view-day/, SERVER );
		await calendar.getByLabel( 'Go to date' ).fill( `${ later }-15` );
		await calendar.getByLabel( 'Go to date' ).press( 'Enter' );
		await expect( page ).toHaveURL(
			new RegExp( `datelark_day_uno=${ later }-15` ),
			SERVER
		);
		await expect( calendar ).toContainText( 'Kiteflying gala', SERVER );
		expect( page.url() ).not.toContain( 'datelark_month' );
	} );

	test( 'works by keyboard and moves only on Enter', async ( { page } ) => {
		await page.goto( urls.one );
		const calendar = page.locator( '.datelark-month' );
		const title = calendar.locator( '.datelark-month__title' );
		const field = calendar.getByLabel( 'Go to date' );
		await field.focus();
		const [ year, month ] = later.split( '-' );
		await page.keyboard.type( `${ month }20${ year }` );
		await expect( field ).toHaveValue( `${ later }-20` );
		await expect( title ).toHaveText( heading( now ) );
		await page.keyboard.press( 'Enter' );
		await expect( title ).toHaveText( heading( later ), SERVER );
		await expect( field ).toBeFocused();

		// The month already shown: no new address, but it is said again.
		const before = page.url();
		const status = calendar.getByRole( 'status' );
		await status.evaluate( ( node ) => {
			window.datelarkSaid = [];
			new window.MutationObserver( () => {
				if ( node.textContent ) {
					window.datelarkSaid.push( node.textContent );
				}
			} ).observe( node, {
				childList: true,
				characterData: true,
				subtree: true,
			} );
		} );
		// Back into the field: the browser left the caret in the year.
		await field.blur();
		await field.focus();
		await page.keyboard.type( `${ month }05${ year }` );
		await page.keyboard.press( 'Enter' );
		await expect
			.poll( () => page.evaluate( () => window.datelarkSaid ) )
			.toEqual( [ `Now showing ${ heading( later ) }` ] );
		expect( page.url() ).toBe( before );
	} );

	test( 'stays where it is without a date or outside the limits', async ( {
		page,
	} ) => {
		await page.goto( urls.one );
		const calendar = page.locator( '.datelark-month' );
		const field = calendar.getByLabel( 'Go to date' );
		const go = calendar.getByRole( 'button', { name: 'Go', exact: true } );
		await expect( field ).toHaveAttribute(
			'max',
			new RegExp( `^${ last }|^2` )
		);
		await go.click();
		expect( page.url() ).toBe( urls.one );
		await field.fill( '2199-01-01' );
		await go.click();
		expect(
			await field.evaluate( ( input ) => input.validity.rangeOverflow )
		).toBe( true );
		await expect( calendar.locator( '.datelark-month__title' ) ).toHaveText(
			heading( now )
		);
		expect( page.url() ).toBe( urls.one );
	} );

	test( 'stays where it is when the browser does not check', async ( {
		page,
	} ) => {
		const start = at( 'one', `datelark_month_uno=${ later }` );
		await page.goto( start );
		const calendar = page.locator( '.datelark-month' );
		const field = calendar.getByLabel( 'Go to date' );
		await field.evaluate( ( input ) => ( input.form.noValidate = true ) );
		for ( const value of [ '', '20/03/2027' ] ) {
			// What an old browser's text field would hand over.
			await field.evaluate(
				( input, text ) =>
					Object.defineProperty( input, 'value', {
						value: text,
						configurable: true,
					} ),
				value
			);
			await calendar
				.getByRole( 'button', { name: 'Go', exact: true } )
				.click();
			await expect( calendar ).toHaveClass( /is-view-month/ );
			expect( page.url() ).toBe( start );
		}
	} );

	test( 'keeps the search', async ( { page } ) => {
		await page.goto( at( 'one', 'datelark_search=gala' ) );
		const calendar = page.locator( '.datelark-month' );
		await calendar.getByLabel( 'Go to date' ).fill( `${ later }-01` );
		await calendar
			.getByRole( 'button', { name: 'Go', exact: true } )
			.click();
		await expect( calendar.getByRole( 'status' ) ).toContainText(
			`${ heading( later ) }: 1 event matches “gala”.`,
			SERVER
		);
		expect( page.url() ).toContain( 'datelark_search=gala' );
		await expect( calendar.getByLabel( 'Search events' ) ).toHaveValue(
			'gala'
		);
	} );

	test( 'two calendars move on their own', async ( { page } ) => {
		await page.goto( urls.two );
		const [ first, second ] = [ 0, 1 ].map( ( n ) =>
			page.locator( '.datelark-month' ).nth( n )
		);
		const go = async ( calendar, month ) => {
			await calendar.getByLabel( 'Go to date' ).fill( `${ month }-15` );
			await calendar.getByLabel( 'Go to date' ).press( 'Enter' );
			await expect(
				calendar.locator( '.datelark-month__title' )
			).toHaveText( heading( month ), SERVER );
		};
		await go( second, later );
		await expect( first.locator( '.datelark-month__title' ) ).toHaveText(
			heading( now )
		);
		await go( first, next );
		await expect( second.locator( '.datelark-month__title' ) ).toHaveText(
			heading( later )
		);
		const args = new URL( page.url() ).searchParams;
		expect( args.get( 'datelark_month_uno' ) ).toBe( next );
		expect( args.get( 'datelark_month_dos' ) ).toBe( later );
	} );

	test( 'has no accessibility problems, fits a phone and mirrors', async ( {
		page,
	} ) => {
		await page.goto( urls.two );
		for ( const width of [ 1280, 320 ] ) {
			await page.setViewportSize( { width, height: 800 } );
			const results = await new AxeBuilder( { page } )
				.include( '.datelark-month' )
				.analyze();
			expect( results.violations ).toEqual( [] );
			const overflow = await page
				.locator( '.datelark-month__tools' )
				.first()
				.evaluate( ( row ) => row.scrollWidth - row.clientWidth );
			expect( overflow ).toBeLessThanOrEqual( 0 );
		}
		await page.setViewportSize( { width: 1280, height: 800 } );
		const boxes = async () => {
			const row = page.locator( '.datelark-month__tools' ).first();
			return [
				await row.locator( '.datelark-search' ).boundingBox(),
				await row.locator( '.datelark-goto' ).boundingBox(),
			];
		};
		let [ search, date ] = await boxes();
		expect( date.y ).toBe( search.y );
		expect( date.x ).toBeGreaterThan( search.x );
		await page.evaluate( () => ( document.documentElement.dir = 'rtl' ) );
		[ search, date ] = await boxes();
		expect( date.y ).toBe( search.y );
		expect( date.x ).toBeLessThan( search.x );
	} );

	test( 'the editor shows the field, but it does nothing there', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'post' } );
		await editor.insertBlock( {
			name: 'datelark/month-calendar',
			attributes: { showDateField: true },
		} );
		const form = editor.canvas.locator( '.datelark-goto' );
		await expect( form ).toBeVisible( SERVER );
		await expect( form ).toHaveAttribute( 'inert', '' );

		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByLabel( 'Show date field' )
			.uncheck();
		await expect( form ).toHaveCount( 0, SERVER );
	} );

	test( 'a German browser takes day, month, year', async ( {
		playwright,
	} ) => {
		// The field follows the browser's own language, not the page's.
		const browser = await playwright.chromium.launch( {
			args: [ '--lang=de-DE' ],
			env: {
				...process.env,
				LANGUAGE: 'de_DE',
				LANG: 'de_DE.UTF-8',
				LC_ALL: 'de_DE.UTF-8',
			},
		} );
		try {
			const page = await browser.newPage( { locale: 'de-DE' } );
			await page.goto( urls.one );
			const calendar = page.locator( '.datelark-month' );
			const field = calendar.getByLabel( 'Go to date' );
			await field.focus();
			const [ year, month ] = later.split( '-' );
			await page.keyboard.type( `20${ month }${ year }` );
			await expect( field ).toHaveValue( `${ later }-20` );
			await page.keyboard.press( 'Enter' );
			await expect(
				calendar.locator( '.datelark-month__title' )
			).toHaveText( heading( later ), SERVER );
		} finally {
			await browser.close();
		}
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'the form ends on the normal address', async ( { page } ) => {
			await page.goto(
				at(
					'two',
					`datelark_view_uno=list&datelark_month_dos=${ next }&datelark_search=gala&lang=x`
				)
			);
			const calendar = page.locator( '.datelark-month' ).first();
			await calendar.getByLabel( 'Go to date' ).fill( `${ later }-20` );
			await calendar
				.getByRole( 'button', { name: 'Go', exact: true } )
				.click();
			await expect(
				calendar.locator( '.datelark-month__title' )
			).toHaveText( heading( later ) );
			const args = new URL( page.url() ).searchParams;
			expect( Object.fromEntries( args ) ).toMatchObject( {
				datelark_month_uno: later,
				datelark_month_dos: next,
				datelark_view_uno: 'list',
				datelark_search: 'gala',
				lang: 'x',
			} );
			await expect(
				page.locator( 'meta[name="robots"]' )
			).toHaveAttribute( 'content', /noindex/ );
		} );

		test( 'the day view opens the day', async ( { page } ) => {
			await page.goto( at( 'one', 'datelark_view_uno=day' ) );
			const calendar = page.locator( '.datelark-month' );
			await calendar.getByLabel( 'Go to date' ).fill( `${ later }-15` );
			await calendar
				.getByRole( 'button', { name: 'Go', exact: true } )
				.click();
			await expect( calendar ).toContainText( 'Kiteflying gala' );
			expect( page.url() ).toContain( `datelark_day_uno=${ later }-15` );
		} );
	} );
} );
