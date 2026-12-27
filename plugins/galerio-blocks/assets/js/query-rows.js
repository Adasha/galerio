/**
 * Adds the "Rows" panel to Query Loops that limit the number of visible rows.
 * Not offered to others: the Galerio List has its own rows setting
 * (query-variations.js).
 *
 * Registers the `galerioRows` attribute and marks the block in the editor.
 * query-rows-view.js hides the extra items in the editor and on the site.
 *
 * @param {Object} wp WordPress's scripts.
 */
( function ( wp ) {
	if ( ! wp ) {
		return;
	}

	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { InspectorControls } = wp.blockEditor;
	const { PanelBody, RangeControl } = wp.components;
	const { createElement: el, Fragment, useState } = wp.element;
	const { __ } = wp.i18n;

	// Same as Query_Rows::MAX.
	const MAX = 10;

	addFilter(
		'blocks.registerBlockType',
		'galerio/query-rows-attributes',
		( settings, name ) =>
			name !== 'core/query'
				? settings
				: Object.assign( {}, settings, {
						attributes: Object.assign( {}, settings.attributes, {
							galerioRows: { type: 'number', default: 0 },
						} ),
					} )
	);

	// Mark the Query Loop in the editor, equivalent to the server-side markup.
	addFilter(
		'editor.BlockListBlock',
		'galerio/query-rows-wrapper',
		createHigherOrderComponent(
			( BlockListBlock ) => ( props ) => {
				const rows = props.attributes.galerioRows;

				if ( props.name !== 'core/query' || ! rows ) {
					return el( BlockListBlock, props );
				}

				return el(
					BlockListBlock,
					Object.assign( {}, props, {
						className: [ props.className, 'has-galerio-rows' ]
							.filter( Boolean )
							.join( ' ' ),
						wrapperProps: Object.assign( {}, props.wrapperProps, {
							'data-galerio-rows': Math.min( rows, MAX ),
						} ),
					} )
				);
			},
			'withGalerioQueryRowsWrapper'
		)
	);

	const withRowsPanel = ( BlockEdit ) =>
		function QueryRowsEdit( props ) {
			const { galerioRows: rows } = props.attributes;
			// Stays once the limit is cleared, so that it can be retyped.
			const [ hadRows ] = useState( !! rows );

			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				( hadRows || !! rows ) &&
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: __( 'Rows', 'galerio-blocks' ) },
							el( RangeControl, {
								__next40pxDefaultSize: true,
								__nextHasNoMarginBottom: true,
								label: __( 'Rows to show', 'galerio-blocks' ),
								help: rows
									? __(
											'Counted on screen, so phones show fewer items. To load fewer, lower “Items per page”.',
											'galerio-blocks'
										)
									: __(
											'All the items on the page are shown.',
											'galerio-blocks'
										),
								value: rows || undefined,
								min: 1,
								max: MAX,
								allowReset: true,
								resetFallbackValue: 0,
								onChange: ( value ) =>
									props.setAttributes( {
										galerioRows: value || 0,
									} ),
							} )
						)
					)
			);
		};

	addFilter(
		'editor.BlockEdit',
		'galerio/query-rows',
		createHigherOrderComponent( ( BlockEdit ) => {
			const RowsEdit = withRowsPanel( BlockEdit );

			return ( props ) =>
				el(
					props.name === 'core/query' &&
						! props.attributes.namespace?.startsWith( 'galerio/' )
						? RowsEdit
						: BlockEdit,
					props
				);
		}, 'withGalerioQueryRows' )
	);
} )( window.wp );
