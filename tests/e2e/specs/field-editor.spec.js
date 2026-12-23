/**
 * The native field editor, on a site with Pods off.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PODS = 'pods-custom-content-types-and-fields';

test.describe( 'Field editor', () => {
	let profile;
	let draft;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( PODS );

		profile = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_profile',
			data: { title: 'Published Painter', status: 'publish' },
		} );
		draft = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/galerio_collection',
			data: { title: 'Unfinished Show', status: 'draft' },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_profile/${ profile.id }`,
			params: { force: true },
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_collection/${ draft.id }`,
			params: { force: true },
		} );
		await requestUtils.activatePlugin( PODS );
	} );

	test( 'starts open, leaving part of the editor showing', async ( {
		admin,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'galerio_work' } );

		const pane = page.locator( '.edit-post-meta-boxes-main' );
		await expect(
			page.locator(
				'.edit-post-meta-boxes-main__presenter > button[aria-expanded]'
			)
		).toHaveAttribute( 'aria-expanded', 'true' );

		const paneHeight = ( await pane.boundingBox() ).height;
		const viewport = page.viewportSize().height;
		expect( paneHeight ).toBeLessThan( viewport * 0.75 );
	} );

	test( 'fills an empty excerpt from the description', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: 'galerio_work',
			title: 'A work with an excerpt',
		} );

		const excerpt = () =>
			page.evaluate( () =>
				window.wp.data
					.select( 'core/editor' )
					.getEditedPostAttribute( 'excerpt' )
			);
		const save = async ( text ) => {
			if ( text !== undefined ) {
				await page.evaluate(
					( value ) =>
						window.wp.data
							.dispatch( 'core/editor' )
							.editPost( { excerpt: value } ),
					text
				);
			}
			await page.evaluate( () =>
				window.wp.data.dispatch( 'core/editor' ).savePost()
			);
		};

		await page
			.locator( '#galerio-field-editor' )
			.getByRole( 'navigation', { name: 'Sections' } )
			.getByRole( 'button', { name: 'Description and link' } )
			.click();
		await page
			.frameLocator( '#galerio-field-description_ifr' )
			.locator( 'body' )
			.click();
		await page.keyboard.type( 'Salt & tide.' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'Mud.' );

		// The editor shows it without a reload.
		await save();
		await expect.poll( excerpt ).toBe( 'Salt & tide. Mud.' );

		await save( 'Hand written.' );
		await expect.poll( excerpt ).toBe( 'Hand written.' );

		await save( '' );
		await expect.poll( excerpt ).toBe( 'Salt & tide. Mud.' );

		const id = await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getCurrentPostId()
		);
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_work/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'saves each kind of field', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: 'galerio_work',
			title: 'A field editor work',
		} );

		const fields = page.locator( '#galerio-field-editor' );

		await fields
			.getByRole( 'textbox', { name: 'Definitive title' } )
			.fill( 'A "quoted" title' );
		await fields
			.getByRole( 'textbox', { name: 'Year', exact: true } )
			.fill( '1984' );

		// A relationship, by search.
		const creator = fields.getByRole( 'combobox', { name: 'Creator' } );
		await creator.fill( 'Published' );
		await page.getByRole( 'option', { name: 'Published Painter' } ).click();
		await expect(
			fields.getByText( 'Published Painter', { exact: true } )
		).toBeVisible();

		const sections = fields.getByRole( 'navigation', { name: 'Sections' } );
		await sections
			.getByRole( 'button', { name: 'Description and link' } )
			.click();

		// A link.
		await fields
			.getByRole( 'textbox', { name: 'URL' } )
			.fill( 'https://example.org/work' );

		// Formatted text, in the classic editor.
		const frame = page.frameLocator( '#galerio-field-description_ifr' );
		await frame.locator( 'body' ).click();
		await page.keyboard.type( 'First paragraph.' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( 'Second paragraph.' );

		// A draft can be chosen, and says so.
		await sections.getByRole( 'button', { name: 'Relationships' } ).click();
		await fields
			.getByRole( 'combobox', { name: 'Collections' } )
			.fill( 'Unfinished' );
		await page
			.getByRole( 'option', { name: 'Unfinished Show (draft)' } )
			.click();

		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		const id = new URL( page.url() ).searchParams.get( 'post' );
		const work = await requestUtils.rest( {
			path: `/wp/v2/galerio_work/${ id }`,
			params: { context: 'edit' },
		} );

		expect( work.galerio_fields.definitive_title ).toBe(
			'A "quoted" title'
		);
		expect( work.galerio_fields.year ).toBe( 1984 );
		expect( work.galerio_fields.creator ).toBe( profile.id );
		expect( work.galerio_fields.website.url ).toBe(
			'https://example.org/work'
		);
		expect( work.galerio_fields.description ).toContain(
			'First paragraph.'
		);
		expect( work.galerio_fields.description ).toContain(
			'Second paragraph.'
		);
		expect( work.galerio_fields.collections ).toEqual( [ draft.id ] );

		// Both relationships reached the other side.
		const other = await requestUtils.rest( {
			path: `/wp/v2/galerio_profile/${ profile.id }`,
			params: { context: 'edit' },
		} );
		expect( other.galerio_fields.works ).toContain( Number( id ) );

		const show = await requestUtils.rest( {
			path: `/wp/v2/galerio_collection/${ draft.id }`,
			params: { context: 'edit' },
		} );
		expect( show.galerio_fields.works ).toContain( Number( id ) );

		// Everything is still there after a reload.
		await page.reload();
		await expect(
			fields.getByRole( 'textbox', { name: 'Definitive title' } )
		).toHaveValue( 'A "quoted" title' );
		await expect(
			fields.getByText( 'Published Painter', { exact: true } )
		).toBeVisible();
		await expect(
			page
				.frameLocator( '#galerio-field-description_ifr' )
				.locator( 'body' )
		).toContainText( 'Second paragraph.' );

		// Opening an item changes nothing, so it isn't marked as unsaved.
		await page.waitForTimeout( 500 );
		expect(
			await page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).isEditedPostDirty()
			)
		).toBe( false );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_work/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'jumps to sections and marks private fields', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Which sections are open is remembered, so start from the default.
		await requestUtils.resetPreferences();
		await admin.createNewPost( { postType: 'galerio_work' } );

		const fields = page.locator( '#galerio-field-editor' );
		const link = fields
			.getByRole( 'navigation', { name: 'Sections' } )
			.getByRole( 'button', { name: 'Cataloging' } );
		await expect(
			fields.getByRole( 'textbox', { name: 'Current owner' } )
		).toBeHidden();

		await link.click();
		await expect( link ).toHaveAttribute( 'aria-current', 'true' );
		await expect(
			fields.getByRole( 'textbox', { name: 'Current owner' } )
		).toBeInViewport();
		await expect( fields.getByText( 'Cataloging' ).last() ).toBeFocused();

		// Its link only ever opens a section: the heading closes it.
		await link.click();
		await expect(
			fields.getByRole( 'textbox', { name: 'Current owner' } )
		).toBeVisible();

		// The location starts private, and is marked while it is.
		const location = fields
			.locator( '.galerio-field-editor__field' )
			.filter( { has: page.getByLabel( 'Location', { exact: true } ) } );
		const keepPrivate = fields.getByRole( 'checkbox', {
			name: 'Keep location private',
		} );
		await expect( keepPrivate ).toBeChecked();
		await expect(
			location.getByText( 'Private', { exact: true } )
		).toBeVisible();
		await keepPrivate.click();
		await expect(
			location.getByText( 'Private', { exact: true } )
		).toBeHidden();

		// Units are named groups.
		await expect(
			fields.getByRole( 'group', { name: 'Valuation' } )
		).toBeVisible();
	} );

	test( 'shows fields when they apply, and what closed sections hold', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.resetPreferences();
		await admin.createNewPost( { postType: 'galerio_work' } );

		const fields = page.locator( '#galerio-field-editor' );
		const year = fields.getByRole( 'textbox', {
			name: 'Year',
			exact: true,
		} );
		const yearTo = fields.getByRole( 'textbox', { name: 'Year to' } );

		// A range waits for its button, which hands over to it.
		await expect( year ).toBeVisible();
		await expect( yearTo ).toBeHidden();
		await fields
			.getByRole( 'button', { name: 'Add a range or a date in words' } )
			.click();
		await expect( yearTo ).toBeFocused();

		// Help opens from its button.
		const help = fields.getByRole( 'button', {
			name: 'Help: Year',
			exact: true,
		} );
		await expect( year ).toHaveAccessibleDescription( '' );
		await help.click();
		await expect( help ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( year ).toHaveAccessibleDescription( /first year/ );

		// A closed section says what's in it.
		await year.fill( '1984' );
		const about = fields.getByRole( 'button', {
			name: 'About',
			exact: true,
			expanded: true,
		} );
		await about.click();
		await expect( fields.getByText( 'Year: 1984' ) ).toBeVisible();
		await expect(
			fields.getByText( 'Nothing added yet' ).first()
		).toBeVisible();

		// An empty creator isn't listed, nor an empty image.
		await expect( fields.getByText( /^Year: 1984$/ ) ).toBeVisible();
		await expect(
			fields.getByText( 'Definitive image', { exact: true } )
		).toHaveCount( 0 );

		// A private value stays out of the summary.
		await fields
			.getByRole( 'navigation', { name: 'Sections' } )
			.getByRole( 'button', { name: 'Cataloging' } )
			.click();
		await fields
			.getByRole( 'textbox', { name: 'Current owner' } )
			.fill( 'A Secret Collector' );
		await fields
			.getByRole( 'button', { name: 'Cataloging', expanded: true } )
			.click();
		await expect(
			fields.getByText( 'Current owner', { exact: true } )
		).toBeVisible();
		await expect( fields ).not.toContainText( 'A Secret Collector' );
	} );

	test( 'takes years BCE, and says when it isn’t a year', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.resetPreferences();
		await admin.createNewPost( {
			postType: 'galerio_work',
			title: 'An ancient work',
		} );

		const fields = page.locator( '#galerio-field-editor' );
		const year = fields.getByRole( 'textbox', {
			name: 'Year',
			exact: true,
		} );
		const edited = () =>
			page.evaluate(
				() =>
					window.wp.data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'galerio_fields' ).year
			);

		await year.pressSequentially( '664 bc' );
		await year.press( 'Tab' );
		await expect( year ).toHaveValue( '664 BCE' );
		expect( await edited() ).toBe( -664 );

		// What isn't a year says so and leaves the last one alone.
		await year.fill( 'ancient' );
		await year.press( 'Tab' );
		await expect( year ).toHaveAccessibleDescription( /isn’t a year/ );
		expect( await edited() ).toBe( -664 );

		await year.fill( '664 BCE' );
		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		const id = new URL( page.url() ).searchParams.get( 'post' );
		await page.reload();
		await expect( year ).toHaveValue( '664 BCE' );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_work/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'says how a date in words is sorted', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.resetPreferences();
		await admin.createNewPost( { postType: 'galerio_work' } );

		const fields = page.locator( '#galerio-field-editor' );
		await fields
			.getByRole( 'button', { name: 'Add a range or a date in words' } )
			.click();
		const words = fields.getByRole( 'textbox', { name: 'Date in words' } );

		await words.fill( '17th century' );
		await expect(
			fields.getByText( 'Sorted as 1601–1700.' )
		).toBeVisible();

		await words.fill( 'some time ago' );
		await expect(
			fields.getByText( 'Galerio can’t tell when this is' )
		).toBeVisible();

		await fields
			.getByRole( 'textbox', { name: 'Year', exact: true } )
			.fill( '1650' );
		await expect( fields.getByText( 'Sorted by its Year.' ) ).toBeVisible();
	} );

	test( 'shows a new profile’s portrait, and offers it as its image', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await requestUtils.resetPreferences();
		const [ image ] = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: { per_page: 1, media_type: 'image' },
		} );
		await admin.createNewPost( {
			postType: 'galerio_profile',
			title: 'A portrait test',
		} );

		const fields = page.locator( '#galerio-field-editor' );
		const show = fields.getByRole( 'checkbox', { name: 'Show portrait' } );
		const use = fields.getByRole( 'checkbox', {
			name: 'Use portrait in banner, lists and shared links',
		} );

		// It waits for a portrait that shows.
		await expect( show ).toBeChecked();
		await expect( use ).toBeHidden();
		await page.evaluate( ( id ) => {
			const { select, dispatch } = window.wp.data;
			const current = select( 'core/editor' );
			dispatch( 'core' ).editEntityRecord(
				'postType',
				'galerio_profile',
				current.getCurrentPostId(),
				{ galerio_fields: { portrait: id } }
			);
		}, image.id );
		await expect( use ).not.toBeChecked();
		await show.click();
		await expect( use ).toBeHidden();
		await show.click();
		await use.click();

		// It isn't also under the Featured image panel.
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByRole( 'checkbox', { name: /Use the “Portrait”/ } )
		).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Save draft' } ).click();
		await expect(
			page.getByRole( 'button', { name: 'Dismiss this notice' } ).first()
		).toBeVisible();

		const id = new URL( page.url() ).searchParams.get( 'post' );
		const saved = await requestUtils.rest( {
			path: `/wp/v2/galerio_profile/${ id }`,
			params: { context: 'edit' },
		} );
		expect( saved.meta.galerio_use_own_image ).toBe( true );
		expect( saved.galerio_fields.show_portrait ).toBe( true );
		expect( saved.galerio_fields.portrait ).toBe( image.id );

		await page.reload();
		await expect( use ).toBeChecked();

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/galerio_profile/${ id }`,
			params: { force: true },
		} );
	} );

	test( 'keeps a filled field in sight when it stops applying', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.resetPreferences();
		await admin.createNewPost( { postType: 'galerio_profile' } );

		const fields = page.locator( '#galerio-field-editor' );
		const collective = fields.getByRole( 'checkbox', {
			name: 'Is a collective',
		} );
		const members = fields.getByRole( 'combobox', { name: 'Members' } );

		await expect( collective ).toBeVisible();
		await expect( members ).toBeHidden();
		await collective.click();
		await members.fill( 'Published' );
		await page.getByRole( 'option', { name: 'Published Painter' } ).click();

		await collective.click();
		await expect( members ).toBeVisible();
		await fields.getByRole( 'button', { name: /^Remove/ } ).click();
		await expect( members ).toBeHidden();
	} );

	test( 'offers only collectives to be a member of', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const route = '/wp/v2/galerio_profile';
		const make = ( title, collective ) =>
			requestUtils.rest( {
				method: 'POST',
				path: route,
				data: {
					title,
					status: 'publish',
					galerio_fields: { is_collective: collective },
				},
			} );
		const made = [
			await make( 'Offered Collective', true ),
			await make( 'Offered Person', false ),
		];

		try {
			await admin.createNewPost( { postType: 'galerio_profile' } );
			await page
				.locator( '#galerio-field-editor' )
				.getByRole( 'combobox', { name: 'Member of' } )
				.fill( 'Offered' );

			await expect(
				page.getByRole( 'option', { name: 'Offered Collective' } )
			).toBeVisible();
			await expect(
				page.getByRole( 'option', { name: 'Offered Person' } )
			).toHaveCount( 0 );
		} finally {
			for ( const { id } of made ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `${ route }/${ id }`,
					params: { force: true },
				} );
			}
		}
	} );

	test( 'chooses images from the Media Library', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await requestUtils.rest( { path: '/wp/v2/media' } );
		test.skip( ! media.length, 'The site has no images.' );

		await admin.createNewPost( { postType: 'galerio_work' } );

		const fields = page.locator( '#galerio-field-editor' );

		await fields
			.getByRole( 'navigation', { name: 'Sections' } )
			.getByRole( 'button', { name: 'Images' } )
			.click();
		await fields
			.locator( '.galerio-field-image' )
			.first()
			.getByRole( 'button', { name: 'Choose image' } )
			.click();

		const frame = page.locator( '.media-modal:visible' );
		await frame.getByRole( 'tab', { name: 'Media Library' } ).click();
		await frame.locator( '.attachments .attachment' ).first().click();
		await frame.locator( '.media-button-select' ).click();

		await expect(
			fields.locator( '.galerio-field-image__preview' ).first()
		).toBeVisible();
		await expect(
			fields.getByRole( 'button', { name: 'Replace image' } )
		).toBeVisible();
	} );

	test( 'keeps site settings on its own page', async ( { admin, page } ) => {
		await admin.visitAdminPage(
			'options-general.php',
			'page=galerio-settings'
		);

		const portraits = page.locator(
			'input[name="galerio_settings_show_portraits"]'
		);
		const wasOn = await portraits.isChecked();

		await portraits.setChecked( ! wasOn );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( portraits ).toBeChecked( { checked: ! wasOn } );

		await portraits.setChecked( wasOn );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( portraits ).toBeChecked( { checked: wasOn } );
	} );

	test( 'shows a file’s fields in its details', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await requestUtils.rest( { path: '/wp/v2/media' } );
		test.skip( ! media.length, 'The site has no images.' );

		await admin.visitAdminPage(
			'post.php',
			`post=${ media[ 0 ].id }&action=edit`
		);

		await expect(
			page.locator( 'input[name$="[galerio_field_credit]"]' )
		).toBeVisible();
	} );
} );
