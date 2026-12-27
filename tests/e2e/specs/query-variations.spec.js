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

/**
 * How many items the page's list shows.
 *
 * @param {Object} page Page.
 * @return {Promise<Object>} Items per page, row limit and Post Template layout.
 */
function readItems( page ) {
	return page.evaluate( () => {
		const store = window.wp.data.select( 'core/block-editor' );
		const attributes = ( name ) =>
			store.getBlockAttributes( store.getBlocksByName( name )[ 0 ] );
		const { query, galerioRows } = attributes( 'core/query' );
		return {
			perPage: query.perPage,
			limit: galerioRows,
			layout: attributes( 'core/post-template' ).layout,
		};
	} );
}

/**
 * Set the content to a list, and open its settings.
 *
 * @param {Object} page            Page.
 * @param {Object} editor          Editor utilities.
 * @param {Object} options
 * @param {Object} options.layout  Post Template's layout.
 * @param {number} options.perPage Items per page.
 * @param {Object} options.list    Other attributes of the list.
 * @param {string} options.after   Markup after the Post Template.
 */
async function openList(
	page,
	editor,
	{ layout, perPage = 9, list = {}, after = '' }
) {
	const attributes = {
		queryId: 1,
		query: {
			perPage,
			pages: 0,
			offset: 0,
			postType: 'galerio_work',
			order: 'desc',
			orderBy: 'date',
			inherit: false,
		},
		namespace: 'galerio/list',
		...list,
	};
	await editor.setContent(
		`<!-- wp:query ${ JSON.stringify( attributes ) } -->
<div class="wp-block-query"><!-- wp:post-template ${ JSON.stringify( {
			layout,
		} ) } -->
<!-- wp:post-title /-->
<!-- /wp:post-template -->${ after }</div>
<!-- /wp:query -->`
	);
	await page.evaluate( () => {
		const { select, dispatch } = window.wp.data;
		dispatch( 'core/block-editor' ).selectBlock(
			select( 'core/block-editor' ).getBlocksByName( 'core/query' )[ 0 ]
		);
	} );
	await editor.openDocumentSettingsSidebar();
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

		// Its rows set the number of items.
		const rows = page.getByRole( 'spinbutton', { name: 'Rows' } );
		await expect( rows ).toHaveValue( '3' );
		await rows.fill( '4' );
		await expect
			.poll( () => readItems( page ) )
			.toMatchObject( {
				perPage: 12,
			} );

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

		// The type's own card can be chosen again.
		await editor.clickBlockToolbarButton( 'Change design' );
		await page
			.getByRole( 'option', { name: 'Standard cards', exact: true } )
			.click();
		await expect
			.poll( () => readList( page ) )
			.toMatchObject( { postType: 'galerio_article', card: [ 'card' ] } );
		await expect(
			editor.canvas.locator( '.galerio-card-article' ).first()
		).toBeVisible();
	} );

	test( 'articles start at one per row, until changed', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await insertList( page, editor, 'Galerio List' );
		const type = page.getByRole( 'combobox', { name: 'Post type' } );
		const perRow = page.getByRole( 'spinbutton', {
			name: 'Items per row',
		} );
		const card = async () => ( await readList( page ) ).card;

		await type.selectOption( 'galerio_article' );
		await expect( perRow ).toHaveValue( '1' );
		await expect.poll( card ).toEqual( [ 'card-article' ] );
		expect( await readItems( page ) ).toMatchObject( { perPage: 9 } );

		// One undo step.
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).undo() );
		await expect( perRow ).toHaveValue( '3' );
		await expect.poll( () => readList( page ) ).toEqual( WORKS );

		await type.selectOption( 'galerio_article' );
		await expect( perRow ).toHaveValue( '1' );
		await type.selectOption( 'galerio_collection' );
		await expect( perRow ).toHaveValue( '3' );

		await perRow.fill( '2' );
		await type.selectOption( 'galerio_article' );
		await expect.poll( card ).toEqual( [ 'card-article' ] );
		await expect( perRow ).toHaveValue( '2' );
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

	test( 'shows whole rows of a chosen length', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( { postType: 'page', title: 'Rows' } );
		await insertList( page, editor, 'Galerio List' );
		const perRow = page.getByRole( 'spinbutton', {
			name: 'Items per row',
		} );
		const rows = page.getByRole( 'spinbutton', { name: 'Rows' } );
		await expect( perRow ).toHaveValue( '3' );
		await expect( rows ).toHaveValue( '3' );
		await expect(
			page.getByText( 'Shows up to 9 items.', { exact: true } )
		).toBeVisible();
		// Replaced by the two above.
		await expect(
			page.getByRole( 'spinbutton', {
				name: /Items per page|Rows to show/,
			} )
		).toHaveCount( 0 );

		await rows.fill( '1' );
		await expect
			.poll( () => readItems( page ) )
			.toEqual( {
				perPage: 3,
				limit: 0,
				layout: { type: 'grid', columnCount: 3 },
			} );

		// The rows stay as their length changes, in one undo step.
		await perRow.fill( '2' );
		const two = {
			perPage: 2,
			limit: 0,
			layout: { type: 'grid', columnCount: 2 },
		};
		await expect.poll( () => readItems( page ) ).toEqual( two );
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).undo() );
		await expect
			.poll( () => readItems( page ) )
			.toMatchObject( { perPage: 3, layout: { columnCount: 3 } } );
		await perRow.fill( '2' );
		await expect.poll( () => readItems( page ) ).toEqual( two );

		// Every item loaded is shown, on any screen.
		const id = await editor.publishPost();
		const [ published ] = await requestUtils.rest( {
			path: '/wp/v2/pages',
			params: { include: [ id ] },
		} );
		const items = page.locator( '.wp-block-post-template > li' );
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( published.link );
			await expect( items ).toHaveCount( 2 );
			await expect( items.locator( 'visible=true' ) ).toHaveCount( 2 );
		}

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'keeps a saved limit to a number of rows until changed', async ( {
		admin,
		editor,
		page,
	} ) => {
		const layout = { type: 'grid', columnCount: 3 };
		await admin.createNewPost( { postType: 'page' } );
		await openList( page, editor, {
			layout,
			list: { galerioRows: 1, namespace: 'galerio/works' },
			after: `<!-- wp:query-pagination -->
<!-- wp:query-pagination-numbers /-->
<!-- /wp:query-pagination -->`,
		} );

		await expect(
			page.getByRole( 'spinbutton', { name: 'Rows' } )
		).toHaveValue( '1' );
		await expect(
			page.getByText( 'Shows up to 3 items per page.' )
		).toBeVisible();
		expect( await readItems( page ) ).toEqual( {
			perPage: 9,
			limit: 1,
			layout,
		} );

		await page
			.getByRole( 'spinbutton', { name: 'Items per row' } )
			.fill( '4' );
		await expect
			.poll( () => readItems( page ) )
			.toEqual( {
				perPage: 4,
				limit: 0,
				layout: { type: 'grid', columnCount: 4 },
			} );
	} );

	test( 'has a number of items while as many as fit are in a row', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await openList( page, editor, {
			layout: {
				type: 'grid',
				columnCount: null,
				minimumColumnWidth: '32rem',
			},
		} );

		const perRow = page.getByRole( 'spinbutton', {
			name: 'Items per row',
		} );
		const rows = page.getByRole( 'spinbutton', { name: 'Rows' } );
		const number = page.getByRole( 'spinbutton', {
			name: 'Number of items',
		} );
		await expect( perRow ).toHaveValue( '' );
		await expect( rows ).toHaveCount( 0 );
		await expect( number ).toHaveValue( '9' );
		await number.fill( '7' );
		await expect
			.poll( () => readItems( page ) )
			.toMatchObject( { perPage: 7 } );

		// The chosen number is always reached, so the minimum width goes.
		await perRow.fill( '3' );
		await expect
			.poll( () => readItems( page ) )
			.toEqual( {
				perPage: 9,
				limit: 0,
				layout: { type: 'grid', columnCount: 3 },
			} );
		await expect( rows ).toHaveValue( '3' );

		// One undo step. Not checked on the work card, as WordPress loses the redo of
		// any setting when a card has template parts inside it.
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).undo() );
		await expect
			.poll( () => readItems( page ) )
			.toMatchObject( {
				perPage: 7,
				layout: { minimumColumnWidth: '32rem' },
			} );
		await page.evaluate( () => window.wp.data.dispatch( 'core' ).redo() );
		await expect
			.poll( () => readItems( page ) )
			.toMatchObject( { perPage: 9, layout: { columnCount: 3 } } );
	} );

	test( 'has its own space between items', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( { postType: 'page', title: 'Spacing' } );
		await openList( page, editor, {
			layout: { type: 'grid', columnCount: 3 },
		} );
		const readGap = () =>
			page.evaluate( () => {
				const store = window.wp.data.select( 'core/block-editor' );
				return store.getBlockAttributes(
					store.getBlocksByName( 'core/post-template' )[ 0 ]
				).style;
			} );
		const across = page.getByRole( 'combobox', {
			name: 'Horizontal item spacing',
		} );
		const down = page.getByRole( 'combobox', {
			name: 'Vertical item spacing',
		} );
		const pick = async ( control, option ) => {
			await control.click();
			await page
				.getByRole( 'option', { name: option, exact: true } )
				.click();
			await expect( control ).toHaveText( option );
			await expect( page.getByRole( 'option' ) ).toHaveCount( 0 );
		};

		const setPerRow = async ( count ) => {
			await page.getByRole( 'tab', { name: 'Settings' } ).click();
			await page
				.getByRole( 'spinbutton', { name: 'Items per row' } )
				.fill( count );
			await page.getByRole( 'tab', { name: 'Styles' } ).click();
		};

		await page.getByRole( 'tab', { name: 'Styles' } ).click();
		await expect( across ).toHaveText( 'Default' );
		await pick( down, 'Large' );
		await expect.poll( readGap ).toEqual( {
			spacing: { blockGap: { top: 'var:preset|spacing|50' } },
		} );

		// One item per row has no space across.
		await setPerRow( '1' );
		await expect( down ).toHaveText( 'Large' );
		await expect( across ).toHaveCount( 0 );
		await setPerRow( '3' );

		await page
			.getByRole( 'button', { name: 'Dimensions options' } )
			.click();
		await page.getByRole( 'menuitem', { name: 'Reset all' } ).click();
		await expect.poll( readGap ).toBeUndefined();
		await page.keyboard.press( 'Escape' );

		await pick( across, 'None' );
		await pick( down, 'Large' );
		await expect.poll( readGap ).toEqual( {
			spacing: { blockGap: { top: 'var:preset|spacing|50', left: '0' } },
		} );

		const id = await editor.publishPost();
		const [ published ] = await requestUtils.rest( {
			path: '/wp/v2/pages',
			params: { include: [ id ] },
		} );
		await page.goto( published.link );
		const list = page.locator( '.wp-block-post-template' );
		await expect( list ).toHaveCSS( 'column-gap', '0px' );
		await expect( list ).not.toHaveCSS( 'row-gap', /^(0px|normal)$/ );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'has a number of items in a carousel', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await openList( page, editor, {
			layout: { type: 'grid', columnCount: 3 },
		} );
		await page.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			const store = select( 'core/block-editor' );
			const [ list ] = store.getBlocksByName( 'core/query' );
			const [ carousel ] = window.wp.blocks.switchToBlockType(
				store.getBlock( list ),
				'galerio/carousel'
			);
			dispatch( 'core/block-editor' ).replaceBlock( list, carousel );
			dispatch( 'core/block-editor' ).selectBlock(
				store.getBlocksByName( 'core/query' )[ 0 ]
			);
		} );

		await expect(
			page.getByRole( 'spinbutton', { name: 'Number of items' } )
		).toHaveValue( '9' );
		await expect(
			page.getByRole( 'spinbutton', { name: /^(Items per row|Rows)$/ } )
		).toHaveCount( 0 );
		await page.getByRole( 'tab', { name: 'Styles' } ).click();
		await expect(
			page.getByRole( 'combobox', { name: 'Block spacing' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'combobox', { name: /item spacing/ } )
		).toHaveCount( 0 );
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
