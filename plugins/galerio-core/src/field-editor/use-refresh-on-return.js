/**
 * Refreshes linked items that may have changed in another tab, since the editor
 * caches loaded records.
 */
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch } from '@wordpress/data';
import { useEffect } from '@wordpress/element';

/**
 * Reload lists of items when the tab becomes visible again. Current results are
 * kept until the new ones arrive.
 *
 * @param {Array[]} queries Arguments of the getEntityRecords() calls to repeat. Empty for none.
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
