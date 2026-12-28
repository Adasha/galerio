/**
 * Server-rendered preview for the editor. A failed request is repeated twice,
 * then an error with a button is shown.
 */
import { __ } from '@wordpress/i18n';
import { Button, Disabled, Placeholder, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';

/**
 * Milliseconds before each repeat. Up to as much again is added, so that
 * previews that failed together aren't requested together.
 */
const DELAYS = [ 1000, 3000 ];

/**
 * Shown by ServerSideRender in place of its error message. Repeats the request
 * after a delay, or reports the error when there is none.
 *
 * @param {Object}   props
 * @param {string}   [props.message]  Error message.
 * @param {Object}   [props.response] Response with the message in `errorMsg`, in
 *                                    older versions of WordPress.
 * @param {number}   [props.delay]    Milliseconds to wait.
 * @param {Function} props.onRepeat   Repeats the request.
 * @param {Function} props.onError    Receives the error message.
 * @return {Element} Spinner.
 */
function Failed( { message, response, delay, onRepeat, onError } ) {
	useEffect( () => {
		if ( ! delay ) {
			onError( message || response?.errorMsg || '' );
			return;
		}

		const timer = setTimeout( onRepeat, delay * ( 1 + Math.random() ) );
		return () => clearTimeout( timer );
		// The component is mounted anew for each failure.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	return <Spinner />;
}

/**
 * Preview of a dynamic block.
 *
 * @param {Object} props
 * @param {string} props.block      Block name.
 * @param {string} props.label      Block title, shown with an error.
 * @param {Object} props.attributes Attributes to render with.
 * @param {number} [props.postId]   Item the block is in.
 * @return {Element} Preview.
 */
export default function Preview( { block, label, attributes, postId } ) {
	const [ attempt, setAttempt ] = useState( 0 );
	const [ failures, setFailures ] = useState( 0 );
	const [ error, setError ] = useState( null );
	const request = JSON.stringify( [ attributes, postId ] );

	const reset = () => {
		setFailures( 0 );
		setError( null );
	};

	// A changed block is a new request.
	useEffect( reset, [ request ] );

	if ( error !== null ) {
		return (
			<Placeholder
				label={ label }
				instructions={ [
					__( 'The preview could not be loaded.', 'galerio-blocks' ),
					error,
				]
					.filter( Boolean )
					.join( ' ' ) }
			>
				<Button
					variant="secondary"
					__next40pxDefaultSize
					onClick={ ( event ) => {
						// The button is removed; keep the focus in the block.
						event.currentTarget.closest( '[data-block]' )?.focus();
						reset();
					} }
				>
					{ __( 'Try again', 'galerio-blocks' ) }
				</Button>
			</Placeholder>
		);
	}

	return (
		<Disabled>
			<ServerSideRender
				key={ attempt }
				block={ block }
				attributes={ attributes }
				urlQueryArgs={ postId ? { post_id: postId } : {} }
				ErrorResponsePlaceholder={ Failed }
				delay={ DELAYS[ failures ] }
				onRepeat={ () => {
					setFailures( failures + 1 );
					setAttempt( attempt + 1 );
				} }
				onError={ setError }
			/>
		</Disabled>
	);
}
