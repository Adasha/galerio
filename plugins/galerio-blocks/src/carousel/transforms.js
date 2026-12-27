/**
 * Transforms between the carousel and a Query Loop, and from two prototype
 * blocks it replaces: the Post Slider (`post-slider-block/slider`) and the Query
 * Carousel (`custom/query-carousel`), while their plugins are active.
 */
import { createBlock } from '@wordpress/blocks';

import { getContent } from './content';

const POSITIONS = {
	left: 'top left',
	center: 'top center',
	right: 'top right',
	'bottom-left': 'bottom left',
	'bottom-center': 'bottom center',
	'bottom-right': 'bottom right',
};

/**
 * Convert a carousel's order to a Query Loop's `galerioRelatedOrder`.
 *
 * @param {string} orderBy Carousel's order.
 * @return {string} "saved", "random" or "query".
 */
function relatedOrder( orderBy ) {
	if ( orderBy === 'post__in' ) {
		return 'saved';
	}
	return orderBy === 'rand' ? 'random' : 'query';
}

/**
 * Build a Galerio List equivalent to a carousel's own query. Items use the
 * carousel's slide part, the theme's card for the type, or an image and title.
 *
 * @param {Object} attributes Carousel's attributes.
 * @return {Object} A core/query block.
 */
function queryFromCarousel( attributes ) {
	const { postTypes, filters } = getContent( attributes );
	const [ postType ] = postTypes;
	const { dates, availability, taxonomy, terms } = filters[ postType ] ?? {};
	// "As arranged" and collections' dates are not orders of a Query Loop. Its
	// Dates filter sorts by date by itself.
	const isDateOrder = [ 'start_date', 'end_date' ].includes(
		attributes.orderBy
	);
	const hasOrder = ! isDateOrder && attributes.orderBy !== 'post__in';
	const query = {
		perPage: attributes.perPage,
		pages: 0,
		offset: 0,
		postType,
		order: isDateOrder ? 'desc' : attributes.order,
		orderBy: hasOrder ? attributes.orderBy : 'date',
		author: '',
		search: '',
		exclude: [],
		sticky: '',
		inherit: false,
	};

	if ( taxonomy && terms?.length ) {
		// WordPress 7.0 format, required by the editor.
		query.taxQuery = { include: { [ taxonomy ]: terms } };
	}

	const extra = { namespace: 'galerio/list' };
	if ( dates ) {
		query.galerioStatus = dates;
	}
	if ( availability ) {
		query.galerioAvailability = availability;
	}
	if ( attributes.excludeCurrent ) {
		query.excludeCurrent = true;
	}
	if ( attributes.related ) {
		query.galerioRelated = attributes.related;
		extra.galerioRelatedOrder = relatedOrder( attributes.orderBy );
	}

	const cards = window.galerioQueryVariations?.cards ?? {};
	const part = attributes.slidePart || cards[ postType ];
	const item = part
		? [
				createBlock( 'core/template-part', {
					slug: part,
					tagName: 'div',
				} ),
			]
		: [
				createBlock( 'core/post-featured-image', {
					isLink: true,
					aspectRatio: '4/3',
				} ),
				createBlock( 'core/post-title', {
					isLink: true,
					level: 3,
					fontSize: 'medium',
				} ),
			];

	const blockGap = attributes.style?.spacing?.blockGap;

	return createBlock( 'core/query', { query, ...extra }, [
		createBlock(
			'core/post-template',
			{
				...( blockGap && { style: { spacing: { blockGap } } } ),
				layout: {
					type: 'grid',
					columnCount: Math.min(
						Math.max( attributes.slidesPerView, 1 ),
						3
					),
				},
			},
			item
		),
	] );
}

const transforms = {
	from: [
		{
			// Wrap the Query Loop. A grid's column count becomes the number of slides in view.
			type: 'block',
			blocks: [ 'core/query' ],
			transform: ( attributes, innerBlocks ) => {
				const template = innerBlocks.find(
					( block ) => block.name === 'core/post-template'
				);
				const layout = template?.attributes.layout;
				const columns =
					layout?.type === 'grid' ? layout.columnCount || 3 : 1;
				// The space across, where a list has two values.
				const gap = template?.attributes.style?.spacing?.blockGap;
				const blockGap = typeof gap === 'object' ? gap?.left : gap;

				return createBlock(
					'galerio/carousel',
					{
						source: 'loop',
						slidesPerView: Math.min( columns, 6 ),
						...( blockGap && { style: { spacing: { blockGap } } } ),
					},
					[ createBlock( 'core/query', attributes, innerBlocks ) ]
				);
			},
		},
		{
			type: 'block',
			blocks: [ 'post-slider-block/slider' ],
			transform: ( attributes ) =>
				createBlock( 'galerio/carousel', {
					source: 'query',
					postType: attributes.postType ?? 'post',
					perPage: attributes.numberOfPosts ?? 5,
					taxonomy: attributes.taxonomy ?? '',
					terms: attributes.selectedTerms ?? [],
					orderBy: attributes.orderBy ?? 'date',
					order: String( attributes.order ?? 'desc' ).toLowerCase(),
					imageSize: attributes.imageSize ?? 'large',
					height: `${ attributes.slideHeight ?? 520 }px`,
					contentPosition:
						POSITIONS[ attributes.contentPosition ] ?? 'top left',
					titleLevel:
						Number(
							String( attributes.headingTag ?? 'h3' ).slice( 1 )
						) || 3,
					showExcerpt: attributes.showExcerpt ?? true,
					buttonText:
						attributes.showReadMore === false
							? ''
							: ( attributes.readMoreText ?? 'Read More' ),
					// Only fade is supported, of the six original transitions.
					transition:
						attributes.transition === 'fade' ? 'fade' : 'slide',
					autoplay: attributes.autoplay ?? false,
					interval: attributes.autoplayInterval ?? 5000,
					showArrows: attributes.showNavigation ?? true,
					showDots: attributes.showDots ?? true,
				} ),
		},
		{
			type: 'block',
			blocks: [ 'custom/query-carousel' ],
			transform: ( attributes, innerBlocks ) =>
				createBlock(
					'galerio/carousel',
					{
						source: 'loop',
						transition:
							attributes.transitionEffect === 'fade'
								? 'fade'
								: 'slide',
						autoplay: attributes.autoplay ?? false,
						interval: attributes.autoplaySpeed ?? 3000,
						loop: attributes.loop ?? true,
						showArrows: attributes.showArrows ?? true,
						showDots: attributes.showDots ?? true,
					},
					innerBlocks
				),
		},
	],
	to: [
		{
			// Unwrap the carousel's Query Loop, or build one from its own query. Not offered for
			// chosen items or several content types, which a Query Loop can't show.
			type: 'block',
			blocks: [ 'core/query' ],
			isMatch: ( attributes, block ) =>
				attributes.source === 'loop'
					? !! block?.innerBlocks?.some(
							( inner ) => inner.name === 'core/query'
						)
					: ! attributes.postIds.length &&
						getContent( attributes ).postTypes.length === 1,
			transform: ( attributes, innerBlocks ) => {
				if ( attributes.source === 'loop' ) {
					const loop = innerBlocks.find(
						( block ) => block.name === 'core/query'
					);
					return createBlock(
						'core/query',
						loop.attributes,
						loop.innerBlocks
					);
				}
				return queryFromCarousel( attributes );
			},
		},
	],
};

export default transforms;
