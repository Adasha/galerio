/**
 * Prevents an infinite render loop caused by Covers with a featured image in
 * Query Loops.
 *
 * Such a Cover derives its `isDark` attribute from the image's brightness. In a
 * Query Loop, all items share the same inner blocks, so dark and light images
 * set conflicting values and each change re-renders every item.
 *
 * Here these Covers keep their saved `isDark`. Updates that change nothing are
 * also dropped, because in a template part each one counts as an edit and
 * re-renders every item.
 *
 * @param {Object} wp WordPress's scripts.
 */
( function ( wp ) {
	if ( ! wp ) {
		return;
	}

	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { useSelect } = wp.data;
	const { createElement: el, useCallback } = wp.element;

	addFilter(
		'editor.BlockEdit',
		'galerio/loop-covers',
		createHigherOrderComponent(
			( BlockEdit ) => ( props ) => {
				// Whether the Cover shows the featured image of an item other than the edited
				// post, i.e. is in a Query Loop. Uses the block context, as non-active items are
				// previews outside the Query Loop's block tree.
				const itemId =
					props.name === 'core/cover' &&
					props.attributes.useFeaturedImage
						? props.context?.postId
						: undefined;
				const inLoop = useSelect(
					( select ) =>
						!! itemId &&
						itemId !== select( 'core/editor' )?.getCurrentPostId(),
					[ itemId ]
				);

				const { attributes, setAttributes } = props;
				const keepIsDark = useCallback(
					( next ) => {
						// Drop isDark and unchanged values. In a template part, even a no-op
						// update counts as an edit and re-renders every item.
						const changes = {};
						Object.keys( next || {} ).forEach( ( key ) => {
							if (
								key !== 'isDark' &&
								next[ key ] !== attributes[ key ]
							) {
								changes[ key ] = next[ key ];
							}
						} );

						if ( Object.keys( changes ).length ) {
							setAttributes( changes );
						}
					},
					[ attributes, setAttributes ]
				);

				return el(
					BlockEdit,
					inLoop
						? Object.assign( {}, props, {
								setAttributes: keepIsDark,
							} )
						: props
				);
			},
			'withGalerioLoopCovers'
		)
	);
} )( window.wp );
