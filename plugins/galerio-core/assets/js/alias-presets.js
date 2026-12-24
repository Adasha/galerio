/**
 * Settings → Galerio content types: fills the form from a preset.
 *
 * Values are in each option's `data-preset`. Fields the preset omits are
 * cleared, which restores the registered names. Nothing is saved until the form
 * is submitted.
 */
( function () {
	const select = document.getElementById( 'galerio-alias-preset' );
	const button = document.getElementById( 'galerio-alias-preset-apply' );

	if ( ! select || ! button ) {
		return;
	}

	button.addEventListener( 'click', function () {
		const option = select.options[ select.selectedIndex ];

		if ( ! option || ! option.dataset.preset ) {
			return;
		}

		const preset = JSON.parse( option.dataset.preset );

		document
			.querySelectorAll( '.galerio-aliases input[data-property]' )
			.forEach( function ( input ) {
				const { kind, key, property } = input.dataset;
				const value = preset[ kind ]?.[ key ]?.[ property ];

				input.value = typeof value === 'string' ? value : '';
			} );
	} );
} )();
