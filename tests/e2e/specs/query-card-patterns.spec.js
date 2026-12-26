/**
 * Card patterns in Query Loops: changing the design keeps the list's settings.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const LIST = {
	namespace: 'galerio/exhibitions',
	galerioRows: 2,
	className: 'my-list',
	query: {
		perPage: 5,
		pages: 0,
		offset: 1,
		postType: 'galerio_collection',
		order: 'asc',
		orderBy: 'title',
		inherit: false,
		galerioStatus: 'current',
		taxQuery: { include: { galerio_collection_category: [ 1 ] } },
	},
};

const list = ( attributes ) =>
	`<!-- wp:query ${ JSON.stringify( attributes ) } -->
<div class="wp-block-query my-list"><!-- wp:heading -->
<h2 class="wp-block-heading">Kept heading</h2>
<!-- /wp:heading -->

<!-- wp:post-template {"layout":{"type":"grid","columnCount":2}} -->
<!-- wp:post-title /-->
<!-- /wp:post-template -->

<!-- wp:query-pagination -->
<!-- wp:query-pagination-numbers /-->
<!-- /wp:query-pagination -->

<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p>Kept message</p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results --></div>
<!-- /wp:query -->`;

/**
 * Select the Query Loop and choose a design.
 *
 * @param {Object} page   Page.
 * @param {Object} editor Editor utilities.
 * @param {string} name   Pattern title.
 */
async function changeDesign( page, editor, name ) {
	await page.evaluate( () => {
		const { select, dispatch } = window.wp.data;
		const [ id ] =
			select( 'core/block-editor' ).getBlocksByName( 'core/query' );
		dispatch( 'core/block-editor' ).selectBlock( id );
	} );
	await editor.clickBlockToolbarButton( 'Change design' );
	await page.getByRole( 'option', { name, exact: true } ).click();
}

/**
 * The page's Query Loop, without generated IDs.
 *
 * @param {Object} page Page.
 * @return {Promise<Object>} Attributes, and the names of its blocks.
 */
function readList( page ) {
	return page.evaluate( () => {
		const { select } = window.wp.data;
		const store = select( 'core/block-editor' );
		const [ id ] = store.getBlocksByName( 'core/query' );
		const { attributes, innerBlocks } = store.getBlock( id );
		const { queryId, ...rest } = attributes;
		const template = innerBlocks.find(
			( { name } ) => name === 'core/post-template'
		);
		return {
			attributes: JSON.parse( JSON.stringify( rest ) ),
			blocks: innerBlocks.map( ( { name } ) => name ),
			layout: template.attributes.layout,
			card: template.innerBlocks.map(
				( { name, attributes: { slug } } ) => slug || name
			),
		};
	} );
}

test.describe( 'Card patterns in Query Loops', () => {
	test( 'change the card and nothing else', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.setContent( list( LIST ) );
		const before = await readList( page );
		expect( before.card ).toEqual( [ 'core/post-title' ] );

		await changeDesign( page, editor, 'Overlay cards' );
		await expect
			.poll( () => readList( page ) )
			.toEqual( { ...before, card: [ 'card-overlay' ] } );
		const content = await editor.getEditedPostContent();
		expect( content ).toContain( 'Kept heading' );
		expect( content ).toContain( 'Kept message' );
		expect( content ).not.toContain( 'galerioCards' );

		// And from one card to another.
		await changeDesign( page, editor, 'Side by side cards' );
		await expect
			.poll( () => readList( page ) )
			.toEqual( { ...before, card: [ 'card-side-by-side' ] } );

		// One undo step each.
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).undo() );
		await expect
			.poll( () => readList( page ) )
			.toEqual( { ...before, card: [ 'card-overlay' ] } );
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).undo() );
		await expect.poll( () => readList( page ) ).toEqual( before );
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).redo() );
		await expect
			.poll( () => readList( page ) )
			.toEqual( { ...before, card: [ 'card-overlay' ] } );
	} );

	test( 'start a new Query Loop, with its settings in the sidebar', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( { name: 'core/query' } );
		await editor.canvas
			.getByRole( 'button', { name: 'Choose', exact: true } )
			.click();
		await page
			.getByRole( 'dialog', { name: 'Choose a pattern' } )
			.getByRole( 'option', { name: 'Stacked cards', exact: true } )
			.click();

		await expect
			.poll( async () => {
				const { attributes, card } = await readList( page );
				return [ card, attributes.metadata ];
			} )
			.toEqual( [ [ 'card-stacked' ], undefined ] );
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByRole( 'radio', { name: 'Custom', exact: true } )
		).toBeVisible();
	} );

	test( 'keep an archive a list of its own items', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.visitSiteEditor( {
			postId: 'galerio//archive-galerio_work',
			postType: 'wp_template',
			canvas: 'edit',
		} );
		await editor.canvas
			.locator( '.galerio-card-work' )
			.first()
			.waitFor( { timeout: 20000 } );
		const before = await readList( page );

		// WordPress locks the layout of a theme's pattern until asked.
		await editor.canvas
			.locator( 'main' )
			.click( { position: { x: 5, y: 5 } } );
		await editor.openDocumentSettingsSidebar();
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'button', { name: 'Edit pattern' } )
			.click();
		await changeDesign( page, editor, 'Stacked cards' );
		await expect
			.poll( () => readList( page ) )
			.toEqual( { ...before, card: [ 'card-stacked' ] } );
	} );
} );
