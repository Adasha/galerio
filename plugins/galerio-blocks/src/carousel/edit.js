/**
 * Carousel block editor: sidebar settings, and a server-rendered preview or the
 * Query Loop it was made from.
 */
import { __ } from '@wordpress/i18n';
import {
	InnerBlocks,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import ServerSideRender from '@wordpress/server-side-render';

import { getContent } from './content';
import { useDesigns } from './designs';
import ItemsPanel from './items-panel';
import metadata from './block.json';

/**
 * Height of built-in slides, unless set. Cards set their own.
 */
const BUILT_IN_HEIGHT = metadata.attributes.height.default;

const POSITIONS = [
	{ label: __( 'Top left', 'galerio-blocks' ), value: 'top left' },
	{ label: __( 'Top centre', 'galerio-blocks' ), value: 'top center' },
	{ label: __( 'Top right', 'galerio-blocks' ), value: 'top right' },
	{ label: __( 'Middle left', 'galerio-blocks' ), value: 'center left' },
	{ label: __( 'Middle', 'galerio-blocks' ), value: 'center center' },
	{ label: __( 'Middle right', 'galerio-blocks' ), value: 'center right' },
	{ label: __( 'Bottom left', 'galerio-blocks' ), value: 'bottom left' },
	{ label: __( 'Bottom centre', 'galerio-blocks' ), value: 'bottom center' },
	{ label: __( 'Bottom right', 'galerio-blocks' ), value: 'bottom right' },
];

/**
 * Available transitions, including those added by the PHP filter.
 *
 * @return {Object[]} Options with `label` and `value`.
 */
function transitionOptions() {
	return (
		window.galerioCarousel?.transitions || [
			{ label: __( 'Slide', 'galerio-blocks' ), value: 'slide' },
			{ label: __( 'Fade', 'galerio-blocks' ), value: 'fade' },
		]
	);
}

/**
 * Attributes for the preview. Of the block supports, only the space between
 * slides is included. The editor applies the others to the block's wrapper.
 *
 * @param {Object} attributes Block attributes.
 * @return {Object} Attributes.
 */
function previewAttributes( attributes ) {
	const { backgroundColor, textColor, className, style, ...rest } =
		attributes;
	const blockGap = style?.spacing?.blockGap;

	return blockGap === undefined
		? rest
		: { ...rest, style: { spacing: { blockGap } } };
}

export default function Edit( {
	attributes,
	setAttributes,
	clientId,
	context,
} ) {
	const {
		source,
		slidePart,
		imageFit,
		height,
		contentPosition,
		showTitle,
		titleLevel,
		showExcerpt,
		buttonText,
		linkImage,
		slidesPerView,
		transition,
		duration,
		loop,
		autoplay,
		interval,
		pauseOnHover,
		showArrows,
		arrowsPosition,
		showDots,
		label,
	} = attributes;
	const fromLoop = source === 'loop';
	const isEmpty = ! fromLoop && ! getContent( attributes ).postTypes.length;
	const innerBlocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks( clientId ),
		[ clientId ]
	);
	const { options, isCard, hasCaption } = useDesigns(
		attributes,
		innerBlocks
	);
	const arrowPositions = [
		{ label: __( 'At the sides', 'galerio-blocks' ), value: 'sides' },
		{ label: __( 'Above the slides', 'galerio-blocks' ), value: 'above' },
	];
	if ( hasCaption ) {
		arrowPositions.push( {
			label: __( 'On the caption', 'galerio-blocks' ),
			value: 'caption',
		} );
	}
	const arrowsAbove = showArrows && arrowsPosition === 'above';
	// A heading before the carousel shares the arrows' row.
	const blockProps = useBlockProps( {
		className: arrowsAbove ? 'has-arrows-above' : undefined,
	} );

	function setDesign( value ) {
		const next = { slidePart: value };
		if ( value && height === BUILT_IN_HEIGHT ) {
			next.height = '';
		} else if ( ! value && ! height ) {
			next.height = BUILT_IN_HEIGHT;
		}
		setAttributes( next );
	}

	return (
		<>
			<InspectorControls>
				{ ! fromLoop && (
					<ItemsPanel
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				) }
				{ ! fromLoop && (
					<PanelBody title={ __( 'Slides', 'galerio-blocks' ) }>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Slide design', 'galerio-blocks' ) }
							help={ __(
								'Draws each slide. Editing it in the Site Editor changes every place using it.',
								'galerio-blocks'
							) }
							value={ slidePart }
							options={ options }
							onChange={ setDesign }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={
								isCard
									? __( 'Minimum height', 'galerio-blocks' )
									: __( 'Height', 'galerio-blocks' )
							}
							help={
								isCard
									? __(
											'For example 70vh (70% of the window’s height), 500px or 30rem. Leave empty to fit the cards.',
											'galerio-blocks'
										)
									: __(
											'For example 70vh (70% of the window’s height), 500px or 30rem.',
											'galerio-blocks'
										)
							}
							value={ height }
							onChange={ ( value ) =>
								setAttributes( { height: value.trim() } )
							}
						/>
						{ ! isCard && (
							<>
								<SelectControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Caption position',
										'galerio-blocks'
									) }
									value={ contentPosition }
									options={ POSITIONS }
									onChange={ ( value ) =>
										setAttributes( {
											contentPosition: value,
										} )
									}
								/>
								<SelectControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __( 'Image', 'galerio-blocks' ) }
									value={ imageFit }
									options={ [
										{
											label: __(
												'Fill the slide (may crop)',
												'galerio-blocks'
											),
											value: 'cover',
										},
										{
											label: __(
												'Show it whole',
												'galerio-blocks'
											),
											value: 'contain',
										},
									] }
									onChange={ ( value ) =>
										setAttributes( { imageFit: value } )
									}
								/>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Show the title',
										'galerio-blocks'
									) }
									checked={ showTitle }
									onChange={ ( value ) =>
										setAttributes( { showTitle: value } )
									}
								/>
								{ showTitle && (
									<SelectControl
										__next40pxDefaultSize
										__nextHasNoMarginBottom
										label={ __(
											'Title heading level',
											'galerio-blocks'
										) }
										value={ String( titleLevel ) }
										options={ [ 1, 2, 3, 4, 5, 6 ].map(
											( level ) => ( {
												label: `H${ level }`,
												value: String( level ),
											} )
										) }
										onChange={ ( value ) =>
											setAttributes( {
												titleLevel: Number( value ),
											} )
										}
									/>
								) }
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Show the excerpt',
										'galerio-blocks'
									) }
									help={ __(
										'Shown for items with an excerpt.',
										'galerio-blocks'
									) }
									checked={ showExcerpt }
									onChange={ ( value ) =>
										setAttributes( { showExcerpt: value } )
									}
								/>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Button text',
										'galerio-blocks'
									) }
									help={ __(
										'Leave empty for no button; the title links to the item instead.',
										'galerio-blocks'
									) }
									value={ buttonText }
									onChange={ ( value ) =>
										setAttributes( { buttonText: value } )
									}
								/>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Link the image to the item',
										'galerio-blocks'
									) }
									help={ __(
										'Clicking the image opens the item.',
										'galerio-blocks'
									) }
									checked={ linkImage }
									onChange={ ( value ) =>
										setAttributes( { linkImage: value } )
									}
								/>
							</>
						) }
					</PanelBody>
				) }
				<PanelBody title={ __( 'Motion', 'galerio-blocks' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Transition', 'galerio-blocks' ) }
						value={ transition }
						options={ transitionOptions() }
						onChange={ ( value ) =>
							setAttributes( { transition: value } )
						}
					/>
					{ transition !== 'fade' && (
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Slides in view', 'galerio-blocks' ) }
							help={
								slidesPerView > 1 && ( isCard || fromLoop )
									? __(
											'Tablets show two. Phones show one and the edge of the next.',
											'galerio-blocks'
										)
									: undefined
							}
							value={ slidesPerView }
							onChange={ ( value ) =>
								setAttributes( { slidesPerView: value } )
							}
							min={ 1 }
							max={ 6 }
						/>
					) }
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Transition length', 'galerio-blocks' ) }
						help={ __( 'Higher is slower.', 'galerio-blocks' ) }
						value={ duration }
						onChange={ ( value ) =>
							setAttributes( { duration: value } )
						}
						min={ 10 }
						max={ 60 }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Go back to the start after the last slide',
							'galerio-blocks'
						) }
						checked={ loop }
						onChange={ ( value ) =>
							setAttributes( { loop: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Play automatically', 'galerio-blocks' ) }
						help={ __(
							'Visitors get a pause button. It starts paused for visitors who prefer less motion.',
							'galerio-blocks'
						) }
						checked={ autoplay }
						onChange={ ( value ) =>
							setAttributes( { autoplay: value } )
						}
					/>
					{ autoplay && (
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Seconds per slide',
								'galerio-blocks'
							) }
							value={ interval / 1000 }
							onChange={ ( value ) =>
								setAttributes( { interval: value * 1000 } )
							}
							min={ 2 }
							max={ 30 }
							step={ 0.5 }
						/>
					) }
					{ autoplay && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Pause on hover', 'galerio-blocks' ) }
							help={ __(
								'Whether playing waits while the pointer is over the carousel. Keyboard focus and the pause button always stop it.',
								'galerio-blocks'
							) }
							value={ pauseOnHover }
							options={ [
								{
									label: __(
										'Over a link or button',
										'galerio-blocks'
									),
									value: 'controls',
								},
								{
									label: __(
										'Anywhere on the carousel',
										'galerio-blocks'
									),
									value: 'anywhere',
								},
								{
									label: __( 'Never', 'galerio-blocks' ),
									value: 'never',
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { pauseOnHover: value } )
							}
						/>
					) }
				</PanelBody>
				<PanelBody title={ __( 'Navigation', 'galerio-blocks' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show arrows', 'galerio-blocks' ) }
						checked={ showArrows }
						onChange={ ( value ) =>
							setAttributes( { showArrows: value } )
						}
					/>
					{ showArrows && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Arrows sit', 'galerio-blocks' ) }
							value={
								arrowsPosition === 'caption' && ! hasCaption
									? 'sides'
									: arrowsPosition
							}
							options={ arrowPositions }
							onChange={ ( value ) =>
								setAttributes( { arrowsPosition: value } )
							}
						/>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show dots', 'galerio-blocks' ) }
						checked={ showDots }
						onChange={ ( value ) =>
							setAttributes( { showDots: value } )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Name for screen readers',
							'galerio-blocks'
						) }
						help={ __(
							'For example “Current exhibitions”. Leave empty for “Carousel”.',
							'galerio-blocks'
						) }
						value={ label }
						onChange={ ( value ) =>
							setAttributes( { label: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				{ fromLoop && (
					<InnerBlocks
						allowedBlocks={ [ 'core/query' ] }
						templateLock="insert"
					/>
				) }
				{ isEmpty && (
					<p>
						{ __(
							'Choose at least one content type in the block’s settings.',
							'galerio-blocks'
						) }
					</p>
				) }
				{ ! fromLoop && ! isEmpty && (
					<Disabled>
						<ServerSideRender
							block="galerio/carousel"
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
