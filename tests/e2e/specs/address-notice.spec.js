/**
 * Warning about a page at the same address as an archive.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Address notice', () => {
	const made = [];

	const make = async ( requestUtils, data ) => {
		const item = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { status: 'publish', ...data },
		} );
		made.push( item.id );
		return item;
	};

	const content = ( page ) =>
		page.getByRole( 'region', { name: 'Editor content' } );

	const warning = ( page ) =>
		content( page ).getByText( 'Visitors can’t see this page' );

	const edit = ( page, changes ) =>
		page.evaluate(
			( next ) =>
				window.wp.data.dispatch( 'core/editor' ).editPost( next ),
			changes
		);

	// Longer than the script's debounce.
	const settle = ( page ) => page.waitForTimeout( 1500 );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of made ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'follows the title of a new page', async ( { page, admin } ) => {
		await admin.createNewPost( { postType: 'page' } );
		await edit( page, { title: 'Collections' } );
		await expect( warning( page ) ).toContainText(
			/the Collections list has the same address, .*\/collections\//
		);

		await edit( page, { title: 'Collections policy' } );
		await expect( warning( page ) ).toBeHidden();
	} );

	test( 'shows on a published page until its slug changes', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const item = await make( requestUtils, {
			title: 'Our works',
			slug: 'works',
		} );

		// The address resolves to the archive.
		await page.goto( item.link );
		await expect( page.locator( 'body' ) ).toHaveClass(
			/post-type-archive-galerio_work/
		);

		await admin.editPost( item.id );
		await expect( warning( page ) ).toContainText( 'the Works list' );

		// A dismissed notice stays dismissed while the address is unchanged.
		await content( page )
			.getByRole( 'button', { name: 'Close', exact: true } )
			.click();
		await edit( page, { title: 'All our works' } );
		await settle( page );
		await expect( warning( page ) ).toBeHidden();

		await edit( page, { slug: 'our-works' } );
		await settle( page );
		await edit( page, { slug: 'works' } );
		await expect( warning( page ) ).toBeVisible();
		await edit( page, { slug: 'our-works' } );
		await expect( warning( page ) ).toBeHidden();
	} );

	test( 'leaves a page below another page alone', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const parent = await make( requestUtils, { title: 'About us' } );
		const child = await make( requestUtils, {
			title: 'Works',
			slug: 'works',
			parent: parent.id,
		} );

		await admin.editPost( child.id );
		await settle( page );
		await expect( warning( page ) ).toBeHidden();
	} );
} );
