/**
 * Browser tests for Part 10: axe on the admin screens the other tests do not
 * cover (the event panel with a repeat rule, the events list, the category
 * color field), and reflow: the calendar and the list fit a 320 px wide
 * screen and text at 200% without sideways scrolling (WCAG 1.4.10, 1.4.4).
 * Since 1.2 also the Day and Summary views: axe, reflow, keyboard use of the
 * view switch and a right-to-left language.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

/**
 * Axe violations inside one part of the page, as short strings.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          selector Part to check.
 * @return {Promise<string[]>} Violations.
 */
async function violations( page, selector ) {
	const results = await new AxeBuilder( { page } )
		.include( selector )
		.withTags( [
			'wcag2a',
			'wcag2aa',
			'wcag21a',
			'wcag21aa',
			'wcag22aa',
			'best-practice',
		] )
		.analyze();
	return results.violations.map(
		( violation ) =>
			`${ violation.id }: ${ violation.nodes
				.map( ( node ) => node.target.join( ' ' ) )
				.join( ', ' ) }`
	);
}

/**
 * How far a part of the page sticks out past the window, in pixels.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          selector Part to measure.
 * @return {Promise<number>} Overflow, 0 when it fits.
 */
function overflow( page, selector ) {
	return page.evaluate( ( sel ) => {
		const root = document.querySelector( sel );
		let widest = 0;
		for ( const el of [ root, ...root.querySelectorAll( '*' ) ] ) {
			const box = el.getBoundingClientRect();
			if ( box.width > 0 ) {
				widest = Math.max( widest, box.right );
			}
		}
		return Math.max(
			0,
			Math.ceil( widest - document.documentElement.clientWidth ),
			document.documentElement.scrollWidth -
				document.documentElement.clientWidth
		);
	}, selector );
}

