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
		await expect( admin.getByText( 'Settings saved.' ) ).toBeVisible();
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

		// They can see it on the work's own page, with what they typed last.
		await title.fill( 'Previewed title' );
		const popup = page.waitForEvent( 'popup' );
		await notices
			.getByRole( 'button', { name: 'Preview changes' } )
			.click();
		const preview = await popup;
		await preview.waitForURL( /galerio_preview=/ );
		await expect( preview.getByText( 'This is a preview.' ) ).toBeVisible();
		await expect(
			preview.getByText( 'As published. And changed.' )
		).toBeVisible();
		await expect(
			preview.getByText( 'Previewed title' ).first()
		).toBeVisible();

		// Visitors can't, even with the address.
		const visitor = await browser.newPage( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		await visitor.goto( preview.url() );
		await expect( visitor ).toHaveURL( /wp-login\.php/ );
		await visitor.goto( work.link );
		await expect( visitor.getByText( 'And changed.' ) ).toHaveCount( 0 );
		await visitor.close();
		await preview.close();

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

	test( 'lets a reviewer send back and approve', async ( {
		browser,
		baseURL,
		requestUtils,
	} ) => {
		const screen = '/wp-admin/admin.php?page=galerio-review';
		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		const submit = async () => {
			const button = page.getByRole( 'button', {
				name: 'Submit for Review',
			} );
			await button.click();
			await page
				.getByRole( 'region', { name: 'Editor publish' } )
				.getByRole( 'button', { name: 'Submit for Review' } )
				.click();
			await expect(
				page.getByText( 'Pending Review' ).first()
			).toBeVisible();
			await inQueue();
		};
		const inQueue = () =>
			expect
				.poll( async () => {
					await admin.goto( screen );
					return admin
						.getByRole( 'link', { name: 'Reviewed Work' } )
						.count();
				} )
				.toBe( 1 );
		const title = page
			.locator( '#galerio-field-editor' )
			.getByRole( 'textbox', { name: 'Definitive title' } );

		// A change, sent back with a note and submitted again.
		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		await title.fill( 'Better title' );
		await submit();

		await admin.getByRole( 'link', { name: 'Reviewed Work' } ).click();
		const part = admin.locator( '.galerio-review-part' );
		await expect( part ).toHaveCount( 1 );
		await expect( part ).toContainText( 'Definitive title' );
		await expect( part.locator( 'ins' ) ).toContainText( 'Better' );
		await admin.getByLabel( 'What needs doing' ).fill( 'Check “spelling”' );
		await admin.getByRole( 'button', { name: 'Send back' } ).click();
		await expect( admin.getByText( 'Sent back.' ) ).toBeVisible();

		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor content' } )
				.getByText( 'Check “spelling”' )
		).toBeVisible();
		await expect( title ).toHaveValue( 'Better title' );
		await title.fill( 'Best title' );
		const canvas = page.frameLocator( '[name="editor-canvas"]' );
		await canvas.getByText( 'As published.' ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( ' Nonsense.' );
		// Writing turns the sidebar to the block, away from the status.
		await page
			.getByRole( 'region', { name: 'Editor settings' } )
			.getByRole( 'tab', { name: 'Work changes' } )
			.click();
		await submit();

		// Only the title is good, so the content goes back.
		await admin.getByRole( 'link', { name: 'Reviewed Work' } ).click();
		await expect( part ).toHaveCount( 2 );
		await admin
			.getByRole( 'checkbox', { name: 'Send this back: Content' } )
			.check();
		await admin.getByLabel( 'What needs doing' ).fill( 'Not the content' );
		await admin.getByRole( 'button', { name: 'Approve changes' } ).click();
		await expect(
			admin.getByText( 'Approved, except what you sent back.' )
		).toBeVisible();
		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor content' } )
				.getByText( 'Not the content' )
		).toBeVisible();
		await expect( canvas.getByText( 'Nonsense.' ) ).toBeVisible();
		await expect( title ).toHaveValue( 'Best title' );

		let item = await requestUtils.rest( {
			path: `/wp/v2/galerio_work/${ work.id }`,
		} );
		expect( item.galerio_fields.definitive_title ).toBe( 'Best title' );
		expect( item.content.rendered ).not.toContain( 'Nonsense' );
		expect( item.status ).toBe( 'publish' );

		// A new work, in the same list.
		const fresh = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_work',
			data: {
				title: 'Brand New Work',
				status: 'pending',
				author: student.id,
				content: '<p>Fresh.</p>',
			},
		} );
		await admin.goto( screen );
		await admin.getByRole( 'link', { name: 'Brand New Work' } ).click();
		await expect( admin.getByText( 'Fresh.' ) ).toBeVisible();
		await admin
			.getByRole( 'button', { name: 'Approve and publish' } )
			.click();
		await expect( admin.getByText( 'Published.' ) ).toBeVisible();
		item = await requestUtils.rest( {
			path: `/wp/v2/galerio_work/${ fresh.id }`,
		} );
		expect( item.status ).toBe( 'publish' );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_work/${ fresh.id }`,
			params: { force: true },
		} );

		// Students have no such screen.
		await expect(
			page.locator( '#adminmenu' ).getByText( 'Review', { exact: true } )
		).toHaveCount( 0 );
		const refused = await page.goto( screen );
		expect( refused.ok() ).toBe( false );

		await admin.close();
	} );

	test( 'flags a published work until it’s checked', async ( {
		browser,
		baseURL,
	} ) => {
		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		const row = admin.locator( `#post-${ work.id }` );

		await admin.goto( '/wp-admin/edit.php?post_type=galerio_work' );
		await row.hover();
		await row
			.getByRole( 'link', { name: 'Flag “Reviewed Work” for review' } )
			.click();
		await admin
			.getByLabel( 'What needs attention' )
			.fill( 'Is the year right?' );
		await admin.getByRole( 'button', { name: 'Flag it' } ).click();
		await expect( admin.getByText( 'Is the year right?' ) ).toBeVisible();

		// Its author sees why, where they'd fix it, and it's still on the site.
		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor content' } )
				.getByText( 'Is the year right?' )
		).toBeVisible();
		const live = await page.goto( work.link );
		expect( live.status() ).toBe( 200 );
		await expect( page.getByText( 'Is the year right?' ) ).toHaveCount( 0 );

		await admin.getByRole( 'link', { name: 'Reviewed Work' } ).click();
		await admin.getByRole( 'button', { name: 'Mark as checked' } ).click();
		await expect( admin.getByText( 'Marked as checked' ) ).toBeVisible();
		await expect(
			admin.getByRole( 'link', { name: 'Reviewed Work' } )
		).toHaveCount( 0 );
		await admin.close();
	} );

	test( 'flags a publisher’s changes and puts them back', async ( {
		browser,
		baseURL,
		requestUtils,
	} ) => {
		const admin = await browser.newPage( {
			baseURL,
			storageState: process.env.STORAGE_STATE_PATH,
		} );
		const setFlagging = async ( on ) => {
			await admin.goto(
				'/wp-admin/options-general.php?page=galerio-settings'
			);
			const setting = admin.locator( '#galerio_review_auto_flag' );
			await setting.setChecked( on );
			await admin.getByRole( 'button', { name: 'Save Changes' } ).click();
			await expect( setting ).toBeChecked( { checked: on } );
		};

		await setFlagging( true );
		await setLevel( admin, 'publish' );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/galerio_work/${ work.id }`,
			data: { galerio_fields: { definitive_title: 'Checked title' } },
		} );

		// Someone who publishes edits the work itself, and a field alone counts.
		await page.goto( `/wp-admin/post.php?post=${ work.id }&action=edit` );
		await page
			.locator( '#galerio-field-editor' )
			.getByRole( 'textbox', { name: 'Definitive title' } )
			.fill( 'Silly title' );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toContainText( 'updated' );

		await admin.goto( '/wp-admin/admin.php?page=galerio-review' );
		const row = admin.getByRole( 'row', { name: /Reviewed Work/ } );
		await expect( row ).toContainText( `Changed by ${ STUDENT.username }` );
		await row.getByRole( 'link', { name: 'Reviewed Work' } ).click();

		const part = admin.locator( '.galerio-review-part' );
		await expect( part ).toHaveCount( 1 );
		await expect( part.locator( 'ins' ) ).toContainText( 'Silly' );
		await part
			.getByRole( 'checkbox', { name: 'Put back: Definitive title' } )
			.check();
		await admin
			.getByRole( 'button', { name: 'Put back what’s ticked' } )
			.click();
		await expect( admin.getByText( 'Put back.' ) ).toBeVisible();
		await expect( admin.getByText( 'Nothing has changed.' ) ).toBeVisible();

		const item = await requestUtils.rest( {
			path: `/wp/v2/galerio_work/${ work.id }`,
		} );
		expect( item.galerio_fields.definitive_title ).toBe( 'Checked title' );

		await admin.getByRole( 'button', { name: 'Mark as checked' } ).click();
		await expect( admin.getByText( 'Marked as checked' ) ).toBeVisible();

		await setLevel( admin, 'revise' );
		await setFlagging( false );
		await admin.close();
	} );
} );
