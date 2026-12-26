/**
 * Keeps a list's settings when its design is changed to a card pattern.
 *
 * WordPress replaces the whole Query Loop with the pattern's and keeps only the
 * content type. Here, the pattern's Query Loop is given the replaced one's
 * attributes and inner blocks, except the contents of the Post Template: the
 * card.
 *
 * Applies to patterns whose Query Loop has `"galerioCards":true` in its
 * metadata. The mark is removed from the inserted block.
 *
 * The block is changed before it is inserted, by wrapping the editor's actions.
 * Changing it afterwards can add an undo step with the pattern's own settings.
 *
 * @param {Object} wp WordPress's scripts.
 */
( function ( wp ) {
	if ( ! wp ) {
		return;
	}

	const { cloneBlock } = wp.blocks;
	const { store } = wp.blockEditor;
	const { dispatch, select } = wp.data;

	// Blocks whose inner blocks are saved elsewhere.
	const CONTROLLED = [ 'core/block', 'core/template-part' ];

	/**
	 * Whether a block is the Query Loop of a card pattern.
	 *
	 * @param {Object} block Block.
	 * @return {boolean} Whether it is.
	 */
	function isCardList( block ) {
		return (
			'core/query' === block?.name &&
			!! block.attributes.metadata?.galerioCards
		);
	}

	/**
	 * Find the first Post Template.
	 *
	 * @param {Object[]} blocks Blocks.
	 * @return {Object|undefined} Block.
	 */
	function findTemplate( blocks ) {
		for ( const block of blocks ) {
			const found =
				'core/post-template' === block.name
					? block
					: findTemplate( block.innerBlocks );
			if ( found ) {
				return found;
			}
		}
	}

	/**
	 * Copy blocks, with the contents of the first Post Template replaced.
	 *
	 * @param {Object[]}      blocks Blocks.
	 * @param {Object[]|null} card   New contents, or null to keep them.
	 * @return {Object[]} Copies.
	 */
	function copyWithCard( blocks, card ) {
		let next = card;

		const copy = ( block ) => {
			let inner = block.innerBlocks;

			if ( CONTROLLED.includes( block.name ) ) {
				inner = [];
			} else if ( 'core/post-template' === block.name && next ) {
				inner = next;
				next = null;
			} else {
				inner = inner.map( copy );
			}

			return cloneBlock( block, {}, inner );
		};

		return blocks.map( copy );
	}

	/**
	 * Give a card pattern's Query Loop the settings of the one it replaces.
	 *
	 * @param {Object}           block    Pattern's Query Loop.
	 * @param {Object|undefined} previous Replaced Query Loop.
	 * @return {Object} Query Loop with the pattern's client ID.
	 */
	function withSettings( block, previous ) {
		if ( ! previous ) {
			// Without its pattern's name, the list is an ordinary Query Loop with
			// its settings in the sidebar.
			const { metadata, ...attributes } = block.attributes;
			return { ...block, attributes };
		}

		if ( previous.innerBlocks.length ) {
			const template = findTemplate( block.innerBlocks );
			return {
				...block,
				attributes: { ...previous.attributes },
				innerBlocks: copyWithCard(
					previous.innerBlocks,
					template ? template.innerBlocks : null
				),
			};
		}

		// A new Query Loop has null for settings not chosen yet.
		const chosen = Object.entries( previous.attributes.query || {} ).filter(
			( [ , value ] ) => null !== value && undefined !== value
		);
		return {
			...block,
			attributes: {
				...previous.attributes,
				query: {
					...block.attributes.query,
					...Object.fromEntries( chosen ),
				},
			},
		};
	}

	/**
	 * Prepare blocks about to be inserted.
	 *
	 * @param {Object|Object[]} blocks   Block or blocks.
	 * @param {string|string[]} replaced Client IDs of the blocks they replace.
	 * @return {Object|Object[]} The same, with card patterns' Query Loops changed.
	 */
	function prepare( blocks, replaced = [] ) {
		if ( ! blocks ) {
			return blocks;
		}

		const list = [].concat( blocks );
		const ids = [].concat( replaced );
		let previous;
		if ( 1 === ids.length && 1 === list.length ) {
			const block = select( store ).getBlock( ids[ 0 ] );
			previous = 'core/query' === block?.name ? block : undefined;
		}

		const next = list.map( ( block ) =>
			isCardList( block ) ? withSettings( block, previous ) : block
		);

		return Array.isArray( blocks ) ? next : next[ 0 ];
	}

	const actions = dispatch( store );

	/**
	 * Prepare blocks about to replace others, so that a changed design is one undo
	 * step.
	 *
	 * @param {Object|Object[]} blocks   Block or blocks.
	 * @param {string|string[]} replaced Client IDs of the blocks they replace.
	 * @return {Object|Object[]} The same, with card patterns' Query Loops changed.
	 */
	function prepareReplacement( blocks, replaced ) {
		if ( [].concat( blocks ).some( isCardList ) ) {
			// WordPress sometimes leaves "keep the next change out of the undo
			// history" set. Any action clears it.
			actions.stopTyping();
		}

		return prepare( blocks, replaced );
	}

	const { insertBlock, insertBlocks, replaceBlock, replaceBlocks } = actions;

	actions.insertBlock = ( block, ...rest ) =>
		insertBlock( prepare( block ), ...rest );
	actions.insertBlocks = ( blocks, ...rest ) =>
		insertBlocks( prepare( blocks ), ...rest );
	actions.replaceBlock = ( id, blocks, ...rest ) =>
		replaceBlock( id, prepareReplacement( blocks, id ), ...rest );
	actions.replaceBlocks = ( ids, blocks, ...rest ) =>
		replaceBlocks( ids, prepareReplacement( blocks, ids ), ...rest );
} )( window.wp );
