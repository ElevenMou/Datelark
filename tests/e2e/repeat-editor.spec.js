/**
 * Browser tests for the Repeat section: a weekly series set up by keyboard,
 * two skipped dates, one date edited on its own, the summary in French, and
 * Duplicate from the events list.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const EVENTS = '/wp/v2/datelark_event';

/**
 * Y-m-d for a Date's UTC calendar day.
 *
 * @param {Date} date Date.
 * @return {string} Y-m-d.
 */
const ymd = ( date ) => date.toISOString().slice( 0, 10 );

/**
 * A day a number of days after another.
 *
 * @param {Date}   date Date.
 * @param {number} days Days to add.
 * @return {Date} New date.
 */
const addDays = ( date, days ) =>
	new Date( date.getTime() + days * 24 * 60 * 60 * 1000 );

/**
 * "Tuesday, 2027-03-02 19:00", as the panel labels a date with the
 * Y-m-d and H:i formats set below.
 *
 * @param {Date} date Date.
 * @return {string} Label text.
 */
const label = ( date ) =>
	`${ date.toLocaleDateString( 'en-US', {
		weekday: 'long',
		timeZone: 'UTC',
	} ) }, ${ ymd( date ) }`;

// A Tuesday about two months ahead: inside the engine's two-year window,
// and never in the past, whenever the tests run.
const FIRST = ( () => {
	let day = addDays( new Date(), 60 );
	day = new Date(
		Date.UTC( day.getUTCFullYear(), day.getUTCMonth(), day.getUTCDate() )
	);
	while ( day.getUTCDay() !== 2 ) {
		day = addDays( day, 1 );
	}
	return day;
} )();
const SKIPPED = [ addDays( FIRST, 2 ), addDays( FIRST, 7 ) ];
const EDITED = addDays( FIRST, 9 );

/**
 * Opens the settings sidebar and the Event details panel, through the
 * editor's data stores so it works in any language.
 *
 * @param {Object} page Page.
 */
async function openPanel( page ) {
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/interface' ).enableComplementaryArea(
			'core',
			'edit-post/document'
		);
		const panel = 'datelark-event-details/datelark-event-details';
		if ( ! select( 'core/editor' ).isEditorPanelOpened( panel ) ) {
			dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
		}
	} );
	await page
		.locator( '.datelark-event-details__fields' )
		.waitFor( { state: 'visible' } );
}

/**
 * Published occurrences of one event between two days, from the public endpoint.
 *
 * @param {Object} requestUtils Request helpers.
 * @param {number} eventId      Event post ID.
 * @return {Promise<Object[]>} Occurrences.
 */
async function occurrencesOf( requestUtils, eventId ) {
	const rows = await requestUtils.rest( {
		path: '/datelark/v1/occurrences',
		params: {
			start: ymd( addDays( FIRST, -1 ) ),
			end: ymd( addDays( FIRST, 40 ) ),
			per_page: 500,
		},
	} );
	return rows.filter( ( row ) => row.event_id === eventId );
}

