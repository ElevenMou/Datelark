/**
 * Browser tests for day numbers and month headings in the list block: where
 * the day sits, narrow screens, the editor switch and accessibility.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';
const PAGES = '/wp/v2/pages';

const day = ( days ) =>
	new Date( Date.now() + days * 86400000 ).toISOString().slice( 0, 10 );

/**
 * Items whose day touches their text or is on the wrong side of it.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {boolean}                         rtl  Right to left.
 * @return {Promise<number>} How many.
 */
const misplaced = ( page, rtl ) =>
	page.locator( '.datelark-list__item' ).evaluateAll(
		( items, right ) =>
			items.filter( ( item ) => {
				const box = ( name ) =>
					item
						.querySelector( `.datelark-list__${ name }` )
						.getBoundingClientRect();
				return right
					? box( 'marker' ).left < box( 'when' ).right
					: box( 'marker' ).right > box( 'when' ).left;
			} ).length,
		rtl
	);

test.describe( 'Day numbers and month headings', () => {
	const trash = [];
	let url;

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
		// 40 days apart is always another month.
		for ( const days of [ 1, 41 ] ) {
			await make( EVENTS, {
				title: `Numberly ${ days }`,
				meta: {
					_datelark_start: `${ day( days ) } 10:00:00`,
					_datelark_end: `${ day( days ) } 11:00:00`,
					_datelark_timezone: 'UTC',
				},
			} );
		}
		url = (
			await make( PAGES, {
				title: 'Day numbers',
				content:
					'<!-- wp:datelark/upcoming-list {"listId":"days","keyword":"Numberly","showDayNumbers":true} /-->',
			} )
		).link;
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

	test( 'puts the day beside each event, also on a phone and right to left', async ( {
		page,
	} ) => {
		await page.goto( url );
		await expect( page.locator( '.datelark-list__day' ) ).toHaveCount( 2 );
		await expect(
			page.locator( '.datelark-list__marker b' ).first()
		).toHaveText( String( Number( day( 1 ).slice( 8 ) ) ) );
		expect( await misplaced( page, false ) ).toBe( 0 );

		await page.setViewportSize( { width: 320, height: 700 } );
		expect( await misplaced( page, false ) ).toBe( 0 );
		expect(
			await page
				.locator( '.datelark-list' )
				.evaluate( ( el ) => el.scrollWidth - el.clientWidth )
		).toBeLessThanOrEqual( 0 );

		await page.evaluate( () => {
			document.documentElement.dir = 'rtl';
		} );
		expect( await misplaced( page, true ) ).toBe( 0 );
	} );

	test( 'has no accessibility problems', async ( { page } ) => {
		await page.goto( url );
		const { violations } = await new AxeBuilder( { page } )
			.include( '.datelark-list' )
			.analyze();
		expect( violations ).toEqual( [] );
	} );

	test( 'is an editor switch of the List layout, off at first', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'post' } );
		await editor.insertBlock( {
			name: 'datelark/upcoming-list',
			attributes: { keyword: 'Numberly' },
		} );
		await editor.openDocumentSettingsSidebar();
		const toggle = page.getByLabel( 'Show day numbers and month headings' );
		await expect( toggle ).not.toBeChecked();
		await toggle.click();
		await expect(
			editor.canvas.locator( '.datelark-list__marker' )
		).toHaveCount( 2, { timeout: 15000 } );

		await page
			.getByLabel( 'Layout', { exact: true } )
			.selectOption( 'compact' );
		await expect( toggle ).toHaveCount( 0 );
	} );
} );
