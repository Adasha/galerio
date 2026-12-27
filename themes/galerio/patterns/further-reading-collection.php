<?php
/**
 * Title: Further reading: collection
 * Slug: galerio/further-reading-collection
 * Inserter: no
 * Description: What follows a collection: articles about it, then related collections and the latest ones. Edit the template part in the Site Editor, or override parts/further-reading-collection.html in a child theme, and every template that uses it follows.
 *
 * @package Galerio
 */

galerio_further_reading( 'collection.articles', /* translators: Heading above articles about the item on the page. */ __( 'Further reading', 'galerio' ), 3 );
galerio_further_reading( 'collection.related_collections', galerio_theme_text( /* translators: Keep {collections} as it is: it becomes this site's name for its collections. */ __( 'More {collections}', 'galerio' ) ), 3, true );
