/**
 * The editor, on a held change, or an item that was sent back or flagged: says what's being edited, offers the item's
 * taxonomies, and words deleting the change as discarding it.
 *
 * Settings come from `window.galerioReviewEditor`, added by the Editor class.
 *
 * @param {Object} wp   WordPress's scripts.
 * @param {Object} data Settings from the server.
 */
( function ( wp, data ) {
	if ( ! wp || ! data ) {
		return;
	}

	const { addFilter } = wp.hooks;
	const { registerPlugin } = wp.plugins;
	const { dispatch, select: read, useDispatch, useSelect } = wp.data;
	const { useEffect } = wp.element;
	const { __, sprintf } = wp.i18n;

	/**
	 * Count a change among the types of its item's taxonomies.
	 *
	 * @param {Object} taxonomies The REST API's list.
	 * @return {Object} The same list.
	 */
	function withChange( taxonomies ) {
		Object.values( taxonomies || {} ).forEach( ( taxonomy ) => {
			if (
				taxonomy?.types?.includes( data.itemType ) &&
				! taxonomy.types.includes( data.type )
			) {
				taxonomy.types.push( data.type );
			}
		} );

		return taxonomies;
	}

	if ( data.isChange ) {
		actAsItem();
	}

	/**
	 * Make the editor treat a change as the item it's for.
	 */
	function actAsItem() {
		// The taxonomies aren't registered for changes on the server, where that
		// would alter archives, so the editor is told of them here.
		wp.apiFetch.use( async ( options, next ) => {
			const result = await next( options );
			const isList = /^\/?wp\/v2\/taxonomies(\?|$)/.test(
				options.path || ''
			);

			if ( ! isList || ( options.method && 'GET' !== options.method ) ) {
				return result;
			}

			if ( result instanceof window.Response ) {
				return new window.Response(
					JSON.stringify( withChange( await result.json() ) ),
					{ status: result.status, headers: result.headers }
				);
			}

			return withChange( result );
		} );

		// WordPress puts the title in place of %s.
		const discard =
			/* translators: %s: an item's title. */
			__(
				'Discard the changes to “%s”? What’s published stays as it is.',
				'galerio-review'
			);
		const wording = {
			'Move to trash': __( 'Discard changes', 'galerio-review' ),
			'Delete permanently': __( 'Discard changes', 'galerio-review' ),
			'Are you sure you want to move "%s" to the trash?': discard,
			'Are you sure you want to permanently delete "%s"?': discard,
		};

		addFilter(
			'i18n.gettext_default',
			'galerio-review/wording',
			( translation, text ) =>
				Object.prototype.hasOwnProperty.call( wording, text )
					? wording[ text ]
					: translation
		);
	}

	/**
	 * What to tell the person above the content.
	 *
	 * @param {string} status The change's status, as saved.
	 * @return {Object} The notice's kind and text.
	 */
	function message( status ) {
		if ( 'pending' === status ) {
			return {
				kind: 'info',
				text: sprintf(
					/* translators: %s: an item's title. */
					__(
						'The changes to “%s” are waiting for review. What’s published stays as it is until they’re approved. To change anything else, edit it here and submit again.',
						'galerio-review'
					),
					data.title
				),
			};
		}

		if ( data.sentBack ) {
			const { name, note } = data.sentBack;
			const heading = name
				? sprintf(
						/* translators: %s: a person's name. */
						__( '%s sent this back to you.', 'galerio-review' ),
						name
					)
				: __( 'This was sent back to you.', 'galerio-review' );

			return {
				kind: 'warning',
				text: note ? `${ heading } “${ note }”` : heading,
			};
		}

		return {
			kind: 'info',
			text: sprintf(
				/* translators: %s: an item's title. */
				__(
					'You’re editing a copy of “%s”. Submit your changes when they’re ready: what’s published stays as it is until someone approves them.',
					'galerio-review'
				),
				data.title
			),
		};
	}

	/**
	 * Save what's been edited, and show the change on the item's page in a new
	 * tab. The tab is opened first, as browsers block one opened later.
	 */
	async function preview() {
		const tab = window.open( '', '_blank' );
		const editor = read( 'core/editor' );

		if ( editor.isEditedPostDirty() ) {
			await dispatch( 'core/editor' ).savePost();

			if ( editor.didPostSaveRequestFail() ) {
				tab?.close();
				return;
			}
		}

		if ( tab ) {
			tab.location = data.preview;
		}
	}

	/**
	 * Keeps the notice in step with the change.
	 *
	 * @return {null} Nothing of its own.
	 */
	function ChangeNotice() {
		const status = useSelect(
			( select ) =>
				select( 'core/editor' ).getCurrentPostAttribute( 'status' ),
			[]
		);
		const { createNotice, removeNotice } = useDispatch( 'core/notices' );

		useEffect( () => {
			if ( ! status || 'trash' === status ) {
				return;
			}

			// A new item has only its note to show.
			if ( ! data.isChange && 'draft' !== status ) {
				removeNotice( 'galerio-review-change' );
				return;
			}

			// A note is dealt with once the change has been submitted again.
			if ( 'pending' === status ) {
				data.sentBack = null;
			}

			const { kind, text } = message( status );

			createNotice( kind, text, {
				id: 'galerio-review-change',
				isDismissible: false,
				actions: [
					data.review &&
						'pending' === status && {
							label: __(
								'Review these changes',
								'galerio-review'
							),
							url: data.review,
						},
					data.preview && {
						label: __( 'Preview changes', 'galerio-review' ),
						onClick: preview,
					},
					data.url && {
						label: __( 'View what’s published', 'galerio-review' ),
						url: data.url,
					},
				].filter( Boolean ),
			} );
		}, [ status, createNotice, removeNotice ] );

		return null;
	}

	/**
	 * Shows the item's flag.
	 *
	 * @return {null} Nothing of its own.
	 */
	function FlagNotice() {
		const { createWarningNotice } = useDispatch( 'core/notices' );

		useEffect( () => {
			const { name, note, url } = data.flag;
			const heading = name
				? sprintf(
						/* translators: %s: a person's name. */
						__(
							'%s flagged this as needing a look.',
							'galerio-review'
						),
						name
					)
				: __( 'This is flagged as needing a look.', 'galerio-review' );

			createWarningNotice( note ? `${ heading } “${ note }”` : heading, {
				id: 'galerio-review-flag',
				isDismissible: false,
				actions: url
					? [ { label: __( 'See the flag', 'galerio-review' ), url } ]
					: [],
			} );
		}, [ createWarningNotice ] );

		return null;
	}

	if ( data.isChange || data.sentBack ) {
		registerPlugin( 'galerio-review-change', { render: ChangeNotice } );
	}

	if ( data.flag ) {
		registerPlugin( 'galerio-review-flag', { render: FlagNotice } );
	}
} )( window.wp, window.galerioReviewEditor );
