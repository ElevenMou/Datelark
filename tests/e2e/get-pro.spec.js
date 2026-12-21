/**
 * Browser test for the Events > Get Pro page and its Plugins-screen link.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const SCREEN =
	'/wp-admin/edit.php?post_type=datelark_event&page=datelark-get-pro';
const CHECKOUT = 'https://checkout.freemius.com/product/49152/plan/86835/';
const LEARN_MORE = 'https://elevenmou.github.io/Datelark/#pro';

test.describe( 'Get Pro page', () => {
	test( 'is the last Events menu item and loads nothing from outside', async ( {
		page,
	} ) => {
		const outside = [];
		page.on( 'request', ( request ) => {
			const { protocol, hostname: host } = new URL( request.url() );
			// The admin bar's avatar comes from core, not from this page.
			if (
				protocol.startsWith( 'http' ) &&
				! [ 'localhost', '127.0.0.1' ].includes( host ) &&
				! host.endsWith( 'gravatar.com' )
			) {
				outside.push( request.url() );
			}
		} );

		await page.goto( SCREEN );
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'Datelark Pro' } )
		).toBeVisible();

		const items = page.locator(
			'#menu-posts-datelark_event .wp-submenu li a'
		);
		await expect( items.last() ).toHaveText( 'Get Pro' );
		await expect( items.last() ).toHaveAttribute( 'aria-current', 'page' );

		expect( outside ).toEqual( [] );
	} );

	test( 'the comparison table is readable', async ( { page } ) => {
		await page.goto( SCREEN );
		const table = page.getByRole( 'table', {
			name: 'What Datelark and Datelark Pro include',
		} );
		await expect( table ).toBeVisible();
		await expect(
			table.getByRole( 'columnheader', {
				name: 'Datelark (free, complete on its own)',
			} )
		).toBeVisible();
		await expect(
			table.getByRole( 'columnheader', { name: 'Datelark Pro adds' } )
		).toBeVisible();
		await expect(
			table
				.getByRole( 'listitem' )
				.filter( { hasText: 'Repeating events' } )
		).toBeVisible();
		await expect(
			table.getByRole( 'listitem' ).filter( { hasText: 'Week view' } )
		).toBeVisible();

		const results = await new AxeBuilder( { page } )
			.include( '.datelark-pro' )
			.analyze();
		expect( results.violations ).toEqual( [] );
	} );

	test( 'both buttons open the right address in a new tab', async ( {
		page,
	} ) => {
		await page.goto( SCREEN );
		await expect( page.getByText( 'From $79.99 a year' ) ).toBeVisible();

		const buy = page.getByRole( 'link', { name: /See plans and buy/ } );
		await expect( buy ).toHaveAttribute( 'href', CHECKOUT );
		await expect( buy ).toHaveAttribute( 'target', '_blank' );
		await expect( buy ).toHaveAttribute( 'rel', 'noopener noreferrer' );
		await expect( buy ).toHaveAccessibleName(
			'See plans and buy (opens in a new tab)'
		);

		const more = page.getByRole( 'link', { name: /Learn more/ } );
		await expect( more ).toHaveAttribute( 'href', LEARN_MORE );
		await expect( more ).toHaveAttribute( 'target', '_blank' );
		await expect( more ).toHaveAttribute( 'rel', 'noopener noreferrer' );

		// Keyboard: both buttons are reached with Tab.
		await buy.focus();
		await expect( buy ).toBeFocused();
		await page.keyboard.press( 'Tab' );
		await expect( more ).toBeFocused();
	} );

	test( 'the Plugins screen links to the page', async ( { page } ) => {
		await page.goto( '/wp-admin/plugins.php' );
		const row = page.locator( 'tr[data-slug="datelark"]' ).first();
		const link = row.getByRole( 'link', { name: 'Get Pro' } );
		await expect( link ).toHaveAttribute( 'href', /page=datelark-get-pro/ );
		await link.click();
		await expect(
			page.getByRole( 'heading', { level: 1, name: 'Datelark Pro' } )
		).toBeVisible();
	} );
} );
