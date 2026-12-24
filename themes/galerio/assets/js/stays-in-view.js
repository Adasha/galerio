/**
 * "Stays in view" column style. Columns shorter than the viewport stick to the
 * top; taller ones scroll until their end is in view, then stick. The CSS sets
 * position: sticky, and this script sets the offset based on the column's
 * height.
 */
( function () {
	const columns = document.querySelectorAll(
		'.wp-block-column.is-style-stays-in-view'
	);

	if ( ! columns.length ) {
		return;
	}

	const place = ( column ) => {
		column.style.removeProperty( '--galerio-stays-in-view-top' );

		const style = window.getComputedStyle( column );

		// Not sticky, e.g. on phones, where columns are stacked.
		if ( 'sticky' !== style.position ) {
			return;
		}

		const gap = parseFloat( style.top ) || 0;
		const top = Math.min(
			gap,
			window.innerHeight - column.offsetHeight - gap
		);

		column.style.setProperty( '--galerio-stays-in-view-top', top + 'px' );
	};

	const placeAll = () => columns.forEach( place );

	placeAll();
	window.addEventListener( 'resize', placeAll );

	if ( 'ResizeObserver' in window ) {
		const observer = new window.ResizeObserver( placeAll );
		columns.forEach( ( column ) => observer.observe( column ) );
	}
} )();
