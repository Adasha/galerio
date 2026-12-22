/**
 * Settings → Galerio access: what a role can do with each content type.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const SCREEN = '/wp-admin/options-general.php?page=galerio-access';
const STUDENT = {
	username: 'galerio-student',
	email: 'student@example.com',
	password: 'student-password',
	roles: [ 'contributor' ],
};

test.describe( 'Role access', () => {
	let before;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.createUser( STUDENT );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		const [ student ] = await requestUtils.rest( {
			path: '/wp/v2/users',
			params: { search: STUDENT.username, context: 'edit' },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/${ student.id }`,
			params: { force: true, reassign: false },
		} );
	} );

	test( 'lets contributors draft works for review', async ( {
		page,
		browser,
		baseURL,
	} ) => {
		await page.goto( SCREEN );
		const works = page.getByRole( 'combobox', {
			name: 'Contributor: Works',
		} );
		const articles = page.getByRole( 'combobox', {
			name: 'Contributor: Articles',
		} );
		before = [ await works.inputValue(), await articles.inputValue() ];

		await works.selectOption( 'draft' );
		await articles.selectOption( 'none' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( works ).toHaveValue( 'draft' );
		await expect( articles ).toHaveValue( 'none' );

		const context = await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		const student = await context.newPage();

		await student.goto( '/wp-login.php' );
		await student
			.getByLabel( 'Username or Email Address' )
			.fill( STUDENT.username );
		await student
			.getByLabel( 'Password', { exact: true } )
			.fill( STUDENT.password );
		await student.getByRole( 'button', { name: 'Log In' } ).click();

		const menu = student.locator( '#adminmenu' );
		await expect(
			menu.getByRole( 'link', { name: 'Works', exact: true } )
		).toBeVisible();
		await expect(
			menu.getByRole( 'link', { name: 'Articles', exact: true } )
		).toHaveCount( 0 );

		await student.goto( '/wp-admin/post-new.php?post_type=galerio_work' );
		await student
			.frameLocator( '[name="editor-canvas"]' )
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'A student work' );
		// WordPress welcomes people the first time they open the editor.
		await student
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Close' } )
			.click();
		await expect(
			student.getByRole( 'button', { name: 'Submit for Review' } )
		).toBeVisible();

		await context.close();
	} );

	test( 'fits laptop and phone screens', async ( { page } ) => {
		await page.goto( SCREEN );
		for ( const width of [ 1280, 375 ] ) {
			await page.setViewportSize( { width, height: 800 } );
			expect(
				await page.evaluate(
					() =>
						document.documentElement.scrollWidth -
						document.documentElement.clientWidth
				)
			).toBeLessThanOrEqual( 0 );
		}
	} );

	test.afterEach( async ( { page } ) => {
		if ( ! before ) {
			return;
		}

		await page.goto( SCREEN );
		for ( const [ i, type ] of [ 'Works', 'Articles' ].entries() ) {
			await page
				.getByRole( 'combobox', { name: `Contributor: ${ type }` } )
				.selectOption( before[ i ] );
		}
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		before = null;
	} );
} );
