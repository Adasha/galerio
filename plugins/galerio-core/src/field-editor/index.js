/**
 * An item's fields, in the pane under the editor.
 *
 * Groups and fields come from `window.galerioFieldEditor`, added by the
 * Field_Editor class. Changes are edits to the item's `galerio_fields` property
 * holding only the fields that changed, so they're saved with the item, count
 * towards its unsaved changes, and never touch fields this person can't edit.
 * A field with a `meta` key is a setting saved in the item's `meta` instead.
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Icon,
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, useDispatch, useSelect } from '@wordpress/data';
import domReady from '@wordpress/dom-ready';
import { store as editorStore } from '@wordpress/editor';
import { createRoot, useEffect, useRef, useState } from '@wordpress/element';
import { store as preferencesStore } from '@wordpress/preferences';

import DateNote from './date-note';
import HtmlField from './html-field';
import ImageField from './image-field';
import LinkField from './link-field';
import RelationField from './relation-field';
import SectionNav, { sectionId } from './section-nav';
import { shownFields, summarize } from './values';
import YearField from './year-field';
import './style.scss';

const PREFERENCES = 'galerio/field-editor';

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

// The pane starts open, leaving part of the editor showing, until someone changes it.
const { setDefaults } = dispatch( preferencesStore );
setDefaults( 'core/edit-post', {
	metaBoxesMainIsOpen: true,
	metaBoxesMainOpenHeight: Math.round( window.innerHeight * 0.55 ),
} );
setDefaults( PREFERENCES, { openGroups: [ 'details' ] } );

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
function useFields() {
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

/**
 * A list of values, one control each, with a way to add and remove them.
 *
 * @param {Object}   props              Props.
 * @param {string}   props.label        Field label.
 * @param {string}   props.help         Help text.
 * @param {string[]} props.value        Values.
 * @param {Function} props.onChange     Called with the new values.
 * @param {Function} props.Control      Control for one value.
 * @param {Object}   props.controlProps More props for the control.
 * @return {Element} The list.
 */
function ListField( { label, help, value, onChange, Control, controlProps } ) {
	const rows = value.length ? value : [ '' ];

	return (
		<fieldset className="galerio-field-list">
			<legend className="galerio-field-list__label">{ label }</legend>
			{ help && <p className="galerio-field-list__help">{ help }</p> }
			{ rows.map( ( item, index ) => (
				<div className="galerio-field-list__row" key={ index }>
					<Control
						__nextHasNoMarginBottom
						hideLabelFromVision
						label={ label }
						{ ...controlProps }
						value={ item }
						onChange={ ( next ) =>
							onChange(
								rows.map( ( old, at ) =>
									at === index ? next : old
								)
							)
						}
					/>
					<Button
						size="small"
						variant="tertiary"
						isDestructive
						disabled={ rows.length === 1 && ! item }
						onClick={ () =>
							onChange( rows.filter( ( _, at ) => at !== index ) )
						}
					>
						{ __( 'Remove', 'galerio-core' ) }
					</Button>
				</div>
			) ) }
			<Button
				size="small"
				variant="secondary"
				onClick={ () => onChange( [ ...rows, '' ] ) }
			>
				{ __( 'Add another', 'galerio-core' ) }
			</Button>
		</fieldset>
	);
}

/**
 * One field's control.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.field    Field definition.
 * @param {*}        props.value    Value.
 * @param {Function} props.onChange Called with the new value.
 * @return {Element} The control.
 */
