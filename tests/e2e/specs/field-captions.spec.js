/**
 * A captioned image in a rich text field, which has a fixed width inline.
 * WordPress processes shortcodes in the page's content, but not in templates.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const IMAGE = '/wp-content/themes/galerio/screenshot.png';

const LAYOUTS = {
	template: {},
	content: {
		template: 'wp-custom-template-blank',
		content:
			'<!-- wp:galerio/field-display {"key":"collection.description"} /-->',
	},
};

for ( const [ place, layout ] of Object.entries( LAYOUTS ) ) {
	test.describe( `Captioned image in a field in the ${ place }`, () => {
		let show;

		test.beforeAll( async ( { requestUtils } ) => {
			show = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/galerio_collection',
				data: {
					title: 'Show with a caption',
					status: 'publish',
					...layout,
					galerio_fields: {
						description: `[caption id="attachment_1" align="aligncenter" width="930"]<img class="wp-image-1 size-large" src="${ IMAGE }" alt="" width="930" height="620" /> The whole group[/caption]`,
					},
				},
			} );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/galerio_collection/${ show.id }`,
				params: { force: true },
			} );
		} );

		for ( const width of [ 390, 900 ] ) {
			test( `fits its column at ${ width }px`, async ( { page } ) => {
				await page.setViewportSize( { width, height: 800 } );
				await page.goto( show.link );

				const figure = page.locator( '.wp-caption' );
				await expect( figure ).toContainText( 'The whole group' );
				await expect( page.locator( 'main' ) ).not.toContainText(
					'[caption'
				);

				const overflow = await figure.evaluate(
					( el ) =>
						el.getBoundingClientRect().right -
						el.parentElement.getBoundingClientRect().right
				);
				expect( overflow ).toBeLessThanOrEqual( 1 );
				expect(
					await page.evaluate(
						() =>
							document.documentElement.scrollWidth -
							document.documentElement.clientWidth
					)
				).toBeLessThanOrEqual( 0 );
			} );
		}
	} );
}
