/**
 * A profile's portrait next to its biography, and its title in the editor.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PAGE = '/profile/ana-morgan/';

test.describe( 'Profile portrait', () => {
	let id;

	test.beforeAll( async ( { requestUtils } ) => {
		const [ profile ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_profile',
			params: { per_page: 1, search: 'Ana Morgan' },
		} );
		id = profile.id;
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/galerio_profile/${ id }`,
			data: {
				galerio_fields: { show_portrait: true },
				meta: { galerio_use_own_image: false },
			},
		} );
	} );

	test( 'sits to the left of the biography', async ( { page } ) => {
		await page.goto( PAGE );

		const portrait = page.locator( '.galerio-portrait' );
		await expect( portrait.locator( 'img' ) ).toBeVisible();

		const left = await portrait.boundingBox();
		const text = await page
			.getByText( 'paints the light of the Gower coast' )
			.evaluate( ( el ) => {
				const range = document.createRange();
				range.selectNodeContents( el );
				const { left: x, top: y } = range.getBoundingClientRect();
				return { x, y };
			} );

		expect( text.x ).toBeGreaterThan( left.x + left.width );
		expect( text.y ).toBeLessThan( left.y + left.height );
	} );

	test( 'goes when the profile hides it', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/galerio_profile/${ id }`,
			data: { galerio_fields: { show_portrait: false } },
		} );

		await page.goto( PAGE );
		await expect( page.getByText( 'Gower coast' ).first() ).toBeVisible();
		await expect( page.locator( '.galerio-portrait' ) ).toHaveCount( 0 );
	} );

	test( 'isn’t repeated when the banner shows it', async ( {
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/galerio_profile/${ id }`,
			data: { meta: { galerio_use_own_image: true } },
		} );

		await page.goto( PAGE );
		await expect( page.getByText( 'Gower coast' ).first() ).toBeVisible();
		await expect( page.locator( '.galerio-portrait' ) ).toHaveCount( 0 );
	} );

	test( 'the editor shows the name as typed', async ( { admin, editor } ) => {
		await admin.editPost( id );
		await expect(
			editor.canvas.getByRole( 'textbox', { name: 'Add title' } )
		).toHaveCSS( 'text-transform', 'none' );
	} );
} );
