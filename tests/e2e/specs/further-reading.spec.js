/**
 * Further reading, and the templates offered for each content type.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const ITEMS = [
	[ 'galerio_work', 'low-tide-rhossili', 'More works', 'work-wall-label' ],
	[ 'galerio_profile', 'ana-morgan', 'More profiles', 'profile-portfolio' ],
	[
		'galerio_collection',
		'shorelines',
		'More collections',
		'collection-works-list',
	],
	[
		'galerio_article',
		'in-conversation-shorelines',
		'Further reading',
		'article-feature',
	],
];

/**
 * Carousel following a heading.
 *
 * @param {Object} page Page.
 * @param {string} name Heading.
 * @return {Object} Locator.
 */
const carousel = ( page, name ) =>
	page
		.getByRole( 'main' )
		.getByRole( 'region', { name, includeHidden: true } );

test.describe( 'Further reading', () => {
	for ( const [ type, slug, heading, layout ] of ITEMS ) {
		test( `${ type } templates end with it`, async ( {
			page,
			requestUtils,
		} ) => {
			const path = `/wp/v2/${ type }`;
			const [ item ] = await requestUtils.rest( {
				path,
				params: { slug, context: 'edit' },
			} );
			// An article site may have nothing else to read.
			let extra;
			if ( type === 'galerio_article' ) {
				extra = await requestUtils.rest( {
					method: 'POST',
					path,
					data: { title: 'Another article', status: 'publish' },
				} );
			}

			try {
				for ( const template of [
					'',
					'wp-custom-template-blank',
					`wp-custom-template-${ layout }`,
				] ) {
					await requestUtils.rest( {
						method: 'POST',
						path: `${ path }/${ item.id }`,
						data: { template },
					} );
					await page.goto( item.link );

					const slides = carousel( page, heading );
					await expect( slides ).toHaveCount( 1 );
					await expect(
						slides.locator( 'a[href]' ).first()
					).toBeVisible();
					// Not the page's own item.
					await expect(
						slides.locator( `a[href="${ item.link }"]` )
					).toHaveCount( 0 );
				}
			} finally {
				await requestUtils.rest( {
					method: 'POST',
					path: `${ path }/${ item.id }`,
					data: { template: '' },
				} );
				if ( extra ) {
					await requestUtils.rest( {
						method: 'DELETE',
						path: `${ path }/${ extra.id }`,
						params: { force: true },
					} );
				}
			}
		} );
	}

	test( 'a heading is hidden with its empty carousel', async ( { page } ) => {
		// No articles are linked to this collective.
		await page.goto( '/profile/kiln-collective/' );
		await expect(
			page
				.getByRole( 'main' )
				.getByRole( 'heading', { name: 'Further reading' } )
		).toHaveCount( 0 );
		await expect( carousel( page, 'More profiles' ) ).toHaveCount( 1 );
	} );

	test( 'a carousel of linked items can fill up with the latest', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const [ profile ] = await requestUtils.rest( {
			path: '/wp/v2/galerio_profile',
			params: { slug: 'ana-morgan', context: 'edit' },
		} );
		await admin.editPost( profile.id );
		await editor.insertBlock( { name: 'galerio/carousel' } );
		await editor.openDocumentSettingsSidebar();

		const toggle = page.getByRole( 'checkbox', {
			name: 'Fill up with the latest',
		} );
		await expect( toggle ).toHaveCount( 0 );

		const show = page.getByRole( 'combobox', { name: 'Show' } );
		await show.selectOption( { label: 'Related profiles' } );
		await toggle.check();

		const attributes = async () =>
			( await editor.getBlocks() ).find(
				( { name } ) => name === 'galerio/carousel'
			).attributes;
		expect( await attributes() ).toMatchObject( {
			related: 'profile.related_profiles',
			fillUp: true,
		} );

		await show.selectOption( { label: 'Latest items' } );
		expect( ( await attributes() ).fillUp ).toBe( false );
	} );
} );
