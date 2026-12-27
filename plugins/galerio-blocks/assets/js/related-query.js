/**
 * Adds the "Related items" panel to the Query Loop, which shows the items in a
 * relationship field of the current item, in saved, random or the query's order.
 *
 * Available in single templates and in content of types with relationships. The
 * relationships come from `window.galerioRelatedQuery` (Related_Query class).
 *
 * @param {Object} wp   WordPress's scripts.
 * @param {Object} data Settings from the server.
 */
( function ( wp, data ) {
	if ( ! wp || ! data || ! data.relations.length ) {
		return;
	}

	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { InspectorControls } = wp.blockEditor;
	const { PanelBody, SelectControl } = wp.components;
	const { useSelect } = wp.data;
	const { createElement: el, Fragment } = wp.element;
	const { __ } = wp.i18n;

	const ORDERS = [
		{
			label: __( 'As arranged on the item', 'galerio-blocks' ),
			value: 'saved',
		},
		{ label: __( 'Random', 'galerio-blocks' ), value: 'random' },
		{
			label: __( 'Use the Query Loop’s order', 'galerio-blocks' ),
			value: 'query',
		},
	];

	/**
	 * Relationships available in the current context: those of the edited item's
	 * or single template's type, those of the type a template part is named
	 * after (such as further-reading-work), all of them in a generic custom
	 * template, or none.
	 *
	 * @return {Object[]} Relationships.
	 */
	function useRelations() {
		const { postType, slug } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			const post = editor && editor.getCurrentPost();
			return {
				postType: editor && editor.getCurrentPostType(),
				slug: ( post && post.slug ) || '',
			};
		}, [] );

		let type = postType;
		if ( 'wp_template' === postType ) {
			const single = slug.match( /^single-(.+)$/ );
			if ( single ) {
				type = single[ 1 ];
			} else if ( slug.startsWith( 'wp-custom-template-' ) ) {
				return data.relations;
			}
		} else if ( 'wp_template_part' === postType ) {
			type = 'galerio_' + slug.split( '-' ).pop();
		}

		return data.relations.filter(
			( relation ) => relation.postType === type
		);
	}

	// Shared with other blocks, such as the Carousel.
	data.useRelations = useRelations;

	addFilter(
		'editor.BlockEdit',
		'galerio/related-query',
		createHigherOrderComponent(
			( BlockEdit ) => ( props ) =>
				props.name === 'core/query'
					? el( WithPanel, { BlockEdit, props } )
					: el( BlockEdit, props ),
			'withGalerioRelatedQuery'
		)
	);

	/**
	 * Query Loop with the panel, if relationships are available.
	 *
	 * @param {Object}                        root           Component props.
	 * @param {import("react").ComponentType} root.BlockEdit Query Loop's edit component.
	 * @param {Object}                        root.props     Its props.
	 * @return {Element} Element.
	 */
	function WithPanel( { BlockEdit, props } ) {
		const relations = useRelations();
		const current = props.attributes.query || {};
		const chosen = current.galerioRelated || '';

		if ( ! relations.length && ! chosen ) {
			return el( BlockEdit, props );
		}

		const options = relations.slice();
		if (
			chosen &&
			! options.some( ( relation ) => relation.key === chosen )
		) {
			const known = data.relations.find(
				( relation ) => relation.key === chosen
			);
			options.push( known || { key: chosen, label: chosen } );
		}

		// In generic templates, include the content type in the labels.
		const types = new Set(
			options.map( ( relation ) => relation.postType )
		);
		const label = ( relation ) =>
			types.size > 1 && relation.typeLabel
				? relation.typeLabel + ': ' + relation.label
				: relation.label;

		const update = ( changes ) => {
			const query = Object.assign( {}, current, changes );
			Object.keys( changes ).forEach( ( key ) => {
				if ( undefined === changes[ key ] ) {
					delete query[ key ];
				}
			} );
			props.setAttributes( { query } );
		};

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
						title: __( 'Related items', 'galerio-blocks' ),
						initialOpen: false,
					},
					el( SelectControl, {
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
						label: __( 'Show', 'galerio-blocks' ),
						value: chosen,
						options: [
							{
								label: __(
									'Not related (normal query)',
									'galerio-blocks'
								),
								value: '',
							},
						].concat(
							options.map( ( relation ) => ( {
								label: label( relation ),
								value: relation.key,
							} ) )
						),
						help: chosen
							? __(
									'The editor previews recent items; the site shows related ones. With none, the Query Loop is hidden unless its No results block has content.',
									'galerio-blocks'
								)
							: __(
									'Show the items this item is linked to, such as a creator’s works.',
									'galerio-blocks'
								),
						onChange: ( value ) => {
							const relation = data.relations.find(
								( item ) => item.key === value
							);
							update(
								relation
									? {
											galerioRelated: value,
											postType: relation.target,
											inherit: false,
										}
									: {
											galerioRelated: undefined,
											galerioRelatedOrder: undefined,
										}
							);
						},
					} ),
					chosen &&
						el( SelectControl, {
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
							label: __( 'Order', 'galerio-blocks' ),
							value: current.galerioRelatedOrder || 'saved',
							options: ORDERS,
							onChange: ( value ) =>
								update( {
									galerioRelatedOrder:
										'saved' === value ? undefined : value,
								} ),
						} )
				)
			)
		);
	}
} )( window.wp, window.galerioRelatedQuery );
