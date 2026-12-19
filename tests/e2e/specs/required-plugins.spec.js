/**
 * The theme's notice about the plugins it requires.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'Required plugins', () => {
	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'galerio-blocks' );
	} );

	test( 'are named in a notice while one is off', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const notice = page
			.locator( '.notice' )
			.filter( { hasText: 'The Galerio theme requires' } );

		await admin.visitAdminPage( 'index.php' );
		await expect( notice ).toHaveCount( 0 );

		await requestUtils.deactivatePlugin( 'galerio-blocks' );
		for ( const screen of [ 'index.php', 'themes.php', 'plugins.php' ] ) {
			await admin.visitAdminPage( screen );
			await expect( notice ).toContainText( 'Galerio Blocks' );
			await expect( notice ).not.toContainText( 'Galerio Core' );
		}

		// Elsewhere it stays out of the way.
		await admin.visitAdminPage( 'options-general.php' );
		await expect( notice ).toHaveCount( 0 );
	} );
} );
