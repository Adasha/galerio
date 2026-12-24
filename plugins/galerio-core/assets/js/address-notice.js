/**
 * Editor warning about a page hidden by an archive (see
 * class-address-notice.php). Updates with the title and slug.
 *
 * @param {Object} wp   WordPress's scripts.
 * @param {Object} data Archives and front page, from the server.
 */
( function ( wp, data ) {
	if ( ! wp || ! data ) {
		return;
	}

	const { dispatch, select, subscribe } = wp.data;
	const { __, sprintf } = wp.i18n;

	const NOTICE = 'galerio-address-notice';
	// Debounce, so that typing "Workshops" does not trigger a warning for "Works".
	const DELAY = 800;

	const normalize = ( url ) => {
		let address = url;
		try {
			address = decodeURI( url );
		} catch {
			// Malformed URI: keep the encoded form.
		}
		return address.replace( /\/+$/, '' ).toLowerCase();
	};

	const hiddenBy = () => {
		const editor = select( 'core/editor' );
		const id = editor.getCurrentPostId();

		if ( ! id || id === data.frontPage ) {
			return null;
		}

		// The permalink only reflects a new parent after saving.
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

		// Unchanged, so a dismissed notice stays dismissed.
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

	// Subscribe to all stores, as the title and slug are not stored in core/editor.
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
