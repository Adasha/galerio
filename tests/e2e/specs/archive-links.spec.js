/**
 * Adding archives to a menu by name.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const TIED = { url: { source: 'core/post-data', args: { field: 'link' } } };

test.describe( 'Archive links', () => {
	const made = [];
	let target;

	const make = async ( requestUtils, type, data ) => {
		const item = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ type }`,
			data: { status: 'publish', ...data },
		} );
		made.push( `/wp/v2/${ type }/${ item.id }` );
		return item;
	};

	// Create a menu with one link and open it in the editor.
	const openMenu = async ( { admin, requestUtils, page }, link ) => {
		const menu = await make( requestUtils, 'navigation', {
			title: 'Archive links',
			content: `<!-- wp:navigation-link ${ JSON.stringify( link ) } /-->`,
		} );
		await admin.visitSiteEditor( {
			postId: menu.id,
			postType: 'wp_navigation',
			canvas: 'edit',
		} );
		await page
			.frameLocator( 'iframe[name="editor-canvas"]' )
			.getByText( link.label )
			.first()
			.click();
		return menu;
	};

	const choose = async ( page, search, name ) => {
		await page
			.locator( '.block-editor-link-control input[role="combobox"]' )
			.fill( search );
		await page
			.getByRole( 'option' )
			.filter( { hasText: name } )
			.filter( { hasText: `/${ name.toLowerCase() }` } )
			.first()
			.click();
	};

	// Attributes of the menu's links.
	const links = ( page ) =>
		page.evaluate( () => {
			const editor = window.wp.data.select( 'core/block-editor' );
			const [ menu ] = editor.getBlockOrder();
			return editor
				.getBlockOrder( menu )
				.map( ( id ) => editor.getBlockAttributes( id ) );
		} );

	test.beforeAll( async ( { requestUtils } ) => {
		target = await make( requestUtils, 'pages', { title: 'Linked page' } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const path of made ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path,
				params: { force: true },
			} );
		}
	} );

	test( 'a list is offered by name, and the menu links to it', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const menu = await openMenu(
			{ page, admin, requestUtils },
			{ label: 'Start', url: '/', kind: 'custom' }
		);

		await page
			.frameLocator( 'iframe[name="editor-canvas"]' )
			.getByRole( 'button', { name: /Add (block|link|page)/ } )
			.last()
			.click();

		// Initial suggestions, together with pages.
		for ( const name of [
			'Works',
			'Profiles',
			'Collections',
			'Articles',
		] ) {
			await expect(
				page
					.getByRole( 'option' )
					.filter( { hasText: `${ name }/${ name.toLowerCase() }` } )
			).toBeVisible();
		}

		await choose( page, 'coll', 'Collections' );
		await expect
			.poll( async () => ( await links( page ) )[ 1 ] )
			.toMatchObject( {
				label: 'Collections',
				url: expect.stringMatching( /\/collections\/$/ ),
			} );

		await page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect
			.poll(
				async () =>
					(
						await requestUtils.rest( {
							path: `/wp/v2/navigation/${ menu.id }`,
							params: { context: 'edit' },
						} )
					).content.raw
			)
			.toContain( 'Collections' );

		const shown = await make( requestUtils, 'pages', {
			title: 'Menu page',
			content: `<!-- wp:navigation {"ref":${ menu.id },"overlayMenu":"never"} /-->`,
		} );
		await page.goto( shown.link );
		await page
			.locator( '.entry-content, main' )
			.first()
			.getByRole( 'link', { name: 'Collections', exact: true } )
			.click();
		await expect( page ).toHaveURL( /\/collections\/$/ );
	} );

	for ( const tied of [ true, false ] ) {
		test( `a link to a page can be changed to a list (${
			tied ? 'synced' : 'not synced'
		})`, async ( { page, admin, requestUtils } ) => {
			await openMenu(
				{ page, admin, requestUtils },
				{
					label: 'Linked page',
					type: 'page',
					id: target.id,
					url: target.link,
					kind: 'post-type',
					...( tied && { metadata: { bindings: TIED } } ),
				}
			);
			await page.keyboard.press( 'ControlOrMeta+k' );
			await page.getByRole( 'button', { name: 'Edit link' } ).click();
			if ( tied ) {
				await page
					.getByRole( 'button', { name: 'Unsync and edit' } )
					.click();
			}
			await choose( page, 'coll', 'Collections' );

			await expect
				.poll( async () => ( await links( page ) )[ 0 ].url )
				.toMatch( /\/collections\/$/ );
			const [ link ] = await links( page );
			expect( link.id ).toBeUndefined();
			expect( link.metadata?.bindings ).toBeUndefined();
		} );
	}
} );
