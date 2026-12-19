/**
 * Linked items can be published in another tab while this editor is open. The
 * editor keeps what it has loaded, so it has to be told to ask again.
 */
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch } from '@wordpress/data';
import { useEffect } from '@wordpress/element';

/**
 * Loads lists of items again when the person comes back to this tab. What's
 * showing stays until the new list arrives.
 *
 * @param {Array[]} queries Arguments of each getEntityRecords() call to repeat.
 *                          None: nothing is loaded.
 */
export default function useRefreshOnReturn( queries ) {
	const { invalidateResolution } = useDispatch( coreStore );
	const key = JSON.stringify( queries );

	useEffect( () => {
		const repeated = JSON.parse( key );
		if ( ! repeated.length ) {
			return;
		}

		const refresh = () => {
			if ( 'visible' === document.visibilityState ) {
				repeated.forEach( ( args ) =>
					invalidateResolution( 'getEntityRecords', args )
				);
			}
		};

		document.addEventListener( 'visibilitychange', refresh );
		return () =>
			document.removeEventListener( 'visibilitychange', refresh );
	}, [ key, invalidateResolution ] );
}
