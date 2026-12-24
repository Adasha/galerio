/**
 * Hides Query Loop items beyond the configured number of rows (Rows panel).
 *
 * Rows are counted from the rendered layout, so the limit follows responsive
 * column counts. All items are shown without JavaScript. In the editor, the
 * whole canvas is observed for changes.
 */
( function () {
	/**
	 * Apply the row limit to a Query Loop's list.
	 *
	 * @param {HTMLElement} list Post Template list.
	 * @param {number}      rows Number of rows.
	 */
	function fit( list, rows ) {
		const items = Array.from( list.children );

		items.forEach( ( item ) => ( item.hidden = false ) );

		const top = ( item ) => Math.round( item.getBoundingClientRect().top );

		// Top offset of each row, in order. Skips items without layout, such as the editor's
		// hidden copy of the edited item.
		const shown = items.filter( ( item ) => item.getClientRects().length );
		const tops = Array.from( new Set( shown.map( top ) ) ).sort(
			( a, b ) => a - b
		);

		if ( tops.length <= rows ) {
			return;
		}

		const next = tops[ rows ];

		shown.forEach( ( item ) => {
			item.hidden = top( item ) >= next;
		} );
	}

	/**
	 * Refit limited Query Loops when the editor canvas changes, and reset those
	 * no longer limited.
	 */
	function initEditor() {
		let fitted = new Set();
		let frame = 0;

		const fitAll = () => {
			const lists = new Set();

			document
				.querySelectorAll( '.wp-block-query.has-galerio-rows' )
				.forEach( ( block ) => {
					const list = block.querySelector(
						'.wp-block-post-template'
					);
					const rows = parseInt( block.dataset.galerioRows, 10 );

					if ( list && rows ) {
						fit( list, rows );
						lists.add( list );
					}
				} );

			fitted.forEach( ( list ) => {
				if ( ! lists.has( list ) ) {
					Array.from( list.children ).forEach(
						( item ) => ( item.hidden = false )
					);
				}
			} );
			fitted = lists;
		};

		const refit = () => {
			window.cancelAnimationFrame( frame );
			frame = window.requestAnimationFrame( fitAll );
		};

		// Observes block changes, the rows setting and styles added to the head. Excludes
		// `hidden`, which this script sets.
		new window.MutationObserver( refit ).observe(
			document.documentElement,
			{
				childList: true,
				subtree: true,
				characterData: true,
				attributes: true,
				attributeFilter: [ 'class', 'style', 'data-galerio-rows' ],
			}
		);
		window.addEventListener( 'resize', refit );
		document.addEventListener( 'load', refit, true );

		fitAll();
	}

	function init() {
		// Set by Query_Rows::canvas_assets(), as the canvas's classes are added too late.
		if ( window.galerioQueryRowsEditor ) {
			initEditor();
			return;
		}

		document
			.querySelectorAll( '.wp-block-query.has-galerio-rows' )
			.forEach( ( block ) => {
				const list = block.querySelector( '.wp-block-post-template' );
				const rows = parseInt( block.dataset.galerioRows, 10 );

				if ( ! list || ! rows ) {
					return;
				}

				let frame = 0;
				let width = 0;
				const refit = () => {
					window.cancelAnimationFrame( frame );
					frame = window.requestAnimationFrame( () =>
						fit( list, rows )
					);
				};

				if ( window.ResizeObserver ) {
					// Only react to width changes, since this script changes the height.
					new window.ResizeObserver( () => {
						if ( block.clientWidth !== width ) {
							width = block.clientWidth;
							refit();
						}
					} ).observe( block );
				} else {
					window.addEventListener( 'resize', refit );
				}

				// Late-loading images change row heights.
				list.addEventListener( 'load', refit, true );

				fit( list, rows );
			} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
