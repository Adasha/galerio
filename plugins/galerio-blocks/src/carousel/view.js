/**
 * Carousel block front end: initialises Embla with arrows, dots, autoplay and a
 * pause button.
 *
 * Settings and translated labels come from the wrapper's `data-galerio-carousel`
 * attribute. Without this script the slides scroll horizontally.
 *
 * Extensible through `wp.hooks` (requires the `wp-hooks` dependency):
 *
 * - `galerio.carousel.options` filters Embla's options ( options, element,
 *   settings ).
 * - `galerio.carousel.plugins` filters Embla's plugins ( plugins, element,
 *   settings ), e.g. to implement a transition added with the PHP
 *   `galerio_carousel_transitions` filter.
 * - `galerio.carousel.init` fires when a carousel is ready ( embla, element ).
 */
import { createSlider, inEditor } from '../shared/slider';

const BLOCK = 'wp-block-galerio-carousel';

/**
 * Initialise a carousel.
 *
 * @param {HTMLElement} root Block wrapper.
 */
function init( root ) {
	let settings;
	try {
		settings = JSON.parse( root.dataset.galerioCarousel || '{}' );
	} catch {
		return;
	}

	createSlider( root, {
		block: BLOCK,
		container: root.querySelector(
			`.${ BLOCK }__viewport ${
				settings.source === 'loop'
					? '.wp-block-post-template'
					: `.${ BLOCK }__track`
			}`
		),
		settings,
		hooks: 'galerio.carousel',
	} );
}

function initAll() {
	if ( inEditor() ) {
		return;
	}

	document
		.querySelectorAll( `.${ BLOCK }[data-galerio-carousel]` )
		.forEach( ( root ) => {
			if ( ! root.classList.contains( 'is-ready' ) ) {
				init( root );
			}
		} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initAll );
} else {
	initAll();
}
