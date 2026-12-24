/**
 * Section links, fixed at the top of the pane.
 */
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Element ID of a section.
 *
 * @param {string} name Group name.
 * @return {string} ID.
 */
export function sectionId( name ) {
	return `galerio-section-${ name }`;
}

/**
 * Current section: the last one whose top has reached the links, or the last
 * section when scrolled to the end.
 *
 * @param {Object[]} groups   Groups.
 * @param {Element}  nav      Links element.
 * @param {Element}  scroller Scroll container.
 * @return {string} Group name.
 */
function sectionInView( groups, nav, scroller ) {
	const { scrollTop, clientHeight, scrollHeight } = scroller;

	if ( scrollTop > 0 && scrollTop + clientHeight >= scrollHeight - 1 ) {
		return groups[ groups.length - 1 ].name;
	}

	const edge = nav.getBoundingClientRect().bottom + 24;
	const reached = groups.filter(
		( { name } ) =>
			document.getElementById( sectionId( name ) ).getBoundingClientRect()
				.top <= edge
	);

	return ( reached.pop() ?? groups[ 0 ] ).name;
}

/**
 * Section links.
 *
 * @param {Object}   props        Props.
 * @param {Object[]} props.groups Groups.
 * @param {Function} props.onOpen Called with the name of the group to open.
 * @return {Element} The links.
 */
export default function SectionNav( { groups, onOpen } ) {
	const nav = useRef();
	// Short sections near the end cannot reach the top, so keep the selected one marked until the
	// user scrolls.
	const chosen = useRef( false );
	const [ current, setCurrent ] = useState( groups[ 0 ].name );

	useEffect( () => {
		const onScroll = ( { target } ) => {
			if (
				! chosen.current &&
				target instanceof window.Element &&
				target.contains( nav.current )
			) {
				setCurrent( sectionInView( groups, nav.current, target ) );
			}
		};
		const release = () => {
			chosen.current = false;
		};
		const gestures = [ 'wheel', 'touchmove', 'pointerdown', 'keydown' ];

		// WordPress moves the meta box after loading, so the scroll container is not known yet.
		document.addEventListener( 'scroll', onScroll, true );
		gestures.forEach( ( type ) =>
			document.addEventListener( type, release, {
				capture: true,
				passive: true,
			} )
		);

		return () => {
			document.removeEventListener( 'scroll', onScroll, true );
			gestures.forEach( ( type ) =>
				document.removeEventListener( type, release, true )
			);
		};
	}, [ groups ] );

	// Keep the current link in view when the links overflow horizontally.
	useEffect( () => {
		const link = nav.current.querySelector( '[aria-current]' );

		nav.current.scrollLeft =
			link.offsetLeft -
			( nav.current.clientWidth - link.offsetWidth ) / 2;
	}, [ current ] );

	const goTo = ( name ) => {
		chosen.current = true;
		setCurrent( name );
		onOpen( name );

		// After the section has opened.
		window.requestAnimationFrame( () => {
			const section = document.getElementById( sectionId( name ) );
			const still = window.matchMedia(
				'(prefers-reduced-motion: reduce)'
			).matches;

			section
				.querySelector( '.components-panel__body-toggle' )
				.focus( { preventScroll: true } );
			section.scrollIntoView( {
				behavior: still ? 'auto' : 'smooth',
				block: 'start',
			} );
		} );
	};

	return (
		<nav
			ref={ nav }
			className="galerio-field-editor__nav"
			aria-label={ __( 'Sections', 'galerio-core' ) }
		>
			{ groups.map( ( { name, label } ) => (
				<Button
					key={ name }
					size="compact"
					aria-current={ name === current ? 'true' : undefined }
					onClick={ () => goTo( name ) }
				>
					{ label }
				</Button>
			) ) }
		</nav>
	);
}
