/**
 * The carousel's content settings, including those saved before a carousel could
 * show several content types.
 */

/**
 * Content types and their filters. Same as Carousel_Block::content().
 *
 * @param {Object} attributes Block attributes.
 * @return {{postTypes: string[], filters: Object}} Post types, and filters by post type.
 */
export function getContent( attributes ) {
	const { postTypes, filters, postType, taxonomy, terms } = attributes;

	if ( postTypes ) {
		return { postTypes, filters };
	}

	return {
		postTypes: [ postType ],
		filters: taxonomy ? { [ postType ]: { taxonomy, terms } } : {},
	};
}

/**
 * Whether content can be ordered by opening or closing date: collections alone
 * have them.
 *
 * @param {string[]} postTypes Post types.
 * @return {boolean} Whether it can.
 */
export function hasDateOrders( postTypes ) {
	return postTypes.length === 1 && postTypes[ 0 ] === 'galerio_collection';
}

/**
 * Starting order for content. Collections filtered by date are in date order, as
 * in a Galerio List: past ones by closing date, others by opening date.
 *
 * @param {Object}   content           Content settings.
 * @param {string[]} content.postTypes Post types.
 * @param {Object}   content.filters   Filters by post type.
 * @return {{orderBy: string, order: string}} Order.
 */
function startingOrder( { postTypes, filters } ) {
	const dates =
		hasDateOrders( postTypes ) && filters[ postTypes[ 0 ] ]?.dates;

	if ( ! dates ) {
		return { orderBy: 'date', order: 'desc' };
	}
	return dates === 'past'
		? { orderBy: 'end_date', order: 'desc' }
		: { orderBy: 'start_date', order: 'asc' };
}

/**
 * Order after a change of content. It follows the content until another is
 * chosen.
 *
 * @param {Object} attributes Block attributes, before the change.
 * @param {Object} content    New content settings.
 * @return {{orderBy: string, order: string}} Order.
 */
export function followingOrder( attributes, content ) {
	const { orderBy, order } = attributes;
	const starting = startingOrder( getContent( attributes ) );
	const isStarting = orderBy === starting.orderBy && order === starting.order;
	const isUnavailable =
		[ 'start_date', 'end_date' ].includes( orderBy ) &&
		! hasDateOrders( content.postTypes );

	return isStarting || isUnavailable
		? startingOrder( content )
		: { orderBy, order };
}

/**
 * Attributes that store content settings, replacing the older ones.
 *
 * @param {Object}   content           Content settings.
 * @param {string[]} content.postTypes Post types.
 * @param {Object}   content.filters   Filters by post type.
 * @return {Object} Attributes.
 */
export function contentAttributes( { postTypes, filters } ) {
	return {
		postTypes,
		filters: Object.fromEntries(
			Object.entries( filters ).filter( ( [ type ] ) =>
				postTypes.includes( type )
			)
		),
		postType: undefined,
		taxonomy: undefined,
		terms: undefined,
	};
}
