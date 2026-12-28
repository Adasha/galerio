/**
 * Gallery block front end: a lightbox with captions, zoom, thumbnails,
 * navigation buttons, arrow keys and swipes. One dialog is shared by all galleries on the page.
 *
 * Without this script, images link to the full-size file.
 */
import { format, initBlocks, reducedMotion } from '../shared/page';
import { markThumbnail } from '../shared/thumbnails';

const BLOCK = 'wp-block-galerio-gallery';

// Session storage key, set while the visitor has hidden the thumbnails.
const HIDDEN_KEY = 'galerio-lightbox-thumbnails-hidden';

// Zooming in shows the whole file, up to this many times the fitted size.
const MAX_ZOOM = 3;

// Images that would grow by less have no zoom.
const MIN_ZOOM = 1.2;

// Scroll directions of the arrow keys in a zoomed image.
const PAN_KEYS = {
	ArrowLeft: [ -1, 0 ],
	ArrowRight: [ 1, 0 ],
	ArrowUp: [ 0, -1 ],
	ArrowDown: [ 0, 1 ],
};

// Images downloaded ahead, by link. Kept so that they aren't cancelled.
const preloaded = new Map();

let dialog = null;

/**
 * Create an icon button for the dialog.
 *
 * @param {string} className Modifier class.
 * @param {string} label     Accessible name.
 * @param {string} path      SVG path.
 * @return {HTMLButtonElement} Button.
 */
function button( className, label, path ) {
	const element = document.createElement( 'button' );
	element.type = 'button';
	element.className = `galerio-lightbox__${ className }`;
	element.setAttribute( 'aria-label', label );
	element.innerHTML = `<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path d="${ path }" fill="currentColor"/></svg>`;
	return element;
}

/**
 * The page's lightbox dialog, created on first use.
 *
 * @param {Object} labels Translated labels.
 * @return {Object} Dialog and its elements.
 */
function lightbox( labels ) {
	if ( dialog ) {
		return dialog;
	}

	const element = document.createElement( 'dialog' );
	element.className = 'galerio-lightbox';
	element.setAttribute( 'aria-label', labels.dialog );

	const figure = document.createElement( 'figure' );
	figure.className = 'galerio-lightbox__figure';
	const image = document.createElement( 'img' );
	const caption = document.createElement( 'figcaption' );
	caption.className = 'galerio-lightbox__caption';
	figure.append( image, caption );

	const count = document.createElement( 'p' );
	count.className = 'galerio-lightbox__count';
	count.setAttribute( 'aria-live', 'polite' );

	const close = button(
		'close',
		labels.close,
		'M13 11.8l6.1-6.3-1-1-6.1 6.2-6.1-6.2-1 1 6.1 6.3-6.5 6.7 1 1 6.5-6.6 6.5 6.6 1-1z'
	);
	const prev = button(
		'prev',
		labels.prev,
		'M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z'
	);
	const next = button(
		'next',
		labels.next,
		'M10 6 8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z'
	);

	const zoom = button(
		'zoom',
		labels.zoom,
		'M10.5 4a6.5 6.5 0 1 0 4 11.6l4.7 4.7 1.1-1.1-4.7-4.7A6.5 6.5 0 0 0 10.5 4zm0 1.5a5 5 0 1 1 0 10 5 5 0 0 1 0-10zM8 9.75v1.5h5v-1.5z'
	);
	zoom.firstElementChild.insertAdjacentHTML(
		'beforeend',
		'<path class="galerio-lightbox__plus" d="M9.75 8h1.5v5h-1.5z" fill="currentColor"/>'
	);

	const thumbs = document.createElement( 'div' );
	thumbs.className = 'galerio-lightbox__thumbs';
	thumbs.id = 'galerio-lightbox-thumbs';
	thumbs.setAttribute( 'role', 'group' );
	thumbs.setAttribute( 'aria-label', labels.choose );

	const toggle = button(
		'toggle',
		labels.thumbs,
		'M6 8.6 12 14.6 18 8.6 19.1 9.7 12 16.8 4.9 9.7z'
	);
	toggle.setAttribute( 'aria-controls', thumbs.id );

	element.append( figure, count, prev, next, zoom, close, toggle, thumbs );
	document.body.append( element );

	dialog = {
		element,
		figure,
		image,
		caption,
		count,
		prev,
		next,
		zoom,
		close,
		thumbs,
		toggle,
		links: [],
		index: 0,
		labels,
	};

	close.addEventListener( 'click', () => element.close() );
	prev.addEventListener( 'click', () => show( dialog.index - 1 ) );
	next.addEventListener( 'click', () => show( dialog.index + 1 ) );
	zoom.addEventListener( 'click', () => setZoom( ! isZoomed() ) );
	toggle.addEventListener( 'click', () => {
		rememberHidden( ! thumbs.hidden );
		showThumbnails( thumbs.hidden );
		fit();
	} );
	initPanning( figure );
	window.addEventListener( 'resize', () => element.open && fit() );

	// Close when the backdrop is clicked.
	element.addEventListener( 'click', ( event ) => {
		if ( event.target === element ) {
			element.close();
		}
	} );

	element.addEventListener( 'keydown', ( event ) => {
		if ( isZoomed() ) {
			const [ x, y ] = PAN_KEYS[ event.key ] || [];
			if ( x !== undefined ) {
				event.preventDefault();
				figure.scrollBy( x * 80, y * 80 );
			}
			return;
		}
		if ( event.key === 'ArrowLeft' ) {
			show( dialog.index - 1 );
		} else if ( event.key === 'ArrowRight' ) {
			show( dialog.index + 1 );
		}
	} );

	let startX = null;
	element.addEventListener(
		'touchstart',
		( event ) => {
			// Not while zoomed or pinching, or in the row of thumbnails.
			startX =
				isZoomed() ||
				thumbs.contains( event.target ) ||
				event.touches.length > 1 ||
				window.visualViewport?.scale > 1.01
					? null
					: event.changedTouches[ 0 ].clientX;
		},
		{ passive: true }
	);
	element.addEventListener(
		'touchend',
		( event ) => {
			if ( startX === null ) {
				return;
			}
			const distance = event.changedTouches[ 0 ].clientX - startX;
			if ( Math.abs( distance ) > 50 ) {
				show( dialog.index + ( distance < 0 ? 1 : -1 ) );
			}
			startX = null;
		},
		{ passive: true }
	);

	// Return focus to the image that opened the lightbox.
	element.addEventListener( 'close', () => {
		document.documentElement.classList.remove( 'has-galerio-lightbox' );
		setZoom( false );

		const link = dialog.links[ dialog.index ];
		// Slides out of view can't be focused until slides.js moves to them.
		link?.dispatchEvent(
			new CustomEvent( 'galerio-lightbox-close', { bubbles: true } )
		);
		link?.focus();
	} );

	return dialog;
}