function Field( { field, value, onChange } ) {
	const common = {
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
		label: field.label,
		help: field.description,
	};

	switch ( field.type ) {
		case 'html':
			return (
				<HtmlField
					field={ field }
					value={ value }
					onChange={ onChange }
				/>
			);

		case 'image':
			return (
				<ImageField
					field={ field }
					value={ value }
					onChange={ onChange }
				/>
			);

		case 'relation':
			return (
				<RelationField
					field={ field }
					value={ value }
					onChange={ onChange }
				/>
			);

		case 'link':
			return (
				<LinkField
					field={ field }
					value={ value }
					onChange={ onChange }
				/>
			);

		case 'boolean':
			return (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ field.label }
					help={ field.description }
					checked={ !! value }
					onChange={ onChange }
				/>
			);

		case 'year':
			return (
				<YearField
					field={ field }
					value={ value }
					onChange={ onChange }
				/>
			);

		case 'number':
			return (
				<TextControl
					{ ...common }
					type="number"
					value={ value ?? '' }
					onChange={ ( next ) =>
						onChange( '' === next ? null : Number( next ) )
					}
				/>
			);

		case 'date':
			return (
				<TextControl
					{ ...common }
					type="date"
					value={ value ?? '' }
					onChange={ onChange }
				/>
			);

		case 'choice':
			return (
				<SelectControl
					{ ...common }
					value={ value ?? '' }
					options={ [
						{
							value: '',
							label:
								field.emptyLabel ||
								__( 'None', 'galerio-core' ),
						},
						...Object.entries( field.options ).map(
							( [ option, label ] ) => ( {
								value: option,
								label,
							} )
						),
					] }
					onChange={ ( next ) => onChange( next || null ) }
				/>
			);

		case 'textarea':
			return field.multiple ? (
				<ListField
					label={ field.label }
					help={ field.description }
					value={ value ?? [] }
					onChange={ onChange }
					Control={ TextareaControl }
					controlProps={ { rows: 1 } }
				/>
			) : (
				<TextareaControl
					__nextHasNoMarginBottom
					label={ field.label }
					help={ field.description }
					value={ value ?? '' }
					onChange={ onChange }
				/>
			);

		case 'text':
		case 'url':
		case 'embed':
			return field.multiple ? (
				<ListField
					label={ field.label }
					help={ field.description }
					value={ value ?? [] }
					onChange={ onChange }
					Control={ TextControl }
					controlProps={ {
						__next40pxDefaultSize: true,
						type: 'text' === field.type ? 'text' : 'url',
					} }
				/>
			) : (
				<TextControl
					{ ...common }
					type={ 'text' === field.type ? 'text' : 'url' }
					value={ value ?? '' }
					onChange={ onChange }
				/>
			);

		default:
			return null;
	}
}

/**
 * Whether a field takes the whole width of its unit.
 *
 * @param {Object} field Field definition.
 * @return {boolean} Whether it's wide.
 */
function isWide( field ) {
	if ( 'relation' === field.type ) {
		return false;
	}

	return (
		field.multiple || [ 'html', 'textarea', 'link' ].includes( field.type )
	);
}

/**
 * Whether a field is a switch, which goes on a row of its own in its unit.
 *
 * @param {Object} field Field definition.
 * @return {boolean} Whether it's a switch.
 */
function isSwitch( field ) {
	return 'boolean' === field.type;
}

/**
 * Sort a group's fields into layout units: fields next to each other with the
 * same unit go together, and any other field is a unit of its own.
 *
 * @param {Object[]} fields Field definitions, in order.
 * @return {Object[][]} Lists of fields.
 */
function toUnits( fields ) {
	const units = [];

	fields.forEach( ( field ) => {
		const last = units[ units.length - 1 ];

		if ( last && field.unit && last[ 0 ].unit === field.unit ) {
			last.push( field );
		} else {
			units.push( [ field ] );
		}
	} );

	return units;
}

/**
 * A unit's class. A unit with a heading, a wide field or several short fields
 * takes the whole row, and its fields line up with the columns around it.
 *
 * @param {Object[]} unit    Fields of the unit.
 * @param {string}   heading Its heading, if any.
 * @return {string} Class.
 */
function unitClass( unit, heading ) {
	const short = unit.filter(
		( field ) => ! isWide( field ) && ! isSwitch( field )
	);

	return [
		'galerio-field-editor__unit',
		heading || short.length > 1 || unit.some( isWide ) ? 'is-row' : '',
		heading ? 'has-heading' : '',
	]
		.filter( Boolean )
		.join( ' ' );
}

/**
 * A field in the pane, with its help behind a button next to its label.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.field     Field definition.
 * @param {*}        props.value     Value.
 * @param {boolean}  props.isPrivate Whether to mark it private.
 * @param {Function} props.onChange  Called with the new value.
 * @param {Element}  props.children  Anything to add under it.
 * @return {Element} The field.
 */
function Item( { field, value, isPrivate, onChange, children } ) {
	const [ helpOpen, setHelpOpen ] = useState( false );

	return (
		<div
			className={ [
				'galerio-field-editor__field',
				isWide( field ) || isSwitch( field ) ? 'is-full' : '',
				isSwitch( field ) ? 'is-switch' : '',
				field.reveal ? 'is-optional' : '',
				field.description ? 'has-help' : '',
			]
				.filter( Boolean )
				.join( ' ' ) }
		>
			{ /* The control draws its own label, so its text is repeated here,
			     unseen, to place the button after it. */ }
			<div
				className="galerio-field-editor__extras"
				data-label={ field.label }
			>
				{ field.description && (
					<Button
						className="galerio-field-editor__help"
						icon="editor-help"
						iconSize={ 20 }
						aria-expanded={ helpOpen }
						aria-label={ sprintf(
							/* translators: %s: a field's name, such as "Year". */
							__( 'Help: %s', 'galerio-core' ),
							field.label
						) }
						onClick={ () => setHelpOpen( ! helpOpen ) }
					/>
				) }
				{ isPrivate && (
					<span className="galerio-field-editor__private">
						<Icon icon="lock" size={ 16 } />
						{ __( 'Private', 'galerio-core' ) }
					</span>
				) }
			</div>
			<Field
				field={
					helpOpen ? field : { ...field, description: undefined }
				}
				value={ value }
				onChange={ onChange }
			/>
			{ children }
		</div>
	);
}

