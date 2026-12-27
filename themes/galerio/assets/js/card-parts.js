/**
 * Shows a generic Card, Card details or Further reading part in the editor as
 * the part for the list's or item's type, as galerio_part_for_item() does on the
 * site.
 *
 * @param {Object} wp WordPress packages.
 */
( function ( wp ) {
	const { createElement } = wp.element;
	const { createHigherOrderComponent } = wp.compose;

	const withTypePart = createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			const { name, attributes, context } = props;
			const slug =
				name === 'core/template-part' && context?.postType
					? window.galerioCardParts?.[ attributes.slug ]?.[
							context.postType
						]
					: undefined;

			return createElement(
				BlockEdit,
				slug ? { ...props, attributes: { ...attributes, slug } } : props
			);
		},
		'withTypePart'
	);

	wp.hooks.addFilter(
		'editor.BlockEdit',
		'galerio/card-parts',
		withTypePart
	);
} )( window.wp );