test.describe( 'Accessibility', () => {
	let eventId = 0;
	let calendarUrl = '';
	let listUrl = '';
	let eventDay = '';
	const pages = [];

	/**
	 * The calendar page in one view.
	 *
	 * @param {string} view Month, list, day or summary.
	 * @return {string} Address.
	 */
	const viewUrl = ( view ) =>
		`${ calendarUrl }&datelark_view_reflow=${ view }${
			view === 'day' ? `&datelark_day_reflow=${ eventDay }` : ''
		}`;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'datelark' );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( { timezone_string: 'UTC' } );

		const day = new Date();
		day.setUTCDate( 10 );
		day.setUTCMonth( day.getUTCMonth() + 1 );
		const date = day.toISOString().slice( 0, 10 );
		eventDay = date;
		const event = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/datelark_event',
			data: {
				title: 'A rather long event title that has to wrap on small screens',
				status: 'publish',
				meta: {
					_datelark_start: `${ date } 19:00:00`,
					_datelark_end: `${ date } 21:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_rrule: 'FREQ=WEEKLY;COUNT=6',
				},
			},
		} );
		eventId = event.id;

		for ( const [ title, content ] of [
			[
				'Reflow calendar',
				'<!-- wp:datelark/month-calendar {"calendarId":"reflow"} /-->',
			],
			[ 'Reflow list', '<!-- wp:datelark/upcoming-list /-->' ],
		] ) {
			const created = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title, status: 'publish', content },
			} );
			pages.push( created.id );
			if ( title === 'Reflow calendar' ) {
				calendarUrl = `${ created.link }${
					created.link.includes( '?' ) ? '&' : '?'
				}datelark_month=${ date.slice( 0, 7 ) }`;
			} else {
				listUrl = created.link;
			}
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/datelark_event/${ eventId }`,
			params: { force: true },
		} );
		for ( const id of pages ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'the event panel with a repeat rule passes axe', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.editPost( eventId );
		await editor.openDocumentSettingsSidebar();
		const toggle = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: 'Event details' } );
		if ( ( await toggle.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
			await toggle.click();
		}
		await expect( page.getByLabel( 'Repeats' ) ).toBeVisible();
		expect( await violations( page, '.datelark-event-details' ) ).toEqual(
			[]
		);
	} );

	test( 'the events list passes axe', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=datelark_event' );
		await expect( page.locator( '.wp-list-table' ) ).toBeVisible();
		expect(
			await violations( page, '.wp-list-table .column-datelark_when' )
		).toEqual( [] );
	} );

	test( 'the category color field passes axe', async ( { admin, page } ) => {
		await admin.visitAdminPage(
			'edit-tags.php',
			'taxonomy=datelark_event_cat&post_type=datelark_event'
		);
		await expect( page.locator( '#datelark-color' ) ).toBeVisible();
		expect( await violations( page, '#addtag' ) ).toEqual( [] );
	} );

	for ( const [ name, url, selector ] of [
		[ 'month calendar', () => calendarUrl, '.datelark-month' ],
		[ 'upcoming list', () => listUrl, '.wp-block-datelark-upcoming-list' ],
		[ 'day view', () => viewUrl( 'day' ), '.datelark-month' ],
		[ 'summary view', () => viewUrl( 'summary' ), '.datelark-month' ],
	] ) {
		test( `the ${ name } fits a 320 px screen`, async ( { page } ) => {
			await page.setViewportSize( { width: 320, height: 640 } );
			await page.goto( url() );
			await expect( page.locator( selector ) ).toBeVisible();
			expect( await overflow( page, selector ) ).toBe( 0 );
			expect( await violations( page, selector ) ).toEqual( [] );
		} );

		test( `the ${ name } fits with text at 200%`, async ( { page } ) => {
			await page.setViewportSize( { width: 1280, height: 800 } );
			await page.goto( url() );
			await page.addStyleTag( {
				content: 'html { font-size: 200% !important; }',
			} );
			await expect( page.locator( selector ) ).toBeVisible();
			expect( await overflow( page, selector ) ).toBe( 0 );
		} );
	}

	test( 'the view switch works by keyboard and keeps focus', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 1280, height: 800 } );
		await page.goto( calendarUrl );
		const views = page.getByRole( 'navigation', { name: 'Calendar view' } );
		await expect( views ).toBeVisible();
		for ( const [ name, view ] of [
			[ 'List', 'list' ],
			[ 'Day', 'day' ],
			[ 'Summary', 'summary' ],
			[ 'Month', 'month' ],
		] ) {
			const link = views.getByRole( 'link', { name, exact: true } );
			await link.focus();
			await page.keyboard.press( 'Enter' );
			// Month is the default view: its address carries no view.
			await expect( page ).toHaveURL(
				view === 'month'
					? /^(?!.*datelark_view_reflow)/
					: new RegExp( `datelark_view_reflow=${ view }` ),
				{ timeout: 15000 }
			);
			await expect( link ).toHaveAttribute( 'aria-current', 'page' );
			await expect( link ).toBeFocused();
			expect( await violations( page, '.datelark-month' ) ).toEqual( [] );
		}
	} );

	test( 'the day and summary views work right to left', async ( {
		page,
		requestUtils,
	} ) => {
		const settings = await requestUtils
			.updateSiteSettings( { language: 'ar' } )
			.catch( () => ( {} ) );
		test.skip(
			settings.language !== 'ar',
			'The ar language pack is not installed on this site.'
		);
		try {
			for ( const view of [ 'day', 'summary' ] ) {
				for ( const width of [ 320, 1280 ] ) {
					await page.setViewportSize( { width, height: 800 } );
					await page.goto( viewUrl( view ) );
					await expect( page.locator( 'html' ) ).toHaveAttribute(
						'dir',
						'rtl'
					);
					await expect(
						page.locator( '.datelark-month' )
					).toBeVisible();
					expect( await overflow( page, '.datelark-month' ) ).toBe(
						0
					);
					expect(
						await violations( page, '.datelark-month' )
					).toEqual( [] );
				}
			}
		} finally {
			await requestUtils.updateSiteSettings( { language: '' } );
		}
	} );
} );
