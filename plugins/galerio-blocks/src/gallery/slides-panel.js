/**
 * Settings of the slideshow and filmstrip layouts.
 */
import { __ } from '@wordpress/i18n';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

export default function SlidesPanel( { attributes, setAttributes } ) {
	const {
		layout,
		perView,
		transition,
		loop,
		autoplay,
		interval,
		showArrows,
		navigation,
		label,
	} = attributes;
	const slideshow = layout === 'slideshow';
	const fade = slideshow && transition === 'fade';
	const thumbnails = slideshow && ( fade || perView === 1 );

	return (
		<PanelBody
			title={
				slideshow
					? __( 'Slideshow', 'galerio-blocks' )
					: __( 'Filmstrip', 'galerio-blocks' )
			}
		>
			{ slideshow && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Transition', 'galerio-blocks' ) }
					value={ transition }
					options={ [
						{
							label: __( 'Slide', 'galerio-blocks' ),
							value: 'slide',
						},
						{
							label: __( 'Fade', 'galerio-blocks' ),
							value: 'fade',
						},
					] }
					onChange={ ( value ) =>
						setAttributes( { transition: value } )
					}
				/>
			) }
			{ slideshow && ! fade && (
				<RangeControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Images in view', 'galerio-blocks' ) }
					help={
						perView > 1
							? __(
									'Tablets show two. Phones show one and the edge of the next.',
									'galerio-blocks'
								)
							: undefined
					}
					value={ perView }
					onChange={ ( value ) =>
						setAttributes( { perView: value } )
					}
					min={ 1 }
					max={ 6 }
				/>
			) }
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Go back to the start after the last image',
					'galerio-blocks'
				) }
				checked={ loop }
				onChange={ ( value ) => setAttributes( { loop: value } ) }
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Play automatically', 'galerio-blocks' ) }
				help={ __(
					'Visitors get a pause button. Waits while the pointer is over the images, and starts paused for visitors who prefer less motion.',
					'galerio-blocks'
				) }
				checked={ autoplay }
				onChange={ ( value ) => setAttributes( { autoplay: value } ) }
			/>
			{ autoplay && (
				<RangeControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Seconds between moves', 'galerio-blocks' ) }
					value={ interval / 1000 }
					onChange={ ( value ) =>
						setAttributes( { interval: value * 1000 } )
					}
					min={ 2 }
					max={ 30 }
					step={ 0.5 }
				/>
			) }
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Show arrows', 'galerio-blocks' ) }
				checked={ showArrows }
				onChange={ ( value ) => setAttributes( { showArrows: value } ) }
			/>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Below the images', 'galerio-blocks' ) }
				value={
					navigation === 'thumbnails' && ! thumbnails
						? 'dots'
						: navigation
				}
				options={ [
					{
						label: __( 'Dots', 'galerio-blocks' ),
						value: 'dots',
					},
					...( thumbnails
						? [
								{
									label: __( 'Thumbnails', 'galerio-blocks' ),
									value: 'thumbnails',
								},
							]
						: [] ),
					{
						label: __( 'Nothing', 'galerio-blocks' ),
						value: 'none',
					},
				] }
				onChange={ ( value ) => setAttributes( { navigation: value } ) }
			/>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Name for screen readers', 'galerio-blocks' ) }
				help={ __(
					'For example “Installation views”. Leave empty for “Images”.',
					'galerio-blocks'
				) }
				value={ label }
				onChange={ ( value ) => setAttributes( { label: value } ) }
			/>
		</PanelBody>
	);
}
