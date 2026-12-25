/**
 * Archive filters: search, dropdowns that apply on change, and a panel that
 * stays open while filters are in use.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Archive filters', () => {
	test( 'sort applies on change and a search is sent with Enter', async ( {
		page,
	} ) => {
		await page.goto( '/works/' );

		const panel = page.locator(
			'.wp-block-galerio-archive-filters__toggle'
		);
		await expect( panel ).not.toHaveAttribute( 'open', '' );
		await page.getByText( 'Filters', { exact: true } ).click();

		// The Apply button is only shown without JavaScript.
		await expect(
			page.locator( '.wp-block-galerio-archive-filters__apply' )
		).toBeHidden();

		await Promise.all( [
			page.waitForURL( /\?sort=title$/ ),
			page.locator( '#galerio-archive-sort' ).selectOption( 'title' ),
		] );
		await expect( panel ).toHaveAttribute( 'open', '' );
		await expect(
			page.locator( '.wp-block-galerio-archive-filters__count' )
		).toHaveText( '(1 in use)' );

		// Selecting the default option keeps the panel open.
		await Promise.all( [
			page.waitForURL( /\?sort=$/ ),
			page
				.locator( '#galerio-archive-sort' )
				.selectOption( { label: 'Recently added' } ),
		] );
		await expect( panel ).toHaveAttribute( 'open', '' );
		await expect(
			page.locator( '.wp-block-galerio-archive-filters__count' )
		).toBeHidden();

		const first = await page
			.locator( '.wp-block-post-template > li' )
			.first()
			.locator( 'h2' )
			.textContent();

		await page.locator( '#galerio-archive-q' ).fill( first.trim() );
		await Promise.all( [
			page.waitForURL( /[?&]q=/ ),
			page.locator( '#galerio-archive-q' ).press( 'Enter' ),
		] );
		await expect(
			page.locator( '.wp-block-post-template > li h2' ).first()
		).toHaveText( first.trim() );
		await expect( page.locator( 'h1.wp-block-query-title' ) ).toHaveText(
			'Works'
		);

		await page.getByRole( 'link', { name: 'Clear' } ).click();
		await expect( page ).toHaveURL( /\/works\/$/ );
		await expect( panel ).not.toHaveAttribute( 'open', '' );
	} );

	test( 'profiles narrow to collectives', async ( { page } ) => {
		await page.goto( '/profiles/' );
		const names = page.locator( '.wp-block-post-template > li h2' );
		const all = await names.count();

		await page.getByText( 'Filters', { exact: true } ).click();
		await Promise.all( [
			page.waitForURL( /[?&]type=collective/ ),
			page
				.getByLabel( 'Type', { exact: true } )
				.selectOption( { label: 'Collectives' } ),
		] );

		await expect( names.first() ).toBeVisible();
		expect( await names.count() ).toBeLessThan( all );
		await expect( page.getByLabel( 'Type', { exact: true } ) ).toHaveValue(
			'collective'
		);
	} );

	test( 'collections narrow to on now, by start date', async ( { page } ) => {
		await page.goto( '/collections/' );
		const names = page.locator( '.wp-block-post-template > li h2' );

		await page.getByText( 'Filters', { exact: true } ).click();
		await Promise.all( [
			page.waitForURL( /[?&]when=current/ ),
			page
				.getByLabel( 'Dates', { exact: true } )
				.selectOption( { label: 'On now' } ),
		] );
		await expect( names.first() ).toBeVisible();
		await Promise.all( [
			page.waitForURL( /[?&]sort=start_oldest/ ),
			page.locator( '#galerio-archive-sort' ).selectOption( {
				label: 'Start date, oldest to newest',
			} ),
		] );

		await expect( page.getByLabel( 'Dates', { exact: true } ) ).toHaveValue(
			'current'
		);
		await expect(
			page.locator( '.wp-block-galerio-archive-filters__count' )
		).toHaveText( '(2 in use)' );
	} );
} );
