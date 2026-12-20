/**
 * Menu links changed to one of the archives (see class-archive-links.php).
 *
 * When a menu link to a page is changed to an archive, WordPress keeps the
 * page's ID and ties the address to it, so the link would still go to the
 * page. This removes the ID, leaving a plain link.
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

			// Set on the object itself: WordPress reads the ID back from it
			// to choose between tying the address to a post and untying it.
			next.id = undefined;

			// Not props.setAttributes, which leaves out a tied address.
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
