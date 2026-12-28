/**
 * Gallery block editor: sidebar settings and a server-rendered preview.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	BlockControls,
	InspectorControls,
	MediaPlaceholder,
	MediaUpload,
	MediaUploadCheck,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
	ToolbarButton,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

import LayoutControl from './layout-control';
import SlidesPanel from './slides-panel';

const FIELDS = window.galerioGallery?.fields || [];
const LABELS = window.galerioGallery?.labels || {};

/**
 * Whether the block is in a template or pattern, where the current item can be of
 * any type.
 *
 * @param {string|undefined} postType Content type of the block's context.
 * @return {boolean} True if so.
 */
const isAnywhere = ( postType ) => ! postType || postType.startsWith( 'wp_' );

/**
 * Image-list fields available to a gallery.
 *
 * Templates and patterns list all fields, adding the content type to duplicate
 * names. Collections list their own, as the default option adds works. For other
 * content types the default option is the same as the field, so none are listed.
 *
 * @param {string|undefined} postType Content type of the block's context.
 * @param {string}           selected Key of the current field, which is always included.
 * @return {Object[]} Options for the select control.
 */
function fieldOptions( postType, selected ) {
	const anywhere = isAnywhere( postType );
	const listed = anywhere || postType === 'galerio_collection';

	return FIELDS.filter(
		( item ) =>
			( listed && ( anywhere || item.postType === postType ) ) ||
			item.key === selected
	).map( ( item, index, shown ) => ( {
		label: shown.some(
			( other ) => other !== item && other.label === item.label
		)
			? sprintf(
					/* translators: 1: field, such as "Images", 2: content type, such as "Works". */
					__( '%1$s (%2$s)', 'galerio-blocks' ),
					item.label,
					item.typeLabel
				)
			: item.label,
		value: item.key,
	} ) );
}

const RATIOS = [
	{ label: __( 'Square', 'galerio-blocks' ), value: '1' },
	{ label: __( 'Landscape, 4:3', 'galerio-blocks' ), value: '4/3' },
	{ label: __( 'Portrait, 3:4', 'galerio-blocks' ), value: '3/4' },
	{ label: __( 'Landscape, 3:2', 'galerio-blocks' ), value: '3/2' },
	{ label: __( 'Portrait, 2:3', 'galerio-blocks' ), value: '2/3' },
	{ label: __( 'Wide, 16:9', 'galerio-blocks' ), value: '16/9' },
	{ label: __( 'Tall, 9:16', 'galerio-blocks' ), value: '9/16' },
	{ label: __( 'Each image’s own shape', 'galerio-blocks' ), value: 'auto' },
];

/**
 * Default shape of the layouts that can crop.
 */
const CROPPED = { grid: '1', mosaic: '1', linear: 'auto', slideshow: 'auto' };

/**
 * Layouts that move sideways.
 */
const SLIDES = [ 'slideshow', 'filmstrip' ];

/**
 * What clicking an image can do. Works need Galerio Core.
 *
 * @param {string} selected Current option, which is always included.
 * @return {Object[]} Options for the select control.
 */
function clickOptions( selected ) {
	return [
		{
			label: __( 'Opens a lightbox', 'galerio-blocks' ),
			value: 'lightbox',
		},
		...( LABELS.click || selected === 'work'
			? [
					{
						label:
							LABELS.click ||
							__( 'Opens the work’s page', 'galerio-blocks' ),
						value: 'work',
					},
				]
			: [] ),
		{
			label: __( 'Opens the image file', 'galerio-blocks' ),
			value: 'file',
		},
		{ label: __( 'Does nothing', 'galerio-blocks' ), value: 'none' },
	];
}

/**
 * Attributes for the preview. Of the block supports, only spacing and radius are
 * included, as they apply to the images. The editor applies the others to the
 * block's wrapper.
 *
 * @param {Object} attributes Block attributes.
 * @return {Object} Attributes.
 */
function previewAttributes( attributes ) {
	const { backgroundColor, textColor, className, style, ...rest } =
		attributes;
	const blockGap = style?.spacing?.blockGap;
	const radius = style?.border?.radius;

	return {
		...rest,
		style: {
			...( blockGap !== undefined && { spacing: { blockGap } } ),
			...( radius !== undefined && { border: { radius } } ),
		},
	};
}

