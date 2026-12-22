/**
 * Relationship and image fields, for someone who can't edit what they link to.
 */
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PODS = 'pods-custom-content-types-and-fields';
const ACCESS = '/wp-admin/options-general.php?page=galerio-access';
// Any picture will do.
const IMAGE = path.resolve( 'themes/galerio/screenshot.png' );
const STUDENT = {
	username: 'galerio-relation-student',
	email: 'relation-student@example.com',
	password: 'student-password',
	roles: [ 'contributor' ],
};

test.describe( 'Relationship choices', () => {
	const made = [];
	let student;
	let work;
	let chosen;
	let other;
	let image;
	let before;

	// Profiles too: someone who can draft them searches unpublished ones as well.
	const TYPES = [ 'Works', 'Profiles' ];
	const setLevels = async ( browser, baseURL, levels ) => {
		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		await admin.goto( ACCESS );
		const was = [];
		for ( const [ i, type ] of TYPES.entries() ) {
			const level = admin.getByRole( 'combobox', {
				name: `Contributor: ${ type }`,
			} );
			was.push( await level.inputValue() );
			await level.selectOption( levels[ i ] );
		}
		await admin.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( admin.getByText( 'Settings saved.' ) ).toBeVisible();
		await admin.close();
		return was;
	};

	test.beforeAll( async ( { requestUtils, browser, baseURL } ) => {
		await requestUtils.deactivatePlugin( PODS );
		student = await requestUtils.createUser( STUDENT );
		before = await setLevels( browser, baseURL, [ 'draft', 'draft' ] );

		const make = async ( type, data ) => {
			const route = `/wp/v2/${ type }`;
			const item = await requestUtils.rest( {
				method: 'POST',
				path: route,
				data,
			} );
			made.push( `${ route }/${ item.id }` );
			return item;
		};

		// All made by the administrator.
		image = await requestUtils.uploadMedia( IMAGE );
		made.push( `/wp/v2/media/${ image.id }` );
		chosen = await make( 'galerio_profile', {
			title: 'Relation Chosen',
			status: 'publish',
		} );
		other = await make( 'galerio_profile', {
			title: 'Relation Other',
			status: 'publish',
		} );
		await make( 'galerio_profile', {
			title: 'Relation Unfinished',
			status: 'draft',
		} );
		work = await make( 'galerio_work', {
			title: 'Relation Work',
			status: 'draft',
			author: student.id,
			galerio_fields: {
				creator: chosen.id,
				definitive_image: image.id,
			},
		} );
	} );

	test.afterAll( async ( { requestUtils, browser, baseURL } ) => {
		for ( const route of made ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: route,
				params: { force: true },
			} );
		}
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/${ student.id }`,
			params: { force: true, reassign: false },
		} );
		await setLevels( browser, baseURL, before );
		await requestUtils.activatePlugin( PODS );
	} );

	test( 'offer and name other people’s published items', async ( {
		requestUtils,
		browser,
		baseURL,
	} ) => {
		const context = await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		const page = await context.newPage();
		await page.goto( '/wp-login.php' );
		// WordPress puts the cursor here shortly after loading, wherever it was.
		await expect(
			page.getByLabel( 'Username or Email Address' )
		).toBeFocused();
		await page
			.getByLabel( 'Username or Email Address' )
			.fill( STUDENT.username );
		await page
			.getByLabel( 'Password', { exact: true } )
			.fill( STUDENT.password );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
		await page.waitForURL( /wp-admin/ );

		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		// WordPress welcomes people the first time they open the editor.
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Close' } )
			.click();

		// The one already chosen has its name, not its number.
		const names = page.locator( '.galerio-field-relation__name' );
		await expect(
			names.filter( { hasText: 'Relation Chosen' } )
		).toHaveCount( 1 );

		const creator = page.getByRole( 'combobox', {
			name: 'Creator',
			exact: true,
		} );
		await creator.fill( 'Relation' );
		const option = page.getByRole( 'option', { name: 'Relation Other' } );
		await expect( option ).toBeVisible();
		// Someone else's draft stays out of sight.
		await expect(
			page.getByRole( 'option', { name: /Relation Unfinished/ } )
		).toHaveCount( 0 );

		await option.click();
		await expect(
			names.filter( { hasText: 'Relation Other' } )
		).toHaveCount( 1 );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Saved', exact: true } )
		).toBeVisible();

		// Someone else's image has a preview, not its number.
		await page
			.getByRole( 'navigation', { name: 'Sections' } )
			.getByRole( 'button', { name: 'Images' } )
			.click();
		await expect(
			page.locator( 'img.galerio-field-image__preview' )
		).toBeVisible();

		const saved = await requestUtils.rest( {
			path: `/wp/v2/galerio_work/${ work.id }`,
			params: { context: 'edit' },
		} );
		expect( saved.galerio_fields.creator ).toBe( other.id );

		await context.close();
	} );
} );
