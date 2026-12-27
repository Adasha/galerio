<?php
/**
 * Title: Further reading: work
 * Slug: galerio/further-reading-work
 * Inserter: no
 * Description: What follows a work: articles about it, then related works and the latest ones. Edit the template part in the Site Editor, or override parts/further-reading-work.html in a child theme, and every template that uses it follows.
 *
 * @package Galerio
 */

galerio_further_reading( 'work.articles', /* translators: Heading above articles about the item on the page. */ __( 'Further reading', 'galerio' ), 3 );
galerio_further_reading( 'work.related_works', galerio_theme_text( /* translators: Keep {works} as it is: it becomes this site's name for its works. */ __( 'More {works}', 'galerio' ) ), 4, true );
