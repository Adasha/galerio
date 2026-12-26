/**
 * Card designs: each shows the details of the item's type.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const TYPES = {
	galerio_work: 'View work',
	galerio_profile: 'View profile',
	galerio_collection: 'View collection',
	galerio_article: 'Read article',
};

const query = ( postType, slug ) =>
	`<!-- wp:query {"query":{"perPage":1,"pages":0,"offset":0,"postType":"${ postType }","order":"desc","orderBy":"date","inherit":false}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:template-part {"slug":"${ slug }","tagName":"div","className":"test-${ postType }"} /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->`;

test.describe( 'Card designs', () => {
	const pages = [];

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of pages ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ id }`,
				params: { force: true },
			} );
		}
	} );

	for ( const [ slug, hasButton, hasStandfirst ] of [
		[ 'card-overlay', true, false ],
		[ 'card-stacked', false, false ],
		[ 'card-stacked-whole', false, false ],
		[ 'card-side-by-side', false, true ],
	] ) {
		test( `${ slug } shows each type's details`, async ( {
			page,
			requestUtils,
		} ) => {
			const { id, link } = await requestUtils.createPage( {
				title: `Design ${ slug }`,
				status: 'publish',
				content: Object.keys( TYPES )
					.map( ( type ) => query( type, slug ) )
					.join( '\n\n' ),
			} );
			pages.push( id );
			await page.goto( link );

			for ( const [ type, label ] of Object.entries( TYPES ) ) {
				const card = page.locator( `.test-${ type }` );
				await expect(
					card
						.getByRole( 'heading', { level: 2 } )
						.getByRole( 'link' )
				).toBeVisible();

				const button = card.locator( '.wp-block-read-more' );
				await expect( button ).toHaveCount( 1 );
				await expect( button ).toContainText(
					new RegExp( label, 'i' )
				);
				await expect( button ).toBeVisible( { visible: hasButton } );
			}

			await expect(
				page.locator( '.test-galerio_article .galerio-card-standfirst' )
			).toBeVisible( { visible: hasStandfirst } );
		} );
	}

	test( 'the editor shows the details of the list’s type', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.setContent( query( 'galerio_work', 'card-overlay' ) );

		const button = editor.canvas.locator( '.wp-block-read-more' ).first();
		await expect( button ).toContainText( /View work/i );

		// Shown only: the saved block keeps the generic part.
		await page.waitForTimeout( 500 );
		expect( await editor.getEditedPostContent() ).toContain(
			'"slug":"card-overlay"'
		);
	} );
} );