test.describe( 'Repeat editor', () => {
	const ids = [];
	let seriesId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'datelark' );
		await requestUtils.updateSiteSettings( {
			date_format: 'Y-m-d',
			time_format: 'H:i',
			start_of_week: 1,
			timezone_string: 'UTC',
		} );
		// FIRST (a Tuesday), 19:00 to 20:00.
		const event = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Repeat yoga',
				status: 'publish',
				meta: {
					_datelark_start: `${ ymd( FIRST ) } 19:00:00`,
					_datelark_end: `${ ymd( FIRST ) } 20:00:00`,
				},
			},
		} );
		seriesId = event.id;
		ids.push( seriesId );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( {
			language: '',
			date_format: 'F j, Y',
			time_format: 'g:i a',
		} );
		const all = await requestUtils.rest( {
			path: EVENTS,
			params: { per_page: 100, status: 'any', context: 'edit' },
		} );
		for ( const event of all ) {
			if (
				ids.includes( event.id ) ||
				event.title.raw === 'Repeat yoga' ||
				event.title.raw === 'Repeat yoga in the park'
			) {
				await requestUtils
					.rest( {
						method: 'DELETE',
						path: `${ EVENTS }/${ event.id }`,
						params: { force: true },
					} )
					.catch( () => {} );
			}
		}
	} );

	test( 'sets up a weekly series by keyboard and skips two dates', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.editPost( seriesId );
		await openPanel( page );

		// Repeats: "Does not repeat", "Daily", then "Weekly".
		await page.getByRole( 'combobox', { name: 'Repeats' } ).focus();
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'ArrowDown' );

		// Tuesday is ticked from the start date; add Thursday.
		await expect(
			page.getByRole( 'checkbox', { name: 'Tuesday' } )
		).toBeChecked();
		await page.getByRole( 'checkbox', { name: 'Thursday' } ).focus();
		await page.keyboard.press( 'Space' );

		await page
			.getByRole( 'radio', { name: 'After a number of times' } )
			.focus();
		await page.keyboard.press( 'Space' );
		const count = page.getByRole( 'spinbutton', {
			name: 'Number of times',
		} );
		await count.focus();
		await page.keyboard.press( 'ControlOrMeta+A' );
		await page.keyboard.type( '10' );

		await expect( page.locator( '.datelark-repeat__summary' ) ).toHaveText(
			'Every Tuesday and Thursday, 10 times'
		);

		// Skip the first Thursday and the second Tuesday.
		for ( const day of SKIPPED.map( label ) ) {
			const skip = page.getByRole( 'button', {
				name: `Skip ${ day } 19:00`,
			} );
			await skip.focus();
			await page.keyboard.press( 'Enter' );
			await expect(
				page.getByRole( 'button', { name: `Restore ${ day }` } )
			).toBeVisible();
		}

		await page.keyboard.press( 'ControlOrMeta+S' );
		await expect
			.poll( () =>
				page.evaluate( () =>
					window.wp.data.select( 'core/editor' ).isEditedPostDirty()
				)
			)
			.toBe( false );

		const event = await requestUtils.rest( {
			path: `${ EVENTS }/${ seriesId }`,
			params: { context: 'edit' },
		} );
		expect( event.meta._datelark_rrule ).toBe(
			'FREQ=WEEKLY;BYDAY=TU,TH;COUNT=10'
		);
		expect( event.meta._datelark_exdates ).toEqual( SKIPPED.map( ymd ) );
		expect( await occurrencesOf( requestUtils, seriesId ) ).toHaveLength(
			8
		);
	} );

	test( 'edits one date on its own', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.editPost( seriesId );
		await openPanel( page );

		const editOne = page.getByRole( 'button', {
			name: `Edit only ${ label( EDITED ) } 19:00`,
		} );
		await editOne.focus();
		await Promise.all( [
			page.waitForURL(
				( url ) => ! url.href.includes( `post=${ seriesId }&` )
			),
			page.keyboard.press( 'Enter' ),
		] );

		await openPanel( page );
		await expect(
			page
				.locator(
					'.datelark-event-details .components-notice__content'
				)
				.getByText( 'Changes here affect only this date.', {
					exact: false,
				} )
		).toBeVisible();
		await expect(
			page.getByRole( 'combobox', { name: 'Repeats' } )
		).toHaveCount( 0 );

		const title = editor.canvas.getByRole( 'textbox', {
			name: 'Add title',
		} );
		await title.focus();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' in the park' );
		const editId = await editor.publishPost();
		ids.push( editId );

		const series = await occurrencesOf( requestUtils, seriesId );
		expect( series ).toHaveLength( 7 );
		expect(
			series.map( ( row ) => row.start_local.slice( 0, 10 ) )
		).not.toContain( ymd( EDITED ) );

		const edited = await occurrencesOf( requestUtils, editId );
		expect( edited ).toHaveLength( 1 );
		expect( edited[ 0 ].start_local ).toBe( `${ ymd( EDITED ) } 19:00:00` );
		expect( edited[ 0 ].title ).toBe( 'Repeat yoga in the park' );
	} );

	test( 'repeats monthly and yearly on a chosen day or week day', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const event = await requestUtils.rest( {
			method: 'POST',
			path: EVENTS,
			data: {
				title: 'Repeat chosen day',
				status: 'draft',
				meta: {
					_datelark_start: `${ ymd( FIRST ) } 19:00:00`,
					_datelark_end: `${ ymd( FIRST ) } 20:00:00`,
				},
			},
		} );
		ids.push( event.id );
		await admin.editPost( event.id );
		await openPanel( page );

		const rule = () =>
			page.evaluate(
				() =>
					window.wp.data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'meta' )._datelark_rrule
			);

		await page
			.getByRole( 'combobox', { name: 'Repeats' } )
			.selectOption( 'MONTHLY' );
		await page
			.getByRole( 'combobox', { name: 'Day', exact: true } )
			.selectOption( '20' );
		await expect.poll( rule ).toBe( 'FREQ=MONTHLY;BYMONTHDAY=20' );
		await expect( page.locator( '.datelark-repeat__summary' ) ).toHaveText(
			'Monthly on day 20'
		);
		await expect(
			page.getByText( 'The event still takes place on its start date' )
		).toBeVisible();

		await page
			.getByRole( 'radio', { name: 'A week day of the month' } )
			.check();
		await page
			.getByRole( 'combobox', { name: 'Which' } )
			.selectOption( 'Second' );
		await page
			.getByRole( 'combobox', { name: 'Week day' } )
			.selectOption( 'Monday' );
		await expect.poll( rule ).toBe( 'FREQ=MONTHLY;BYDAY=2MO' );
		await expect( page.locator( '.datelark-repeat__summary' ) ).toHaveText(
			'Monthly on the second Monday'
		);

		await page
			.getByRole( 'combobox', { name: 'Repeats' } )
			.selectOption( 'YEARLY' );
		await page
			.getByRole( 'combobox', { name: 'Month' } )
			.selectOption( 'July' );
		await page
			.getByRole( 'combobox', { name: 'Day', exact: true } )
			.selectOption( '4' );
		await expect.poll( rule ).toBe( 'FREQ=YEARLY;BYMONTH=7;BYMONTHDAY=4' );
		await expect( page.locator( '.datelark-repeat__summary' ) ).toHaveText(
			'Every year on 4 July'
		);
	} );

	test( 'shows the summary in French', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const settings = await requestUtils
			.updateSiteSettings( { language: 'fr_FR' } )
			.catch( () => ( {} ) );
		test.skip(
			settings.language !== 'fr_FR',
			'The fr_FR language pack is not installed on this site.'
		);

		await admin.editPost( seriesId );
		await openPanel( page );
		await expect(
			page.locator( '.datelark-repeat__summary' )
		).toContainText( 'mardi et jeudi' );
		await requestUtils.updateSiteSettings( { language: '' } );
	} );

	test( 'duplicates an event from the events list', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=datelark_event' );
		const link = page.locator( `#post-${ seriesId }` ).getByRole( 'link', {
			name: 'Duplicate “Repeat yoga”',
			exact: true,
		} );
		await link.focus();
		await Promise.all( [
			page.waitForURL( /post\.php\?post=\d+&action=edit/ ),
			page.keyboard.press( 'Enter' ),
		] );
		const copyId = Number(
			new URL( page.url() ).searchParams.get( 'post' )
		);
		ids.push( copyId );

		const copy = await requestUtils.rest( {
			path: `${ EVENTS }/${ copyId }`,
			params: { context: 'edit' },
		} );
		expect( copy.status ).toBe( 'draft' );
		expect( copy.title.raw ).toBe( 'Repeat yoga' );
		expect( copy.meta._datelark_rrule ).toBe(
			'FREQ=WEEKLY;BYDAY=TU,TH;COUNT=10'
		);
		expect( copy.meta._datelark_exdates ).toEqual( SKIPPED.map( ymd ) );
	} );
} );