/**
 * A unit of fields, as a named set when it has a heading. Fields that don't
 * apply to the item are left out, and ones few items need wait for a button.
 *
 * @param {Object}   props          Props.
 * @param {Object[]} props.unit     Fields of the unit.
 * @param {Object}   props.values   The item's values by field name.
 * @param {Object}   props.saved    Its values when last saved.
 * @param {Function} props.setValue Called with a field and its new value.
 * @return {Element|null} The unit, if any of it applies.
 */
function Unit( { unit, values, saved, setValue } ) {
	const [ revealed, setRevealed ] = useState( false );
	const element = useRef();
	const heading = window.galerioFieldEditor.units[ unit[ 0 ].unit ];
	const headingId = `galerio-unit-${ unit[ 0 ].unit }`;
	const shown = shownFields( unit, values, saved, revealed );
	const optional = unit.filter(
		( field ) => field.reveal && ! shown.includes( field )
	);

	// The button goes once it's used, so move on to what it showed.
	useEffect( () => {
		if ( revealed ) {
			element.current
				?.querySelector( '.is-optional :is(input, select, textarea)' )
				?.focus();
		}
	}, [ revealed ] );

	if ( ! shown.length && ! optional.length ) {
		return null;
	}

	return (
		<div
			ref={ element }
			className={ unitClass( shown, heading ) }
			role={ heading ? 'group' : undefined }
			aria-labelledby={ heading ? headingId : undefined }
		>
			{ heading && (
				<h3 id={ headingId } className="galerio-field-editor__heading">
					{ heading }
				</h3>
			) }
			{ shown.map( ( field ) => (
				<Item
					key={ field.name }
					field={ field }
					value={ values[ field.name ] }
					isPrivate={ field.private || !! values[ field.privateIf ] }
					onChange={ ( next ) => setValue( field, next ) }
				>
					{ 'date_text' === field.name && (
						<DateNote
							words={ values.date_text }
							year={ values.year }
						/>
					) }
				</Item>
			) ) }
			{ optional.length > 0 && (
				<Button
					className="galerio-field-editor__reveal"
					variant="link"
					onClick={ () => setRevealed( true ) }
				>
					{ optional[ 0 ].reveal }
				</Button>
			) }
		</div>
	);
}

/**
 * The groups of fields.
 *
 * @return {Element} The panels.
 */
function FieldEditor() {
	const { values, saved, setValue } = useFields();
	const openGroups = useSelect(
		( select ) =>
			select( preferencesStore ).get( PREFERENCES, 'openGroups' ),
		[]
	);
	const { set } = useDispatch( preferencesStore );
	const { groups } = window.galerioFieldEditor;

	const setOpen = ( name, open ) =>
		set( PREFERENCES, 'openGroups', [
			...openGroups.filter( ( other ) => other !== name ),
			...( open ? [ name ] : [] ),
		] );

	return (
		<div className="galerio-field-editor">
			{ groups.length > 1 && (
				<SectionNav
					groups={ groups }
					onOpen={ ( name ) => setOpen( name, true ) }
				/>
			) }
			{ groups.map( ( group ) => {
				const isOpen = openGroups.includes( group.name );
				const summaryId = `${ sectionId( group.name ) }-summary`;

				return (
					<div
						key={ group.name }
						id={ sectionId( group.name ) }
						className="galerio-field-editor__section"
					>
						<PanelBody
							title={
								isOpen ? (
									group.label
								) : (
									<>
										<span>{ group.label }</span>
										<span
											id={ summaryId }
											className="galerio-field-editor__summary"
											aria-hidden="true"
										>
											{ summarize( group, values ) }
										</span>
									</>
								)
							}
							buttonProps={ {
								'aria-describedby': isOpen
									? undefined
									: summaryId,
							} }
							opened={ isOpen }
							onToggle={ ( open ) => setOpen( group.name, open ) }
						>
							<div className="galerio-field-editor__grid">
								{ toUnits( group.fields ).map( ( unit ) => (
									<Unit
										key={ unit[ 0 ].name }
										unit={ unit }
										values={ values }
										saved={ saved }
										setValue={ setValue }
									/>
								) ) }
							</div>
						</PanelBody>
					</div>
				);
			} ) }
		</div>
	);
}

domReady( () => {
	const element = document.getElementById( 'galerio-field-editor' );

	if ( element && window.galerioFieldEditor ) {
		createRoot( element ).render( <FieldEditor /> );
	}
} );
