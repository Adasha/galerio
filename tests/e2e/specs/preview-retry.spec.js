/**
 * Gallery and carousel previews in the editor when the server answers with a web
 * page instead of data.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const BLOCKS = {
	gallery: {
		block: {
			name: 'galerio/gallery',
			attributes: { source: 'field', field: 'collection.images' },
		},
		title: 'Galerio Gallery',
		preview: '.wp-block-galerio-gallery__item',
	},
	carousel: {
		block: {
			name: 'galerio/carousel',
			attributes: { postTypes: [ 'galerio_work' ] },
		},
		title: 'Galerio Carousel',
		preview: '.wp-block-galerio-carousel__slide',
	},
};

for ( const [ name, { block, title, preview } ] of Object.entries( BLOCKS ) ) {
	test.describe( `Preview of the ${ name }`, () => {
		let requests, failures;

		test.beforeEach( async ( { admin, page, requestUtils } ) => {
			requests = 0;
			await page.route( /block-renderer/, ( route ) =>
				++requests <= failures
					? route.fulfill( {
							status: 503,
							contentType: 'text/html',
							body: '<html><body>Busy</body></html>',
						} )
					: route.continue()
			);

			const [ collection ] = await requestUtils.rest( {
				path: '/wp/v2/galerio_collection',
				params: { slug: 'shorelines' },
			} );
			await admin.editPost( collection.id );
		} );

		test( 'loads by itself after two failures', async ( { editor } ) => {
			failures = 2;
			await editor.insertBlock( block );

			const canvas = editor.canvas.locator(
				`[data-type="${ block.name }"]`
			);
			await expect( canvas.locator( preview ).first() ).toBeVisible( {
				timeout: 15000,
			} );
			expect( requests ).toBe( 3 );
		} );

		test( 'offers another try after three failures', async ( {
			editor,
			page,
		} ) => {
			failures = 3;
			await editor.insertBlock( block );

			const canvas = editor.canvas.locator(
				`[data-type="${ block.name }"]`
			);
			const button = canvas.getByRole( 'button', { name: 'Try again' } );
			await expect( button ).toBeVisible( { timeout: 15000 } );
			await expect( canvas ).toContainText( title );
			await expect( canvas ).toContainText(
				'The preview could not be loaded.'
			);

			// No further requests until asked.
			await page.waitForTimeout( 1500 );
			expect( requests ).toBe( 3 );

			await button.click();
			await expect( canvas.locator( preview ).first() ).toBeVisible();
			await expect( button ).toBeHidden();
			await expect( canvas ).toBeFocused();
			expect( requests ).toBe( 4 );
		} );
	} );
}
