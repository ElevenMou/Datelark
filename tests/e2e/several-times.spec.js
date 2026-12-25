/**
 * Browser tests for days on which an event starts several times: every time
 * has a page and a calendar file of its own, the pages link to each other, and
 * the editor says that skipping works by day.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const EVENTS = '/wp/v2/datelark_event';

/**
 * A day some days from today, as Y-m-d (UTC).
 *
 * @param {number} days Days from today.
 * @return {string} Y-m-d.
 */
function dayAhead( days ) {
	const day = new Date();
	day.setUTCDate( day.getUTCDate() + days );
	return day.toISOString().slice( 0, 10 );
}

const DAY = dayAhead( 20 );
const LATER = dayAhead( 27 );

test.describe( 'Several times on one day', () => {
	const ids = [];
	let rows = [];
	let weeklyId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( 'twentytwentyfive' );
		await requestUtils.updateSiteSettings( {
			timezone_string: 'UTC',
			date_format: 'Y-m-d',
			time_format: 'H:i',
		} );
		const make = async ( title, meta ) => {
			const event = await requestUtils.rest( {
				method: 'POST',
				path: EVENTS,
				data: {
					title,
					status: 'publish',
					meta: {
						_datelark_start: `${ DAY } 10:00:00`,
						_datelark_end: `${ DAY } 11:00:00`,
						_datelark_timezone: 'UTC',
						...meta,
					},
				},
			} );
			ids.push( event.id );
			return event.id;
		};
		const id = await make( 'Marsh tour', {
			_datelark_rdates: [
				`${ DAY } 13:30:00`,
				`${ DAY } 16:00:00`,
				`${ LATER } 10:00:00`,
			],
		} );
		weeklyId = await make( 'Weekly tour', {
			_datelark_rrule: 'FREQ=WEEKLY;COUNT=4',
			_datelark_rdates: [ `${ LATER } 13:30:00` ],
		} );
		const all = await requestUtils.rest( {
			path: '/datelark/v1/occurrences',
			params: { start: DAY, end: dayAhead( 30 ), per_page: 500 },
		} );
		rows = all.filter( ( row ) => row.event_id === id );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.updateSiteSettings( {
			date_format: 'F j, Y',
			time_format: 'g:i a',
		} );
		for ( const id of ids ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `${ EVENTS }/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
	} );

	test( 'every time has a page and a calendar file of its own', async ( {
		page,
	} ) => {
		expect( rows ).toHaveLength( 4 );
		expect( new Set( rows.map( ( row ) => row.link ) ).size ).toBe( 4 );
		const uids = new Set();
		for ( const row of rows ) {
			const response = await page.goto( row.link );
			expect( response.status() ).toBe( 200 );
			expect( page.url() ).toBe( row.link );
			await expect(
				page.locator(
					`.datelark-details time[datetime="${ row.start_local
						.slice( 0, 16 )
						.replace( ' ', 'T' ) }"]`
				)
			).toBeVisible();
			await expect(
				page.locator( 'link[rel="canonical"]' )
			).toHaveAttribute( 'href', row.link );

			const href = await page
				.getByRole( 'link', { name: 'Download .ics' } )
				.getAttribute( 'href' );
			const file = await page.request.get( href );
			expect( file.headers()[ 'content-type' ] ).toContain(
				'text/calendar'
			);
			const text = await file.text();
			expect( text ).toContain(
				`DTSTART:${ row.start_local
					.replace( /[-:]/g, '' )
					.replace( ' ', 'T' ) }Z`
			);
			uids.add( text.match( /^UID:(.+)$/m )[ 1 ] );
		}
		expect( uids.size ).toBe( 4 );

		// A time the event does not have that day.
		const wrong = await page.goto(
			rows[ 1 ].link.replace( '13-30', '14-00' )
		);
		expect( wrong.status() ).toBe( 404 );
	} );

	test( 'the times of a day link to each other', async ( { page } ) => {
		await page.goto( rows[ 0 ].link );
		const others = page
			.locator( '.datelark-details__item' )
			.filter( { hasText: 'Other times that day' } );
		await expect( others.getByRole( 'link' ) ).toHaveText( [
			'13:30',
			'16:00',
		] );
		await others.getByRole( 'link', { name: '13:30' } ).click();
		await expect( page ).toHaveURL( rows[ 1 ].link );
		await expect( page ).toHaveTitle( new RegExp( `${ DAY }, 13:30` ) );
		await expect( others.getByRole( 'link' ) ).toHaveText( [
			'10:00',
			'16:00',
		] );
		const results = await new AxeBuilder( { page } )
			.include( '.datelark-details' )
			.analyze();
		expect( results.violations.map( ( { id } ) => id ) ).toEqual( [] );

		await page.goto( rows[ 3 ].link );
		await expect( others ).toHaveCount( 0 );
	} );

	test( 'the editor says that a skipped date is a whole day', async ( {
		admin,
		page,
	} ) => {
		const note = page.getByText( /^Some days have more than one time\./ );
		await admin.editPost( weeklyId );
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
		await expect( note ).toBeVisible();

		// Without the extra time there is nothing to explain.
		await page
			.getByRole( 'button', { name: /^Remove the extra date/ } )
			.click();
		await expect( note ).toBeHidden();
	} );
} );