/**
 * Sizes of a gallery image that the browser can choose from, including the full
 * file. The thumbnail's sizes are used if they have the shape of the file. GIFs
 * may only be animated in the full file.
 *
 * @param {HTMLAnchorElement} link Link to the full-size file.
 * @return {Object} `srcset`, `width` and `height`.
 */
function source( link ) {
	const thumbnail = link.querySelector( 'img' );
	const width = Number( link.dataset.width ) || 0;
	const height = Number( link.dataset.height ) || 0;
	const shape =
		thumbnail?.getAttribute( 'width' ) /
		thumbnail?.getAttribute( 'height' );
	const whole = Math.abs( ( shape * height ) / width - 1 ) < 0.02;

	return {
		srcset:
			whole && thumbnail.srcset && ! /\.gif$/i.test( link.pathname )
				? `${ thumbnail.srcset }, ${ link.href } ${ width }w`
				: '',
		thumbnail: whole ? thumbnail.currentSrc : '',
		width,
		height,
	};
}

/**
 * Width at which an image fits the dialog, which may still be closed.
 *
 * @param {Object} file        From source().
 * @param {number} file.width  Width of the file.
 * @param {number} file.height Height of the file.
 * @return {number} CSS pixels.
 */
function fittedWidth( { width, height } ) {
	const style = window.getComputedStyle( dialog.element );
	const rem = parseFloat(
		window.getComputedStyle( document.documentElement ).fontSize
	);
	const widest =
		window.innerWidth -
		parseFloat( style.paddingLeft ) -
		parseFloat( style.paddingRight );
	const tallest =
		window.innerHeight -
		parseFloat( style.getPropertyValue( '--reserved' ) ) * rem;

	return Math.round(
		Math.min( width, widest, ( tallest * width ) / height )
	);
}

/**
 * Create an image that downloads the size needed at a given width.
 *
 * @param {HTMLAnchorElement} link Link to the full-size file.
 * @return {HTMLImageElement} Image.
 */
function createImage( link ) {
	const file = source( link );
	const image = document.createElement( 'img' );
	if ( file.width && file.srcset ) {
		image.sizes = `${ fittedWidth( file ) }px`;
		image.srcset = file.srcset;
	}
	image.src = link.href;
	return image;
}

