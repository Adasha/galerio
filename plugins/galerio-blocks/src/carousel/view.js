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
import EmblaCarousel from 'embla-carousel';
import Fade from 'embla-carousel-fade';

const BLOCK = 'wp-block-galerio-carousel';

/**
 * Apply a `wp.hooks` filter, if hooks are loaded.
 *
 * @param {string}     name  Filter name.
 * @param {unknown}    value Value to filter.
 * @param {...unknown} args  Extra arguments.
 * @return {unknown} Filtered value.
 */
function applyFilters( name, value, ...args ) {
	const hooks = window.wp?.hooks;
	return hooks ? hooks.applyFilters( name, value, ...args ) : value;
}

/**
 * Insert numbers into a translated label, e.g. "Go to slide %d".
 *
 * @param {string}    label   Label with `%d` or `%1$d`, `%2$d` placeholders.
 * @param {...number} numbers Numbers, in order.
 * @return {string} Label.
 */
function format( label, ...numbers ) {
	let next = 0;
	return label.replace( /%(?:(\d)\$)?d/g, ( match, position ) =>
		String( numbers[ position ? position - 1 : next++ ] )
	);
}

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

	const viewport = root.querySelector( `.${ BLOCK }__viewport` );
	const container =
		settings.source === 'loop'
			? viewport?.querySelector( '.wp-block-post-template' )
			: viewport?.querySelector( `.${ BLOCK }__track` );

	if ( ! container || container.children.length < 2 ) {
		root.classList.add( 'is-single' );
		return;
	}

	const labels = settings.labels || {};
	const slides = Array.from( container.children );
	const reducedMotion = window.matchMedia(
		'(prefers-reduced-motion: reduce)'
	).matches;

	container.classList.add( `${ BLOCK }__track` );
	slides.forEach( ( slide, index ) => {
		slide.classList.add( `${ BLOCK }__slide` );
		slide.setAttribute( 'role', 'group' );
		slide.setAttribute( 'aria-roledescription', labels.role || 'slide' );
		if ( labels.slide ) {
			slide.setAttribute(
				'aria-label',
				format( labels.slide, index + 1, slides.length )
			);
		}
	} );

	const plugins = settings.transition === 'fade' ? [ Fade() ] : [];
	const options = {
		container,
		// A slide is in view when at least half of it is visible.
		inViewThreshold: 0.5,
		loop: !! settings.loop,
		duration: settings.duration || 25,
		align: 'start',
		slidesToScroll: 1,
	};

	const embla = EmblaCarousel(
		viewport,
		applyFilters( 'galerio.carousel.options', options, root, settings ),
		applyFilters( 'galerio.carousel.plugins', plugins, root, settings )
	);

	const prevButtons = root.querySelectorAll( `.${ BLOCK }__prev` );
	const nextButtons = root.querySelectorAll( `.${ BLOCK }__next` );
	const dotsBox = root.querySelector( `.${ BLOCK }__dots` );
	const pauseButton = root.querySelector( `.${ BLOCK }__pause` );
	let dots = [];

	prevButtons.forEach( ( button ) =>
		button.addEventListener( 'click', () => embla.scrollPrev() )
	);
	nextButtons.forEach( ( button ) =>
		button.addEventListener( 'click', () => embla.scrollNext() )
	);

	// One dot per scroll snap.
	function buildDots() {
		if ( ! dotsBox ) {
			return;
		}
		dotsBox.replaceChildren();
		dots = embla.scrollSnapList().map( ( snap, index ) => {
			const dot = document.createElement( 'button' );
			dot.type = 'button';
			dot.className = `${ BLOCK }__dot`;
			if ( labels.goTo ) {
				dot.setAttribute(
					'aria-label',
					format( labels.goTo, index + 1 )
				);
			}
			dot.addEventListener( 'click', () => embla.scrollTo( index ) );
			dotsBox.appendChild( dot );
			return dot;
		} );
	}

	// Without anything to move to, e.g. when every slide is in view, hide the controls.
	function checkSingle() {
		root.classList.toggle( 'is-single', embla.scrollSnapList().length < 2 );
	}

	// Sync the dots and arrows with the selected snap.
	function update() {
		const selected = embla.selectedScrollSnap();
		const { activeElement } = root.ownerDocument;

		dots.forEach( ( dot, index ) => {
			if ( index === selected ) {
				dot.setAttribute( 'aria-current', 'true' );
			} else {
				dot.removeAttribute( 'aria-current' );
			}
		} );
		prevButtons.forEach( ( button ) => {
			button.disabled = ! embla.canScrollPrev();
		} );
		nextButtons.forEach( ( button ) => {
			button.disabled = ! embla.canScrollNext();
		} );

		// A disabled arrow loses focus: move it to the other one.
		if (
			activeElement?.disabled &&
			activeElement.matches( `.${ BLOCK }__prev, .${ BLOCK }__next` )
		) {
			activeElement.parentElement
				.querySelector( 'button:not(:disabled)' )
				?.focus();
		}
	}

	// Make slides out of view inert. With fade, all slides overlap, so only the selected one is
	// active.
	function hideOutOfView() {
		const inView = new Set(
			settings.transition === 'fade'
				? [ embla.selectedScrollSnap() ]
				: embla.slidesInView()
		);

		// Keyboard focus on an arrow in a slide's caption moves to the same arrow in the new slide.
		const { activeElement } = root.ownerDocument;
		const arrow =
			activeElement?.matches( ':focus-visible' ) &&
			[ 'prev', 'next' ].find( ( name ) =>
				activeElement.classList.contains( `${ BLOCK }__${ name }` )
			);
		const from = slides.findIndex( ( slide ) =>
			slide.contains( activeElement )
		);

		slides.forEach( ( slide, index ) => {
			slide.inert = ! inView.has( index );
		} );

		if ( arrow && from !== -1 && inView.size && ! inView.has( from ) ) {
			slides[ embla.selectedScrollSnap() ]
				?.querySelector( `.${ BLOCK }__${ arrow }` )
				?.focus( { preventScroll: true } );
		}
	}

	// Autoplay pauses while the pointer is over a link or control (or anywhere on the carousel, if
	// configured), while focus is inside, and while the tab is hidden. The pause button stops it
	// permanently. It starts paused with prefers-reduced-motion.
	let timer = null;
	let hovering = false;
	let focused = false;
	let paused = reducedMotion;

	function playing() {
		return (
			settings.autoplay &&
			! paused &&
			! hovering &&
			! focused &&
			! document.hidden
		);
	}

	function schedule() {
		window.clearTimeout( timer );
		container.setAttribute( 'aria-live', playing() ? 'off' : 'polite' );
		if ( playing() ) {
			timer = window.setTimeout( () => {
				if ( embla.canScrollNext() ) {
					embla.scrollNext();
				} else {
					embla.scrollTo( 0 );
				}
			}, settings.interval || 6000 );
		}
	}

	function showPaused() {
		if ( ! pauseButton ) {
			return;
		}
		pauseButton.classList.toggle( 'is-paused', paused );
		pauseButton.setAttribute(
			'aria-label',
			paused ? labels.play : labels.pause
		);
	}

	if ( settings.autoplay ) {
		// Exclude linked images, which can cover the whole slide.
		const interactive = `:is(a, button, input, select, textarea):not(.${ BLOCK }__image-link, .wp-block-post-featured-image a)`;
		root.addEventListener( 'pointerover', ( event ) => {
			let over = false;
			if ( settings.hoverPause === 'anywhere' ) {
				over = true;
			} else if ( settings.hoverPause !== 'never' ) {
				over = !! event.target.closest( interactive );
			}
			if ( over !== hovering ) {
				hovering = over;
				schedule();
			}
		} );
		root.addEventListener( 'pointerleave', () => {
			hovering = false;
			schedule();
		} );
		root.addEventListener( 'focusin', () => {
			focused = true;
			schedule();
		} );
		root.addEventListener( 'focusout', ( event ) => {
			if ( ! root.contains( event.relatedTarget ) ) {
				focused = false;
				schedule();
			}
		} );
		document.addEventListener( 'visibilitychange', schedule );
		pauseButton?.addEventListener( 'click', () => {
			paused = ! paused;
			showPaused();
			schedule();
		} );
		showPaused();
	}

	root.addEventListener( 'keydown', ( event ) => {
		if ( event.target.closest( 'input, textarea, select' ) ) {
			return;
		}
		if ( event.key === 'ArrowLeft' ) {
			embla.scrollPrev();
		} else if ( event.key === 'ArrowRight' ) {
			embla.scrollNext();
		}
	} );

	embla.on( 'select', () => {
		update();
		schedule();
		if ( settings.transition === 'fade' ) {
			hideOutOfView();
		}
	} );
	embla.on( 'slidesInView', hideOutOfView );
	embla.on( 'reInit', () => {
		buildDots();
		checkSingle();
		update();
		hideOutOfView();
	} );

	buildDots();
	checkSingle();
	update();
	hideOutOfView();
	schedule();
	root.classList.add( 'is-ready' );

	window.wp?.hooks?.doAction( 'galerio.carousel.init', embla, root );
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
