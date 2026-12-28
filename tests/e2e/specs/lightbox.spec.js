/**
 * Images on works, collections, articles and profiles open in the lightbox,
 * including those linked to their own file. WordPress's lightbox and the Gallery
 * block's have the same colours and motion.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Lightbox', () => {
	test( 'an image linked to its file opens in the lightbox on a work', async ( {
		page,
		requestUtils,
	} ) => {
		const [ media ] = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: { per_page: 1, media_type: 'image' },
		} );
		const url = media.source_url;
		const image = ( link ) =>
			`<!-- wp:image {"id":${ media.id },"linkDestination":"${ link }"} --><figure class="wp-block-image"><a href="${ link === 'media' ? url : '/' }"><img src="${ url }" alt="" class="wp-image-${ media.id }"/></a></figure><!-- /wp:image -->`;

		const work = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_work',
			data: {
				title: 'Linked image study',
				status: 'publish',
				content: image( 'media' ) + image( 'custom' ),
			},
		} );

		try {
			await page.goto( work.link );
			const figures = page.locator(
				'.wp-block-post-content figure.wp-block-image'
			);

			// File links are replaced by the lightbox.
			await expect( figures.nth( 0 ) ).toHaveClass(
				/wp-lightbox-container/
			);
			await expect( figures.nth( 0 ).locator( 'a' ) ).toHaveCount( 0 );
			await figures.nth( 0 ).locator( 'img' ).click();
			await expect( page.locator( '.wp-lightbox-overlay' ) ).toHaveClass(
				/active/
			);
			await page.keyboard.press( 'Escape' );

			// Page links are kept.
			await expect( figures.nth( 1 ).locator( 'a' ) ).toHaveCount( 1 );
			await expect( figures.nth( 1 ) ).not.toHaveClass(
				/wp-lightbox-container/
			);
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/galerio_work/${ work.id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'a work’s main image opens with its other images', async ( {
		page,
		requestUtils,
	} ) => {
		const images = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: { per_page: 3, media_type: 'image', orderby: 'id' },
		} );
		const ids = images.map( ( { id } ) => id );
		const work = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_work',
			data: {
				title: 'Lightbox study',
				status: 'publish',
				// The main image is also in the list, and is shown once.
				galerio_fields: { definitive_image: ids[ 0 ], images: ids },
				content: `<!-- wp:image {"id":${ ids[ 1 ] }} --><figure class="wp-block-image"><img src="${ images[ 1 ].source_url }" alt="" class="wp-image-${ ids[ 1 ] }"/></figure><!-- /wp:image -->`,
			},
		} );
		const colours = ( locator ) =>
			locator.evaluate( ( element ) => {
				const style = window.getComputedStyle( element );
				return [ style.backgroundColor, style.fill, style.color ];
			} );

		try {
			await page.goto( work.link );
			const main = page.locator( '.galerio-lightbox-link' );
			const lightbox = page.locator( '.galerio-lightbox' );

			await main.click();
			await expect( lightbox.getByText( '1 of 3' ) ).toBeVisible();
			await page.keyboard.press( 'ArrowRight' );
			await expect( lightbox.getByText( '2 of 3' ) ).toBeVisible();
			await page.keyboard.press( 'ArrowLeft' );
			await page.keyboard.press( 'Escape' );
			await expect( lightbox ).toBeHidden();
			await expect( main ).toBeFocused();

			// Both lightboxes have the page's colours.
			const [ background, , text ] = await colours(
				page.locator( 'body' )
			);
			await main.click();
			await expect
				.poll( async () => ( await colours( lightbox ) )[ 0 ] )
				.toBe( background );
			expect( ( await colours( lightbox ) )[ 2 ] ).toBe( text );
			await page.keyboard.press( 'Escape' );
			await expect( lightbox ).toBeHidden();

			await page.locator( '.wp-lightbox-container img' ).click();
			const overlay = page.locator( '.wp-lightbox-overlay.active' );
			expect(
				( await colours( overlay.locator( '.scrim' ) ) )[ 0 ]
			).toBe( background );
			expect(
				(
					await colours(
						overlay.locator( '.wp-lightbox-close-button' )
					)
				)[ 1 ]
			).toBe( text );
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/galerio_work/${ work.id }`,
				params: { force: true },
			} );
		}
	} );
} );
