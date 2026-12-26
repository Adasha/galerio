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
 * Whether content can be ordered by opening date: collections alone have one.
 *
 * @param {string[]} postTypes Post types.
 * @return {boolean} Whether it can.
 */
export function hasOpeningDates( postTypes ) {
	return postTypes.length === 1 && postTypes[ 0 ] === 'galerio_collection';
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
