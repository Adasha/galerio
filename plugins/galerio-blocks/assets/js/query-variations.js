/**
 * Galerio List: a Query Loop of cards for any content type, laid out as a number
 * of rows, with filters for collections' dates and works' availability.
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
	const {
		InspectorControls,
		__experimentalSpacingSizesControl: SpacingSizesControl,
		store: blockEditorStore,
		useSettings,
	} = wp.blockEditor;
	const {
		PanelBody,
		RangeControl,
		SelectControl,
		__experimentalToolsPanelItem: ToolsPanelItem,
	} = wp.components;
	const { useDispatch, useRegistry, useSelect } = wp.data;
	const { createElement: el, Fragment, useCallback } = wp.element;
	const { __, _n, _x, sprintf } = wp.i18n;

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
	const ARTICLE = 'galerio_article';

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

	/**
	 * Starting number of items per row for a content type. The theme's article card
	 * is made for a whole row.
	 *
	 * @param {string} postType Post type.
	 * @return {number} Column count.
	 */
	function defaultColumns( postType ) {
		return postType === ARTICLE && data.cards?.[ ARTICLE ] ? 1 : 3;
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

	// Without `postCount`, as ItemsPanel sets the number of items.
	const CONTROLS = [ 'postType', 'taxQuery', 'search', 'excludeCurrent' ];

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
				{
					layout: {
						type: 'grid',
						columnCount: defaultColumns( WORK ),
					},
				},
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

	// WordPress's limit for a Query Loop.
	const MAX_ITEMS = 100;

	/**
	 * Find a list's block by name, leaving out lists inside it.
	 *
	 * @param {Object[]} blocks List's inner blocks.
	 * @param {string}   name   Block name.
	 * @return {Object|undefined} First match.
	 */
	function findInList( blocks, name ) {
		for ( const block of blocks ) {
			if ( block.name === name ) {
				return block;
			}
			if ( block.name !== 'core/query' ) {
				const found = findInList( block.innerBlocks, name );
				if ( found ) {
					return found;
				}
			}
		}
	}

	/**
	 * A list's Post Template, and what surrounds it.
	 *
	 * @param {string} clientId Query Loop's client ID.
	 * @return {Object} Post Template's client ID, layout and style, whether the list
	 *                  has page links, and whether it is in a carousel.
	 */
	function useTemplate( clientId ) {
		return useSelect(
			( select ) => {
				const { getBlock, getBlockParentsByBlockName } =
					select( blockEditorStore );
				const blocks = getBlock( clientId )?.innerBlocks ?? [];
				const template = findInList( blocks, 'core/post-template' );

				return {
					templateId: template?.clientId,
					layout: template?.attributes.layout,
					style: template?.attributes.style,
					hasPages: !! findInList( blocks, 'core/query-pagination' ),
					inCarousel: !! getBlockParentsByBlockName(
						clientId,
						'galerio/carousel'
					).length,
				};
			},
			[ clientId ]
		);
	}

	/**
	 * Column count of a Post Template.
	 *
	 * @param {Object|undefined} layout Post Template's layout.
	 * @return {number|undefined} Count, or undefined for as many as fit.
	 */
	const getColumns = ( layout ) =>
		layout?.type === 'grid' ? layout.columnCount || undefined : 1;

	/**
	 * Panel with the items per row and the number of rows.
	 *
	 * Both are stored in WordPress's own settings: the Post Template's column count
	 * and the Query Loop's items per page, which is one multiplied by the other. A
	 * list without a column count, or in a carousel, has a number of items instead.
	 *
	 * Lists limited by `galerioRows` (Query_Rows class) keep the limit until one of
	 * these settings changes.
	 *
	 * @param {Object} props
	 * @param {string} props.clientId   Query Loop's client ID.
	 * @param {Object} props.attributes Query Loop's attributes.
	 */
	function ItemsPanel( { clientId, attributes } ) {
		const { query, galerioRows: limit } = attributes;
		const { updateBlockAttributes } = useDispatch( blockEditorStore );
		const { templateId, layout, hasPages, inCarousel } =
			useTemplate( clientId );

		if ( ! templateId ) {
			return null;
		}

		const isGrid = layout?.type === 'grid';
		const columns = getColumns( layout );
		const hasRows = !! columns && ! inCarousel;

		const rowsFor = ( count ) => {
			const rows = Math.ceil( query.perPage / count );
			return limit ? Math.min( limit, rows ) : rows;
		};
		const rows = hasRows ? rowsFor( columns ) : undefined;
		const items = hasRows
			? Math.min( query.perPage, rows * columns )
			: query.perPage;

		const withItems = ( perPage ) => ( {
			query: { ...query, perPage },
			galerioRows: 0,
		} );

		const setColumns = ( count ) => {
			const nextRows = Math.min(
				rows ?? rowsFor( count ),
				Math.floor( MAX_ITEMS / count )
			);
			// Without a minimum width, which could leave no room for the chosen number.
			const { minimumColumnWidth, ...rest } = isGrid ? layout : {};

			// One action, so one undo step.
			updateBlockAttributes(
				[ templateId, clientId ],
				{
					[ templateId ]: {
						layout: { ...rest, type: 'grid', columnCount: count },
					},
					[ clientId ]: query.inherit
						? {}
						: withItems( nextRows * count ),
				},
				{ uniqueByBlock: true }
			);
		};

		const control = ( props ) =>
			el( RangeControl, {
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
				min: 1,
				...props,
			} );

		let columnsHelp;
		if ( ! columns ) {
			columnsHelp = __( 'As many as fit.', 'galerio-blocks' );
		} else if ( columns > 1 ) {
			columnsHelp = layout.minimumColumnWidth
				? __( 'Fewer where they don’t fit.', 'galerio-blocks' )
				: __( 'Phones show one.', 'galerio-blocks' );
		}

		return el(
			PanelBody,
			{ title: __( 'Items', 'galerio-blocks' ) },
			! inCarousel &&
				control( {
					label: __( 'Items per row', 'galerio-blocks' ),
					help: columnsHelp,
					value: columns,
					max: Math.max( 6, columns || 0 ),
					onChange: setColumns,
				} ),
			! query.inherit &&
				hasRows &&
				control( {
					label: __( 'Rows', 'galerio-blocks' ),
					help: hasPages
						? sprintf(
								/* translators: %d: number of items. */
								_n(
									'Shows up to %d item per page.',
									'Shows up to %d items per page.',
									items,
									'galerio-blocks'
								),
								items
							)
						: sprintf(
								/* translators: %d: number of items. */
								_n(
									'Shows up to %d item.',
									'Shows up to %d items.',
									items,
									'galerio-blocks'
								),
								items
							),
					value: rows,
					max: Math.max( rows, Math.floor( MAX_ITEMS / columns ) ),
					onChange: ( value ) =>
						updateBlockAttributes(
							clientId,
							withItems( value * columns )
						),
				} ),
			! query.inherit &&
				! hasRows &&
				control( {
					label: __( 'Number of items', 'galerio-blocks' ),
					help:
						limit && ! inCarousel
							? sprintf(
									/* translators: %d: number of rows. */
									_n(
										'Only the first %d row shows.',
										'Only the first %d rows show.',
										limit,
										'galerio-blocks'
									),
									limit
								)
							: undefined,
					value: items,
					max: MAX_ITEMS,
					onChange: ( value ) =>
						updateBlockAttributes( clientId, withItems( value ) ),
				} )
		);
	}

	/**
	 * Space between items, in the Styles tab's Dimensions panel. The list's own
	 * "Block spacing" there is the space between the items and the page links.
	 *
	 * Stored in the Post Template's block spacing, with a value for each direction.
	 * Not for a list in a carousel, which has spacing of its own.
	 *
	 * @param {Object} props
	 * @param {string} props.clientId Query Loop's client ID.
	 */
	function SpacingControl( { clientId } ) {
		const { updateBlockAttributes } = useDispatch( blockEditorStore );
		const { templateId, layout, style, inCarousel } =
			useTemplate( clientId );
		const [ hasBlockGap ] = useSettings( 'spacing.blockGap' );

		if (
			! SpacingSizesControl ||
			! hasBlockGap ||
			! templateId ||
			inCarousel
		) {
			return null;
		}

		const { spacing, ...otherStyles } = style ?? {};
		const { blockGap, ...otherSpacing } = spacing ?? {};
		const { top, left } =
			typeof blockGap === 'object'
				? blockGap
				: { top: blockGap, left: blockGap };
		const isOneColumn = getColumns( layout ) === 1;
		const label = __( 'Item spacing', 'galerio-blocks' );

		const setGap = ( gap = {} ) => {
			const sides = [ 'top', 'left' ]
				.filter( ( side ) => gap[ side ] )
				// "None" is a preset without a CSS variable, which would make both
				// directions invalid.
				.map( ( side ) => [
					side,
					gap[ side ] === 'var:preset|spacing|0' ? '0' : gap[ side ],
				] );
			const nextSpacing = {
				...otherSpacing,
				...( sides.length && {
					blockGap: Object.fromEntries( sides ),
				} ),
			};
			const nextStyle = {
				...otherStyles,
				...( Object.keys( nextSpacing ).length && {
					spacing: nextSpacing,
				} ),
			};

			updateBlockAttributes( templateId, {
				style: Object.keys( nextStyle ).length ? nextStyle : undefined,
			} );
		};

		return el(
			ToolsPanelItem,
			{
				label,
				panelId: clientId,
				isShownByDefault: true,
				hasValue: () => !! ( top || left ),
				onDeselect: () => setGap(),
				resetAllFilter: ( attributes ) => {
					setGap();
					return attributes;
				},
			},
			el( SpacingSizesControl, {
				// The control reads its sides once.
				key: isOneColumn ? 'one' : 'both',
				label,
				showSideInLabel: false,
				sides: isOneColumn
					? [ 'vertical' ]
					: [ 'horizontal', 'vertical' ],
				values: { top, right: left, bottom: top, left },
				onChange: setGap,
			} )
		);
	}

	const withListSettings = ( BlockEdit ) =>
		function GalerioListEdit( props ) {
			const { attributes, clientId, setAttributes } = props;
			const { query } = attributes;
			const registry = useRegistry();

			/**
			 * Set attributes. With a new content type, the starting order, card and items
			 * per row follow it unless they have been changed.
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

					const template = findInList(
						registry.select( blockEditorStore ).getBlock( clientId )
							?.innerBlocks ?? [],
						'core/post-template'
					);
					const layout = template?.attributes.layout;
					const isDefaultLayout =
						layout?.type === 'grid' &&
						! layout.minimumColumnWidth &&
						layout.columnCount === defaultColumns( from );

					// One undo step.
					registry.batch( () => {
						setAttributes( { ...next, query: nextQuery } );
						if (
							isDefaultLayout &&
							layout.columnCount !== defaultColumns( to )
						) {
							registry
								.dispatch( blockEditorStore )
								.updateBlockAttributes( template.clientId, {
									layout: {
										...layout,
										columnCount: defaultColumns( to ),
									},
								} );
						}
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
					el( ItemsPanel, { clientId, attributes } ),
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
				),
				el(
					InspectorControls,
					{ group: 'dimensions' },
					el( SpacingControl, { clientId } )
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
