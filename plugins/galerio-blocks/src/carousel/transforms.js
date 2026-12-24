/**
 * Transforms between the carousel and a Query Loop, and from two prototype
 * blocks it replaces: the Post Slider (`post-slider-block/slider`) and the Query
 * Carousel (`custom/query-carousel`), while their plugins are active.
 */
import { createBlock } from '@wordpress/blocks';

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
 * Build a Query Loop equivalent to a carousel's own query. Items use the
 * carousel's slide part, the theme's card for the type, or an image and title.
 *
 * @param {Object} attributes Carousel's attributes.
 * @return {Object} A core/query block.
 */
function queryFromCarousel( attributes ) {
	const query = {
		perPage: attributes.perPage,
		pages: 0,
		offset: 0,
		postType: attributes.postType,
		order: attributes.order,
		orderBy:
			attributes.orderBy === 'post__in' ? 'date' : attributes.orderBy,
		author: '',
		search: '',
		exclude: [],
		sticky: '',
		inherit: false,
	};

	if ( attributes.taxonomy && attributes.terms.length ) {
		// WordPress 7.0 format, required by the editor.
		query.taxQuery = {
			include: { [ attributes.taxonomy ]: attributes.terms },
		};
	}

	const extra = {};
	if ( attributes.related ) {
		query.galerioRelated = attributes.related;
		extra.galerioRelatedOrder = relatedOrder( attributes.orderBy );
	}

	const cards = window.galerioQueryVariations?.cards ?? {};
	const part = attributes.slidePart || cards[ attributes.postType ];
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

	return createBlock( 'core/query', { query, ...extra }, [
		createBlock(
			'core/post-template',
			{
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

				return createBlock(
					'galerio/carousel',
					{
						source: 'loop',
						slidesPerView: Math.min( columns, 6 ),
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
			// manually selected items, which have no Query Loop equivalent.
			type: 'block',
			blocks: [ 'core/query' ],
			isMatch: ( attributes, block ) =>
				attributes.source === 'loop'
					? !! block?.innerBlocks?.some(
							( inner ) => inner.name === 'core/query'
						)
					: ! attributes.postIds.length,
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
