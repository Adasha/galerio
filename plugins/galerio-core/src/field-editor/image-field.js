/**
 * Image field with one or multiple images from the Media Library.
 */
import { __ } from '@wordpress/i18n';
import { BaseControl, Button } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { MediaUpload } from '@wordpress/media-utils';

import OrderedList from './ordered-list';

/**
 * Image thumbnail.
 *
 * @param {Object} props    Props.
 * @param {number} props.id Attachment ID.
 * @return {Element} Thumbnail.
 */
function Thumbnail( { id } ) {
	const media = useSelect(
		( select ) =>
			// Use the view context, as other users' files are not available in the edit context.
			select( coreStore ).getEntityRecord( 'postType', 'attachment', id, {
				context: 'view',
			} ),
		[ id ]
	);
	const src =
		media?.media_details?.sizes?.thumbnail?.source_url ?? media?.source_url;

	return src ? (
		<img
			className="galerio-field-image__preview"
			src={ src }
			alt={ media.alt_text || '' }
		/>
	) : (
		<span className="galerio-field-image__preview">{ `#${ id }` }</span>
	);
}

/**
 * Image field.
 *
 * @param {Object} props          Props.
 * @param {Object} props.field    Field definition.
 * @param {*}      props.value    ID or list of IDs.
 * @param {Object} props.onChange Called with the new value.
 * @return {Element} The field.
 */
export default function ImageField( { field, value, onChange } ) {
	const ids = ( Array.isArray( value ) ? value : [ value ] ).filter(
		Boolean
	);
	const save = ( next ) =>
		onChange( field.multiple ? next : ( next[ 0 ] ?? null ) );

	const onSelect = ( media ) => {
		if ( ! field.multiple ) {
			save( [ media.id ] );
			return;
		}

		// Existing images keep their position, and new ones are appended.
		const selected = media.map( ( item ) => item.id );
		save( [
			...ids.filter( ( id ) => selected.includes( id ) ),
			...selected.filter( ( id ) => ! ids.includes( id ) ),
		] );
	};

	let label = __( 'Choose images', 'galerio-core' );

	if ( ! field.multiple ) {
		label = ids.length
			? __( 'Replace image', 'galerio-core' )
			: __( 'Choose image', 'galerio-core' );
	}

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ `galerio-field-${ field.name }` }
			label={ field.label }
			help={ field.description }
		>
			<div className="galerio-field-image">
				<OrderedList
					className="galerio-field-image__items"
					ids={ ids }
					onChange={ save }
					renderItem={ ( id ) => <Thumbnail id={ id } /> }
				/>
				<MediaUpload
					allowedTypes={ [ 'image' ] }
					multiple={ field.multiple ? 'add' : false }
					value={ field.multiple ? ids : ids[ 0 ] }
					title={ field.label }
					onSelect={ onSelect }
					render={ ( { open } ) => (
						<Button
							variant="secondary"
							size="compact"
							onClick={ open }
						>
							{ label }
						</Button>
					) }
				/>
			</div>
		</BaseControl>
	);
}
