/**
 * Carousel block: editor preview and front end, using the demo site's two
 * collections.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const CAROUSEL = ( attributes ) =>
	`<!-- wp:galerio/carousel ${ JSON.stringify( attributes ) } /-->`;

test.describe( 'Carousel block', () => {
	const pages = [];

	/**
	 * Publish a page with a carousel.
	 *
	 * @param {Object} requestUtils Request utilities.
	 * @param {Object} attributes   Block attributes.
	 * @return {Promise<string>} The page's URL.
	 */
	async function publish( requestUtils, attributes ) {
		const created = await requestUtils.createPage( {
			title: 'Carousel',
			content: CAROUSEL( attributes ),
			status: 'publish',
		} );
		pages.push( created.id );
		return created.link;
	}

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of pages ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'previews the latest collections in the editor', async ( {
		admin,
		editor,
	} ) => {
		await admin.createNewPost();
		await editor.insertBlock( {
			name: 'galerio/carousel',
			attributes: { buttonText: 'View Collection' },
		} );

		const block = editor.canvas.locator( '[data-type="galerio/carousel"]' );
		await expect( block ).toContainText( 'Shorelines' );
		await expect( block ).toContainText( 'View Collection' );
	} );

	test( 'mixes content types, each with its own filter', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( { name: 'galerio/carousel' } );
		await editor.openDocumentSettingsSidebar();

		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		const types = settings.getByRole( 'group', { name: 'Content types' } );
		const block = editor.canvas.locator( '[data-type="galerio/carousel"]' );
		const attributes = async () =>
			( await editor.getBlocks() )[ 0 ].attributes;

		await expect(
			types.getByRole( 'checkbox', { name: 'Collections' } )
		).toBeChecked();
		await types.getByRole( 'checkbox', { name: 'Works' } ).check();
		await settings
			.getByRole( 'spinbutton', { name: 'Number of items' } )
			.fill( '20' );
		await expect( block ).toContainText( 'Shorelines' );
		await expect( block ).toContainText( 'Studio Ceramics' );
		await expect( block ).toContainText( 'Low Tide, Rhossili' );

		// Dates apply to collections only.
		await types
			.getByRole( 'button', { name: 'Filter: Collections' } )
			.click();
		await types
			.getByRole( 'combobox', { name: 'Dates' } )
			.selectOption( 'On now' );
		await expect( block ).not.toContainText( 'Studio Ceramics' );
		await expect( block ).toContainText( 'Shorelines' );
		await expect( block ).toContainText( 'Low Tide, Rhossili' );

		await types.getByRole( 'button', { name: 'Filter: Works' } ).click();
		await types
			.getByRole( 'combobox', { name: 'Only in' } )
			.last()
			.selectOption( 'Mediums' );
		await types.getByRole( 'combobox', { name: 'Terms' } ).fill( 'Cera' );
		await page
			.getByRole( 'option', { name: 'Ceramics', exact: true } )
			.click();
		await expect( block ).not.toContainText( 'Low Tide, Rhossili' );
		await expect( block ).toContainText( 'Ash Glaze Vessel' );
		await expect( block ).toContainText( 'Shorelines' );

		expect( await attributes() ).toMatchObject( {
			postTypes: [ 'galerio_collection', 'galerio_work' ],
			filters: {
				galerio_collection: { dates: 'current' },
				galerio_work: { taxonomy: 'galerio_medium' },
			},
		} );

		await types
			.getByRole( 'button', { name: 'Remove filter: Works' } )
			.click();
		await expect( block ).toContainText( 'Low Tide, Rhossili' );

		// Unticking a type also forgets its filter.
		await types.getByRole( 'checkbox', { name: 'Collections' } ).uncheck();
		expect( ( await attributes() ).filters ).toEqual( {} );
		await types.getByRole( 'checkbox', { name: 'Works' } ).uncheck();
		await expect( block ).toContainText(
			'Choose at least one content type'
		);
	} );

	test( 'orders collections by opening date, when they are alone', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( { name: 'galerio/carousel' } );
		await editor.openDocumentSettingsSidebar();

		const order = page.getByRole( 'combobox', {
			name: 'Order',
			exact: true,
		} );
		await order.selectOption( 'Opening date, earliest first' );
		// Studio Ceramics has no opening date.
		await expect(
			editor.canvas.locator( '.wp-block-galerio-carousel__title' )
		).toHaveText( [ 'Shorelines', 'Studio Ceramics' ] );

		await page
			.getByRole( 'group', { name: 'Content types' } )
			.getByRole( 'checkbox', { name: 'Works' } )
			.check();
		await expect( order ).toHaveValue( 'date/desc' );
		await expect(
			order.getByRole( 'option', { name: /Opening date/ } )
		).toHaveCount( 0 );
	} );

	test( 'puts collections filtered by date in date order', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'galerio_collection' } );
		await editor.insertBlock( { name: 'galerio/carousel' } );
		await editor.openDocumentSettingsSidebar();

		const order = page.getByRole( 'combobox', {
			name: 'Order',
			exact: true,
		} );
		const types = page.getByRole( 'group', { name: 'Content types' } );
		const dates = types.getByRole( 'combobox', { name: 'Dates' } );
		await types
			.getByRole( 'button', { name: 'Filter: Collections' } )
			.click();
		await expect( order ).toHaveValue( 'date/desc' );
		await dates.selectOption( 'On now' );
		await expect( order ).toHaveValue( 'start_date/asc' );
		await dates.selectOption( 'Past' );
		await expect( order ).toHaveValue( 'end_date/desc' );
		await dates.selectOption( 'Any' );
		await expect( order ).toHaveValue( 'date/desc' );

		// A chosen order stays.
		await order.selectOption( 'title/asc' );
		await dates.selectOption( 'Past' );
		await expect( order ).toHaveValue( 'title/asc' );

		// The setting is only offered when the carousel can show the item.
		const leaveOut = page.getByRole( 'checkbox', {
			name: 'Leave out the current item',
		} );
		await leaveOut.check();
		await types.getByRole( 'checkbox', { name: 'Works' } ).check();
		await types.getByRole( 'checkbox', { name: 'Collections' } ).uncheck();
		await expect( leaveOut ).toHaveCount( 0 );
	} );

	test( 'shows chosen items of several types, in their order', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( {
			name: 'galerio/carousel',
			attributes: { postTypes: [ 'galerio_collection', 'galerio_work' ] },
		} );
		await editor.openDocumentSettingsSidebar();

		await page
			.getByRole( 'combobox', { name: 'Show', exact: true } )
			.selectOption( 'Chosen items' );
		const field = page.getByRole( 'combobox', { name: 'Chosen items' } );
		for ( const [ search, name ] of [
			[ 'Low Tide', /^Low Tide, Rhossili \(Work\)$/ ],
			[ 'Studio', /^Studio Ceramics \(Collection\)$/ ],
		] ) {
			await field.fill( search );
			await page.getByRole( 'option', { name } ).click();
		}

		const titles = editor.canvas.locator(
			'.wp-block-galerio-carousel__title'
		);
		await expect( titles ).toHaveText( [
			'Low Tide, Rhossili',
			'Studio Ceramics',
		] );
		await expect(
			page.getByRole( 'spinbutton', { name: 'Number of items' } )
		).toHaveCount( 0 );

		// Back to the latest, and the choice is not lost.
		const show = page.getByRole( 'combobox', {
			name: 'Show',
			exact: true,
		} );
		await show.selectOption( 'Latest items' );
		await expect( titles ).not.toHaveCount( 2 );
		await show.selectOption( 'Chosen items' );
		await expect( titles ).toHaveCount( 2 );
	} );

	test( 'keeps the settings of a carousel with one type', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const [ term ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_medium',
			params: { slug: 'ceramics' },
		} );
		await admin.createNewPost( { postType: 'page' } );
		await editor.setContent(
			CAROUSEL( {
				postType: 'galerio_work',
				taxonomy: 'galerio_medium',
				terms: [ term.id ],
			} )
		);
		const block = editor.canvas.locator( '[data-type="galerio/carousel"]' );
		await expect( block ).toContainText( 'Ash Glaze Vessel' );
		await editor.selectBlocks( block );
		await editor.openDocumentSettingsSidebar();

		const types = page.getByRole( 'group', { name: 'Content types' } );
		await expect(
			types.getByRole( 'checkbox', { name: 'Works' } )
		).toBeChecked();
		await expect(
			types.getByRole( 'combobox', { name: 'Only in' } )
		).toHaveValue( 'galerio_medium' );

		// Its filter survives adding a type.
		await types.getByRole( 'checkbox', { name: 'Collections' } ).check();
		const [ { attributes } ] = await editor.getBlocks();
		expect( attributes.postTypes ).toEqual( [
			'galerio_work',
			'galerio_collection',
		] );
		expect( attributes.filters ).toEqual( {
			galerio_work: { taxonomy: 'galerio_medium', terms: [ term.id ] },
		} );
	} );

	test( 'moves between slides with the arrows and dots', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto(
			await publish( requestUtils, {
				buttonText: 'View Collection',
				label: 'Latest collections',
			} )
		);

		const carousel = page.getByRole( 'region', {
			name: 'Latest collections',
		} );
		const slides = carousel.locator( '.wp-block-galerio-carousel__slide' );
		const dots = carousel.getByRole( 'button', { name: /^Go to slide/ } );

		await expect( slides ).toHaveCount( 2 );
		await expect( dots ).toHaveCount( 2 );
		await expect( dots.first() ).toHaveAttribute( 'aria-current', 'true' );
		await expect( slides.nth( 0 ) ).toHaveAttribute(
			'aria-label',
			'1 of 2'
		);
		await expect( slides.nth( 1 ) ).toHaveJSProperty( 'inert', true );

		await carousel.getByRole( 'button', { name: 'Next slide' } ).click();
		await expect( dots.nth( 1 ) ).toHaveAttribute( 'aria-current', 'true' );
		await expect( slides.nth( 0 ) ).toHaveJSProperty( 'inert', true );
		await expect( slides.nth( 1 ) ).toHaveJSProperty( 'inert', false );

		await dots.first().click();
		await expect( dots.first() ).toHaveAttribute( 'aria-current', 'true' );
	} );

	test( 'draws slides with the Collection card part, at its height', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto(
			await publish( requestUtils, {
				slidePart: 'card-collection',
				height: '400px',
				label: 'Collection cards',
			} )
		);

		const carousel = page.getByRole( 'region', {
			name: 'Collection cards',
		} );
		const card = carousel
			.locator( '.galerio-collection-card' )
			.filter( { hasText: 'Shorelines' } );
		await expect( card ).toBeVisible();
		await expect(
			card.getByRole( 'link', { name: /View collection/ } )
		).toHaveAttribute( 'href', /\/collection\/shorelines\/$/ );
		expect( ( await card.boundingBox() ).height ).toBeCloseTo( 400, 0 );
	} );

	test( 'a new carousel uses the theme’s cards', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		// Inserting from the interface applies the block's default variation.
		await editor.insertBlock( { name: 'core/paragraph' } );
		await editor.canvas.locator( '[data-type="core/paragraph"]' ).click();
		await page.keyboard.type( '/galerio carousel' );
		await expect(
			page.locator( '.components-autocomplete__result' )
		).toHaveText( 'Galerio Carousel' );
		await page.keyboard.press( 'Enter' );
		await editor.openDocumentSettingsSidebar();

		const design = page.getByRole( 'combobox', { name: 'Slide design' } );
		await expect( design.getByRole( 'option' ) ).toHaveText( [
			'Overlay card',
			'Stacked card',
			'Stacked card, whole picture',
		] );
		await expect( design ).toHaveValue( 'card-overlay' );
		await expect( page.getByLabel( 'Minimum height' ) ).toHaveValue( '' );
		await expect(
			editor.canvas.locator( '.galerio-card-overlay' ).first()
		).toBeVisible();

		// Only cards with a caption box can hold the arrows.
		const arrows = page.getByRole( 'combobox', { name: 'Arrows sit' } );
		await arrows.selectOption( 'On the caption' );
		await expect(
			editor.canvas.locator(
				'.galerio-card-caption .wp-block-galerio-carousel__next'
			)
		).not.toHaveCount( 0 );
		await design.selectOption( 'Stacked card' );
		await expect( arrows.getByRole( 'option' ) ).toHaveText( [
			'At the sides',
			'Above the slides',
		] );
		await expect( arrows ).toHaveValue( 'sides' );
	} );

	test( 'an existing carousel keeps the built-in slide until a card is chosen', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.setContent( CAROUSEL( { label: 'Existing' } ) );
		await editor.selectBlocks(
			editor.canvas.locator( '[data-type="galerio/carousel"]' )
		);
		await editor.openDocumentSettingsSidebar();

		const design = page.getByRole( 'combobox', { name: 'Slide design' } );
		const position = page.getByRole( 'combobox', {
			name: 'Caption position',
		} );
		const height = async () =>
			( await editor.getBlocks() )[ 0 ].attributes.height;

		await expect( design ).toHaveValue( '' );
		await expect( position ).toBeVisible();
		expect( await height() ).toBe( '70vh' );

		// The built-in slide's height doesn't stretch the cards.
		await design.selectOption( 'Stacked card' );
		await expect( position ).toHaveCount( 0 );
		expect( await height() ).toBe( '' );

		await design.selectOption( 'Built-in: image and caption' );
		await expect( position ).toBeVisible();
		expect( await height() ).toBe( '70vh' );
	} );

	test( 'fits cards to the window, with the arrows beside the heading', async ( {
		page,
		requestUtils,
	} ) => {
		const attributes = {
			postTypes: [ 'galerio_work', 'galerio_collection' ],
			perPage: 6,
			slidePart: 'card-stacked',
			height: '',
			slidesPerView: 3,
			arrowsPosition: 'above',
			label: 'See and read',
		};
		const created = await requestUtils.createPage( {
			title: 'Cards',
			content: `<!-- wp:heading --><h2 class="wp-block-heading">See and read</h2><!-- /wp:heading -->${ CAROUSEL(
				attributes
			) }`,
			status: 'publish',
		} );
		pages.push( created.id );

		const carousel = page.getByRole( 'region', { name: 'See and read' } );
		const viewport = carousel.locator(
			'.wp-block-galerio-carousel__viewport'
		);
		const cards = carousel.locator( '.galerio-card' );
		const box = ( locator ) => locator.boundingBox();

		for ( const [ width, inView, gap ] of [
			[ 1280, 3, 24 ],
			[ 820, 2, 24 ],
			[ 390, 1.15, 16 ],
		] ) {
			await page.setViewportSize( { width, height: 800 } );
			await page.goto( created.link );
			await expect( carousel ).toHaveClass( /is-ready/ );

			const view = await box( viewport );
			const first = await box( cards.nth( 0 ) );
			const second = await box( cards.nth( 1 ) );
			expect( first.x ).toBeCloseTo( view.x, 0 );
			expect( second.x - first.x - first.width ).toBeCloseTo( gap, 0 );
			expect( first.width ).toBeCloseTo(
				( view.width + gap ) / inView - gap,
				0
			);
			expect( second.height ).toBeCloseTo( first.height, 0 );
			// Nothing is cut off.
			expect( view.height ).toBeCloseTo( first.height, 0 );

			// The arrows share the heading's row, and the dots are below the cards.
			const heading = await box(
				page.getByRole( 'heading', { name: 'See and read' } )
			);
			const next = await box(
				carousel.getByRole( 'button', { name: 'Next slide' } )
			);
			expect( next.y + next.height ).toBeCloseTo(
				heading.y + heading.height,
				0
			);
			expect( view.y - next.y - next.height ).toBeCloseTo( 20, 0 );
			expect( next.x + next.width ).toBeCloseTo( view.x + view.width, 0 );
			const dot = await box(
				carousel.getByRole( 'button', { name: 'Go to slide 1' } )
			);
			expect( dot.y ).toBeGreaterThanOrEqual( view.y + view.height );
		}

		// Cards still line up after moving on.
		await carousel.getByRole( 'button', { name: 'Next slide' } ).click();
		await expect
			.poll( async () =>
				Math.round(
					( await box( cards.nth( 1 ) ) ).x -
						( await box( viewport ) ).x
				)
			)
			.toBe( 0 );
	} );

	test( 'has a chosen space between slides', async ( {
		page,
		requestUtils,
	} ) => {
		const style = { spacing: { blockGap: '40px' } };

		// Cards and the built-in slides.
		for ( const [ slidePart, height ] of [
			[ 'card-stacked', '' ],
			[ '', '300px' ],
		] ) {
			const link = await publish( requestUtils, {
				postTypes: [ 'galerio_work' ],
				perPage: 6,
				slidePart,
				height,
				slidesPerView: 3,
				label: 'Spaced',
				style,
			} );
			const carousel = page.getByRole( 'region', { name: 'Spaced' } );
			const viewport = carousel.locator(
				'.wp-block-galerio-carousel__viewport'
			);
			const pictures = carousel.locator(
				'.wp-block-galerio-carousel__slide img'
			);
			const box = ( locator ) => locator.boundingBox();

			await page.setViewportSize( { width: 1280, height: 800 } );
			await page.goto( link );
			await expect( carousel ).toHaveClass( /is-ready/ );

			const view = await box( viewport );
			const first = await box( pictures.nth( 0 ) );
			const second = await box( pictures.nth( 1 ) );
			const third = await box( pictures.nth( 2 ) );
			expect( first.x ).toBeCloseTo( view.x, 0 );
			expect( second.x - first.x - first.width ).toBeCloseTo( 40, 0 );
			expect( third.x + third.width ).toBeCloseTo(
				view.x + view.width,
				0
			);

			await carousel
				.getByRole( 'button', { name: 'Next slide' } )
				.click();
			await expect
				.poll( async () =>
					Math.round( ( await box( pictures.nth( 1 ) ) ).x - view.x )
				)
				.toBe( 0 );
		}
	} );

	test( 'previews the chosen space between slides', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( {
			name: 'galerio/carousel',
			attributes: { postTypes: [ 'galerio_work' ], slidesPerView: 3 },
		} );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'tab', { name: 'Styles' } ).click();
		await page.getByRole( 'combobox', { name: 'Block spacing' } ).click();
		await page
			.getByRole( 'option', { name: 'Large', exact: true } )
			.click();
		await expect(
			editor.canvas.locator( '.wp-block-galerio-carousel[style*="gap"]' )
		).toHaveAttribute(
			'style',
			/--galerio-carousel-gap:\s*var\(--wp--preset--spacing--50\)/
		);
	} );

	test( 'hides the controls when every slide is in view', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto(
			await publish( requestUtils, {
				slidePart: 'card-stacked',
				height: '',
				slidesPerView: 3,
				label: 'Two collections',
			} )
		);

		const carousel = page.getByRole( 'region', {
			name: 'Two collections',
		} );
		const next = carousel.getByRole( 'button', { name: 'Next slide' } );
		await expect( carousel ).toHaveClass( /is-ready/ );
		await expect( next ).toBeHidden();

		await page.setViewportSize( { width: 390, height: 800 } );
		await expect( next ).toBeVisible();
	} );

	test( 'arrows on the caption keep the keyboard focus', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto(
			await publish( requestUtils, {
				slidePart: 'card-overlay',
				height: '',
				arrowsPosition: 'caption',
				label: 'Caption arrows',
			} )
		);

		const slides = page
			.getByRole( 'region', { name: 'Caption arrows' } )
			.locator( '.wp-block-galerio-carousel__slide' );
		const next = ( index ) =>
			slides
				.nth( index )
				.locator(
					'.galerio-card-caption > .wp-block-galerio-carousel__nav .wp-block-galerio-carousel__next'
				);

		await expect( slides.nth( 1 ) ).toHaveJSProperty( 'inert', true );
		await next( 0 ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( next( 1 ) ).toBeFocused();
	} );

	test( 'autoplay can be paused, and starts paused for reduced motion', async ( {
		page,
		requestUtils,
	} ) => {
		const url = await publish( requestUtils, { autoplay: true } );

		await page.goto( url );
		const button = page.getByRole( 'button', {
			name: 'Pause the carousel',
		} );
		await button.click();
		await expect(
			page.getByRole( 'button', { name: 'Play the carousel' } )
		).toBeVisible();

		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await page.goto( url );
		await expect(
			page.getByRole( 'button', { name: 'Play the carousel' } )
		).toBeVisible();
	} );

	test( 'autoplay goes on while the pointer is over a card’s linked picture', async ( {
		page,
		requestUtils,
	} ) => {
		await page.goto(
			await publish( requestUtils, {
				slidePart: 'card-stacked',
				height: '',
				autoplay: true,
				label: 'Playing cards',
			} )
		);

		const carousel = page.getByRole( 'region', { name: 'Playing cards' } );
		const track = carousel.locator( '.wp-block-galerio-carousel__track' );
		const card = carousel.locator( '.galerio-card' ).first();

		await card.locator( 'h2 a' ).hover();
		await expect( track ).toHaveAttribute( 'aria-live', 'polite' );
		await card.locator( '.wp-block-post-featured-image a' ).hover();
		await expect( track ).toHaveAttribute( 'aria-live', 'off' );
	} );
} );
