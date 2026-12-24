/**
 * Query Loop variations for works, creators, collections and exhibitions
 * filtered by date.
 *
 * Each is a core Query Loop with a starting layout of cards. Type names come
 * from `window.galerioQueryVariations` (Query_Variations class).
 *
 * @param {Object} wp   WordPress's scripts.
 * @param {Object} data Settings from the server.
 */
( function ( wp, data ) {
	if ( ! wp || ! data ) {
		return;
	}

	const { registerBlockVariation } = wp.blocks;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { InspectorControls } = wp.blockEditor;
	const { PanelBody, SelectControl } = wp.components;
	const { createElement: el, Fragment } = wp.element;
	const { __ } = wp.i18n;

	const EXHIBITIONS = 'galerio/exhibitions';

	/**
	 * Build the query attribute for a content type.
	 *
	 * @param {string} postType Post type.
	 * @param {Object} extra    Overrides of the defaults.
	 * @return {Object} Query.
	 */
	function query( postType, extra ) {
		return Object.assign(
			{
				perPage: 9,
				pages: 0,
				offset: 0,
				postType,
				order: 'desc',
				orderBy: 'date',
				author: '',
				search: '',
				exclude: [],
				sticky: '',
				inherit: false,
			},
			extra
		);
	}

	/**
	 * Build a grid of cards, using the theme's card template part for the type
	 * if available, or an image and title followed by the extra blocks.
	 *
	 * @param {string}  postType Post type.
	 * @param {Array[]} extra    Inner blocks below the title.
	 * @return {Array[]} Inner blocks of the Query Loop.
	 */
	function cards( postType, extra ) {
		const card = ( data.cards || {} )[ postType ];

		return [
			[
				'core/post-template',
				{ layout: { type: 'grid', columnCount: 3 } },
				card
					? [
							[
								'core/template-part',
								{ slug: card, tagName: 'div' },
							],
						]
					: [
							[
								'core/post-featured-image',
								{ isLink: true, aspectRatio: '4/3' },
							],
							[
								'core/post-title',
								{ isLink: true, level: 3, fontSize: 'medium' },
							],
						].concat( extra ),
			],
			[
				'core/query-no-results',
				{},
				[
					[
						'core/paragraph',
						{
							content: __(
								'Nothing to show yet.',
								'galerio-blocks'
							),
						},
					],
				],
			],
		];
	}

	const variations = [
		{
			name: 'galerio/works',
			title: data.names.works,
			description: __(
				'A grid of works, newest first, with their creators.',
				'galerio-blocks'
			),
			icon: 'art',
			query: query( 'galerio_work' ),
			extra: [
				[
					'core/paragraph',
					{
						metadata: {
							bindings: {
								content: {
									source: 'galerio/field',
									args: { key: 'work.creator' },
								},
							},
						},
					},
				],
			],
		},
		{
			name: 'galerio/profiles',
			title: data.names.profiles,
			description: __( 'A grid of creators, A to Z.', 'galerio-blocks' ),
			icon: 'groups',
			query: query( 'galerio_profile', {
				order: 'asc',
				orderBy: 'title',
			} ),
			extra: [],
		},
		{
			name: 'galerio/collections',
			title: data.names.collections,
			description: __(
				'A grid of collections, newest first, with their dates.',
				'galerio-blocks'
			),
			icon: 'images-alt2',
			query: query( 'galerio_collection' ),
			extra: [ [ 'galerio/exhibition-dates', { format: 'short' } ] ],
		},
		{
			name: EXHIBITIONS,
			title: data.names.exhibitions,
			description: __(
				'Current and upcoming exhibitions, soonest first. Can be limited to current, upcoming or past.',
				'galerio-blocks'
			),
			icon: 'calendar-alt',
			query: query( 'galerio_collection', {
				galerioStatus: 'current-upcoming',
			} ),
			extra: [
				[
					'galerio/exhibition-dates',
					{ format: 'short', showStatus: true },
				],
			],
			// The date filter determines the order.
			controls: [ 'postCount', 'taxQuery', 'search' ],
		},
	];

	variations.forEach( ( variation ) => {
		registerBlockVariation( 'core/query', {
			name: variation.name,
			title: variation.title,
			description: variation.description,
			icon: variation.icon,
			category: 'theme',
			keywords: [ 'galerio' ],
			scope: [ 'inserter', 'block' ],
			attributes: {
				namespace: variation.name,
				query: variation.query,
			},
			innerBlocks: cards( variation.query.postType, variation.extra ),
			isActive: [ 'namespace' ],
			allowedControls: variation.controls || [
				'order',
				'postCount',
				'taxQuery',
				'search',
			],
		} );
	} );

	const STATUSES = [
		{
			label: __( 'On now and upcoming', 'galerio-blocks' ),
			value: 'current-upcoming',
		},
		{ label: __( 'On now', 'galerio-blocks' ), value: 'current' },
		{ label: __( 'Upcoming', 'galerio-blocks' ), value: 'upcoming' },
		{
			label: __( 'Past, most recent first', 'galerio-blocks' ),
			value: 'past',
		},
	];

	// Date filter of the exhibitions variation.
	addFilter(
		'editor.BlockEdit',
		'galerio/exhibitions-status',
		createHigherOrderComponent(
			( BlockEdit ) => ( props ) => {
				if (
					props.name !== 'core/query' ||
					props.attributes.namespace !== EXHIBITIONS
				) {
					return el( BlockEdit, props );
				}

				const current = props.attributes.query || {};

				return el(
					Fragment,
					null,
					el( BlockEdit, props ),
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: __( 'Dates', 'galerio-blocks' ) },
							el( SelectControl, {
								__next40pxDefaultSize: true,
								__nextHasNoMarginBottom: true,
								label: __( 'Show', 'galerio-blocks' ),
								value:
									current.galerioStatus || 'current-upcoming',
								options: STATUSES,
								help: __(
									'The editor shows them all; the site shows only those that match, by today’s date.',
									'galerio-blocks'
								),
								onChange: ( value ) =>
									props.setAttributes( {
										query: Object.assign( {}, current, {
											galerioStatus: value,
										} ),
									} ),
							} )
						)
					)
				);
			},
			'withGalerioExhibitionsStatus'
		)
	);

	// Availability filter of the works variation, while the catalogue is on.
	const AVAILABILITY = Object.keys( data.availability || {} ).map(
		( value ) => ( { label: data.availability[ value ], value } )
	);

	if ( AVAILABILITY.length ) {
		addFilter(
			'editor.BlockEdit',
			'galerio/works-availability',
			createHigherOrderComponent(
				( BlockEdit ) => ( props ) => {
					if (
						props.name !== 'core/query' ||
						props.attributes.namespace !== 'galerio/works'
					) {
						return el( BlockEdit, props );
					}

					const current = props.attributes.query || {};

					return el(
						Fragment,
						null,
						el( BlockEdit, props ),
						el(
							InspectorControls,
							null,
							el(
								PanelBody,
								{
									title: __(
										'Availability',
										'galerio-blocks'
									),
									initialOpen: !! current.galerioAvailability,
								},
								el( SelectControl, {
									__next40pxDefaultSize: true,
									__nextHasNoMarginBottom: true,
									label: __( 'Show', 'galerio-blocks' ),
									value: current.galerioAvailability || '',
									options: [
										{
											label: __(
												'All',
												'galerio-blocks'
											),
											value: '',
										},
									].concat( AVAILABILITY ),
									help: __(
										'The editor shows them all; the site shows only those that match.',
										'galerio-blocks'
									),
									onChange: ( value ) =>
										props.setAttributes( {
											query: Object.assign( {}, current, {
												galerioAvailability:
													value || undefined,
											} ),
										} ),
								} )
							)
						)
					);
				},
				'withGalerioWorksAvailability'
			)
		);
	}
} )( window.wp, window.galerioQueryVariations );
