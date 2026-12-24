/**
 * Editor integration for held changes and for returned or flagged items: shows a
 * notice, provides the item's taxonomies and relabels deletion as discarding.
 *
 * Settings come from `window.galerioReviewEditor` (Editor class).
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
	 * Add the change type to its item's taxonomies.
	 *
	 * @param {Object} taxonomies Taxonomies from the REST API.
	 * @return {Object} Modified taxonomies.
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
	 * Make the editor treat a change as its item.
	 */
	function actAsItem() {
		// The taxonomies are not registered for changes on the server, as that would alter
		// archives, so add them to the response here.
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

		// WordPress replaces %s with the title.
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
	 * Notice shown above the content.
	 *
	 * @param {string} status Saved status of the change.
	 * @return {Object} Notice status and text.
	 */
	function message( status ) {
		if ( 'pending' === status ) {
			return {
				kind: 'info',
				text: sprintf(
					/* translators: %s: an item's title. */
					__(
						'Changes to “%s” are waiting for review. The published version stays until they’re approved. To change more, edit here and resubmit.',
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
					'You’re editing a copy of “%s”. Submit your changes when ready. The published version stays until they’re approved.',
					'galerio-review'
				),
				data.title
			),
		};
	}

	/**
	 * Save edits and open the preview in a new tab. The tab is opened first to
	 * avoid popup blocking.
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
	 * Keeps the notice in sync with the change.
	 *
	 * @return {null} Renders nothing.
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

			// New items only show the reviewer's note.
			if ( ! data.isChange && 'draft' !== status ) {
				removeNotice( 'galerio-review-change' );
				return;
			}

			// The note no longer applies after resubmission.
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
	 * @return {null} Renders nothing.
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
