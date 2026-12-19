/**
 * The current item's fields, as the editor has them.
 */
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';

/**
 * The values of the settings saved as meta.
 *
 * @param {Object} meta The item's meta.
 * @return {Object} Values by field name.
 */
function metaValues( meta ) {
	return Object.fromEntries(
		window.galerioFieldEditor.groups
			.flatMap( ( { fields } ) => fields )
			.filter( ( field ) => field.meta )
			.map( ( field ) => [ field.name, meta?.[ field.meta ] ] )
	);
}

/**
 * Field values with no item or image as null. The REST API gives 0 for those,
 * which counts as a value in a number field.
 *
 * @param {Object} values Values by field name.
 * @return {Object} Values.
 */
function withoutZeroIds( values ) {
	const result = { ...values };

	window.galerioFieldEditor.groups
		.flatMap( ( { fields } ) => fields )
		.filter( ( { type } ) => [ 'image', 'relation' ].includes( type ) )
		.forEach( ( { name } ) => {
			result[ name ] = result[ name ] || null;
		} );

	return result;
}

/**
 * The current item's field values and a way to change them.
 *
 * @return {Object} Values by field name, those last saved, and setValue( field, value ).
 */
export default function useFields() {
	const { type, id, saved, edits, savedMeta, meta } = useSelect(
		( select ) => {
			const { getCurrentPostId, getCurrentPostType } =
				select( editorStore );
			const {
				getEditedEntityRecord,
				getEntityRecordEdits,
				getRawEntityRecord,
			} = select( coreStore );
			const postType = getCurrentPostType();
			const postId = getCurrentPostId();
			const record = getRawEntityRecord( 'postType', postType, postId );

			return {
				type: postType,
				id: postId,
				saved: record?.galerio_fields,
				edits: getEntityRecordEdits( 'postType', postType, postId )
					?.galerio_fields,
				savedMeta: record?.meta,
				meta: getEditedEntityRecord( 'postType', postType, postId )
					?.meta,
			};
		},
		[]
	);
	const { editEntityRecord } = useDispatch( coreStore );

	return {
		values: {
			...withoutZeroIds( { ...saved, ...edits } ),
			...metaValues( meta ),
		},
		saved: { ...withoutZeroIds( saved ), ...metaValues( savedMeta ) },
		setValue( field, value ) {
			editEntityRecord(
				'postType',
				type,
				id,
				field.meta
					? { meta: { ...meta, [ field.meta ]: value } }
					: { galerio_fields: { ...edits, [ field.name ]: value } }
			);
		},
	};
}
