<?php
/**
 * Title: Further reading: profile
 * Slug: galerio/further-reading-profile
 * Inserter: no
 * Description: What follows a profile: articles that mention them, then related profiles and the latest ones. Edit the template part in the Site Editor, or override parts/further-reading-profile.html in a child theme, and every template that uses it follows.
 *
 * @package Galerio
 */

galerio_further_reading( 'profile.article_mentions', /* translators: Heading above articles about the item on the page. */ __( 'Further reading', 'galerio' ), 3 );
galerio_further_reading( 'profile.related_profiles', galerio_theme_text( /* translators: Keep {profiles} as it is: it becomes this site's name for its profiles. */ __( 'More {profiles}', 'galerio' ) ), 4, true );
