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
} );
