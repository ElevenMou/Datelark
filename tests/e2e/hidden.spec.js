/**
 * Browser tests for the reason next to a status and for "Hide from lists":
 * the fields in the editor, the event page, and the calendar without it.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const EVENTS = '/wp/v2/datelark_event';

test.describe( 'Status reason and hide from lists', () => {
	const events = {};
	const posts = [];
	let theme;

	test.beforeAll( async ( { requestUtils } ) => {
		const [ active ] = await requestUtils.rest( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );
		theme = active.stylesheet;
		await requestUtils.activateTheme( 'twentytwentyfive' );
		// Today, so the calendar opens on their month.
		const day = new Date().toISOString().slice( 0, 10 );
		for ( const title of [ 'Hidden Test Open', 'Hidden Test Secret' ] ) {
			events[ title ] = await requestUtils.rest( {
				method: 'POST',
				path: EVENTS,
				data: {
					title,
					status: 'publish',
					meta: {
						_datelark_start: `${ day } 00:00:00`,
						_datelark_end: `${ day } 23:59:59`,
						_datelark_all_day: true,
						_datelark_timezone: 'UTC',
					},
				},
			} );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( theme );
		const paths = [
			...Object.values( events ).map(
				( { id } ) => `${ EVENTS }/${ id }`
			),
			...posts.map( ( id ) => `/wp/v2/posts/${ id }` ),
		];
		for ( const path of paths ) {
			await requestUtils
				.rest( { method: 'DELETE', path, params: { force: true } } )
				.catch( () => {} );
		}
	} );

	test( 'the panel saves both, the page shows the reason and the calendar leaves the event out', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const secret = events[ 'Hidden Test Secret' ];
		await admin.editPost( secret.id );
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

		// The reason only has a field while the event is not going ahead as planned.
		const status = page.getByRole( 'combobox', { name: 'Status' } );
		const reason = page.getByRole( 'textbox', { name: 'Reason' } );
		await expect( status ).toHaveValue( 'scheduled' );
		await expect( reason ).toHaveCount( 0 );
		await status.selectOption( 'cancelled' );
		await reason.fill( 'the teacher is ill' );

		// Back to scheduled and off again: the text is still there.
		await status.selectOption( 'scheduled' );
		await expect( reason ).toHaveCount( 0 );
		await status.selectOption( 'cancelled' );
		await expect( reason ).toHaveValue( 'the teacher is ill' );

		const hide = page.getByRole( 'checkbox', { name: 'Hide from lists' } );
		await expect( hide ).not.toBeChecked();
		await hide.focus();
		await page.keyboard.press( 'Space' );
		await expect( hide ).toBeChecked();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await expect
			.poll( async () => {
				const { meta } = await requestUtils.rest( {
					path: `${ EVENTS }/${ secret.id }`,
					params: { context: 'edit' },
				} );
				return [
					meta._datelark_status,
					meta._datelark_status_reason,
					meta._datelark_hidden,
				];
			} )
			.toEqual( [ 'cancelled', 'the teacher is ill', true ] );

		// Its own page still loads, with the reason.
		const response = await page.goto( secret.link );
		expect( response.status() ).toBe( 200 );
		await expect( page.locator( '.datelark-details__status' ) ).toHaveText(
			'Cancelled: the teacher is ill'
		);

		// The calendar and the list show the other event only.
		const post = await requestUtils.createPost( {
			title: 'Hidden calendar test',
			status: 'publish',
			content:
				'<!-- wp:datelark/month-calendar {"calendarId":"hidden"} /--><!-- wp:datelark/upcoming-list {"listId":"hidden","count":50} /-->',
		} );
		posts.push( post.id );
		await page.goto( post.link );
		for ( const block of [ '.datelark-month', '.datelark-list' ] ) {
			const list = page.locator( block ).first();
			await expect( list ).toContainText( 'Hidden Test Open' );
			await expect( list ).not.toContainText( 'Hidden Test Secret' );
		}

		await admin.visitAdminPage( 'edit.php', 'post_type=datelark_event' );
		await expect(
			page.locator( `#post-${ secret.id } .post-state` )
		).toHaveText( [ 'Hidden from lists' ] );
	} );
} );
