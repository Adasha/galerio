/**
 * Visitors see an image's credit and copyright: under a work's main image, in
 * gallery captions and in the lightbox.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const LINE = 'Image: Rhys Parry. © Nia Morgan';

test( 'a work shows its images’ credits', async ( { page, requestUtils } ) => {
	const [ source ] = await requestUtils.rest( {
		path: '/wp/v2/media',
		params: { media_type: 'image', per_page: 1 },
	} );
	const before = source.galerio_fields;
	const setFields = ( fields ) =>
		requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/media/${ source.id }`,
			data: { galerio_fields: fields },
		} );
	let work;

	try {
		await setFields( { credit: 'Rhys Parry', copyright: 'Nia Morgan' } );
		work = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_work',
			data: {
				title: 'Credited study',
				status: 'publish',
				galerio_fields: {
					definitive_image: source.id,
					images: [ source.id ],
				},
			},
		} );
		await page.goto( work.link );

		// Below the main image, above the title.
		const credit = page.locator(
			'.is-style-image-box + .wp-block-galerio-field-display'
		);
		await expect( credit ).toHaveText( LINE );

		const gallery = page.locator( '.wp-block-galerio-gallery' );
		await expect(
			gallery.locator( '.wp-block-galerio-gallery__credit' )
		).toHaveText( LINE );

		await gallery.locator( '.wp-block-galerio-gallery__link' ).click();
		await expect(
			page.getByRole( 'dialog', { name: 'Image viewer' } )
		).toContainText( LINE );
	} finally {
		await setFields( {
			credit: before.credit,
			copyright: before.copyright,
		} );
		if ( work ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/galerio_work/${ work.id }`,
				params: { force: true },
			} );
		}
	}
} );
