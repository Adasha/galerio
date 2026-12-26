/**
 * The Carousel block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import Edit from './edit';
import save from './save';
import transforms from './transforms';
import './style.scss';
import './editor.scss';

// New carousels use the theme's card design. Set by Carousel_Block::editor_data().
const card = window.galerioCarousel?.card;
const variations = card
	? [
			{
				name: 'cards',
				title: __( 'Galerio Carousel', 'galerio-blocks' ),
				attributes: { slidePart: card, height: '' },
				isDefault: true,
				scope: [ 'inserter' ],
			},
		]
	: [];

registerBlockType( metadata.name, {
	edit: Edit,
	save,
	transforms,
	variations,
} );
