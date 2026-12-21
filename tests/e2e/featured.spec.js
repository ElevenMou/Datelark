/**
 * Browser tests for featured events: the editor toggle and the label on the
 * event page, in the upcoming list and in a featured-only list.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const EVENTS = '/wp/v2/datelark_event';

/**
 * A day some weeks ahead, as Y-m-d.
 *
 * @param {number} days Days from today.
 * @return {string} Day.
 */
function daysAhead( days ) {
	const day = new Date();
	day.setUTCDate( day.getUTCDate() + days );
	return day.toISOString().slice( 0, 10 );
}

test.describe( 'Featured events', () => {
	const events = [];
	const pages = [];
	let theme;

	test.beforeAll( async ( { requestUtils } ) => {
		const [ active ] = await requestUtils.rest( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );
		theme = active.stylesheet;
		await requestUtils.activateTheme( 'twentytwentyfive' );
		for ( const [ title, days ] of [
			[ 'Featured Plain Talk', 10 ],
			[ 'Featured Big Gala', 12 ],
		] ) {
			const event = await requestUtils.rest( {
				method: 'POST',
				path: EVENTS,
				data: {
					title,
					status: 'publish',
					meta: {
						_datelark_start: `${ daysAhead( days ) } 18:00:00`,
						_datelark_end: `${ daysAhead( days ) } 19:00:00`,
						_datelark_timezone: 'UTC',
					},
				},
			} );
			events.push( event );
		}
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( theme );
		for ( const id of pages ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `/wp/v2/pages/${ id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
		for ( const event of events ) {
			await requestUtils
				.rest( {
					method: 'DELETE',
					path: `${ EVENTS }/${ event.id }`,
					params: { force: true },
				} )
				.catch( () => {} );
		}
	} );

	test( 'the editor toggle marks the event on the front', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const gala = events[ 1 ];
		await admin.editPost( gala.id );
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
		const toggle = page.getByRole( 'checkbox', {
			name: 'Featured event',
		} );
		await expect( toggle ).not.toBeChecked();
		await toggle.focus();
		await page.keyboard.press( 'Space' );
		await expect( toggle ).toBeChecked();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await expect
			.poll( async () => {
				const saved = await requestUtils.rest( {
					path: `${ EVENTS }/${ gala.id }`,
					params: { context: 'edit' },
				} );
				return saved.meta._datelark_featured;
			} )
			.toBe( true );

		await page.goto( gala.link );
		await expect(
			page.locator( '.datelark-details .datelark-featured' )
		).toHaveText( 'Featured' );

		const listPage = await requestUtils.createPage( {
			title: 'Featured list test',
			status: 'publish',
			content:
				'<!-- wp:datelark/upcoming-list {"listId":"fa","count":50,"showSubscribe":false} /--><!-- wp:datelark/upcoming-list {"listId":"fb","onlyFeatured":true,"showSubscribe":false} /-->',
		} );
		pages.push( listPage.id );
		await page.goto( listPage.link );
		const [ all, only ] = [
			page.locator( '.datelark-list' ).nth( 0 ),
			page.locator( '.datelark-list' ).nth( 1 ),
		];
		await expect(
			all
				.locator( '.datelark-list__item.is-featured' )
				.filter( { hasText: 'Featured Big Gala' } )
				.locator( '.datelark-featured' )
		).toHaveText( 'Featured' );
		await expect(
			all
				.locator( '.datelark-list__item' )
				.filter( { hasText: 'Featured Plain Talk' } )
				.locator( '.datelark-featured' )
		).toHaveCount( 0 );
		await expect( only ).toContainText( 'Featured Big Gala' );
		await expect( only ).not.toContainText( 'Featured Plain Talk' );
	} );
} );
