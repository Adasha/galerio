/**
 * Note below a work's date in words that shows how the work will be sorted.
 */
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

/**
 * Date note. The server parses the text, so the result matches the sorting.
 *
 * @param {Object}      props       Props.
 * @param {string}      props.words Date in words.
 * @param {number|null} props.year  Work's year, which takes precedence.
 * @return {Element} Note, or empty.
 */
export default function DateNote( { words, year } ) {
	const [ read, setRead ] = useState( null );
	const text = ( words ?? '' ).trim();

	useEffect( () => {
		if ( ! text || year ) {
			return;
		}

		const controller = new window.AbortController();
		const timer = setTimeout( () => {
			apiFetch( {
				path: addQueryArgs( '/galerio/v1/date-period', {
					words: text,
				} ),
				signal: controller.signal,
			} )
				.then( ( { period } ) => setRead( { text, period } ) )
				// Show no note if the request fails.
				.catch( () => {} );
		}, 400 );

		return () => {
			clearTimeout( timer );
			controller.abort();
		};
	}, [ text, year ] );

	let note = '';

	if ( text && year ) {
		note = __( 'Sorted by its Year.', 'galerio-core' );
	} else if ( text && read?.text === text ) {
		note = read.period
			? sprintf(
					/* translators: %s: a year or range of years, e.g. "1601–1700". */
					__( 'Sorted as %s.', 'galerio-core' ),
					read.period
				)
			: __(
					'Galerio can’t tell when this is, so it’s listed last when sorting by year. Add a Year to place it.',
					'galerio-core'
				);
	}

	return (
		<p className="galerio-field-date-note" role="status">
			{ note }
		</p>
	);
}