export default function Edit( { attributes, setAttributes, context } ) {
	const {
		source,
		field,
		ids,
		layout,
		columns,
		aspectRatio,
		order,
		caption,
		lightbox,
		click,
		lightboxThumbnails,
		singleOnPhones,
		imageSize,
		height,
	} = attributes;
	const blockProps = useBlockProps();
	const chosen = source === 'media';
	const anywhere = isAnywhere( context.postType );
	const [ worksLabel, worksHelp ] =
		{
			galerio_collection: [ LABELS.withWorks, LABELS.withWorksHelp ],
			galerio_profile: [ LABELS.works, LABELS.worksHelp ],
		}[ context.postType ] || [];
	const tiles = layout === 'tiles';
	const mosaic = layout === 'mosaic';
	const slides = SLIDES.includes( layout );
	// Galleries saved before `click` existed have a `lightbox` switch.
	const clicked = click || ( lightbox ? 'lightbox' : 'file' );
	const minColumns = tiles || mosaic ? 2 : 1;
	const shape = aspectRatio || CROPPED[ layout ];
	let columnsHelp;
	if ( singleOnPhones ) {
		columnsHelp = tiles
			? __( 'Approximate.', 'galerio-blocks' )
			: undefined;
	} else {
		columnsHelp = tiles
			? __( 'Approximate. Phones show about two.', 'galerio-blocks' )
			: __( 'Phones show two at most.', 'galerio-blocks' );
	}
	let fieldHelp;
	if ( field ) {
		fieldHelp = __( 'Only the images in this field.', 'galerio-blocks' );
	} else if ( worksLabel ) {
		fieldHelp = worksHelp;
	} else if ( anywhere ) {
		fieldHelp = LABELS.anyItemHelp;
	}
	const onSelect = ( media ) =>
		setAttributes( { ids: media.map( ( item ) => item.id ) } );

	const chooser = ( open ) => (
		<ToolbarButton onClick={ open }>
			{ ids.length
				? __( 'Edit images', 'galerio-blocks' )
				: __( 'Choose images', 'galerio-blocks' ) }
		</ToolbarButton>
	);

	return (
		<>
			{ chosen && (
				<BlockControls group="other">
					<MediaUploadCheck>
						<MediaUpload
							multiple
							gallery
							allowedTypes={ [ 'image' ] }
							value={ ids }
							onSelect={ onSelect }
							render={ ( { open } ) => chooser( open ) }
						/>
					</MediaUploadCheck>
				</BlockControls>
			) }
			<InspectorControls>
				<PanelBody title={ __( 'Images', 'galerio-blocks' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Images come from', 'galerio-blocks' ) }
						value={ chosen ? 'media' : field }
						options={ [
							{
								label:
									worksLabel ||
									__(
										'This item’s images',
										'galerio-blocks'
									),
								value: '',
							},
							...fieldOptions( context.postType, field ),
							{
								label: __(
									'Images chosen here',
									'galerio-blocks'
								),
								value: 'media',
							},
						] }
						help={
							chosen
								? sprintf(
										/* translators: %d: number of images. */
										_n(
											'%d image chosen. Use the toolbar to change them.',
											'%d images chosen. Use the toolbar to change them.',
											ids.length,
											'galerio-blocks'
										),
										ids.length
									)
								: fieldHelp
						}
						onChange={ ( value ) =>
							setAttributes(
								value === 'media'
									? { source: 'media' }
									: { source: 'field', field: value }
							)
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Order', 'galerio-blocks' ) }
						value={ order }
						options={ [
							{
								label: __(
									'Automatic (follows the collection’s Shuffle images)',
									'galerio-blocks'
								),
								value: 'auto',
							},
							{
								label: __( 'As saved', 'galerio-blocks' ),
								value: 'saved',
							},
							{
								label: __(
									'Random on every visit',
									'galerio-blocks'
								),
								value: 'random',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { order: value } )
						}
					/>
				</PanelBody>
				<PanelBody title={ __( 'Layout', 'galerio-blocks' ) }>
					<LayoutControl
						value={ layout }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
					/>
					{ layout !== 'linear' && ! slides && (
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={
								tiles
									? __( 'Images per row', 'galerio-blocks' )
									: __( 'Columns', 'galerio-blocks' )
							}
							help={ columnsHelp }
							value={ Math.max( columns, minColumns ) }
							onChange={ ( value ) =>
								setAttributes( { columns: value } )
							}
							min={ minColumns }
							max={ 8 }
						/>
					) }
					{ layout !== 'linear' &&
						! slides &&
						Math.max( columns, minColumns ) > 1 && (
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'One column on phones',
									'galerio-blocks'
								) }
								checked={ singleOnPhones }
								onChange={ ( value ) =>
									setAttributes( { singleOnPhones: value } )
								}
							/>
						) }
					{ CROPPED[ layout ] && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Shape', 'galerio-blocks' ) }
							help={
								mosaic
									? __(
											'Shape of the small images.',
											'galerio-blocks'
										)
									: __(
											'Crops images to one shape.',
											'galerio-blocks'
										)
							}
							value={
								mosaic && shape === 'auto'
									? CROPPED.mosaic
									: shape
							}
							options={
								mosaic
									? RATIOS.filter(
											( { value } ) => value !== 'auto'
										)
									: RATIOS
							}
							onChange={ ( value ) =>
								setAttributes( { aspectRatio: value } )
							}
						/>
					) }
					{ slides && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={
								layout === 'slideshow'
									? __( 'Maximum height', 'galerio-blocks' )
									: __( 'Height', 'galerio-blocks' )
							}
							help={
								layout === 'slideshow'
									? __(
											'For example 500px or 30rem. Defaults to 80vh (80% of the window’s height).',
											'galerio-blocks'
										)
									: __(
											'For example 300px or 40vh. Defaults to 20rem. Less on narrow screens.',
											'galerio-blocks'
										)
							}
							value={ height }
							onChange={ ( value ) =>
								setAttributes( { height: value.trim() } )
							}
						/>
					) }
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Captions', 'galerio-blocks' ) }
						help={ __(
							'Image credits show with captions.',
							'galerio-blocks'
						) }
						value={ caption }
						options={ [
							{
								label: __( 'None', 'galerio-blocks' ),
								value: 'none',
							},
							{
								label: __(
									'The image’s caption',
									'galerio-blocks'
								),
								value: 'caption',
							},
							{
								label: __(
									'Title and caption',
									'galerio-blocks'
								),
								value: 'title',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { caption: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Image size', 'galerio-blocks' ) }
						value={ imageSize }
						options={ [
							{
								label: __( 'Medium', 'galerio-blocks' ),
								value: 'medium',
							},
							{
								label: __( 'Large', 'galerio-blocks' ),
								value: 'large',
							},
							{
								label: __( 'Full size', 'galerio-blocks' ),
								value: 'full',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { imageSize: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Clicking an image', 'galerio-blocks' ) }
						help={
							clicked === 'work' ? LABELS.clickHelp : undefined
						}
						value={ clicked }
						options={ clickOptions( clicked ) }
						onChange={ ( value ) =>
							setAttributes( {
								click: value,
								lightbox: undefined,
							} )
						}
					/>
					{ clicked === 'lightbox' && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Thumbnails in the lightbox',
								'galerio-blocks'
							) }
							help={ __(
								'Visitors can hide them. Not shown for a single image.',
								'galerio-blocks'
							) }
							checked={ lightboxThumbnails }
							onChange={ ( value ) =>
								setAttributes( { lightboxThumbnails: value } )
							}
						/>
					) }
				</PanelBody>
				{ slides && (
					<SlidesPanel
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				) }
			</InspectorControls>
			<div { ...blockProps }>
				{ chosen && ! ids.length ? (
					<MediaPlaceholder
						icon="format-gallery"
						labels={ {
							title: __( 'Galerio Gallery', 'galerio-blocks' ),
							instructions: __(
								'Choose images from the Media Library, or upload new ones.',
								'galerio-blocks'
							),
						} }
						accept="image/*"
						allowedTypes={ [ 'image' ] }
						multiple
						gallery
						onSelect={ onSelect }
					/>
				) : (
					<Disabled>
						<ServerSideRender
							block="galerio/gallery"
							attributes={ previewAttributes( attributes ) }
							urlQueryArgs={
								context.postId
									? { post_id: context.postId }
									: {}
							}
						/>
					</Disabled>
				) }
			</div>
		</>
	);
}
