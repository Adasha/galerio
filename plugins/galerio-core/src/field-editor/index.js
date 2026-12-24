/**
 * Field editor in the pane under the editor.
 *
 * Groups and fields come from `window.galerioFieldEditor` (Field_Editor class).
 * Changes are stored as edits to the item's `galerio_fields` property with only
 * the changed fields, so they are saved with the item, mark it as unsaved and do
 * not affect fields the user cannot edit. Fields with a `meta` key are saved to
 * the item's `meta` instead.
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
import { dispatch, useDispatch, useSelect } from '@wordpress/data';
import domReady from '@wordpress/dom-ready';
import { createRoot, useEffect, useRef, useState } from '@wordpress/element';
import { registerPlugin } from '@wordpress/plugins';
import { store as preferencesStore } from '@wordpress/preferences';

import DateNote from './date-note';
import HtmlField from './html-field';
import ImageField from './image-field';
import LinkField from './link-field';
import RelationField from './relation-field';
import SectionNav, { sectionId } from './section-nav';
import UnpublishedLinks from './unpublished-links';
import useFields from './use-fields';
import { shownFields, summarize } from './values';
import YearField from './year-field';
import './style.scss';

const PREFERENCES = 'galerio/field-editor';

// Open the pane by default, leaving part of the editor visible.
const { setDefaults } = dispatch( preferencesStore );
setDefaults( 'core/edit-post', {
	metaBoxesMainIsOpen: true,
	metaBoxesMainOpenHeight: Math.round( window.innerHeight * 0.55 ),
} );
setDefaults( PREFERENCES, { openGroups: [ 'details' ] } );

/**
 * List of values with a control each, and buttons to add and remove them.
 *
 * @param {Object}   props              Props.
 * @param {string}   props.label        Field label.
 * @param {string}   props.help         Help text.
 * @param {string[]} props.value        Values.
 * @param {Function} props.onChange     Called with the new values.
 * @param {Function} props.Control      Control for one value.
 * @param {Object}   props.controlProps Additional props for the control.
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
 * Control for a field.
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
 * Whether a field uses the full width of its unit.
 *
 * @param {Object} field Field definition.
 * @return {boolean} Whether the field is wide.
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
 * Whether a field is a switch, which has its own row in its unit.
 *
 * @param {Object} field Field definition.
 * @return {boolean} Whether the field is a switch.
 */
function isSwitch( field ) {
	return 'boolean' === field.type;
}

/**
 * Group fields into layout units: adjacent fields with the same unit are
 * combined, and others form their own.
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
 * CSS class of a unit. Units with a heading, a wide field or several short
 * fields span the whole row, aligned to the surrounding columns.
 *
 * @param {Object[]} unit    Fields of the unit.
 * @param {string}   heading Unit's heading, if any.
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
 * Field with a help button next to its label.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.field     Field definition.
 * @param {*}        props.value     Value.
 * @param {boolean}  props.isPrivate Whether to show the private marker.
 * @param {Function} props.onChange  Called with the new value.
 * @param {Element}  props.children  Additional content below the field.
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
			{ /* Hidden copy of the control's label, to position the button. */ }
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
 * Unit of fields, rendered as a fieldset when it has a heading. Fields that do
 * not apply are omitted, and rarely used ones are behind a button.
 *
 * @param {Object}   props          Props.
 * @param {Object[]} props.unit     Fields of the unit.
 * @param {Object}   props.values   The item's values by field name.
 * @param {Object}   props.saved    Last saved values.
 * @param {Function} props.setValue Called with a field and its new value.
 * @return {Element|null} Unit, or null if no field applies.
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

	// The button is removed after use, so move focus to the revealed field.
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
 * Field groups.
 *
 * @return {Element} Panels.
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
		registerPlugin( 'galerio-unpublished-links', {
			render: UnpublishedLinks,
		} );
	}
} );
