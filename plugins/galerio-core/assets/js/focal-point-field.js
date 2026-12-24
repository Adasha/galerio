/**
 * Focal point field in image details: clicking the image sets the coordinates,
 * and a marker shows the current point.
 *
 * The media modal saves changes immediately, while the attachment edit screen
 * saves them with the form. Events are delegated to the document, as the modal
 * re-renders the field for each image.
 *
 * @param {Object} $ jQuery.
 */
( function ( $ ) {
	function place( field ) {
		const x = field.find( '.galerio-focal-point__x' ).val();
		const y = field.find( '.galerio-focal-point__y' ).val();

		field.find( '.galerio-focal-point__marker' ).css( {
			left: ( '' === x ? 50 : x ) + '%',
			top: ( '' === y ? 50 : y ) + '%',
		} );
		field
			.find( '.galerio-focal-point__reset' )
			.prop( 'hidden', '' === x && '' === y );
	}

	$( document ).on( 'click', '.galerio-focal-point__image', function ( e ) {
		const field = $( this ).closest( '.galerio-focal-point' );
		const box = this.getBoundingClientRect();
		const percent = ( value ) =>
			Math.round( Math.min( 1, Math.max( 0, value ) ) * 100 );

		field
			.find( '.galerio-focal-point__x' )
			.val( percent( ( e.clientX - box.left ) / box.width ) );
		field
			.find( '.galerio-focal-point__y' )
			.val( percent( ( e.clientY - box.top ) / box.height ) );
		place( field );
		field.find( '.galerio-focal-point__x' ).trigger( 'change' );
	} );

	$( document ).on(
		'input change',
		'.galerio-focal-point__x, .galerio-focal-point__y',
		function () {
			place( $( this ).closest( '.galerio-focal-point' ) );
		}
	);

	$( document ).on( 'click', '.galerio-focal-point__reset', function () {
		const field = $( this ).closest( '.galerio-focal-point' );

		field
			.find( '.galerio-focal-point__x, .galerio-focal-point__y' )
			.val( '' );
		place( field );
		field.find( '.galerio-focal-point__x' ).trigger( 'change' );
	} );
} )( window.jQuery );
