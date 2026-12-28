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
 * Show the whole of a shortened caption on hover, keyboard focus or tap. Escape
 * and moving to another image close it.
 *
 * @param {HTMLElement} root  Block wrapper.
 * @param {Object|null} embla Embla, or null with a single image.
 */
function initCaptions( root, embla ) {
	const captions = Array.from(
		root.querySelectorAll( `.${ BLOCK }__caption-text` )
	);
	let opened = null;

	function close() {
		if ( opened ) {
			opened.classList.remove( 'is-open' );
			opened.scrollTop = 0;
			opened = null;
		}
	}

	function open( caption ) {
		if ( caption !== opened && caption.tabIndex === 0 ) {
			close();
			caption.classList.add( 'is-open' );
			opened = caption;
		}
	}

	// Shortened captions can be focused.
	function measure() {
		captions.forEach( ( caption ) => {
			if ( caption === opened ) {
				return;
			}
			if ( caption.scrollHeight > caption.clientHeight + 1 ) {
				caption.tabIndex = 0;
			} else {
				caption.removeAttribute( 'tabindex' );
			}
		} );
	}

	captions.forEach( ( caption ) => {
		let touched = false;

		caption.addEventListener( 'pointerenter', ( event ) => {
			if ( event.pointerType === 'mouse' ) {
				open( caption );
			}
		} );
		caption.addEventListener( 'pointerleave', ( event ) => {
			if (
				event.pointerType === 'mouse' &&
				! caption.matches( ':focus-visible, :has(:focus-visible)' )
			) {
				close();
			}
		} );
		caption.addEventListener( 'pointerdown', ( event ) => {
			touched = event.pointerType !== 'mouse';
		} );
		caption.addEventListener( 'click', ( event ) => {
			if ( ! touched || event.target.closest( 'a' ) ) {
				return;
			}
			if ( caption === opened ) {
				close();
				caption.blur();
			} else {
				open( caption );
				// Pauses autoplay, and closes the caption on a tap elsewhere.
				caption.focus( { preventScroll: true } );
			}
		} );
		caption.addEventListener( 'focusin', ( event ) => {
			if ( event.target.matches( ':focus-visible' ) ) {
				open( caption );
			}
		} );
		caption.addEventListener( 'focusout', ( event ) => {
			if ( ! caption.contains( event.relatedTarget ) ) {
				close();
			}
		} );
	} );

	root.ownerDocument.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' ) {
			close();
		}
	} );
	embla?.on( 'select', close );

	new window.ResizeObserver( () => {
		close();
		measure();
	} ).observe( root );
	root.ownerDocument.fonts?.ready.then( measure );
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

	initCaptions( root, embla );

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
