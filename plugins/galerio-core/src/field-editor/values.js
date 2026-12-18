/**
 * What fields' values mean to the pane: whether there's one, which fields are
 * wanted because of them, and a section's contents in a line.
 */
import { __, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

import { yearText } from './year-field';

/**
 * Whether a field has something in it.
 *
 * @param {*} value Value.
 * @return {boolean} Whether it has a value. An empty link doesn't, and 0 does.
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
 * Whether another field's value is one that a field waits for.
 *
 * @param {Object} field  Field definition.
 * @param {Object} values The item's values by field name.
 * @return {boolean} Whether it's wanted, true for a field that waits for none.
 */
function isWanted( field, values ) {
	return Object.entries( field.showIf ).every( ( [ name, wanted ] ) =>
		true === wanted
			? hasValue( values[ name ] )
			: wanted.includes( values[ name ] )
	);
}

/**
 * The fields of a unit to show. Those that wait for something also show once
 * any of them has a value, so nothing entered is ever out of sight, and stay
 * until the item is saved, so clearing one doesn't take it away mid-edit.
 *
 * @param {Object[]} unit     Fields of the unit.
 * @param {Object}   values   The item's values by field name.
 * @param {Object}   saved    Its values when last saved.
 * @param {boolean}  revealed Whether the person asked for the optional ones.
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
 * One field's part of a summary: its name, with its value or how many it has
 * where that's short. Private values are left out.
 *
 * @param {Object} field Field definition.
 * @param {*}      value Value.
 * @return {string} Text.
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
 * What's in a group, in a line. Switches aren't counted, as many start on.
 *
 * @param {Object} group  Group.
 * @param {Object} values The item's values by field name.
 * @return {string} Text.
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
