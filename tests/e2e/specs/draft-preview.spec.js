/**
 * Linked drafts: shown in previews, marked, and listed before publishing.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PODS = 'pods-custom-content-types-and-fields';

test.describe( 'Linked drafts', () => {
	const ids = {};

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( PODS );

		const create = ( type, data ) =>
			requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/${ type }`,
				data,
			} );
		const works = await Promise.all( [
			create( 'galerio_work', {
				title: 'A finished work',
				status: 'publish',
			} ),
			create( 'galerio_work', {
				title: 'An unfinished work',
				status: 'draft',
			} ),
		] );
		ids.galerio_work = works.map( ( { id } ) => id );
		const show = await create( 'galerio_collection', {
			title: 'A show in the making',
			status: 'draft',
			galerio_fields: { works: ids.galerio_work },
		} );
		ids.galerio_collection = [ show.id ];
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const [ type, list ] of Object.entries( ids ) ) {
			for ( const id of list ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/${ type }/${ id }`,
					params: { force: true },
				} );
			}
		}
		await requestUtils.activatePlugin( PODS );
	} );

	test( 'show in a preview, and never to visitors', async ( {
		browser,
		page,
		requestUtils,
	} ) => {
		const [ show ] = ids.galerio_collection;
		const works = page.locator( '.wp-block-post.type-galerio_work' );
		await page.goto(
			`/?post_type=galerio_collection&p=${ show }&preview=true`
		);
		await expect( works ).toHaveCount( 2 );

		const draft = page.locator( '.wp-block-post.status-draft' );
		await expect( draft ).toContainText( 'An unfinished work' );
		expect(
			await draft.evaluate(
				( el ) => window.getComputedStyle( el, '::before' ).content
			)
		).toContain( 'Draft: not visible to visitors' );

		// Once the show is public, the draft is in its preview only.
		const { link } = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/galerio_collection/${ show }`,
			data: { status: 'publish' },
		} );
		await page.goto( link );
		await expect( works ).toHaveCount( 1 );

		const visitor = await browser.newContext( {
			storageState: { cookies: [], origins: [] },
		} );
		const theirs = await visitor.newPage();
		await theirs.goto( `${ link }?preview=true` );
		await expect( theirs.getByText( 'A finished work' ) ).toBeVisible();
		await expect( theirs.getByText( 'An unfinished work' ) ).toHaveCount(
			0
		);
		await visitor.close();

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/galerio_collection/${ show }`,
			data: { status: 'draft' },
		} );
	} );

	test( 'are listed before publishing', async ( { admin, page } ) => {
		await admin.editPost( ids.galerio_collection[ 0 ] );
		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();

		const panel = page.getByRole( 'region', { name: 'Editor publish' } );
		await expect(
			panel.getByRole( 'button', { name: 'Linked items not published' } )
		).toBeVisible();
		await expect(
			panel.getByRole( 'link', { name: /An unfinished work \(draft\)/ } )
		).toBeVisible();
		await expect( panel ).not.toContainText( 'A finished work' );
	} );
} );
