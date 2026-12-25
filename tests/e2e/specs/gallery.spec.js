/**
 * Gallery block: editor preview and lightbox.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Gallery block', () => {
	let page;

	test.beforeAll( async ( { requestUtils } ) => {
		const images = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: { media_type: 'image', per_page: 3, orderby: 'id' },
		} );

		page = await requestUtils.createPage( {
			title: 'Gallery',
			status: 'publish',
			content: `<!-- wp:galerio/gallery ${ JSON.stringify( {
				source: 'media',
				ids: images.map( ( image ) => image.id ),
				order: 'saved',
			} ) } /-->`,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ page.id }`,
			params: { force: true },
		} );
	} );

	test( 'previews a collection’s own images in the editor', async ( {
		admin,
		editor,
		requestUtils,
	} ) => {
		const [ collection ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_collection',
			params: { slug: 'shorelines', context: 'edit' },
		} );

		await admin.editPost( collection.id );
		await editor.insertBlock( { name: 'galerio/gallery' } );

		const items = editor.canvas.locator(
			'[data-type="galerio/gallery"] .wp-block-galerio-gallery__item'
		);
		// The fields can push the canvas out of view, so check the count instead of visibility.
		await expect.poll( () => items.count() ).toBeGreaterThan( 1 );
	} );

	test( 'offers only the image lists the content can use', async ( {
		admin,
		editor,
		page: browser,
		requestUtils,
	} ) => {
		const options = async () => {
			await editor.openDocumentSettingsSidebar();
			return browser
				.getByRole( 'combobox', { name: 'Images come from' } )
				.locator( 'option' )
				.allInnerTexts();
		};

		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( { name: 'galerio/gallery' } );
		expect( await options() ).toEqual( [
			'This item’s images',
			'Images chosen here',
		] );

		const [ collection ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_collection',
			params: { slug: 'shorelines', context: 'edit' },
		} );
		await admin.editPost( collection.id );
		await editor.insertBlock( { name: 'galerio/gallery' } );
		expect( await options() ).toEqual( [
			'Images and works',
			'Images',
			'Images chosen here',
		] );

		// For works, the field would repeat the first option.
		const [ work ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_work',
			params: { per_page: 1, context: 'edit' },
		} );
		await admin.editPost( work.id );
		await editor.insertBlock( { name: 'galerio/gallery' } );
		expect( await options() ).toEqual( [
			'This item’s images',
			'Images chosen here',
		] );

		// Profiles have no image lists, only works.
		const [ profile ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_profile',
			params: { per_page: 1, context: 'edit' },
		} );
		await admin.editPost( profile.id );
		await editor.insertBlock( { name: 'galerio/gallery' } );
		expect( await options() ).toEqual( [ 'Works', 'Images chosen here' ] );

		// Generic templates have no content type, so all lists are offered with their type.
		await admin.visitSiteEditor( {
			postId: 'galerio//index',
			postType: 'wp_template',
			canvas: 'edit',
		} );
		await editor.insertBlock( { name: 'galerio/gallery' } );
		const all = await options();
		expect( new Set( all ).size ).toBe( all.length );
		expect( all ).toContain( 'Images (Works)' );
		expect( all ).toContain( 'Images (Collections)' );
	} );

	test( 'previews spacing, corner radius and shape', async ( {
		admin,
		editor,
		page: browser,
	} ) => {
		await admin.editPost( page.id );
		const block = editor.canvas.locator( '[data-type="galerio/gallery"]' );
		const image = block.locator( 'img' ).first();
		await expect( image ).toBeVisible();
		await editor.selectBlocks( block );
		await editor.openDocumentSettingsSidebar();

		await browser
			.getByRole( 'combobox', { name: 'Shape' } )
			.selectOption( '16/9' );

		await browser.getByRole( 'tab', { name: 'Styles' } ).click();
		await expect(
			browser.getByRole( 'combobox', { name: 'Block spacing' } )
		).toBeVisible();
		await expect(
			browser.getByRole( 'slider', { name: 'Border radius' } )
		).toBeVisible();

		await browser.evaluate( () => {
			const { select, dispatch } = window.wp.data;
			const { clientId } =
				select( 'core/block-editor' ).getSelectedBlock();
			dispatch( 'core/block-editor' ).updateBlockAttributes( clientId, {
				style: {
					spacing: { blockGap: '40px' },
					border: { radius: '10px' },
				},
			} );
		} );

		await expect( image ).toHaveCSS( 'border-radius', '10px' );
		await expect( image ).toHaveCSS( 'aspect-ratio', '16 / 9' );
		await expect(
			block.locator( '.wp-block-galerio-gallery__items' )
		).toHaveCSS( 'column-gap', '40px' );
		await expect( block ).toHaveCSS( 'border-radius', '0px' );
	} );

	test( 'previews tiles and mosaics', async ( {
		admin,
		editor,
		page: browser,
	} ) => {
		await admin.editPost( page.id );
		const block = editor.canvas.locator( '[data-type="galerio/gallery"]' );
		const links = block.locator( '.wp-block-galerio-gallery__link' );
		await expect( links ).toHaveCount( 3 );
		await editor.selectBlocks( block );
		await editor.openDocumentSettingsSidebar();

		const layout = browser.getByRole( 'combobox', { name: 'Layout' } );
		const shape = browser.getByRole( 'combobox', { name: 'Shape' } );
		const box = ( index ) => links.nth( index ).boundingBox();

		// One row of equal heights, filling the width.
		await layout.selectOption( 'tiles' );
		await expect( shape ).toBeHidden();
		await expect( block.locator( '.is-layout-tiles' ) ).toBeVisible();
		const row = [ await box( 0 ), await box( 1 ), await box( 2 ) ];
		const { x, width } = await block.boundingBox();
		expect( Math.abs( row[ 0 ].height - row[ 2 ].height ) ).toBeLessThan(
			1
		);
		expect( row[ 2 ].y ).toBe( row[ 0 ].y );
		expect(
			Math.abs( row[ 2 ].x + row[ 2 ].width - x - width )
		).toBeLessThan( 1 );

		// A large image with two small ones beside it.
		await layout.selectOption( 'mosaic' );
		await expect( shape ).toHaveValue( '1' );
		await expect( block.locator( '.is-layout-mosaic' ) ).toBeVisible();
		const large = await box( 0 );
		const small = await box( 1 );
		expect( large.width ).toBeGreaterThan( small.width * 2 );
		expect( ( await box( 2 ) ).x ).toBe( small.x );
		expect( small.x ).toBeGreaterThan( large.x + large.width );
	} );

	test( 'opens images in a lightbox and moves between them', async ( {
		page: browser,
	} ) => {
		await browser.goto( page.link );

		const links = browser.locator( '.wp-block-galerio-gallery__link' );
		await expect( links ).toHaveCount( 3 );
		await links.nth( 1 ).click();

		const lightbox = browser.getByRole( 'dialog', {
			name: 'Image viewer',
		} );
		await expect( lightbox ).toBeVisible();
		await expect( lightbox.getByText( '2 of 3' ) ).toBeVisible();

		await lightbox.getByRole( 'button', { name: 'Next image' } ).click();
		await expect( lightbox.getByText( '3 of 3' ) ).toBeVisible();

		await browser.keyboard.press( 'ArrowRight' );
		await expect( lightbox.getByText( '1 of 3' ) ).toBeVisible();

		await browser.keyboard.press( 'Escape' );
		await expect( lightbox ).toBeHidden();
		await expect( links.first() ).toBeFocused();
	} );
} );
