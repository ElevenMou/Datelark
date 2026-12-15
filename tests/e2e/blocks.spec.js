/**
 * Browser tests for Part 6: bound event blocks, calendar links, editor
 * previews that match the page, theme colors and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

/**
 * A day some weeks ahead, as Y-m-d.
 *
 * @param {number} weeks Weeks from today.
 * @return {string} Day.
 */
function weeksAhead( weeks ) {
	const day = new Date();
	day.setUTCDate( day.getUTCDate() + weeks * 7 );
	return day.toISOString().slice( 0, 10 );
}

/**
 * Applies one of the active theme's style variations, or the default with null.
 *
 * @param {Object}      requestUtils Request helpers.
 * @param {string|null} title        Variation title, such as "Evening".
 */
async function applyStyleVariation( requestUtils, title ) {
	const [ theme ] = await requestUtils.rest( {
		path: '/wp/v2/themes',
		params: { status: 'active' },
	} );
	const href = theme._links[ 'wp:user-global-styles' ][ 0 ].href;
	const id = href.split( '/' ).pop();
	let data = { settings: {}, styles: {} };
	if ( title ) {
		const variations = await requestUtils.rest( {
			path: `/wp/v2/global-styles/themes/${ theme.stylesheet }/variations`,
		} );
		const variation = variations.find( ( item ) => item.title === title );
		data = { settings: variation.settings, styles: variation.styles };
	}
	await requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/global-styles/${ id }`,
		data,
	} );
}

/**
 * Relative luminance of a CSS rgb() color, 0 (black) to 1 (white).
 *
 * @param {string} color Color.
 * @return {number} Luminance.
 */
function luminance( color ) {
	const [ r, g, b ] = color
		.match( /[\d.]+/g )
		.slice( 0, 3 )
		.map( ( value ) => {
			const c = Number( value ) / 255;
			return c <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4;
		} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

test.describe( 'Event blocks', () => {
	let theme;
	let venue;
	let event;
	let listPage;

	test.beforeAll( async ( { requestUtils } ) => {
		const [ active ] = await requestUtils.rest( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );
		theme = active.stylesheet;
		await requestUtils.activateTheme( 'twentytwentyfive' );

		venue = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/datelark_venue',
			data: {
				title: 'Blocks Hall',
				status: 'publish',
				meta: { _datelark_city: 'Rabat' },
			},
		} );
		const day = weeksAhead( 2 );
		event = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/datelark_event',
			data: {
				title: 'Blocks Concert',
				slug: 'blocks-concert',
				status: 'publish',
				excerpt: 'An evening of music.',
				meta: {
					_datelark_start: `${ day } 19:00:00`,
					_datelark_end: `${ day } 21:00:00`,
					_datelark_timezone: 'UTC',
					_datelark_venue_id: venue.id,
					_datelark_cost: '12 MAD',
				},
			},
		} );
		listPage = await requestUtils.createPage( {
			title: 'Blocks list',
			status: 'publish',
			content:
				'<!-- wp:paragraph --><p>Read <a href="/">our news</a>.</p><!-- /wp:paragraph -->' +
				'<!-- wp:pattern {"slug":"datelark/events-page"} /-->',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await applyStyleVariation( requestUtils, null );
		// A freshly reset test site reports a theme that is not installed.
		await requestUtils.activateTheme( theme ).catch( () => {} );
		for ( const [ path, id ] of [
			[ '/wp/v2/pages', listPage?.id ],
			[ '/wp/v2/datelark_event', event?.id ],
			[ '/wp/v2/datelark_venue', venue?.id ],
		] ) {
			if ( id ) {
				await requestUtils
					.rest( {
						method: 'DELETE',
						path: `${ path }/${ id }`,
						params: { force: true },
					} )
					.catch( () => {} );
			}
		}
	} );

	test( 'the single event page shows the pattern with calendar links', async ( {
		page,
		request,
	} ) => {
		await page.goto( event.link );
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'Blocks Concert' } )
		).toBeVisible();
		await expect( page.locator( '.datelark-details' ) ).toContainText(
			'Blocks Hall'
		);
		const google = page.locator(
			'.datelark-details__calendar a[href^="https://calendar.google.com/"]'
		);
		await expect( google ).toHaveAttribute( 'rel', /nofollow/ );

		const ics = await page
			.locator( '.datelark-details__calendar a[download]' )
			.getAttribute( 'href' );
		const response = await request.get( ics );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain(
			'text/calendar'
		);
		expect( response.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
		const body = await response.text();
		expect( body ).toContain( 'BEGIN:VCALENDAR' );
		expect( body ).toContain( 'SUMMARY:Blocks Concert' );
	} );

	test( 'bound blocks show the event values in the editor', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.editPost( event.id );
		const attributes = await page.evaluate(
			() =>
				window.wp.blocks
					.getBlockVariations( 'core/paragraph' )
					.find( ( item ) => item.name === 'datelark-event-cost' )
					?.attributes
		);
		expect( attributes ).toBeTruthy();
		await editor.insertBlock( { name: 'core/paragraph', attributes } );
		await expect(
			editor.canvas.locator( 'p', { hasText: '12 MAD' } )
		).toBeVisible();

		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: {
				metadata: {
					bindings: {
						content: {
							source: 'datelark/event',
							args: { field: 'venue' },
						},
					},
				},
			},
		} );
		await expect(
			editor.canvas.locator( 'p', { hasText: 'Blocks Hall' } )
		).toBeVisible();
	} );

	test( 'editor previews match the page', async ( {
		admin,
		editor,
		page,
	} ) => {
		// Details: the template on the page, the block in the event editor.
		await page.goto( event.link );
		const pageDetails = await page
			.locator( '.datelark-details__list' )
			.first()
			.innerText();

		await admin.editPost( event.id );
		await editor.insertBlock( { name: 'datelark/event-details' } );
		const editorDetails = editor.canvas
			.locator( '.datelark-details__list' )
			.first();
		await expect( editorDetails ).toBeVisible();
		expect( await editorDetails.innerText() ).toBe( pageDetails );

		// Upcoming list.
		await page.goto( listPage.link );
		const pageList = await page
			.locator( '.datelark-list__items' )
			.first()
			.innerText();
		await admin.editPost( listPage.id );
		const editorList = editor.canvas
			.locator( '.datelark-list__items' )
			.first();
		await expect( editorList ).toBeVisible();
		expect( await editorList.innerText() ).toBe( pageList );
	} );

	for ( const variation of [ null, 'Evening' ] ) {
		test( `blocks take the theme colors (${
			variation || 'default style'
		})`, async ( { page, requestUtils } ) => {
			await applyStyleVariation( requestUtils, variation );
			await page.goto( listPage.link );
			const colors = await page.evaluate( () => {
				const style = ( selector ) =>
					window.getComputedStyle(
						document.querySelector( selector )
					);
				return {
					text: style( '.wp-block-group p' ).color,
					link: style( '.wp-block-group p a' ).color,
					list: style( '.datelark-list__date' ).color,
					title: style( '.datelark-list__title' ).color,
					border: style( '.datelark-list__item' ).borderBottomColor,
					background: style( 'body' ).backgroundColor,
				};
			} );
			expect( colors.list ).toBe( colors.text );
			expect( colors.title ).toBe( colors.link );
			expect( colors.border ).not.toBe( colors.background );
			const dark = luminance( colors.background ) < 0.2;
			expect( dark ).toBe( variation === 'Evening' );
			// Text stays readable on its background.
			expect(
				Math.abs(
					luminance( colors.text ) - luminance( colors.background )
				)
			).toBeGreaterThan( 0.4 );
		} );
	}

	test( 'event and events pages have no accessibility errors', async ( {
		page,
		requestUtils,
	} ) => {
		await applyStyleVariation( requestUtils, null );
		for ( const [ url, selector ] of [
			[ event.link, '.wp-block-datelark-event-details' ],
			[ listPage.link, '.wp-block-datelark-upcoming-list' ],
		] ) {
			await page.goto( url );
			const results = await new AxeBuilder( { page } )
				.include( selector )
				.analyze();
			expect( results.violations ).toEqual( [] );
		}
	} );
} );