function isZoomed() {
	return dialog.element.classList.contains( 'is-zoomed' );
}

/**
 * Update the image's size, and whether it can be zoomed, for the window's size.
 */
function fit() {
	const file = source( dialog.links[ dialog.index ] );
	if ( ! file.width ) {
		dialog.zoom.hidden = true;
		return;
	}

	const fitted = fittedWidth( file );
	const zoomed = Math.min( file.width, fitted * MAX_ZOOM );
	const canZoom = zoomed >= fitted * MIN_ZOOM;

	if ( isZoomed() && ! canZoom ) {
		setZoom( false );
	}
	// A hidden button would lose focus, and the arrow keys with it.
	if ( ! canZoom && dialog.zoom.matches( ':focus' ) ) {
		dialog.close.focus();
	}
	dialog.zoom.hidden = ! canZoom;
	dialog.element.classList.toggle( 'can-zoom', canZoom );
	dialog.image.style.width = `${ isZoomed() ? zoomed : fitted }px`;
	if ( dialog.image.srcset ) {
		dialog.image.sizes = dialog.image.style.width;
	}
}

/**
 * Zoom in or out.
 *
 * @param {boolean}    zoomed Whether to zoom in.
 * @param {MouseEvent} event  Click on the image, whose position stays under the
 *                            pointer. Without one, the centre is shown.
 */
function setZoom( zoomed, event ) {
	const { element, figure, image, zoom } = dialog;
	const box = image.getBoundingClientRect();
	const x = event ? ( event.clientX - box.left ) / box.width : 0.5;
	const y = event ? ( event.clientY - box.top ) / box.height : 0.5;

	element.classList.toggle( 'is-zoomed', zoomed );
	zoom.setAttribute( 'aria-pressed', String( zoomed ) );
	fit();

	if ( zoomed ) {
		// The other buttons are hidden.
		zoom.focus();
		figure.scrollTo(
			image.offsetLeft +
				x * image.offsetWidth -
				( event ? event.clientX : figure.clientWidth / 2 ),
			image.offsetTop +
				y * image.offsetHeight -
				( event ? event.clientY : figure.clientHeight / 2 )
		);
	}
}

/**
 * Zoom by clicking the image, and move a zoomed image by dragging it. Touch
 * screens scroll it.
 *
 * @param {HTMLElement} figure The image's scroll container when zoomed.
 */
function initPanning( figure ) {
	let last = null;
	let moved = false;

	figure.addEventListener( 'pointerdown', ( event ) => {
		moved = false;
		if ( isZoomed() && event.pointerType === 'mouse' && ! event.button ) {
			last = event;
			figure.setPointerCapture( event.pointerId );
		}
	} );
	figure.addEventListener( 'pointermove', ( event ) => {
		if ( ! last ) {
			return;
		}
		const x = last.clientX - event.clientX;
		const y = last.clientY - event.clientY;
		if ( moved || Math.hypot( x, y ) > 4 ) {
			moved = true;
			figure.scrollBy( x, y );
			last = event;
		}
	} );
	[ 'pointerup', 'pointercancel' ].forEach( ( type ) =>
		figure.addEventListener( type, () => {
			last = null;
		} )
	);
	figure.addEventListener( 'dragstart', ( event ) => event.preventDefault() );
	figure.addEventListener( 'click', ( event ) => {
		if ( moved ) {
			return;
		}
		if ( isZoomed() ) {
			setZoom( false );
		} else if ( event.target === dialog.image && ! dialog.zoom.hidden ) {
			setZoom( true, event );
		}
	} );
}

/**
 * Remember for this visit whether the visitor has hidden the thumbnails.
 *
 * @param {boolean} hidden Whether they are hidden.
 */
function rememberHidden( hidden ) {
	try {
		if ( hidden ) {
			window.sessionStorage.setItem( HIDDEN_KEY, '1' );
		} else {
			window.sessionStorage.removeItem( HIDDEN_KEY );
		}
	} catch {
		// Storage may be blocked. The thumbnails then return on the next page.
	}
}

function isHidden() {
	try {
		return window.sessionStorage.getItem( HIDDEN_KEY ) === '1';
	} catch {
		return false;
	}
}

/**
 * Show or hide the row of thumbnails.
 *
 * @param {boolean} visible Whether to show it.
 */
