/**
 * Mark the current button in a row of thumbnails and scroll it into the middle.
 *
 * @param {HTMLElement} strip   The row, whose children are the buttons.
 * @param {number}      current Index of the current image.
 * @param {boolean}     instant Whether to scroll without animation.
 */
export function markThumbnail( strip, current, instant ) {
	Array.from( strip.children ).forEach( ( thumb, index ) => {
		if ( index === current ) {
			thumb.setAttribute( 'aria-current', 'true' );
		} else {
			thumb.removeAttribute( 'aria-current' );
		}
	} );

	const thumb = strip.children[ current ];
	if ( thumb ) {
		// Not scrollIntoView(), which can scroll the page.
		strip.scrollTo( {
			left:
				thumb.offsetLeft -
				( strip.clientWidth - thumb.offsetWidth ) / 2,
			behavior: instant ? 'instant' : 'smooth',
		} );
	}
}
