<?php
/**
 * Title: Further reading (matches each item’s type)
 * Slug: galerio/further-reading
 * Inserter: no
 * Description: What follows an item: the latest collections and articles. Items with their own type’s part, such as further-reading-work, show that instead. Edit the template part in the Site Editor, or override parts/further-reading.html in a child theme, and every template that uses it follows.
 *
 * @package Galerio
 */

if ( galerio_theme_has_block( 'galerio/carousel' ) ) {
	galerio_carousel_row(
		/* translators: Heading above articles about the item on the page. */
		__( 'Further reading', 'galerio' ),
		array(
			'postTypes'      => array( 'galerio_collection', 'galerio_article' ),
			'excludeCurrent' => true,
		),
		3
	);
}