function showThumbnails( visible ) {
	const { element, index, thumbs, toggle } = dialog;

	element.classList.toggle( 'has-thumbs', visible );
	thumbs.hidden = ! visible;
	toggle.setAttribute( 'aria-expanded', String( visible ) );
	if ( visible ) {
		markThumbnail( thumbs, index, true );
	}
}

/**
 * Fill the row of thumbnails with the current gallery's images.
 *
 * @param {boolean} wanted Whether the gallery has thumbnails in the lightbox.
 */
function buildThumbnails( wanted ) {
	const { labels, links, thumbs, toggle } = dialog;
	const available = wanted && links.length > 1;

	toggle.hidden = ! available;
	showThumbnails( available && ! isHidden() );
	thumbs.replaceChildren(
		...( available ? links : [] ).map( ( link, index ) => {
			const original = link.querySelector( 'img' );
			const thumb = document.createElement( 'button' );
			thumb.type = 'button';
			thumb.className = 'galerio-lightbox__thumb';
			thumb.setAttribute(
				'aria-label',
				format( labels.goTo, index + 1 )
			);
			thumb.addEventListener( 'click', () => show( index ) );

			if ( original ) {
				const image = document.createElement( 'img' );
				image.alt = '';
				image.loading = 'lazy';
				image.width = original.getAttribute( 'width' );
				image.height = original.getAttribute( 'height' );
				image.sizes = '6rem';
				image.srcset = original.srcset;
				image.src = original.src;
				thumb.append( image );
			}
			return thumb;
		} )
	);
}

/**
 * Download the next and previous images, once the current one is shown.
 */
function preloadNeighbours() {
	const { links, index } = dialog;
	if ( window.navigator.connection?.saveData ) {
		return;
	}
	[ 1, -1 ].forEach( ( step ) => {
		const link = links[ ( index + step + links.length ) % links.length ];
		if ( ! preloaded.has( link ) && link !== links[ index ] ) {
			preloaded.set( link, createImage( link ) );
		}
	} );
}

/**
 * Show an image of the current gallery, wrapping at the ends.
 *
 * @param {number} index Image index.
 */
function show( index ) {
	const { links } = dialog;
	const total = links.length;
	dialog.index = ( ( index % total ) + total ) % total;

	const link = links[ dialog.index ];
	const thumbnail = link.querySelector( 'img' );
	const figcaption = link
		.closest( `.${ BLOCK }__figure` )
		?.querySelector( `.${ BLOCK }__caption` );
	// Slides have an inner element.
	const caption =
		figcaption?.querySelector( `.${ BLOCK }__caption-text` ) || figcaption;

	// A new element, as the previous image would stay until the next one loads.
	// Until then the thumbnail is shown.
	const image = createImage( link );
	const { thumbnail: preview, width, height } = source( link );
	image.className = 'galerio-lightbox__image';
	image.alt = thumbnail ? thumbnail.alt : '';
	if ( width ) {
		image.width = width;
		image.height = height;
	}
	if ( ! image.complete && preview ) {
		image.style.backgroundImage = `url("${ preview }")`;
	}
	image.addEventListener(
		'load',
		() => {
			image.style.backgroundImage = '';
			if ( image === dialog.image && dialog.element.open ) {
				preloadNeighbours();
			}
		},
		{ once: true }
	);
	dialog.image.replaceWith( image );
	dialog.image = image;
	setZoom( false );
	dialog.caption.innerHTML = caption ? caption.innerHTML : '';
	dialog.caption.hidden = ! caption;
	dialog.count.textContent =
		total > 1 ? format( dialog.labels.count, dialog.index + 1, total ) : '';
	dialog.prev.hidden = total < 2;
	dialog.next.hidden = total < 2;
	markThumbnail( dialog.thumbs, dialog.index, reducedMotion() );
}

function init( gallery ) {
	let labels;
	try {
		labels = JSON.parse( gallery.dataset.galerioLightbox );
	} catch {
		return;
	}

	const links = Array.from( gallery.querySelectorAll( `.${ BLOCK }__link` ) );

	links.forEach( ( link, index ) => {
		link.addEventListener( 'click', ( event ) => {
			if (
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.button !== 0
			) {
				return;
			}
			event.preventDefault();

			const box = lightbox( labels );
			if ( box.links !== links ) {
				box.links = links;
				buildThumbnails( labels.strip );
			}
			show( index );
			document.documentElement.classList.add( 'has-galerio-lightbox' );
			box.element.showModal();
			markThumbnail( box.thumbs, box.index, true );
		} );
	} );
}

initBlocks( `.${ BLOCK }[data-galerio-lightbox]`, init );
