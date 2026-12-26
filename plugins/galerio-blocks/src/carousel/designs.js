/**
 * Designs a carousel's slides can use: the theme's cards, or the built-in slide.
 */
import { __ } from '@wordpress/i18n';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';

/**
 * The template part area of the Galerio theme's cards.
 */
const CARD_AREA = 'galerio-card';

/**
 * Cards for one content type, or for lists only.
 */
const NOT_OFFERED = [
	'card',
	'card-work',
	'card-profile',
	'card-collection',
	'card-article',
	'card-side-by-side',
];

/**
 * Class of a card's caption box, which can hold the arrows.
 */
const CAPTION_CLASS = 'galerio-card-caption';

/**
 * Slug of the first template part among blocks, at any depth.
 *
 * @param {Object[]} blocks Blocks.
 * @return {string|undefined} Slug.
 */
function findPart( blocks ) {
	for ( const { name, attributes, innerBlocks } of blocks ) {
		const slug =
			name === 'core/template-part'
				? attributes.slug
				: findPart( innerBlocks );
		if ( slug ) {
			return slug;
		}
	}
	return undefined;
}

/**
 * The designs to choose from, and what is known about the current one.
 *
 * With a theme that has card designs, only those are offered, along with the
 * design the carousel already had. Other themes offer the built-in slide and any
 * template part.
 *
 * @param {Object}   attributes  Block attributes.
 * @param {Object[]} innerBlocks Inner blocks: the Query Loop, if used.
 * @return {{options: Object[], isCard: boolean, hasCaption: boolean}} Options with
 * `label` and `value`; whether a template part draws the slides; and whether the
 * slides have a caption box.
 */
export function useDesigns( attributes, innerBlocks ) {
	const { source, slidePart } = attributes;
	const [ initial ] = useState( slidePart );
	const parts = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords(
				'postType',
				'wp_template_part',
				{ per_page: -1 }
			),
		[]
	);

	const fromLoop = source === 'loop';
	const find = ( slug ) => parts?.find( ( part ) => part.slug === slug );
	const cards = ( parts ?? [] ).filter(
		( part ) =>
			part.area === CARD_AREA && ! NOT_OFFERED.includes( part.slug )
	);
	const offered = cards.length
		? cards
		: ( parts ?? [] ).filter(
				( part ) => ! [ 'header', 'footer' ].includes( part.area )
			);

	const options = offered.map( ( part ) => ( {
		label: part.title?.rendered || part.slug,
		value: part.slug,
	} ) );
	options.sort( ( a, b ) => a.label.localeCompare( b.label ) );

	for ( const slug of new Set( [ slidePart, initial ] ) ) {
		if ( slug && ! options.some( ( { value } ) => value === slug ) ) {
			options.unshift( {
				label: find( slug )?.title?.rendered || slug,
				value: slug,
			} );
		}
	}
	if ( ! cards.length || ! slidePart || ! initial ) {
		options.unshift( {
			label: __( 'Built-in: image and caption', 'galerio-blocks' ),
			value: '',
		} );
	}

	// A part missing from the theme falls back to the built-in slide.
	const isCard =
		! fromLoop && !! slidePart && ( ! parts || !! find( slidePart ) );
	const part = find( fromLoop ? findPart( innerBlocks ) : slidePart );

	return {
		options,
		isCard,
		hasCaption:
			( ! fromLoop && ! isCard ) ||
			!! part?.content?.raw?.includes( CAPTION_CLASS ),
	};
}
