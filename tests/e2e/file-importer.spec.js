/**
 * Browser test for importing events from a file: from choosing the file with
 * the keyboard to the report, then undo.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const SCREEN =
	'/wp-admin/edit.php?post_type=datelark_event&page=datelark-import&tab=file';
const YEAR = new Date().getFullYear() + 1;

// No date tells day from month, one row is broken, and one column has its own name.
const CSV = [
	'Name of show;Start date;Start time;End time;Venue;Description',
	`E2E file concert;03/04/${ YEAR };19:30;21:00;E2E file hall;"Doors at seven.\nBring a friend."`,
	`E2E file walk;05/06/${ YEAR };10:00;12:00;E2E file hall;`,
	`E2E file broken;03/04/${ YEAR };99:00;;;`,
].join( '\r\n' );

const file = {
	name: 'e2e-events.csv',
	mimeType: 'text/csv',
	buffer: Buffer.from( CSV, 'utf8' ),
};

/**
 * Removes events this test left behind in an earlier run.
 *
 * @param {Object} requestUtils REST helper.
 */
async function removeOld( requestUtils ) {
	for ( const type of [ 'datelark_event', 'datelark_venue' ] ) {
		const posts = await requestUtils.rest( {
			path: `/wp/v2/${ type }`,
			params: {
				search: 'E2E file',
				status: 'any',
				per_page: 100,
			},
		} );
		for ( const post of posts ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/${ type }/${ post.id }`,
				params: { force: true },
			} );
		}
	}
	await requestUtils.rest( {
		method: 'POST',
		path: '/datelark/v1/import/file/cancel',
	} );
}

test.describe( 'Import from a file', () => {
	test.describe.configure( { timeout: 120000 } );

	test.beforeEach( async ( { requestUtils } ) => {
		await removeOld( requestUtils );
	} );
	test.afterAll( async ( { requestUtils } ) => {
		await removeOld( requestUtils );
	} );

	test( 'keyboard file choice, columns, date question, import and undo', async ( {
		page,
		requestUtils,
	} ) => {
		// Listen for file choosers from the start: Playwright misses one that opens
		// at the moment it begins to listen.
		page.on( 'filechooser', () => {} );
		await page.goto( SCREEN );
		const app = page.locator( '#datelark-file-importer' );
		const status = app.getByRole( 'status' );
		await expect(
			page.getByRole( 'link', { name: 'From a file' } )
		).toHaveAttribute( 'aria-current', 'page' );

		// The template is a file the importer itself understands.
		const template = page.waitForEvent( 'download' );
		await app
			.getByRole( 'button', { name: 'Download a template' } )
			.click();
		expect( ( await template ).suggestedFilename() ).toBe(
			'datelark-events.csv'
		);

		// 1. Choose the file with the keyboard.
		const choose = app.getByRole( 'button', { name: 'Choose a CSV file' } );
		await choose.focus();
		const chooser = page.waitForEvent( 'filechooser' );
		await page.keyboard.press( 'Enter' );
		await ( await chooser ).setFiles( file );

		// 2. The columns, with the focus on the heading.
		await expect(
			app.getByRole( 'heading', { name: '2. Check the columns' } )
		).toBeFocused();
		await expect(
			app.getByRole( 'cell', { name: 'E2E file concert' } )
		).toBeVisible();
		const dryRun = app.getByRole( 'button', { name: 'Start a dry run' } );
		await expect( dryRun ).toBeDisabled();
		await app
			.getByRole( 'combobox', { name: 'Name of show goes to' } )
			.selectOption( 'Title' );
		await expect(
			app.getByText( 'The file has no time zone column' )
		).toBeVisible();
		await dryRun.click();

		// The dates can be read two ways, so the screen asks, and moves the focus there.
		// WordPress 6.9 gives a set of radio buttons the role "group".
		const name = `Which date is 03/04/${ YEAR }?`;
		const question = app
			.getByRole( 'radiogroup', { name } )
			.or( app.getByRole( 'group', { name } ) );
		await expect( question ).toBeVisible();
		const dayFirst = question.getByRole( 'radio' ).first();
		await expect( dayFirst ).toBeFocused();
		await expect( dryRun ).toBeDisabled();
		const columns = await new AxeBuilder( { page } )
			.include( '#datelark-file-importer' )
			.analyze();
		expect( columns.violations ).toEqual( [] );
		await page.keyboard.press( 'Space' );
		await dryRun.click();

		// 3. The dry run: every event, and the refused row with its number.
		await expect(
			app.getByRole( 'heading', { name: '3. Dry run' } )
		).toBeFocused();
		await expect( status ).toHaveText(
			'Dry run done. Nothing was written.'
		);
		await expect(
			app.getByRole( 'row', { name: /E2E file concert/ } )
		).toContainText( `3 Apr ${ YEAR }` );
		await expect(
			app.getByRole( 'row', { name: /E2E file broken/ } )
		).toContainText( '4' );
		await expect( app.getByText( '99:00' ) ).toBeVisible();
		const preview = await new AxeBuilder( { page } )
			.include( '#datelark-file-importer' )
			.analyze();
		expect( preview.violations ).toEqual( [] );
		const search = () =>
			requestUtils.rest( {
				path: '/wp/v2/datelark_event',
				params: { search: 'E2E file', status: 'any' },
			} );
		expect( await search() ).toHaveLength( 0 );

		// 4. Import.
		await app.getByRole( 'button', { name: 'Import 2 events' } ).click();
		await expect(
			app.getByRole( 'heading', { name: '4. Report' } )
		).toBeFocused();
		await expect( status ).toHaveText( 'Import done.' );
		await expect(
			app.getByRole( 'link', { name: 'E2E file concert' } )
		).toBeVisible();
		const events = await search();
		expect( events ).toHaveLength( 2 );
		expect( events.map( ( event ) => event.status ) ).toEqual( [
			'publish',
			'publish',
		] );
		const report = await new AxeBuilder( { page } )
			.include( '#datelark-file-importer' )
			.analyze();
		expect( report.violations ).toEqual( [] );

		// The same file again finds the same events.
		const second = page.waitForEvent( 'filechooser' );
		await choose.click();
		await ( await second ).setFiles( file );
		await app
			.getByRole( 'combobox', { name: 'Name of show goes to' } )
			.selectOption( 'Title' );
		await dryRun.click();
		await dayFirst.check();
		await dryRun.click();
		await expect(
			app.getByText( 'Already here, no change: 2' )
		).toBeVisible();
		await app.getByRole( 'button', { name: 'Use another file' } ).click();

		// 5. Undo the newest import from the list, after a question.
		const undo = app
			.getByRole( 'button', { name: /^Undo import of e2e-events.csv/ } )
			.first();
		await undo.click();
		const sure = app.getByRole( 'button', {
			name: 'Delete these events',
		} );
		await expect( sure ).toBeFocused();
		await sure.click();
		await expect( status ).toHaveText(
			'Import of e2e-events.csv undone. 3 items removed.',
			{ timeout: 30000 }
		);
		expect( await search() ).toHaveLength( 0 );
	} );

	test( 'a stopped import goes on after the page is opened again', async ( {
		page,
		requestUtils,
	} ) => {
		const rows = Array.from(
			{ length: 60 },
			( _, index ) => `E2E file show ${ index + 1 },${ YEAR }-03-01`
		);
		await page.goto( SCREEN );
		const app = page.locator( '#datelark-file-importer' );
		await app.locator( 'input[type="file"]' ).setInputFiles( {
			...file,
			buffer: Buffer.from( [ 'Title,Start date', ...rows ].join( '\n' ) ),
		} );
		await app.getByRole( 'button', { name: 'Start a dry run' } ).click();

		// The second batch never reaches the server, as when a connection drops.
		let batches = 0;
		const batch = /import(\/|%2F)file(\/|%2F)batch/;
		await page.route( batch, ( route ) =>
			++batches === 2 ? route.abort() : route.continue()
		);
		// Wait for the drop itself: how long the first batch takes depends on the machine.
		const dropped = page.waitForEvent( 'requestfailed', {
			predicate: ( request ) => batch.test( request.url() ),
			timeout: 60000,
		} );
		await app.getByRole( 'button', { name: 'Import 60 events' } ).click();
		await dropped;
		await expect( app.getByRole( 'alert' ) ).toBeVisible();

		await page.reload();
		await app
			.getByRole( 'button', { name: 'Continue', exact: true } )
			.click();
		await expect( app.getByText( 'Added: 60' ) ).toBeVisible( {
			timeout: 30000,
		} );
		const [ first ] = await requestUtils.rest( {
			path: '/wp/v2/datelark_event',
			params: { search: 'E2E file show', per_page: 1 },
		} );
		expect( first.title.rendered ).toContain( 'E2E file show' );

		await app
			.getByRole( 'button', { name: /^Undo import of e2e-events.csv/ } )
			.first()
			.click();
		await app
			.getByRole( 'button', { name: 'Delete these events' } )
			.click();
		await expect( app.getByRole( 'status' ) ).toHaveText(
			'Import of e2e-events.csv undone. 60 items removed.',
			{ timeout: 30000 }
		);
	} );

	test( 'a file that is not a CSV file is refused with a reason', async ( {
		page,
	} ) => {
		await page.goto( SCREEN );
		const app = page.locator( '#datelark-file-importer' );
		await app.locator( 'input[type="file"]' ).setInputFiles( {
			name: 'events.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from( 'PK\u0003\u0004 not a csv' ),
		} );
		await expect( app.getByRole( 'alert' ) ).toContainText(
			'This is a spreadsheet file, not a CSV file.'
		);
		await expect(
			app.getByRole( 'button', { name: 'Choose a CSV file' } )
		).toBeEnabled();
	} );

	test( 'a calendar file: choices, dry run, import and undo of a series with a changed date', async ( {
		page,
		requestUtils,
	} ) => {
		const ics = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'BEGIN:VEVENT',
			'UID:e2e-choir',
			'SUMMARY:E2E file choir',
			`DTSTART:${ YEAR }0302T190000`,
			`DTEND:${ YEAR }0302T200000`,
			'RRULE:FREQ=WEEKLY;COUNT=4',
			'END:VEVENT',
			'BEGIN:VEVENT',
			'UID:e2e-choir',
			`RECURRENCE-ID:${ YEAR }0309T190000`,
			'SUMMARY:E2E file choir moved',
			`DTSTART:${ YEAR }0310T190000`,
			'END:VEVENT',
			'BEGIN:VEVENT',
			'UID:e2e-broken',
			'SUMMARY:E2E file nowhere',
			`DTSTART;TZID=My own zone:${ YEAR }0302T190000`,
			'END:VEVENT',
			'END:VCALENDAR',
		].join( '\r\n' );
		await page.goto( SCREEN );
		const app = page.locator( '#datelark-file-importer' );
		const status = app.getByRole( 'status' );
		await app.locator( 'input[type="file"]' ).setInputFiles( {
			name: 'e2e-choir.ics',
			mimeType: 'text/calendar',
			buffer: Buffer.from( ics, 'utf8' ),
		} );

		// No columns and no question about dates.
		await expect(
			app.getByRole( 'heading', { name: '2. Choose how to import' } )
		).toBeFocused();
		await expect( app.getByRole( 'table' ) ).toHaveCount( 0 );
		await app.getByRole( 'button', { name: 'Start a dry run' } ).click();
		await expect(
			app.getByRole( 'heading', { name: '3. Dry run' } )
		).toBeFocused();
		await expect(
			app.getByText( 'Some times in the file have no time zone.' )
		).toBeVisible();
		await expect(
			app.getByRole( 'heading', { name: '1 event refused' } )
		).toBeVisible();
		await expect(
			app.getByRole( 'row', { name: /E2E file nowhere/ } )
		).toContainText( 'My own zone' );
		const preview = await new AxeBuilder( { page } )
			.include( '#datelark-file-importer' )
			.analyze();
		expect( preview.violations ).toEqual( [] );

		await app.getByRole( 'button', { name: 'Import 2 events' } ).click();
		await expect( status ).toHaveText( 'Import done.' );
		const moved = await requestUtils.rest( {
			path: '/wp/v2/datelark_event',
			params: { search: 'E2E file choir moved', context: 'edit' },
		} );
		expect( moved ).toHaveLength( 1 );
		expect( moved[ 0 ].datelark_series ).toBeTruthy();

		await app
			.getByRole( 'button', { name: /^Undo import of e2e-choir.ics/ } )
			.first()
			.click();
		await app
			.getByRole( 'button', { name: 'Delete these events' } )
			.click();
		await expect( status ).toHaveText(
			'Import of e2e-choir.ics undone. 2 items removed.',
			{ timeout: 30000 }
		);
	} );
} );
