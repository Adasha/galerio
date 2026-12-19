/**
 * Galerio Review: a student changes their published work through a held copy.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PODS = 'pods-custom-content-types-and-fields';
const ACCESS = '/wp-admin/options-general.php?page=galerio-access';
const STUDENT = {
	username: 'galerio-review-student',
	email: 'review-student@example.com',
	password: 'student-password',
	roles: [ 'contributor' ],
};

test.describe( 'Review', () => {
	let student;
	let work;
	let medium;
	let before;
	let context;
	let page;

	const setLevel = async ( admin, level ) => {
		await admin.goto( ACCESS );
		const works = admin.getByRole( 'combobox', {
			name: 'Contributor: Works',
		} );
		const was = await works.inputValue();
		await works.selectOption( level );
		await admin.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( admin.getByText( 'Access saved.' ) ).toBeVisible();
		return was;
	};

	const isSaved = () =>
		expect(
			page.getByRole( 'button', { name: 'Saved', exact: true } )
		).toBeVisible();

	test.beforeAll( async ( { requestUtils, browser, baseURL } ) => {
		await requestUtils.deactivatePlugin( PODS );
		await requestUtils.activatePlugin( 'galerio-review' );
		student = await requestUtils.createUser( STUDENT );

		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		before = await setLevel( admin, 'revise' );
		await admin.close();

		medium = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_medium',
			data: { name: 'Review test medium' },
		} );
		work = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_work',
			data: {
				title: 'Reviewed Work',
				status: 'publish',
				author: student.id,
				content:
					'<!-- wp:paragraph --><p>As published.</p><!-- /wp:paragraph -->',
				galerio_fields: { definitive_title: 'Live title' },
			},
		} );

		context = await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		page = await context.newPage();
		await page.goto( '/wp-login.php' );
		await page
			.getByLabel( 'Username or Email Address' )
			.fill( STUDENT.username );
		await page
			.getByLabel( 'Password', { exact: true } )
			.fill( STUDENT.password );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
		await page.waitForURL( /wp-admin/ );
	} );

	test.afterAll( async ( { requestUtils, browser, baseURL } ) => {
		await context.close();
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_work/${ work.id }`,
			params: { force: true },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_medium/${ medium.id }`,
			params: { force: true },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/${ student.id }`,
			params: { force: true, reassign: false },
		} );

		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		await setLevel( admin, before );
		await admin.close();

		await requestUtils.deactivatePlugin( 'galerio-review' );
		await requestUtils.activatePlugin( PODS );
	} );

	test( 'edits, submits and discards a held change', async ( {
		requestUtils,
		browser,
		baseURL,
	} ) => {
		const live = () =>
			requestUtils.rest( {
				path: `/wp/v2/galerio_work/${ work.id }`,
				params: { context: 'edit' },
			} );
		// Not the copies that screen readers hear.
		const notices = page.getByRole( 'region', { name: 'Editor content' } );
		const list = '/wp-admin/edit.php?post_type=galerio_work';

		// In from the list.
		await page.goto( list );
		const row = page.locator( `#post-${ work.id }` );
		await row.hover();
		await row.getByRole( 'link', { name: 'Edit “Reviewed Work”' } ).click();
		await page.waitForURL( /post\.php/ );

		const change = new URL( page.url() ).searchParams.get( 'post' );
		expect( Number( change ) ).not.toBe( work.id );

		// WordPress welcomes people the first time they open the editor.
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Close' } )
			.click();
		await expect(
			notices.getByText( 'You’re editing a copy of “Reviewed Work”.' )
		).toBeVisible();

		// The Details pane has the live values, and takes new ones.
		const fields = page.locator( '#galerio-field-editor' );
		const title = fields.getByRole( 'textbox', {
			name: 'Definitive title',
		} );
		await expect( title ).toHaveValue( 'Live title' );
		await title.fill( 'Held title' );

		// So does the content.
		const canvas = page.frameLocator( '[name="editor-canvas"]' );
		await canvas.getByText( 'As published.' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' And changed.' );

		// And the taxonomies.
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		await settings.getByRole( 'tab', { name: 'Work changes' } ).click();
		const panel = settings.getByRole( 'button', {
			name: 'Mediums',
			exact: true,
		} );
		if ( 'false' === ( await panel.getAttribute( 'aria-expanded' ) ) ) {
			await panel.click();
		}
		await settings
			.getByRole( 'checkbox', { name: 'Review test medium' } )
			.check();

		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await isSaved();
		await page.reload();

		await expect( title ).toHaveValue( 'Held title' );
		await expect(
			canvas.getByText( 'As published. And changed.' )
		).toBeVisible();
		await expect(
			settings.getByRole( 'checkbox', { name: 'Review test medium' } )
		).toBeChecked();

		let item = await live();
		expect( item.galerio_fields.definitive_title ).toBe( 'Live title' );
		expect( item.content.raw ).not.toContain( 'And changed' );
		expect( item.galerio_medium ).toEqual( [] );

		// The way out of the editor leads back to the works, as changes have no list.
		await page.goto( '/wp-admin/edit.php?post_type=galerio_change', {
			referer: page.url(),
		} );
		await expect( page ).toHaveURL( /edit\.php\?post_type=galerio_work$/ );
		await page.goBack();

		// Submit it.
		await page.getByRole( 'button', { name: 'Submit for Review' } ).click();
		await page
			.getByRole( 'region', { name: 'Editor publish' } )
			.getByRole( 'button', { name: 'Submit for Review' } )
			.click();
		await expect(
			notices.getByText( 'are waiting for review' )
		).toBeVisible();

		await page.goto( list );
		await expect(
			row.getByText( 'Changes waiting for review' )
		).toBeVisible();

		// A reviewer can take it over and touch it up.
		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		await admin.goto( `/wp-admin/post.php?post=${ change }&action=edit` );
		await admin.getByRole( 'link', { name: 'Take over' } ).click();
		await admin
			.locator( '#galerio-field-editor' )
			.getByRole( 'textbox', { name: 'Definitive title' } )
			.fill( 'Touched up' );
		const boxes = admin.waitForResponse( /meta-box-loader/ );
		await admin
			.getByRole( 'button', { name: 'Submit for Review' } )
			.click();
		const saved = await boxes;
		expect( saved.status() ).toBeLessThan( 400 );
		await admin.close();
		const held = await requestUtils.rest( {
			path: `/wp/v2/galerio_change/${ change }`,
			params: { context: 'edit' },
		} );
		expect( held.galerio_fields.definitive_title ).toBe( 'Touched up' );
		expect( held.status ).toBe( 'pending' );

		// The item's own address opens the same change, which can be dropped.
		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		expect( new URL( page.url() ).searchParams.get( 'post' ) ).toBe(
			change
		);
		await page.getByRole( 'link', { name: 'Take over' } ).click();
		await settings
			.getByRole( 'button', { name: 'Discard changes' } )
			.click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Discard changes' } )
			.click();

		await page.waitForURL( /edit\.php\?post_type=galerio_work/ );
		await expect( page.getByText( 'Changes discarded.' ) ).toBeVisible();
		await expect( row.getByText( /^Changes/ ) ).toHaveCount( 0 );

		item = await live();
		expect( item.galerio_fields.definitive_title ).toBe( 'Live title' );
		expect( item.status ).toBe( 'publish' );
	} );
} );
