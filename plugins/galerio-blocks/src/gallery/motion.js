/**
 * Opening and closing of the lightbox: the image grows from its place on the page
 * and returns to it, as in WordPress's own lightbox.
 */
const TIMING = { duration: 400, easing: 'ease', fill: 'both' };

/**
 * Position of a CSS `object-position` axis.
 *
 * @param {string} value Computed value, e.g. "50%".
 * @return {number} Fraction. The centre for other units.
 */
function fraction( value ) {
	return /^[\d.]+%$/.test( value || '' ) ? parseFloat( value ) / 100 : 0.5;
}

/**
 * Styles that put the lightbox's image exactly over another image, cropped in the
 * same way.
 *
 * @param {HTMLImageElement|DOMRect|null} target Image, or the box of a whole one.
 * @param {HTMLImageElement}              image  The lightbox's image.
 * @return {Object|null} Keyframe. Null if the target isn't in view.
 */
export function place( target, image ) {
	if ( ! target ) {
		return null;
	}

	const isBox = target instanceof window.DOMRect;
	const box = isBox ? target : target.getBoundingClientRect();
	const own = image.getBoundingClientRect();
	const visible =
		box.width > 0 &&
		box.right > 0 &&
		box.bottom > 0 &&
		box.left < window.innerWidth &&
		box.top < window.innerHeight;

	if ( ! visible || ! own.width || ! own.height ) {
		return null;
	}

	const style = isBox ? {} : window.getComputedStyle( target );
	const ratios = [ box.width / own.width, box.height / own.height ];
	const scale =
		style.objectFit === 'contain'
			? Math.min( ...ratios )
			: Math.max( ...ratios );
	const [ x, y ] = ( style.objectPosition || '' )
		.split( ' ' )
		.map( fraction );

	// Space around the picture in its box, or what is cropped if negative.
	const spaceX = box.width - own.width * scale;
	const spaceY = box.height - own.height * scale;
	const left = spaceX * ( x ?? 0.5 );
	const top = spaceY * ( y ?? 0.5 );
	const crop = [ top, spaceX - left, spaceY - top, left ].map(
		( space ) => `${ Math.max( 0, -space ) / scale }px`
	);
	const radius = ( parseFloat( style.borderTopLeftRadius ) || 0 ) / scale;

	return {
		transformOrigin: '0 0',
		transform: `translate(${ box.left + left - own.left }px, ${
			box.top + top - own.top
		}px) scale(${ scale })`,
		clipPath: `inset(${ crop.join( ' ' ) } round ${ radius }px)`,
	};
}

/**
 * Move the lightbox's image between two places.
 *
 * @param {HTMLImageElement}      image    The lightbox's image.
 * @param {HTMLImageElement|null} original Image on the page, hidden meanwhile.
 * @param {Array}                 places   From place(). Null for the image's own.
 * @return {Object} Controls of the animations.
 */
export function morph( image, original, places ) {
	const own = {
		transformOrigin: '0 0',
		transform: 'none',
		clipPath: 'inset(0px round 0px)',
	};
	const animations = [];

	if ( original ) {
		original.style.visibility = 'hidden';
		animations.push(
			image.animate(
				places.map( ( position ) => position || own ),
				TIMING
			)
		);
	}

	const motion = {
		finished: Promise.resolve(),

		/**
		 * Include other animations.
		 *
		 * @param {Animation[]} others Animations.
		 */
		add( others ) {
			animations.push( ...others );
			motion.finished = Promise.allSettled(
				animations.map( ( { finished } ) => finished )
			).then( restore );
		},

		/**
		 * Play backwards from the current moment, if still running.
		 *
		 * @param {HTMLImageElement} current Image being shown.
		 * @return {boolean} False if finished, or showing another image.
		 */
		reverse( current ) {
			const running =
				current === image &&
				animations.some( ( { playState } ) => playState === 'running' );
			if ( running ) {
				animations.forEach( ( animation ) => animation.reverse() );
			}
			return running;
		},

		stop() {
			animations.forEach( ( animation ) => animation.cancel() );
			restore();
		},
	};

	function restore() {
		if ( original ) {
			original.style.visibility = '';
		}
	}

	return motion;
}

/**
 * Fade the dialog's background and controls.
 *
 * @param {HTMLDialogElement} element Dialog.
 * @param {HTMLImageElement}  image   The lightbox's image.
 * @param {boolean}           appear  Whether to fade in, or out.
 * @param {boolean}           whole   Whether the image fades too.
 * @return {Animation[]} Animations.
 */
export function fade( element, image, appear, whole ) {
	const options = { ...TIMING, direction: appear ? 'normal' : 'reverse' };
	const figure = image.parentElement;
	const parts = [ ...element.children, ...figure.children ].filter(
		( part ) => part !== figure && ( whole || part !== image )
	);

	return [
		element.animate(
			{
				backgroundColor: [
					'transparent',
					window.getComputedStyle( element ).backgroundColor,
				],
			},
			options
		),
		...parts.map( ( part ) =>
			part.animate(
				{ opacity: [ 0, window.getComputedStyle( part ).opacity ] },
				options
			)
		),
	];
}
