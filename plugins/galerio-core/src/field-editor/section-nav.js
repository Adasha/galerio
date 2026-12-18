/**
 * Links to the pane's sections, fixed at its top while the fields scroll.
 */
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * The ID of a section's element.
 *
 * @param {string} name Group name.
 * @return {string} ID.
 */
export function sectionId( name ) {
	return `galerio-section-${ name }`;
}

/**
 * The section being read: the last one whose top has reached the links, or the
 * last of all once there's nothing left to scroll.
 *
 * @param {Object[]} groups   Groups.
 * @param {Element}  nav      The links.
 * @param {Element}  scroller What scrolls.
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
 * The links.
 *
 * @param {Object}   props        Props.
 * @param {Object[]} props.groups Groups.
 * @param {Function} props.onOpen Called with the name of a group to open.
 * @return {Element} The links.
 */
export default function SectionNav( { groups, onOpen } ) {
	const nav = useRef();
	// A short section near the end can't reach the top, so the one chosen stays
	// marked until the person scrolls for themselves.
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

		// WordPress moves the meta box after loading, so what scrolls isn't known yet.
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

	// In a narrow pane the links scroll sideways, so keep the current one in view.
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

		// Once the section has opened.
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
