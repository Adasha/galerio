/**
 * Layout setting: a list with a drawing of each layout.
 */
import { __ } from '@wordpress/i18n';
import { RadioControl } from '@wordpress/components';

/**
 * Each layout's name, a hint, and its images on a 48 × 32 drawing as x, y, width
 * and height. `faint` images are out of view.
 */
const LAYOUTS = [
	{
		value: 'grid',
		name: __( 'Grid', 'galerio-blocks' ),
		hint: __( 'One shape, in columns', 'galerio-blocks' ),
		images: [
			[ 5, 1, 12, 14 ],
			[ 18, 1, 12, 14 ],
			[ 31, 1, 12, 14 ],
			[ 5, 17, 12, 14 ],
			[ 18, 17, 12, 14 ],
			[ 31, 17, 12, 14 ],
		],
	},
	{
		value: 'masonry',
		name: __( 'Masonry', 'galerio-blocks' ),
		hint: __( 'Whole images, in columns', 'galerio-blocks' ),
		images: [
			[ 5, 1, 12, 9 ],
			[ 5, 12, 12, 19 ],
			[ 18, 1, 12, 17 ],
			[ 18, 20, 12, 11 ],
			[ 31, 1, 12, 12 ],
			[ 31, 15, 12, 16 ],
		],
	},
	{
		value: 'tiles',
		name: __( 'Tiles', 'galerio-blocks' ),
		hint: __( 'Whole images, in even rows', 'galerio-blocks' ),
		images: [
			[ 5, 1, 21, 14 ],
			[ 28, 1, 15, 14 ],
			[ 5, 17, 9, 14 ],
			[ 16, 17, 14, 14 ],
			[ 32, 17, 11, 14 ],
		],
	},
	{
		value: 'mosaic',
		name: __( 'Mosaic', 'galerio-blocks' ),
		hint: __( 'Large and small images', 'galerio-blocks' ),
		images: [
			[ 5, 1, 24, 30 ],
			[ 31, 1, 12, 14 ],
			[ 31, 17, 12, 14 ],
		],
	},
	{
		value: 'linear',
		name: __( 'One after another', 'galerio-blocks' ),
		hint: __( 'Full width, down the page', 'galerio-blocks' ),
		images: [
			[ 5, 1, 38, 14 ],
			[ 5, 17, 38, 14 ],
		],
	},
	{
		value: 'slideshow',
		name: __( 'Slideshow', 'galerio-blocks' ),
		hint: __( 'One or several at a time', 'galerio-blocks' ),
		images: [ [ 9, 1, 30, 23 ] ],
		arrows: true,
		dots: true,
	},
	{
		value: 'filmstrip',
		name: __( 'Filmstrip', 'galerio-blocks' ),
		hint: __( 'A row that moves sideways', 'galerio-blocks' ),
		images: [
			[ 9, 7, 17, 18 ],
			[ 28, 7, 11, 18 ],
		],
		faint: [
			[ 0, 7, 7, 18 ],
			[ 41, 7, 7, 18 ],
		],
	},
];

/**
 * Drawing of a layout.
 *
 * @param {Object}  props        Component props.
 * @param {Array[]} props.images Images in view.
 * @param {Array[]} props.faint  Images out of view.
 * @param {boolean} props.arrows Whether to draw arrows at the sides.
 * @param {boolean} props.dots   Whether to draw dots below.
 * @return {Element} SVG.
 */
function Drawing( { images, faint = [], arrows, dots } ) {
	const rect = ( [ x, y, width, height ], opacity ) => (
		<rect
			key={ `${ x }-${ y }` }
			x={ x }
			y={ y }
			width={ width }
			height={ height }
			opacity={ opacity }
		/>
	);

	return (
		<svg
			viewBox="0 0 48 32"
			width="48"
			height="32"
			fill="currentColor"
			aria-hidden="true"
			focusable="false"
		>
			{ images.map( ( image ) => rect( image, 0.6 ) ) }
			{ faint.map( ( image ) => rect( image, 0.25 ) ) }
			{ arrows && <path d="M5 9v7L1.5 12.5zM43 9v7l3.5-3.5z" /> }
			{ dots &&
				[ 18, 24, 30 ].map( ( x, index ) => (
					<circle
						key={ x }
						cx={ x }
						cy="29"
						r="1.5"
						opacity={ index ? 0.4 : 1 }
					/>
				) ) }
		</svg>
	);
}

const OPTIONS = LAYOUTS.map( ( { value, name, hint, ...drawing } ) => ( {
	value,
	label: (
		<span className="galerio-gallery-layout">
			<Drawing { ...drawing } />
			<span>
				{ name }{ ' ' }
				<span className="galerio-gallery-layout__hint">{ hint }</span>
			</span>
		</span>
	),
} ) );

export default function LayoutControl( { value, onChange } ) {
	return (
		<RadioControl
			className="galerio-gallery-layouts"
			label={ __( 'Layout', 'galerio-blocks' ) }
			selected={ value }
			options={ OPTIONS }
			onChange={ onChange }
		/>
	);
}
