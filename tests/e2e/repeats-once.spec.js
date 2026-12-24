/**
 * Browser tests for repeating events shown once: the list block, its editor
 * switch, the shortcode, the events pages, narrow screens and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const PAGES = '/wp/v2/pages';

// In-place changes wait for the server's page; the local Docker site can
// take a few seconds under load.
const SERVER = { timeout: 15000 };

const day = ( days ) =>
	new Date( Date.now() + days * 86400000 ).toISOString().slice( 0, 10 );

const list = ( id, more = '' ) =>
	`<!-- wp:datelark/upcoming-list {"listId":"${ id }","keyword":"Oncely","showSubscribe":false${ more }} /-->`;

test.describe( 'Repeating events once', () => {
	const trash = [];
	const urls = {};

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
		// Soonest on the site, so they are on the first page of /events/.
		for ( const [ title, rule, extra ] of [
			[ 'Oncely yoga', 'FREQ=DAILY;COUNT=8', [] ],
			[ 'Oncely fair', '', [ `${ day( 5 ) } 00:40:00` ] ],
			[ 'Oncely talk', '', [] ],
		] ) {
			await make( EVENTS, {
				title,
				meta: {
					_datelark_start: `${ day( 1 ) } 00:10:00`,
					_datelark_end: `${ day( 1 ) } 00:20:00`,
					_datelark_timezone: 'UTC',
					_datelark_rrule: rule,
					_datelark_rdates: extra,
				},
			} );
		}
		for ( const [ key, content ] of Object.entries( {
			every: list( 'every' ),
			once: list( 'once', ',"repeatsOnce":true,"showSearch":true' ),
			compact: list( 'comp', ',"repeatsOnce":true,"layout":"compact"' ),
			paged: list( 'paged', ',"repeatsOnce":true,"count":2' ),
			shortcode:
				'<!-- wp:shortcode -->[datelark_events keyword="Oncely" repeats="once" subscribe="no"]<!-- /wp:shortcode -->',
		} ) ) {
			urls[ key ] = (
				await make( PAGES, { title: `Once ${ key }`, content } )
			).link;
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

	test( 'lists each event once and says how it repeats', async ( {
		page,
	} ) => {
		await page.goto( urls.every );
		const items = page.locator( '.datelark-list__item' );
		// Five on a page: every date is its own entry.
		await expect( items ).toHaveCount( 5 );
		await expect( page.locator( '.datelark-list__repeat' ) ).toHaveCount(
			0
		);

		for ( const key of [ 'once', 'compact', 'shortcode' ] ) {
			await page.goto( urls[ key ] );
			await expect( items ).toHaveCount( 3 );
			await expect(
				items.filter( { hasText: 'Oncely yoga' } )
			).toContainText( 'Every day' );
			await expect(
				items.filter( { hasText: 'Oncely fair' } )
			).toContainText( 'More dates' );
			await expect(
				items
					.filter( { hasText: 'Oncely talk' } )
					.locator( '.datelark-list__repeat' )
			).toHaveCount( 0 );
			await expect(
				page.getByRole( 'link', { name: 'Later events' } )
			).toHaveCount( 0 );
		}
	} );

	test( 'pages and search count events, not dates', async ( { page } ) => {
		await page.goto( urls.paged );
		const items = page.locator( '.datelark-list__item' );
		await expect( items ).toHaveCount( 2 );
		await page.getByRole( 'link', { name: 'Later events' } ).click();
		await expect( items ).toHaveCount( 1 );
		await expect(
			page.getByRole( 'link', { name: 'Later events' } )
		).toHaveCount( 0 );

		await page.goto( urls.once );
		await page.getByRole( 'searchbox' ).fill( 'yoga' );
		await page.getByRole( 'searchbox' ).press( 'Enter' );
		await expect(
			page.getByText( '1 upcoming event matches “yoga”.' )
		).toBeVisible( SERVER );
		await expect( items ).toHaveCount( 1, SERVER );
		await expect( items ).toContainText( 'Every day' );
	} );

	test( 'the events page says how an event repeats', async ( {
		page,
		requestUtils,
	} ) => {
		for ( const theme of [ 'twentytwentyfive', 'twentytwentyone' ] ) {
			await requestUtils.activateTheme( theme );
			await page.goto( '/events/' );
			const row = ( value ) =>
				page
					.locator( '.datelark-details__item' )
					.filter( { hasText: 'Repeats' } )
					.filter( { hasText: value } );
			await expect( row( 'Every day' ).first() ).toBeVisible();
			await expect( row( 'More dates' ).first() ).toBeVisible();
		}
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test( 'fits a narrow screen and has no accessibility problems', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 320, height: 800 } );
		for ( const url of [ urls.once, urls.compact, '/events/' ] ) {
			await page.goto( url );
			const wide = await page.evaluate(
				() =>
					document.documentElement.scrollWidth -
					document.documentElement.clientWidth
			);
			expect( wide, url ).toBeLessThanOrEqual( 0 );
			const results = await new AxeBuilder( { page } )
				.include(
					'/events/' === url ? '.datelark-details' : '.datelark-list'
				)
				.analyze();
			expect( results.violations, url ).toEqual( [] );
		}
		// In the compact layout the text stands under the title.
		await page.goto( urls.compact );
		const item = page
			.locator( '.datelark-list__item' )
			.filter( { hasText: 'Oncely yoga' } );
		const title = await item
			.locator( '.datelark-list__title' )
			.boundingBox();
		const text = await item
			.locator( '.datelark-list__repeat' )
			.boundingBox();
		expect( Math.abs( text.x - title.x ) ).toBeLessThan( 2 );
		// Right under it, not below the date beside it.
		const gap = text.y - title.y - title.height;
		expect( gap ).toBeGreaterThanOrEqual( 0 );
		expect( gap ).toBeLessThan( 12 );
	} );

	test( 'has a switch in the editor, off to begin with', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'post' } );
		await editor.insertBlock( {
			name: 'datelark/upcoming-list',
			attributes: { keyword: 'Oncely', count: 50 },
		} );
		await editor.openDocumentSettingsSidebar();
		const items = editor.canvas.locator( '.datelark-list__item' );
		await expect( items ).toHaveCount( 11, SERVER );
		const toggle = page.getByRole( 'checkbox', {
			name: 'Show repeating events once',
		} );
		await expect( toggle ).not.toBeChecked();
		await toggle.check();
		await expect( items ).toHaveCount( 3, SERVER );
		await expect(
			editor.canvas.locator( '.datelark-list__repeat' )
		).toHaveCount( 2 );
	} );
} );
