/**
 * Year field, entered as "1887" or "664 BCE" and stored as an integer, negative
 * for BCE.
 */
import { __, sprintf } from '@wordpress/i18n';
import { TextControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Format a year.
 *
 * @param {number|null} year Year.
 * @return {string} Text, empty for none.
 */
export function yearText( year ) {
	if ( ! year ) {
		return '';
	}

	return year < 0
		? /* translators: %s: a year before the common era, e.g. "664". */
			sprintf( __( '%s BCE', 'galerio-core' ), -year )
		: String( year );
}

/**
 * Parse a year.
 *
 * @param {string} text Input text.
 * @return {number|null|undefined} Year, null if empty, or undefined if invalid.
 */
export function parseYear( text ) {
	const bce = yearText( -1 ).replace( '1', '' ).trim().toLowerCase();
	const [ , minus, digits, era ] =
		text
			.trim()
			.toLowerCase()
			.match( /^([-−]?)\s*(\d{1,4})\s*(\D*)$/ ) ?? [];

	if ( ! text.trim() ) {
		return null;
	}

	const suffix = era?.replace( /[.\s]/g, '' );
	const isBce = [ 'bce', 'bc', bce ].includes( suffix );

	if (
		! Number( digits ) ||
		( minus && suffix ) ||
		( ! isBce && ! [ '', 'ce', 'ad' ].includes( suffix ) )
	) {
		return undefined;
	}

	return minus || isBce ? -Number( digits ) : Number( digits );
}

/**
 * Year field.
 *
 * @param {Object} props          Props.
 * @param {Object} props.field    Field definition.
 * @param {*}      props.value    Year.
 * @param {Object} props.onChange Called with the new year.
 * @return {Element} The field.
 */
export default function YearField( { field, value, onChange } ) {
	const [ text, setText ] = useState( yearText( value ) );
	const [ isWrong, setIsWrong ] = useState( false );
	const before = useRef( value );
	const isTyping = useRef( false );

	// Apply external changes, such as Undo.
	useEffect( () => {
		if ( ! isTyping.current && ! isWrong ) {
			setText( yearText( value ) );
		}
	}, [ value, isWrong ] );

	return (
		<TextControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ field.label }
			className={ isWrong ? 'galerio-field-year is-wrong' : undefined }
			aria-invalid={ isWrong || undefined }
			help={
				isWrong
					? __(
							'This isn’t a year, so it won’t be saved. Enter one such as 1887 or 664 BCE.',
							'galerio-core'
						)
					: field.description
			}
			value={ text }
			onFocus={ () => {
				isTyping.current = true;

				if ( ! isWrong ) {
					before.current = value;
				}
			} }
			onChange={ ( next ) => {
				const year = parseYear( next );

				setText( next );
				// Incomplete or invalid input keeps the previous year.
				onChange( undefined === year ? before.current : year );

				if ( undefined !== year ) {
					setIsWrong( false );
				}
			} }
			onBlur={ () => {
				const year = parseYear( text );

				isTyping.current = false;
				setIsWrong( undefined === year );

				if ( undefined !== year ) {
					setText( yearText( year ) );
				}
			} }
		/>
	);
}
