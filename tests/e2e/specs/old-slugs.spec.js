/**
 * A published item whose slug changes: visitors with the old address.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Old slugs', () => {
	for ( const base of [ 'work', 'profile', 'collection', 'article' ] ) {
		test( `an old ${ base } address leads to the new one`, async ( {
			requestUtils,
			request,
		} ) => {
			const types = await requestUtils.rest( { path: '/wp/v2/types' } );
			const path = `/wp/v2/${ types[ `galerio_${ base }` ].rest_base }`;
			const before = await requestUtils.rest( {
				path,
				method: 'POST',
				data: {
					title: 'Old slug test',
					slug: `old-slug-test-${ base }`,
					status: 'publish',
				},
			} );

			try {
				const after = await requestUtils.rest( {
					path: `${ path }/${ before.id }`,
					method: 'POST',
					data: { slug: `new-slug-test-${ base }` },
				} );
				const response = await request.get( before.link, {
					maxRedirects: 0,
				} );

				expect( after.link ).not.toBe( before.link );
				expect( response.status() ).toBe( 301 );
				expect( response.headers().location ).toBe( after.link );
			} finally {
				await requestUtils.rest( {
					path: `${ path }/${ before.id }`,
					method: 'DELETE',
					params: { force: true },
				} );
			}
		} );
	}
} );
