/**
 * Fixes menu links changed from a page to an archive (see
 * class-archive-links.php).
 *
 * WordPress keeps the page's ID and derives the URL from it, so the link would
 * still point to the page. Removing the ID leaves a plain link.
 *
 * @param {Object} wp       WordPress's scripts.
 * @param {Object} archives Archive addresses by post type.
 */
( function ( wp, archives ) {
	const { createElement: el } = wp.element;
	const BLOCKS = [ 'core/navigation-link', 'core/navigation-submenu' ];

	const decode = ( url ) => {
		try {
			return decodeURI( url );
		} catch {
			return url;
		}
	};

	const isArchive = ( { kind, type, url } ) =>
		'post-type' === kind &&
		!! url &&
		!! archives[ type ] &&
		decode( archives[ type ] ) === decode( url );

	function ArchiveLink( { BlockEdit, ...props } ) {
		const { updateBlockAttributes } =
			wp.data.useDispatch( 'core/block-editor' );

		const setAttributes = ( next ) => {
			if ( ! isArchive( next ) ) {
				props.setAttributes( next );
				return;
			}

			// Modify the object itself, as WordPress reads the ID from it to decide whether the
			// URL is bound to a post.
			next.id = undefined;

			// props.setAttributes would omit a bound URL.
			updateBlockAttributes( props.clientId, next );
		};

		return el( BlockEdit, { ...props, setAttributes } );
	}

	wp.hooks.addFilter(
		'editor.BlockEdit',
		'galerio/archive-links',
		( BlockEdit ) => ( props ) =>
			BLOCKS.includes( props.name )
				? el( ArchiveLink, { ...props, BlockEdit } )
				: el( BlockEdit, props )
	);
} )( window.wp, window.galerioArchiveLinks || {} );
