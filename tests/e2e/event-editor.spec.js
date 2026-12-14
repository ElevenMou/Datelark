/**
 * Browser test: the event editor opens with the Datelark panel.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Event editor', () => {
	// PHPUnit reinstalls the tests site's database, so make sure Datelark is on.
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'datelark' );
	} );

	test( 'opens a new event with the Event details panel and no errors', async ( {
		admin,
		editor,
		page,
	} ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'console', ( message ) => {
			if ( message.type() === 'error' ) {
				errors.push( message.text() );
			}
		} );

		await admin.createNewPost( { postType: 'datelark_event' } );

		await editor.openDocumentSettingsSidebar();
		const panel = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: 'Event details' } );
		await expect( panel ).toBeVisible();

		expect( errors ).toEqual( [] );
	} );

	test( 'publishes an event', async ( { admin, editor, requestUtils } ) => {
		await admin.createNewPost( {
			postType: 'datelark_event',
			title: 'Safety net test event',
		} );
		const postId = await editor.publishPost();

		const event = await requestUtils.rest( {
			path: `/wp/v2/datelark_event/${ postId }`,
			params: { context: 'edit' },
		} );
		expect( event.status ).toBe( 'publish' );
		expect( event.title.raw ).toBe( 'Safety net test event' );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/datelark_event/${ postId }`,
			params: { force: true },
		} );
	} );
} );
