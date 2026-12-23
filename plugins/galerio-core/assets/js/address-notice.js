/**
 * The editor's warning about a page hidden by an archive (see
 * class-address-notice.php). It follows the title and slug as they change.
 *
 * @param {Object} wp   WordPress's scripts.
 * @param {Object} data Archives and the home page, from the server.
 */
( function ( wp, data ) {
	if ( ! wp || ! data ) {
		return;
	}

	const { dispatch, select, subscribe } = wp.data;
	const { __, sprintf } = wp.i18n;

	const NOTICE = 'galerio-address-notice';
	// Long enough that typing "Workshops" doesn't warn about "Works".
	const DELAY = 800;

	const normalize = ( url ) => {
		let address = url;
		try {
			address = decodeURI( url );
		} catch {
			// Kept as it is.
		}
		return address.replace( /\/+$/, '' ).toLowerCase();
	};

	const hiddenBy = () => {
		const editor = select( 'core/editor' );
		const id = editor.getCurrentPostId();

		if ( ! id || id === data.frontPage ) {
			return null;
		}

		// The address only follows a new parent once it is saved.
		const parent = editor.getEditedPostAttribute( 'parent' ) || 0;
		if ( parent !== ( editor.getCurrentPostAttribute( 'parent' ) || 0 ) ) {
			return null;
		}

		const url = editor.getPermalink();
		if ( ! url ) {
			return null;
		}

		const address = normalize( url );
		return (
			data.archives.find(
				( archive ) => normalize( archive.url ) === address
			) || null
		);
	};

	let shown = null;
	const update = () => {
		const archive = hiddenBy();

		// Unchanged, so a notice that was closed stays closed.
		if ( archive === shown ) {
			return;
		}
		shown = archive;

		if ( ! archive ) {
			dispatch( 'core/notices' ).removeNotice( NOTICE );
			return;
		}

		dispatch( 'core/notices' ).createWarningNotice(
			sprintf(
				/* translators: 1: Name of a list, e.g. Collections. 2: Web address. */
				__(
					'Visitors can’t see this page: the %1$s list has the same address, %2$s. Change the slug.',
					'galerio-core'
				),
				archive.name,
				archive.url
			),
			{ id: NOTICE }
		);
	};

	// Every store: the title and slug are kept in another one than core/editor.
	let last;
	let timer;
	subscribe( () => {
		const editor = select( 'core/editor' );
		const now = [
			editor.getCurrentPostId(),
			editor.getPermalink(),
			editor.getEditedPostAttribute( 'parent' ),
			editor.getCurrentPostAttribute( 'parent' ),
		].join( '|' );

		if ( now === last ) {
			return;
		}
		last = now;
		clearTimeout( timer );
		timer = setTimeout( update, DELAY );
	} );
} )( window.wp, window.galerioAddressNotice );
