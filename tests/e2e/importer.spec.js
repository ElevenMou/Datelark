/**
 * Browser test for Part 9: the importer screen from scan to report, then undo.
 *
 * The old plugin is not installed on the tests site, so its rows are written
 * by tests/fixtures/tec-e2e-seed.php through WP-CLI.
 */
const { execSync } = require( 'child_process' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const SCREEN =
	'/wp-admin/edit.php?post_type=datelark_event&page=datelark-import';
const SEED = 'wp-content/plugins/datelark/tests/fixtures/tec-e2e-seed.php';

/**
 * Runs the seed file on the tests site. CI starts it from .wp-env.test.json;
 * a local setup may run it as the tests site of the dev config instead.
 */
function seed() {
	const options = { stdio: 'pipe', timeout: 180000 };
	try {
		execSync(
			`npx wp-env --config=.wp-env.test.json run cli wp eval-file ${ SEED }`,
			options
		);
	} catch {
		execSync( `npx wp-env run tests-cli wp eval-file ${ SEED }`, options );
	}
}

test.describe( 'Importer', () => {
	test.describe.configure( { timeout: 240000 } );

	test.beforeAll( async () => {
		seed();
	} );

	test( 'scan, dry run, import with progress, report, then undo', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto( SCREEN );
		await expect(
			page.getByRole( 'heading', {
				name: 'Import from The Events Calendar',
			} )
		).toBeVisible();

		// 1. Scan.
		// The scan reads the whole database, which takes a while on a busy machine.
		await expect(
			page.getByText( '4 events (4 upcoming, 0 past)' )
		).toBeVisible( { timeout: 60000 } );
		await expect(
			page.getByText( '1 venue', { exact: true } )
		).toBeVisible();

		// The pages: one that needs a change, with the reason, then one that keeps working.
		const change = page
			.getByRole( 'listitem' )
			.filter( { hasText: 'E2E old tag page' } );
		await expect( change ).toContainText(
			'The filter tag="outdoor" has no match in Datelark'
		);
		await expect(
			page.getByRole( 'listitem' ).filter( {
				hasText: /^E2E old month page$/,
			} )
		).toBeVisible();

		// 2. Dry run.
		await page.getByRole( 'button', { name: 'Start a dry run' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText(
			'Dry run done. Nothing was written.',
			{ timeout: 60000 }
		);
		await expect(
			page.getByRole( 'cell', { name: 'New copy' } ).first()
		).toBeVisible();
		await expect(
			page.getByText( 'The time zone "UTC+1" is not a named zone' )
		).toBeVisible();

		const rule =
			'E2E yoga class: Repeat rule kept. New dates keep coming, as it has no end.';
		const seo = 'Search titles and descriptions from Yoast SEO: 1 event';
		await expect( page.getByText( rule ) ).toBeVisible();
		await expect( page.getByText( seo ) ).toBeVisible();
		const noMap = '1 venue has no map position';
		await expect( page.getByText( noMap ) ).toBeVisible();

		// 3. Import, with the progress read out.
		await page.getByRole( 'button', { name: 'Import now' } ).click();
		await expect( page.getByRole( 'status' ) ).toHaveText( 'Import done.', {
			timeout: 60000,
		} );

		// 4. Report.
		await expect(
			page.getByRole( 'heading', { name: '3. Report' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'E2E summer fair' } )
		).toBeVisible();
		await expect( page.getByText( rule ) ).toBeVisible();
		await expect( page.getByText( seo ) ).toBeVisible();
		await expect(
			page.getByRole( 'checkbox', {
				name: 'Send old event addresses to the new pages (permanent redirects)',
			} )
		).toBeChecked();

		// The old calendar's own address, and a draft page for it.
		await expect(
			page.getByText( 'this address shows the list of events' )
		).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Create the calendar page' } )
			.click();
		await expect( page.getByRole( 'status' ) ).toHaveText(
			'The draft page is ready.'
		);
		await expect(
			page.getByText( 'A page for this address is waiting.' )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'Edit the page “Events”' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Create the calendar page' } )
		).toBeHidden();
		const [ draft ] = await requestUtils.rest( {
			path: '/wp/v2/pages',
			params: { slug: 'events', status: 'draft', context: 'edit' },
		} );
		expect( draft.content.raw ).toContain( 'wp:datelark/month-calendar' );
		// A page at /events/ would get in the way of the other tests.
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ draft.id }`,
			params: { force: true },
		} );

		const download = page.waitForEvent( 'download' );
		await page
			.getByRole( 'button', { name: 'Download the report (CSV)' } )
			.click();
		expect( ( await download ).suggestedFilename() ).toBe(
			'datelark-import-report.csv'
		);

		const results = await new AxeBuilder( { page } )
			.include( '#datelark-importer' )
			.analyze();
		expect( results.violations ).toEqual( [] );

		// The copy is a real event page.
		const href = await page
			.getByRole( 'link', { name: 'E2E summer fair' } )
			.getAttribute( 'href' );
		expect( href ).toContain( '/e2e-summer-fair' );

		// The old shortcode now shows Datelark's calendar.
		const [ old ] = await requestUtils.rest( {
			path: '/wp/v2/pages',
			params: { slug: 'e2e-old-month-page' },
		} );
		expect( old.content.rendered ).toContain( 'datelark-month__grid' );

		// 5. Undo.
		await page.getByRole( 'button', { name: 'Undo import' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Import undone' } )
		).toBeVisible( { timeout: 60000 } );
		await expect(
			page.getByText( '6 copied items were removed.' )
		).toBeVisible();
	} );
} );
