<?php
/**
 * Title: Works list
 * Slug: galerio/template-collection-works-list
 * Inserter: no
 * Description: A collection’s works as a numbered list with their details and prices, like the sheet handed out at an exhibition. Prints without the menu, footer and Further reading. Used by the wp-custom-template-collection-works-list template; a child theme can override this pattern alone.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"tagName":"main","metadata":{"name":"Main"},"layout":{"type":"default"}} -->
<main class="wp-block-group"><!-- wp:post-title {"level":1} /-->

<?php if ( galerio_theme_has_block( 'galerio/exhibition-dates' ) ) : ?>
<!-- wp:galerio/exhibition-dates {"fontSize":"medium"} /-->
<?php endif; ?>

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"collection.location"}}}},"fontSize":"medium"} -->
<p class="has-medium-font-size"></p>
<!-- /wp:paragraph -->

<!-- wp:galerio/field-display {"key":"collection.description"} /-->

<!-- wp:query {"queryId":91,"query":{"perPage":100,"pages":0,"offset":0,"postType":"galerio_work","order":"desc","orderBy":"date","inherit":false,"galerioRelated":"collection.works"},"metadata":{"name":"Works list"},"className":"galerio-works-list"} -->
<div class="wp-block-query galerio-works-list"><!-- wp:post-template {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"default"}} -->
<!-- wp:group {"metadata":{"name":"Work"},"className":"galerio-works-list-item","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-works-list-item"><!-- wp:post-featured-image {"isLink":true,"aspectRatio":"1","scale":"contain","sizeSlug":"medium"} /-->

<!-- wp:group {"metadata":{"name":"Details"},"style":{"spacing":{"blockGap":"0"}},"fontSize":"small","layout":{"type":"default"}} -->
<div class="wp-block-group has-small-font-size"><!-- wp:heading {"level":2,"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.definitive_title","fallback":"title","link":true}}},"name":"Definitive title"},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}},"typography":{"textTransform":"none"}},"fontSize":"medium"} -->
<h2 class="wp-block-heading has-medium-font-size" style="margin-top:0;margin-bottom:0;text-transform:none"></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.creator"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.date_label"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.medium"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.dimensions"}}}}} -->
<p></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.price_label"}}}},"className":"galerio-works-list-price"} -->
<p class="galerio-works-list-price"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- /wp:post-template --></div>
<!-- /wp:query -->

<!-- wp:template-part {"slug":"further-reading-collection","tagName":"div"} /--></main>
<!-- /wp:group -->
