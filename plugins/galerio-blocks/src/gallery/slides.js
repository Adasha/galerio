/**
 * Slideshow and filmstrip layouts of the Gallery block. Only loaded with them.
 *
 * Settings and translated labels come from the wrapper's `data-galerio-slides`
 * attribute. Without this script the images scroll horizontally.
 *
 * Extensible through `wp.hooks`, like the Carousel: `galerio.gallery.options`,
 * `galerio.gallery.plugins` and `galerio.gallery.init`.
 */
import { createSlider, inEditor } from '../shared/slider';

const BLOCK = 'wp-block-galerio-gallery';

/**
 * Load the images next to the ones in view, once the gallery is near the window.
 * Browsers may otherwise load them only as they slide in.
 *
 * @param {HTMLElement} root  Block wrapper.
 * @param {Object}      embla Embla.
 */
function preloadNeighbours( root, embla ) {
	const slides = embla.slideNodes();

	function load() {
		const groups = embla.internalEngine().slideRegistry;
		const selected = embla.selectedScrollSnap();

		[ -1, 0, 1 ].forEach( ( step ) => {
			const group = ( selected + step + groups.length ) % groups.length;
			groups[ group ].forEach( ( index ) => {
				const image = slides[ index ].querySelector( 'img' );
				if ( image ) {
					image.loading = 'eager';
				}
			} );
		} );
	}

	const observer = new window.IntersectionObserver(
		( [ entry ] ) => {
			if ( entry.isIntersecting ) {
				observer.disconnect();
				load();
				embla.on( 'select', load );
			}
		},
		{ rootMargin: '50%' }
	);
	observer.observe( root );
}

/**
 * Connect the thumbnails to the slides.
 *
 * @param {HTMLElement} root    Block wrapper.
 * @param {Object}      embla   Embla.
 * @param {boolean}     instant Whether to scroll the thumbnails without animation.
 */
function initThumbnails( root, embla, instant ) {
	const strip = root.querySelector( `.${ BLOCK }__thumbs` );
	if ( ! strip ) {
		return;
	}

	const thumbs = Array.from( strip.children );

	function update() {
		const selected = embla.selectedScrollSnap();

		thumbs.forEach( ( thumb, index ) => {
			if ( index === selected ) {
				thumb.setAttribute( 'aria-current', 'true' );
			} else {
				thumb.removeAttribute( 'aria-current' );
			}
		} );

		// Not scrollIntoView(), which can scroll the page.
		const { offsetLeft, offsetWidth } = thumbs[ selected ];
		strip.scrollTo( {
			left: offsetLeft - ( strip.clientWidth - offsetWidth ) / 2,
			behavior: instant ? 'auto' : 'smooth',
		} );
	}

	thumbs.forEach( ( thumb, index ) =>
		thumb.addEventListener( 'click', () => embla.scrollTo( index ) )
	);
	embla.on( 'select', update );
	update();
}

/**
 * Initialise a slideshow or filmstrip.
 *
 * @param {HTMLElement} root Block wrapper.
 */
function init( root ) {
	let settings;
	try {
		settings = JSON.parse( root.dataset.galerioSlides );
	} catch {
		return;
	}

	const reducedMotion = window.matchMedia(
		'(prefers-reduced-motion: reduce)'
	).matches;
	const options = {};

	if ( reducedMotion ) {
		options.duration = 0;
	}
	if ( settings.layout === 'filmstrip' ) {
		options.dragFree = true;
		options.slidesToScroll = 'auto';
		// Images cut off at the edge can still be opened.
		options.inViewThreshold = 0.05;
	}

	const embla = createSlider( root, {
		block: BLOCK,
		container: root.querySelector( `.${ BLOCK }__items` ),
		settings,
		hooks: 'galerio.gallery',
		options,
	} );

	if ( ! embla ) {
		return;
	}

	initThumbnails( root, embla, reducedMotion );
	preloadNeighbours( root, embla );

	// Move to the image last seen in the lightbox, which is about to get focus.
	root.addEventListener( 'galerio-lightbox-close', ( event ) => {
		const slides = embla.slideNodes();
		const index = slides.findIndex( ( slide ) =>
			slide.contains( event.target )
		);
		const { slideRegistry } = embla.internalEngine();

		embla.scrollTo(
			slideRegistry.findIndex( ( group ) => group.includes( index ) ),
			true
		);
		slides[ index ].inert = false;
	} );
}

function initAll() {
	if ( inEditor() ) {
		return;
	}

	document
		.querySelectorAll( `.${ BLOCK }[data-galerio-slides]:not(.is-ready)` )
		.forEach( init );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initAll );
} else {
	initAll();
}
