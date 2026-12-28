/**
 * Gallery block: editor preview, lightbox, slideshow and filmstrip.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Gallery block', () => {
	const pages = [];
	let page;

	/**
	 * Publish a page with a gallery of the latest images.
	 *
	 * @param {Object} requestUtils Request utilities.
	 * @param {number} count        Number of images.
	 * @param {Object} attributes   Block attributes.
	 * @return {Promise<Object>} The page.
	 */
	async function publish( requestUtils, count, attributes = {} ) {
		const newest = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: {
				media_type: 'image',
				per_page: count + 20,
				orderby: 'id',
			},
		} );
		// Not the temporary images of tests running at the same time.
		const images = newest
			.filter( ( image ) => ! image.slug.startsWith( 'caption-test' ) )
			.slice( 0, count );
		const created = await requestUtils.createPage( {
			title: 'Gallery',
			status: 'publish',
			content: `<!-- wp:galerio/gallery ${ JSON.stringify( {
				source: 'media',
				ids: images.map( ( image ) => image.id ),
				order: 'saved',
				...attributes,
			} ) } /-->`,
		} );
		pages.push( created.id );
		return created;
	}

	test.beforeAll( async ( { requestUtils } ) => {
		page = await publish( requestUtils, 3 );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of pages.splice( 0 ) ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ id }`,
				params: { force: true },
			} );
		}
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

		const layout = ( name ) =>
			browser
				.getByRole( 'radiogroup', { name: 'Layout' } )
				.getByRole( 'radio', { name } );
		const shape = browser.getByRole( 'combobox', { name: 'Shape' } );
		const box = ( index ) => links.nth( index ).boundingBox();

		// One row of equal heights, filling the width.
		await layout( 'Tiles' ).check();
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
		await layout( 'Mosaic' ).check();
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

	test( 'offers slideshow settings and previews the controls', async ( {
		admin,
		editor,
		page: browser,
	} ) => {
		await admin.editPost( page.id );
		const block = editor.canvas.locator( '[data-type="galerio/gallery"]' );
		await expect( block.locator( 'img' ).first() ).toBeVisible();
		await editor.selectBlocks( block );
		await editor.openDocumentSettingsSidebar();

		const setting = ( role, name ) => browser.getByRole( role, { name } );
		const layout = ( name ) =>
			setting( 'radiogroup', 'Layout' ).getByRole( 'radio', { name } );
		const below = setting( 'combobox', 'Below the images' );

		await expect( layout( 'Grid' ) ).toBeChecked();
		await expect( below ).toBeHidden();
		await layout( 'Slideshow' ).check();
		await expect( setting( 'slider', 'Columns' ) ).toBeHidden();
		await expect( setting( 'combobox', 'Shape' ) ).toHaveValue( 'auto' );
		await expect(
			block.locator( '.wp-block-galerio-gallery__next' )
		).toBeVisible();

		await below.selectOption( 'thumbnails' );
		await expect(
			block.locator( '.wp-block-galerio-gallery__thumb' )
		).toHaveCount( 3 );

		// Several images in view leave out thumbnails.
		await setting( 'spinbutton', 'Images in view' ).fill( '2' );
		await expect( below ).toHaveValue( 'dots' );
		await setting( 'combobox', 'Transition' ).selectOption( 'fade' );
		await expect( setting( 'spinbutton', 'Images in view' ) ).toBeHidden();

		await layout( 'Filmstrip' ).check();
		await expect( block.locator( '.is-layout-filmstrip' ) ).toBeVisible();
		await expect( setting( 'combobox', 'Transition' ) ).toBeHidden();
		await expect( setting( 'combobox', 'Shape' ) ).toBeHidden();
	} );

	test( 'moves through a slideshow with arrows and thumbnails', async ( {
		page: browser,
		requestUtils,
	} ) => {
		const { link } = await publish( requestUtils, 3, {
			layout: 'slideshow',
			navigation: 'thumbnails',
		} );
		await browser.goto( link );

		const slide = ( number ) =>
			browser.locator( '.wp-block-galerio-gallery__item' ).nth( number );
		const thumb = ( number ) =>
			browser.getByRole( 'button', { name: `Go to image ${ number }` } );

		await expect( slide( 0 ) ).toBeInViewport( { ratio: 0.5 } );
		await expect( slide( 1 ) ).not.toBeInViewport();
		await expect( slide( 1 ) ).toHaveJSProperty( 'inert', true );
		await expect( thumb( 1 ) ).toHaveAttribute( 'aria-current', 'true' );

		await browser.getByRole( 'button', { name: 'Next image' } ).click();
		await expect( slide( 1 ) ).toBeInViewport( { ratio: 0.5 } );
		await expect( slide( 1 ) ).toHaveJSProperty( 'inert', false );
		await expect( thumb( 2 ) ).toHaveAttribute( 'aria-current', 'true' );

		await thumb( 3 ).click();
		await expect( slide( 2 ) ).toBeInViewport( { ratio: 0.5 } );

		// On to the first image again.
		await browser.keyboard.press( 'ArrowRight' );
		await expect( slide( 0 ) ).toBeInViewport( { ratio: 0.5 } );
	} );

	for ( const transition of [ 'slide', 'fade' ] ) {
		test( `shows the image last seen in the lightbox (${ transition })`, async ( {
			page: browser,
			requestUtils,
		} ) => {
			const { link } = await publish( requestUtils, 3, {
				layout: 'slideshow',
				transition,
			} );
			await browser.goto( link );

			const links = browser.locator( '.wp-block-galerio-gallery__link' );
			await expect(
				browser.locator( '.wp-block-galerio-gallery.is-ready' )
			).toBeVisible();
			await links.first().click();

			const lightbox = browser.getByRole( 'dialog', {
				name: 'Image viewer',
			} );
			await browser.keyboard.press( 'ArrowRight' );
			await browser.keyboard.press( 'ArrowRight' );
			await expect( lightbox.getByText( '3 of 3' ) ).toBeVisible();
			await browser.keyboard.press( 'Escape' );

			await expect( links.nth( 2 ) ).toBeFocused();
			await expect( links.nth( 2 ) ).toBeInViewport( { ratio: 0.5 } );
			await expect(
				browser.getByRole( 'button', { name: 'Go to image 3' } )
			).toHaveAttribute( 'aria-current', 'true' );
		} );
	}

	test( 'plays automatically until paused', async ( {
		page: browser,
		requestUtils,
	} ) => {
		const { link } = await publish( requestUtils, 3, {
			layout: 'slideshow',
			autoplay: true,
			interval: 2000,
		} );
		await browser.goto( link );

		const dot = ( number ) =>
			browser.getByRole( 'button', { name: `Go to image ${ number }` } );
		await expect( dot( 2 ) ).toHaveAttribute( 'aria-current', 'true' );

		await browser
			.getByRole( 'button', { name: 'Pause the slideshow' } )
			.click();
		await expect(
			browser.getByRole( 'button', { name: 'Play the slideshow' } )
		).toBeVisible();
	} );

	test( 'shows a filmstrip of whole images at one height', async ( {
		page: browser,
		requestUtils,
	} ) => {
		const { link } = await publish( requestUtils, 8, {
			layout: 'filmstrip',
			height: '300px',
		} );
		await browser.goto( link );
		await expect(
			browser.locator( '.wp-block-galerio-gallery.is-ready' )
		).toBeVisible();

		const images = browser.locator( '.wp-block-galerio-gallery__image' );
		const boxes = await images.evaluateAll( ( all ) =>
			all.map( ( image ) => ( {
				width: image.offsetWidth,
				height: image.offsetHeight,
				shape:
					image.getAttribute( 'width' ) /
					image.getAttribute( 'height' ),
			} ) )
		);
		expect( boxes ).toHaveLength( 8 );
		for ( const { width, height, shape } of boxes ) {
			expect( Math.abs( height - 300 ) ).toBeLessThanOrEqual( 1 );
			expect( width / height ).toBeCloseTo( shape, 1 );
		}

		await expect( images.first() ).toBeInViewport();
		await browser.getByRole( 'button', { name: 'Next image' } ).click();
		await expect( images.first() ).not.toBeInViewport();

		// The page itself doesn't scroll sideways.
		expect(
			await browser.evaluate(
				() =>
					document.documentElement.scrollWidth <=
					document.documentElement.clientWidth
			)
		).toBe( true );
	} );

	test( 'chooses what clicking an image does', async ( {
		admin,
		editor,
		page: browser,
	} ) => {
		await admin.editPost( page.id );
		const block = editor.canvas.locator( '[data-type="galerio/gallery"]' );
		const links = block.locator( 'a.wp-block-galerio-gallery__link' );
		await expect( links ).toHaveCount( 3 );
		await editor.selectBlocks( block );
		await editor.openDocumentSettingsSidebar();

		const click = browser.getByRole( 'combobox', {
			name: 'Clicking an image',
		} );
		await expect( click ).toHaveValue( 'lightbox' );
		await expect( click.locator( 'option' ) ).toHaveText( [
			'Opens a lightbox',
			'Opens the work’s page',
			'Opens the image file',
			'Does nothing',
		] );

		const thumbnails = browser.getByRole( 'checkbox', {
			name: 'Thumbnails in the lightbox',
		} );
		await expect( thumbnails ).toBeChecked();

		await click.selectOption( 'none' );
		await expect( thumbnails ).toBeHidden();
		await expect( links ).toHaveCount( 0 );
		await expect( block.locator( 'img' ) ).toHaveCount( 3 );
	} );

	test( 'opens a work from its image, also in a slideshow', async ( {
		page: browser,
		requestUtils,
	} ) => {
		const [ work ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_work',
			params: { slug: 'low-tide-rhossili' },
		} );
		const { link } = await publish( requestUtils, 3, {
			ids: [ work.galerio_fields.definitive_image ],
			layout: 'slideshow',
			click: 'work',
		} );
		await browser.goto( link );
		await browser
			.locator( '.wp-block-galerio-gallery' )
			.getByRole( 'link', { name: 'Low Tide, Rhossili' } )
			.click();
		await expect( browser ).toHaveURL( work.link );
	} );

	test( 'shows one column on phones if chosen', async ( {
		page: browser,
		requestUtils,
	} ) => {
		await browser.setViewportSize( { width: 390, height: 800 } );

		for ( const layout of [ 'grid', 'masonry', 'tiles', 'mosaic' ] ) {
			const { link } = await publish( requestUtils, 3, {
				layout,
				singleOnPhones: true,
			} );
			await browser.goto( link );

			const gallery = browser.locator( '.wp-block-galerio-gallery' );
			const { width } = await gallery.boundingBox();
			const widths = await gallery
				.locator( 'img' )
				.evaluateAll( ( all ) =>
					all.map( ( image ) => image.offsetWidth )
				);
			for ( const image of widths ) {
				expect( Math.abs( image - width ), layout ).toBeLessThan( 2 );
			}
		}
	} );

	test( 'grows images from their place on the page, and returns them', async ( {
		page: browser,
		requestUtils,
	} ) => {
		// Cropped to squares.
		const { link } = await publish( requestUtils, 3 );
		await browser.goto( link );
		const pictures = browser.locator( '.wp-block-galerio-gallery__image' );
		const lightbox = browser.locator( '.galerio-lightbox' );

		// The visible part of the lightbox's image at a moment of its animation.
		const freeze = ( time ) =>
			lightbox.evaluate( ( dialog, moment ) => {
				const image = dialog.querySelector(
					'.galerio-lightbox__image'
				);
				image
					.getAnimations( { subtree: true } )
					.forEach( ( motion ) => {
						motion.pause();
						motion.currentTime = moment;
					} );
				const box = image.getBoundingClientRect();
				const scale = box.width / image.offsetWidth;
				const [ top, right = top, bottom = top, left = right ] = window
					.getComputedStyle( image )
					.clipPath.match( /inset\(([^r)]*)/ )[ 1 ]
					.trim()
					.split( ' ' )
					.map( ( side ) => parseFloat( side ) * scale );
				return {
					x: box.x + left,
					y: box.y + top,
					width: box.width - left - right,
					height: box.height - top - bottom,
				};
			}, time );
		const resume = () =>
			lightbox.evaluate( ( dialog ) =>
				dialog
					.getAnimations( { subtree: true } )
					.forEach( ( motion ) => motion.play() )
			);
		const expectOver = ( part, box ) =>
			Object.keys( box ).forEach( ( side ) =>
				expect( Math.abs( part[ side ] - box[ side ] ) ).toBeLessThan(
					1.5
				)
			);

		const first = await pictures.nth( 0 ).boundingBox();
		// One evaluation, as the animation is short.
		await pictures.nth( 0 ).evaluate( ( image ) => {
			image.closest( 'a' ).click();
			document
				.getAnimations()
				.forEach(
					( motion ) => motion.effect.target && motion.pause()
				);
		} );
		expectOver( await freeze( 0 ), first );
		await resume();
		await expect
			.poll( () =>
				lightbox.evaluate(
					( dialog ) =>
						dialog.getAnimations( { subtree: true } ).length
				)
			)
			.toBe( 0 );
		await expect( pictures.nth( 0 ) ).not.toHaveAttribute(
			'style',
			/visibility/
		);

		// To the place of the image last shown.
		await browser.keyboard.press( 'ArrowRight' );
		await expect( lightbox.getByText( '2 of 3' ) ).toBeVisible();
		await lightbox.evaluate(
			( dialog ) =>
				new Promise( ( resolve ) => {
					dialog.querySelector( '.galerio-lightbox__close' ).click();
					const wait = () => {
						const motions = dialog.getAnimations( {
							subtree: true,
						} );
						motions.forEach( ( motion ) => motion.pause() );
						if ( motions.length ) {
							resolve();
						} else {
							window.requestAnimationFrame( wait );
						}
					};
					wait();
				} )
		);
		expectOver(
			await freeze( 399.9 ),
			await pictures.nth( 1 ).boundingBox()
		);
		await resume();
		await expect( lightbox ).toBeHidden();
		await expect(
			browser.locator( '.wp-block-galerio-gallery__link' ).nth( 1 )
		).toBeFocused();

		// Closed at once, while still opening.
		await pictures.nth( 2 ).click();
		await browser.keyboard.press( 'Escape' );
		await expect( lightbox ).toBeHidden();
		await expect( pictures.nth( 2 ) ).not.toHaveAttribute(
			'style',
			/visibility/
		);

		// Not for visitors who prefer less motion.
		await browser.emulateMedia( { reducedMotion: 'reduce' } );
		await pictures.nth( 0 ).click();
		await expect( lightbox ).toBeVisible();
		expect(
			await lightbox.evaluate(
				( dialog ) => dialog.getAnimations( { subtree: true } ).length
			)
		).toBe( 0 );
		await browser.keyboard.press( 'Escape' );
		await expect( lightbox ).toBeHidden();
	} );

	test( 'zooms into an image in the lightbox', async ( {
		page: browser,
	} ) => {
		await browser.setViewportSize( { width: 600, height: 500 } );
		await browser.goto( page.link );
		await browser
			.locator( '.wp-block-galerio-gallery__link' )
			.first()
			.click();

		const lightbox = browser.locator( '.galerio-lightbox' );
		const image = lightbox.locator( '.galerio-lightbox__image' );
		const figure = lightbox.locator( '.galerio-lightbox__figure' );
		const zoom = lightbox.getByRole( 'button', { name: 'Zoom' } );
		const width = () => image.evaluate( ( img ) => img.offsetWidth );
		const left = () => figure.evaluate( ( element ) => element.scrollLeft );
		const fitted = await width();
		expect( fitted ).toBeLessThanOrEqual( 600 );
		await expect
			.poll( () =>
				image.evaluate( ( img ) => img.getAnimations().length )
			)
			.toBe( 0 );

		// The place that is clicked stays under the pointer.
		const box = await image.boundingBox();
		const x = box.x + box.width * 0.7;
		await browser.mouse.click( x, box.y + box.height / 2 );
		await expect( zoom ).toHaveAttribute( 'aria-pressed', 'true' );
		const zoomed = await width();
		expect( zoomed ).toBeGreaterThan( fitted * 1.2 );
		expect(
			Math.abs( ( ( await left() ) + x ) / zoomed - 0.7 )
		).toBeLessThan( 0.02 );

		// Dragging and arrow keys move the image, and don't zoom out or change it.
		const start = await left();
		await browser.mouse.move( 300, 250 );
		await browser.mouse.down();
		await browser.mouse.move( 360, 250, { steps: 4 } );
		await browser.mouse.up();
		expect( Math.round( await left() ) ).toBe( Math.round( start - 60 ) );
		await browser.keyboard.press( 'ArrowRight' );
		expect( await left() ).toBeGreaterThan( start - 60 );
		await expect( zoom ).toHaveAttribute( 'aria-pressed', 'true' );

		await zoom.click();
		await expect( zoom ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( await width() ).toBe( fitted );
		await browser.keyboard.press( 'ArrowRight' );
		await expect( lightbox.getByText( '2 of 3' ) ).toBeVisible();
	} );

	test( 'chooses an image from the thumbnails in the lightbox', async ( {
		page: browser,
		requestUtils,
	} ) => {
		await browser.goto( page.link );
		await browser
			.locator( '.wp-block-galerio-gallery__link' )
			.nth( 1 )
			.click();

		const lightbox = browser.locator( '.galerio-lightbox' );
		const thumbs = lightbox.getByRole( 'group', {
			name: 'Choose an image',
		} );
		const thumb = ( number ) =>
			thumbs.getByRole( 'button', { name: `Go to image ${ number }` } );
		await expect( thumbs.getByRole( 'button' ) ).toHaveCount( 3 );
		await expect( thumb( 2 ) ).toHaveAttribute( 'aria-current', 'true' );

		await thumb( 3 ).click();
		await expect( lightbox.getByText( '3 of 3' ) ).toBeVisible();
		await expect( thumb( 3 ) ).toHaveAttribute( 'aria-current', 'true' );
		await expect( thumbs.locator( '[aria-current]' ) ).toHaveCount( 1 );

		// The image, caption and thumbnails don't overlap.
		const top = ( await thumbs.boundingBox() ).y;
		const figure = await lightbox
			.locator( '.galerio-lightbox__figure' )
			.boundingBox();
		expect( figure.y + figure.height ).toBeLessThanOrEqual( top );

		await lightbox.getByRole( 'button', { name: 'Zoom' } ).click();
		await expect( thumbs ).toBeHidden();
		await lightbox.getByRole( 'button', { name: 'Zoom' } ).click();
		await expect( thumbs ).toBeVisible();

		// Hiding them leaves more room for the image, and is remembered.
		const toggle = lightbox.getByRole( 'button', { name: 'Thumbnails' } );
		await expect( toggle ).toHaveAttribute( 'aria-expanded', 'true' );
		await toggle.click();
		await expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( thumbs ).toBeHidden();
		const image = lightbox.locator( '.galerio-lightbox__image' );
		const height = ( await image.boundingBox() ).height;
		await browser.reload();
		await browser
			.locator( '.wp-block-galerio-gallery__link' )
			.first()
			.click();
		await expect( toggle ).toBeVisible();
		await expect( thumbs ).toBeHidden();
		await toggle.click();
		await expect( thumb( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
		expect( ( await image.boundingBox() ).height ).toBeLessThan( height );

		// Neither a single image nor a gallery with the setting off has them.
		for ( const [ count, attributes ] of [
			[ 1, {} ],
			[ 3, { lightboxThumbnails: false } ],
		] ) {
			const { link } = await publish( requestUtils, count, attributes );
			await browser.goto( link );
			await browser
				.locator( '.wp-block-galerio-gallery__link' )
				.first()
				.click();
			await expect( lightbox ).toBeVisible();
			await expect( toggle ).toBeHidden();
			await expect( thumbs ).toBeHidden();
		}
	} );

	test( 'downloads lightbox images at the size needed, and the next ones ahead', async ( {
		page: browser,
	} ) => {
		await browser.setViewportSize( { width: 600, height: 700 } );
		await browser.goto( page.link );
		const links = browser.locator( '.wp-block-galerio-gallery__link' );
		const files = await links.evaluateAll( ( all ) =>
			all.map( ( link ) => link.href )
		);
		const requests = [];
		browser.on( 'request', ( request ) => requests.push( request.url() ) );
		await links.first().click();

		const image = browser.locator( '.galerio-lightbox__image' );
		const current = () => image.evaluate( ( img ) => img.currentSrc );
		await expect.poll( current ).not.toBe( '' );
		expect( files ).not.toContain( await current() );

		// The neighbours are fetched or cached, never as full files.
		await browser.waitForLoadState( 'networkidle' );
		for ( const file of files ) {
			expect( requests ).not.toContain( file );
		}

		await browser.getByRole( 'button', { name: 'Zoom' } ).click();
		await expect.poll( current ).toBe( files[ 0 ] );
	} );

	test.describe( 'long captions', () => {
		const LONG = 'A caption that needs several lines. '.repeat( 20 ).trim();
		const media = [];
		let link;

		test.beforeAll( async ( { requestUtils } ) => {
			const file = await requestUtils.rest( {
				path: '/wp/v2/media',
				params: {
					media_type: 'image',
					per_page: 1,
					orderby: 'id',
					order: 'asc',
				},
			} );
			const image = await fetch( file[ 0 ].source_url );
			const data = Buffer.from( await image.arrayBuffer() );
			for ( const caption of [ LONG, 'Short' ] ) {
				const created = await requestUtils.rest( {
					method: 'POST',
					path: '/wp/v2/media',
					headers: {
						'Content-Type': file[ 0 ].mime_type,
						'Content-Disposition':
							'attachment; filename="caption-test.jpg"',
					},
					data,
				} );
				media.push( created.id );
				await requestUtils.rest( {
					method: 'POST',
					path: `/wp/v2/media/${ created.id }`,
					data: { caption },
				} );
			}
			( { link } = await publish( requestUtils, 1, {
				ids: media,
				layout: 'slideshow',
			} ) );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			for ( const id of media.splice( 0 ) ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/media/${ id }`,
					params: { force: true },
				} );
			}
		} );

		const measure = ( caption ) =>
			caption.evaluate( ( element ) => ( {
				cut: element.scrollHeight > element.clientHeight + 1,
				lines: Math.round(
					element.clientHeight /
						parseFloat(
							window.getComputedStyle( element ).lineHeight
						)
				),
				page: document.documentElement.scrollHeight,
			} ) );

		test( 'open with the pointer and keyboard', async ( {
			page: browser,
		} ) => {
			await browser.goto( link );
			const captions = browser.locator(
				'.wp-block-galerio-gallery__caption-text'
			);
			const long = captions.first();
			await expect( long ).toHaveAttribute( 'tabindex', '0' );
			await expect( captions.last() ).not.toHaveAttribute( 'tabindex' );

			const closed = await measure( long );
			expect( closed ).toMatchObject( { cut: true, lines: 3 } );

			await long.hover();
			await expect( long ).toHaveClass( /is-open/ );
			await expect( long ).toBeInViewport();
			const opened = await measure( long );
			expect( opened.cut ).toBe( false );
			expect( opened.lines ).toBeGreaterThan( 3 );
			expect( opened.page ).toBe( closed.page );

			await browser.keyboard.press( 'Escape' );
			await expect( long ).not.toHaveClass( /is-open/ );
			await browser.mouse.move( 0, 0 );
			await long.click();
			await expect( long ).toHaveClass( /is-open/ );
			await browser.mouse.move( 0, 0 );
			await expect( long ).not.toHaveClass( /is-open/ );

			await browser
				.locator( '.wp-block-galerio-gallery__link' )
				.first()
				.focus();
			await browser.keyboard.press( 'Tab' );
			await expect( long ).toBeFocused();
			await expect( long ).toHaveClass( /is-open/ );
			await browser.keyboard.press( 'ArrowRight' );
			await expect( long ).not.toHaveClass( /is-open/ );
		} );

		test( 'open and close with a tap, and are whole in the lightbox', async ( {
			browser: chromium,
			baseURL,
		} ) => {
			const context = await chromium.newContext( {
				baseURL,
				hasTouch: true,
				isMobile: true,
				viewport: { width: 390, height: 800 },
			} );
			const phone = await context.newPage();
			await phone.goto( link );
			const long = phone
				.locator( '.wp-block-galerio-gallery__caption-text' )
				.first();
			await expect( long ).toHaveAttribute( 'tabindex', '0' );

			await long.tap();
			await expect( long ).toHaveClass( /is-open/ );
			await long.tap();
			await expect( long ).not.toHaveClass( /is-open/ );
			await long.tap();
			await expect( long ).toHaveClass( /is-open/ );

			await phone
				.locator( '.wp-block-galerio-gallery__link' )
				.first()
				.tap( { position: { x: 20, y: 10 } } );
			const caption = phone.locator( '.galerio-lightbox__caption' );
			await expect( caption ).toHaveText( LONG );
			await expect(
				caption.locator( '.wp-block-galerio-gallery__caption-text' )
			).toHaveCount( 0 );
			await context.close();
		} );
	} );
} );
