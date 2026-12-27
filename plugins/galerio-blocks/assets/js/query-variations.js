/**
 * Galerio List: a Query Loop of cards for any content type, with filters for
 * collections' dates and works' availability.
 *
 * Also covers lists saved as one of the four variations it replaces: works,
 * profiles, collections, and current and upcoming exhibitions.
 *
 * @param {Object} wp   WordPress's scripts.
 * @param {Object} data Settings from the server (Query_Variations class).
 */
( function ( wp, data ) {
	if ( ! wp || ! data ) {
		return;
	}

	const { createBlocksFromInnerBlocksTemplate, registerBlockVariation } =
		wp.blocks;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { InspectorControls, store: blockEditorStore } = wp.blockEditor;
	const { PanelBody, SelectControl } = wp.components;
	const { useRegistry } = wp.data;
	const { createElement: el, Fragment, useCallback } = wp.element;
	const { __, _x } = wp.i18n;

	const LIST = 'galerio/list';
	const NAMESPACES = [
		LIST,
		// Saved before the variations were merged.
		'galerio/works',
		'galerio/profiles',
		'galerio/collections',
		'galerio/exhibitions',
	];

	const WORK = 'galerio_work';
	const PROFILE = 'galerio_profile';
	const COLLECTION = 'galerio_collection';

	const isList = ( { namespace } ) => NAMESPACES.includes( namespace );

	/**
	 * Whether a list is filtered by date, which also determines its order.
	 *
	 * @param {Object} attributes Query Loop's attributes.
	 * @return {boolean} Whether it is.
	 */
	const hasDates = ( attributes ) =>
		attributes.query?.postType === COLLECTION &&
		!! attributes.query.galerioStatus;

	/**
	 * Starting order for a content type.
	 *
	 * @param {string} postType Post type.
	 * @return {Object} `order` and `orderBy`.
	 */
	function defaultOrder( postType ) {
		return postType === PROFILE
			? { order: 'asc', orderBy: 'title' }
			: { order: 'desc', orderBy: 'date' };
	}

	/**
	 * Starting card for a content type: the theme's template part, or an image and
	 * title with a line of details.
	 *
	 * @param {string} postType Post type.
	 * @return {Array[]} Contents of the Post Template.
	 */
	function defaultCard( postType ) {
		const slug = data.cards?.[ postType ] || data.cards?.default;

		if ( slug ) {
			return [ [ 'core/template-part', { slug, tagName: 'div' } ] ];
		}

		const card = [
			[
				'core/post-featured-image',
				{ isLink: true, aspectRatio: '4/3' },
			],
			[
				'core/post-title',
				{ isLink: true, level: 3, fontSize: 'medium' },
			],
		];

		if ( postType === WORK ) {
			card.push( [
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
			] );
		} else if ( postType === COLLECTION ) {
			card.push( [
				'galerio/exhibition-dates',
				{ format: 'short', showStatus: true },
			] );
		}

		return card;
	}

	/**
	 * Whether blocks are still a content type's starting card.
	 *
	 * @param {Object[]} blocks   Contents of the Post Template.
	 * @param {string}   postType Post type.
	 * @return {boolean} Whether they are.
	 */
	function isDefaultCard( blocks, postType ) {
		const card = defaultCard( postType );

		return (
			blocks.length === card.length &&
			card.every(
				( [ name, attributes ], index ) =>
					blocks[ index ].name === name &&
					Object.keys( attributes ).every(
						( key ) =>
							JSON.stringify(
								blocks[ index ].attributes[ key ]
							) === JSON.stringify( attributes[ key ] )
					)
			)
		);
	}

	const variation = {
		title: __( 'Galerio List', 'galerio-blocks' ),
		description: __(
			'A list of works, profiles, collections, articles or other items, shown as cards.',
			'galerio-blocks'
		),
		icon: 'grid-view',
		category: 'theme',
		// Includes the site's names for its types.
		keywords: [ 'galerio' ].concat( data.keywords || [] ),
	};

	const CONTROLS = [
		'postType',
		'postCount',
		'taxQuery',
		'search',
		'excludeCurrent',
	];

	registerBlockVariation( 'core/query', {
		...variation,
		name: LIST,
		scope: [ 'inserter', 'block' ],
		attributes: {
			namespace: LIST,
			query: {
				perPage: 9,
				pages: 0,
				offset: 0,
				postType: WORK,
				...defaultOrder( WORK ),
				author: '',
				search: '',
				exclude: [],
				sticky: '',
				inherit: false,
			},
		},
		innerBlocks: [
			[
				'core/post-template',
				{ layout: { type: 'grid', columnCount: 3 } },
				defaultCard( WORK ),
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
		],
		isActive: ( attributes ) =>
			isList( attributes ) && ! hasDates( attributes ),
		allowedControls: [ ...CONTROLS, 'order' ],
	} );

	// The same list while filtered by date: without WordPress's order setting,
	// which would do nothing. Never offered by itself.
	registerBlockVariation( 'core/query', {
		...variation,
		name: `${ LIST }-by-date`,
		scope: [],
		isActive: ( attributes ) =>
			isList( attributes ) && hasDates( attributes ),
		allowedControls: CONTROLS,
	} );

	// Same as Query_Variations::STATUSES.
	const DATES = [
		{ label: _x( 'Any', 'dates', 'galerio-blocks' ), value: '' },
		{ label: __( 'On now', 'galerio-blocks' ), value: 'current' },
		{ label: __( 'Upcoming', 'galerio-blocks' ), value: 'upcoming' },
		{ label: __( 'Past', 'galerio-blocks' ), value: 'past' },
		{
			label: __( 'On now and upcoming', 'galerio-blocks' ),
			value: 'current-upcoming',
		},
	];

	// Empty while the catalogue is off.
	const AVAILABILITY = Object.entries( data.availability || {} ).map(
		( [ value, label ] ) => ( { label, value } )
	);

	/**
	 * Panel with one filter.
	 *
	 * @param {Object}                  props
	 * @param {string}                  props.title    Panel title.
	 * @param {string}                  props.value    Current value.
	 * @param {Object[]}                props.options  Options with `label` and `value`.
	 * @param {string}                  props.help     Help text.
	 * @param {(value: string) => void} props.onChange Receives the new value.
	 */
	function FilterPanel( { title, value, options, help, onChange } ) {
		return el(
			PanelBody,
			{ title },
			el( SelectControl, {
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
				label: __( 'Show', 'galerio-blocks' ),
				value: value || '',
				options,
				help,
				onChange,
			} )
		);
	}

	const withListSettings = ( BlockEdit ) =>
		function GalerioListEdit( props ) {
			const { attributes, clientId, setAttributes } = props;
			const { query } = attributes;
			const registry = useRegistry();

			/**
			 * Set attributes. With a new content type, the starting order and card
			 * follow it unless they have been changed.
			 *
			 * @param {Object|((current: Object) => Object)} change New attributes, or a function that
			 *                                                      returns them from the current ones.
			 */
			const setListAttributes = useCallback(
				( change ) => {
					const current = registry
						.select( blockEditorStore )
						.getBlockAttributes( clientId );
					const next =
						typeof change === 'function'
							? change( current )
							: change;

					if ( ! next.query ) {
						setAttributes( next );
						return;
					}

					const from = current.query.postType;
					let to = next.query.postType;
					let nextQuery = next.query;

					if ( nextQuery.inherit && ! current.query.inherit ) {
						// "Reset all" would follow the page's own query, which has no
						// setting here.
						to = from;
						nextQuery = {
							...nextQuery,
							...defaultOrder( from ),
							postType: from,
							inherit: false,
						};
					}

					if ( to === from ) {
						setAttributes( { ...next, query: nextQuery } );
						return;
					}

					const { order, orderBy } = defaultOrder( from );
					if (
						nextQuery.order === order &&
						nextQuery.orderBy === orderBy
					) {
						nextQuery = { ...nextQuery, ...defaultOrder( to ) };
					}

					const template = registry
						.select( blockEditorStore )
						.getBlock( clientId )
						?.innerBlocks.find(
							( { name } ) => name === 'core/post-template'
						);

					// One undo step.
					registry.batch( () => {
						setAttributes( { ...next, query: nextQuery } );
						if (
							template &&
							isDefaultCard( template.innerBlocks, from )
						) {
							registry
								.dispatch( blockEditorStore )
								.replaceInnerBlocks(
									template.clientId,
									createBlocksFromInnerBlocksTemplate(
										defaultCard( to )
									),
									false
								);
						}
					} );
				},
				[ clientId, registry, setAttributes ]
			);

			const setFilter = ( key ) => ( value ) =>
				setAttributes( {
					query: { ...query, [ key ]: value || undefined },
				} );

			return el(
				Fragment,
				null,
				el( BlockEdit, { ...props, setAttributes: setListAttributes } ),
				el(
					InspectorControls,
					null,
					query.postType === COLLECTION &&
						el( FilterPanel, {
							title: __( 'Dates', 'galerio-blocks' ),
							value: query.galerioStatus,
							options: DATES,
							help: query.galerioStatus
								? __(
										'In order of opening date, or closing date for past ones. The editor shows them all; the site shows only those that match, by today’s date.',
										'galerio-blocks'
									)
								: undefined,
							onChange: setFilter( 'galerioStatus' ),
						} ),
					query.postType === WORK &&
						!! AVAILABILITY.length &&
						el( FilterPanel, {
							title: __( 'Availability', 'galerio-blocks' ),
							value: query.galerioAvailability,
							options: [
								{
									label: __( 'All', 'galerio-blocks' ),
									value: '',
								},
								...AVAILABILITY,
							],
							help: __(
								'The editor shows them all; the site shows only those that match.',
								'galerio-blocks'
							),
							onChange: setFilter( 'galerioAvailability' ),
						} )
				)
			);
		};

	// Late, so that the Related items panel also uses setListAttributes().
	addFilter(
		'editor.BlockEdit',
		'galerio/list-settings',
		createHigherOrderComponent( ( BlockEdit ) => {
			const ListEdit = withListSettings( BlockEdit );

			return ( props ) =>
				el(
					props.name === 'core/query' &&
						isList( props.attributes ) &&
						props.attributes.query
						? ListEdit
						: BlockEdit,
					props
				);
		}, 'withGalerioListSettings' ),
		20
	);
} )( window.wp, window.galerioQueryVariations );
