/**
 * Helpers for the blocks' front-end scripts.
 */

/**
 * Insert numbers into a translated label, e.g. "Go to slide %d".
 *
 * @param {string}    label   Label with `%d` or `%1$d`, `%2$d` placeholders.
 * @param {...number} numbers Numbers, in order.
 * @return {string} Label.
 */
export function format( label, ...numbers ) {
	let next = 0;
	return label.replace( /%(?:(\d)\$)?d/g, ( match, position ) =>
		String( numbers[ position ? position - 1 : next++ ] )
	);
}

/**
 * Whether the visitor prefers less motion.
 *
 * @return {boolean} True if so.
 */
export function reducedMotion() {
	return window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
}

/**
 * Whether the page is the block editor, where previews stay static so that
 * blocks can be selected.
 *
 * @return {boolean} True in the editor.
 */
function inEditor() {
	const { classList } = document.body;
	return (
		classList.contains( 'block-editor-iframe__body' ) ||
		classList.contains( 'block-editor-page' )
	);
}

/**
 * Initialise a block's elements once the page has loaded, except in the editor.
 *
 * @param {string}   selector Selector of the elements.
 * @param {Function} init     Called with each element.
 */
export function initBlocks( selector, init ) {
	function initAll() {
		if ( ! inEditor() ) {
			document.querySelectorAll( selector ).forEach( init );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initAll );
	} else {
		initAll();
	}
}
