/**
 * The Galerio List, from the inserter to the front end.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Insert a Galerio List from the inserter and open its settings.
 *
 * @param {Object} page   Page.
 * @param {Object} editor Editor utilities.
 * @param {string} search Text to search for.
 */
async function insertList( page, editor, search ) {
	await page
		.getByRole( 'region', { name: 'Editor top bar' } )
		.getByRole( 'button', { name: 'Block Inserter' } )
		.click();
	await page.getByRole( 'searchbox', { name: 'Search' } ).fill( search );
	await page.getByRole( 'option', { name: /Galerio List/ } ).click();
	await editor.openDocumentSettingsSidebar();
}

/**
 * The page's list: its settings and card.
 *
 * @param {Object} page Page.
 * @return {Promise<Object>} Namespace, query and card.
 */
function readList( page ) {
	return page.evaluate( () => {
		const store = window.wp.data.select( 'core/block-editor' );
		const { attributes, innerBlocks } = store.getBlock(
			store.getBlocksByName( 'core/query' )[ 0 ]
		);
		const { postType, order, orderBy, inherit, galerioStatus } =
			attributes.query;
		return {
			postType,
			order: `${ orderBy }/${ order }`,
			inherit,
			dates: galerioStatus,
			card: innerBlocks[ 0 ].innerBlocks.map(
				( block ) => block.attributes.slug || block.name
			),
		};
	} );
}

const WORKS = {
	postType: 'galerio_work',
	order: 'date/desc',
	inherit: false,
	dates: undefined,
	card: [ 'card-work' ],
};

test.describe( 'Galerio List', () => {
	test( 'lists current and upcoming collections only', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( { postType: 'page', title: 'On now' } );

		// Dates are previewed from records already loaded in the editor. A server render per card
		// previously triggered a host's firewall.
		let renders = 0;
		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'block-renderer' ) ) {
				renders++;
			}
		} );

		await insertList( page, editor, 'Galerio List' );
		await page
			.getByRole( 'combobox', { name: 'Post type' } )
			.selectOption( 'galerio_collection' );
		await page
			.getByRole( 'combobox', { name: 'Show' } )
			.selectOption( 'current-upcoming' );

		// The dates set the order.
		await expect(
			page.getByRole( 'combobox', { name: 'Order by' } )
		).toHaveCount( 0 );
		await expect(
			editor.canvas
				.locator( '.wp-block-galerio-exhibition-dates' )
				.filter( { hasText: 'On now' } )
				.first()
		).toBeVisible();
		await expect(
			editor.canvas
				.locator( '.wp-block-galerio-exhibition-dates time' )
				.first()
		).toBeVisible();

		expect( renders ).toBe( 0 );

		// The number of items is configurable.
		const perPage = page.getByRole( 'spinbutton', {
			name: 'Items per page',
		} );
		await expect( perPage ).toHaveValue( '9' );
		await perPage.fill( '12' );
		await expect
			.poll( async () => {
				const [ block ] = await editor.getBlocks();
				return block.attributes.query.perPage;
			} )
			.toBe( 12 );

		// The preview matches the front end.
		const previews = await editor.canvas
			.locator( '.wp-block-galerio-exhibition-dates' )
			.allInnerTexts();

		const id = await editor.publishPost();
		const [ published ] = await requestUtils.rest( {
			path: '/wp/v2/pages',
			params: { include: [ id ] },
		} );

		await page.goto( published.link );
		const list = page.locator( '.wp-block-post-template' );
		await expect( list ).toContainText( 'Shorelines' );
		await expect( list ).not.toContainText( 'Studio Ceramics' );
		await expect( list ).toContainText( 'On now' );
		for ( const preview of previews.filter( ( text ) =>
			/\d/.test( text )
		) ) {
			await expect( list ).toContainText( preview, { ignoreCase: true } );
		}

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'the order and card follow the content type until changed', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		// Found by the site's name for a content type.
		await insertList( page, editor, 'profiles' );
		await expect.poll( () => readList( page ) ).toEqual( WORKS );

		const type = page.getByRole( 'combobox', { name: 'Post type' } );
		const profiles = {
			...WORKS,
			postType: 'galerio_profile',
			order: 'title/asc',
			card: [ 'card-profile' ],
		};
		await type.selectOption( 'galerio_profile' );
		await expect.poll( () => readList( page ) ).toEqual( profiles );
		// Neither filter is for profiles.
		await expect(
			page.getByRole( 'button', { name: /^(Dates|Availability)$/ } )
		).toHaveCount( 0 );

		// One undo step.
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).undo() );
		await expect.poll( () => readList( page ) ).toEqual( WORKS );
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).redo() );
		await expect.poll( () => readList( page ) ).toEqual( profiles );

		// A chosen design and order stay.
		await editor.clickBlockToolbarButton( 'Change design' );
		await page
			.getByRole( 'option', { name: 'Overlay cards', exact: true } )
			.click();
		await page
			.getByRole( 'combobox', { name: 'Order by' } )
			.selectOption( 'title/desc' );
		await type.selectOption( 'galerio_article' );
		await expect
			.poll( () => readList( page ) )
			.toEqual( {
				...WORKS,
				postType: 'galerio_article',
				order: 'title/desc',
				card: [ 'card-overlay' ],
			} );
	} );

	test( 'resetting the settings keeps a list of its own', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await insertList( page, editor, 'Galerio List' );
		await page
			.getByRole( 'combobox', { name: 'Order by' } )
			.selectOption( 'title/asc' );
		await page.getByRole( 'button', { name: 'Settings options' } ).click();
		await page.getByRole( 'menuitem', { name: 'Reset all' } ).click();
		await expect.poll( () => readList( page ) ).toEqual( WORKS );
	} );

	test( 'has the settings of the lists it replaces', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.setContent(
			`<!-- wp:query {"queryId":1,"query":{"perPage":9,"pages":0,"offset":0,"postType":"galerio_collection","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false,"galerioStatus":"past"},"namespace":"galerio/exhibitions","galerioRows":1} -->
<div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:template-part {"slug":"card-collection","tagName":"div"} /-->
<!-- /wp:post-template --></div>
<!-- /wp:query -->`
		);
		const before = await editor.getEditedPostContent();
		await page.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			const store = select( 'core/block-editor' );
			dispatch( 'core/block-editor' ).selectBlock(
				store.getBlocksByName( 'core/query' )[ 0 ]
			);
		} );
		await editor.openDocumentSettingsSidebar();

		await expect(
			page
				.getByRole( 'region', { name: 'Editor settings' } )
				.getByRole( 'heading', { name: 'Galerio List' } )
		).toBeVisible();
		const dates = page.getByRole( 'combobox', { name: 'Show' } );
		await expect( dates ).toHaveValue( 'past' );
		// Opening it changes nothing.
		expect( await editor.getEditedPostContent() ).toBe( before );

		await dates.selectOption( '' );
		await expect(
			page.getByRole( 'combobox', { name: 'Order by' } )
		).toBeVisible();
		await expect
			.poll( () => readList( page ) )
			.toMatchObject( {
				postType: 'galerio_collection',
				card: [ 'card-collection' ],
			} );
	} );

	test( 'can leave out the item whose page it is on', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'galerio_collection' } );
		await insertList( page, editor, 'Galerio List' );
		await page
			.getByRole( 'combobox', { name: 'Post type' } )
			.selectOption( 'galerio_collection' );
		await page.getByRole( 'button', { name: 'Filters options' } ).click();
		await expect(
			page.getByRole( 'menuitemcheckbox', { name: /Exclude/ } )
		).toBeVisible();
	} );
} );
