/**
 * The edit screens of Galerio's content types.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Edit screen', () => {
	test( 'names the meta box pane', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const type = await requestUtils.rest( {
			path: '/wp/v2/types/galerio_profile',
			params: { context: 'edit' },
		} );
		const name = type.labels.singular_name;

		await admin.createNewPost( { postType: 'galerio_profile' } );

		const pane = page.getByRole( 'button', { name: `${ name } details` } );
		await expect( pane ).toBeVisible();
		await expect( pane ).toHaveCSS( 'font-weight', '600' );
		await expect(
			page.getByRole( 'button', { name: 'Meta Boxes' } )
		).toHaveCount( 0 );
	} );
} );
