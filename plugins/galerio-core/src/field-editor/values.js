/**
 * Helpers for field values: emptiness, display conditions and section summaries.
 */
import { __, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

import { yearText } from './year-field';

/**
 * Whether a field has a value.
 *
 * @param {*} value Value.
 * @return {boolean} False for an empty link, true for 0.
 */
export function hasValue( value ) {
	if ( Array.isArray( value ) ) {
		return value.some( hasValue );
	}

	if ( value && 'object' === typeof value ) {
		return !! ( value.url || value.label );
	}

	return 0 === value || !! value;
}

/**
 * Whether a field's display conditions are met.
 *
 * @param {Object} field  Field definition.
 * @param {Object} values Item's values by field name.
 * @return {boolean} True if met, or if there are no conditions.
 */
function isWanted( field, values ) {
	return Object.entries( field.showIf ).every( ( [ name, wanted ] ) =>
		true === wanted
			? hasValue( values[ name ] )
			: wanted.includes( values[ name ] )
	);
}

/**
 * Fields of a unit to show. Conditional fields are also shown while any of them
 * has a current or saved value, so that data is never hidden and clearing a
 * field does not remove it mid-edit.
 *
 * @param {Object[]} unit     Fields of the unit.
 * @param {Object}   values   Item's values by field name.
 * @param {Object}   saved    Last saved values.
 * @param {boolean}  revealed Whether the optional fields were revealed.
 * @return {Object[]} Fields to show.
 */
export function shownFields( unit, values, saved, revealed ) {
	const isFilled = ( { name } ) =>
		hasValue( values[ name ] ) || hasValue( saved?.[ name ] );
	const waits = ( field ) => Object.keys( field.showIf ).length > 0;

	const waitingFilled = unit.some(
		( field ) => waits( field ) && isFilled( field )
	);
	const optionalFilled = unit.some(
		( field ) => field.reveal && isFilled( field )
	);

	return unit.filter(
		( field ) =>
			( ! waits( field ) ||
				waitingFilled ||
				isWanted( field, values ) ) &&
			( ! field.reveal || optionalFilled || revealed )
	);
}

/**
 * Summary of a field: its label, with a short value or count. Excludes private
 * values.
 *
 * @param {Object} field Field definition.
 * @param {*}      value Value.
 * @return {string} Summary.
 */
function summarizeField( field, value ) {
	let short = '';

	if ( field.multiple ) {
		short = value.filter( hasValue ).length;
	} else if ( 'choice' === field.type ) {
		short = field.options[ value ] ?? value;
	} else if ( 'date' === field.type ) {
		short = dateI18n( getSettings().formats.date, value );
	} else if ( 'year' === field.type ) {
		short = yearText( value );
	} else if ( [ 'text', 'number' ].includes( field.type ) ) {
		short = value;
	}

	return '' === short
		? field.label
		: sprintf(
				/* translators: 1: a field's name, such as "Year". 2: its value, or how many it has. */
				__( '%1$s: %2$s', 'galerio-core' ),
				field.label,
				short
			);
}

/**
 * One-line summary of a group. Switches are excluded, as many are on by default.
 *
 * @param {Object} group  Group.
 * @param {Object} values Item's values by field name.
 * @return {string} Summary.
 */
export function summarize( group, values ) {
	const filled = group.fields.filter(
		( { name, type } ) => 'boolean' !== type && hasValue( values[ name ] )
	);

	if ( ! filled.length ) {
		return __( 'Nothing added yet', 'galerio-core' );
	}

	return filled
		.map( ( field ) =>
			field.private || values[ field.privateIf ]
				? field.label
				: summarizeField( field, values[ field.name ] )
		)
		.join( ' · ' );
}
