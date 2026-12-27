<?php
/**
 * Title: Portfolio
 * Slug: galerio/template-profile-portfolio
 * Inserter: no
 * Description: A creator’s works first: large, uncropped pictures in two columns under the name, with the portrait, biography and links below them. Used by the wp-custom-template-profile-portfolio template; a child theme can override this pattern alone.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"tagName":"main","metadata":{"name":"Main"},"layout":{"type":"default"}} -->
<main class="wp-block-group"><!-- wp:group {"metadata":{"name":"Name and roles"},"style":{"spacing":{"margin":{"bottom":"var:preset|spacing|60"}}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"bottom"}} -->
<div class="wp-block-group" style="margin-bottom:var(--wp--preset--spacing--60)"><!-- wp:post-title {"level":1,"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} /-->

<!-- wp:post-terms {"term":"galerio_role","separator":" ","className":"is-style-buttons"} /--></div>
<!-- /wp:group -->

<!-- wp:query {"queryId":90,"query":{"perPage":100,"pages":0,"offset":0,"postType":"galerio_work","order":"desc","orderBy":"date","inherit":false,"galerioRelated":"profile.works"},"metadata":{"name":"Works"},"className":"galerio-portfolio"} -->
<div class="wp-block-query galerio-portfolio"><!-- wp:post-template {"layout":{"type":"default"}} -->
<!-- wp:group {"metadata":{"name":"Card"},"className":"galerio-card galerio-card-stacked","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-card galerio-card-stacked"><!-- wp:post-featured-image {"isLink":true,"sizeSlug":"large","style":{"spacing":{"margin":{"top":"0","bottom":"var:preset|spacing|30"}}}} /-->

<!-- wp:template-part {"slug":"card-details","tagName":"div"} /--></div>
<!-- /wp:group -->
<!-- /wp:post-template --></div>
<!-- /wp:query -->

<!-- wp:group {"className":"galerio-split","metadata":{"name":"About"},"style":{"spacing":{"margin":{"top":"var:preset|spacing|70"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group galerio-split" style="margin-top:var(--wp--preset--spacing--70)"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"66.66%"} -->
<div class="wp-block-column" style="flex-basis:66.66%"><!-- wp:galerio/field-display {"key":"profile.portrait","showIf":"show_portrait","className":"galerio-portrait"} /-->

<!-- wp:galerio/field-display {"key":"profile.bio"} /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.33%","layout":{"type":"default"}} -->
<div class="wp-block-column" style="flex-basis:33.33%"><!-- wp:group {"metadata":{"name":"Asides"},"className":"is-style-asides","layout":{"type":"default"}} -->
<div class="wp-block-group is-style-asides"><!-- wp:galerio/field-display {"key":"profile.accolades","label":"{field}:","layout":"list"} /-->

<!-- wp:galerio/field-display {"key":"profile.represented_by","label":"{field}:"} /-->

<!-- wp:galerio/field-display {"key":"profile.links","label":<?php galerio_theme_attr( /* translators: Heading above a profile's links. */ __( 'More links:', 'galerio' ) ); ?>,"showIf":"show_links"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"further-reading-profile","tagName":"div"} /--></main>
<!-- /wp:group -->
