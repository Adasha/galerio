<?php
/**
 * Title: Wall label
 * Slug: galerio/template-work-wall-label
 * Inserter: no
 * Description: A work as it hangs in a gallery: its definitive image, whole and as large as the window allows, and a small label beside it. Used by the wp-custom-template-work-wall-label template; a child theme can override this pattern alone.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"tagName":"main","metadata":{"name":"Main"},"layout":{"type":"default"}} -->
<main class="wp-block-group"><!-- wp:group {"className":"galerio-wall","metadata":{"name":"Wall"},"layout":{"type":"default"}} -->
<div class="wp-block-group galerio-wall"><!-- wp:image {"sizeSlug":"full","align":"center","metadata":{"bindings":{"url":{"source":"galerio/field","args":{"key":"work.definitive_image","fallback":"featured_image"}},"alt":{"source":"galerio/field","args":{"key":"work.definitive_image","fallback":"featured_image"}}},"name":"Definitive image"}} -->
<figure class="wp-block-image aligncenter size-full"><img alt=""/></figure>
<!-- /wp:image -->

<!-- wp:group {"className":"galerio-wall-label","metadata":{"name":"Label"},"style":{"spacing":{"blockGap":"var:preset|spacing|10","padding":{"top":"var:preset|spacing|40","right":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40"}}},"backgroundColor":"base","fontSize":"small","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-wall-label has-base-background-color has-background has-small-font-size" style="padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)"><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.creator"}}}},"style":{"typography":{"fontWeight":"700"}},"fontSize":"medium"} -->
<p class="has-medium-font-size" style="font-weight:700"></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.definitive_title","fallback":"title"}}},"name":"Definitive title"},"style":{"typography":{"fontStyle":"italic","fontWeight":"400","textTransform":"none"}},"fontSize":"medium","fontFamily":"body"} -->
<h1 class="wp-block-heading has-body-font-family has-medium-font-size" style="font-style:italic;font-weight:400;text-transform:none"></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.date_label"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.medium"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.dimensions"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.duration"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.price_label"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:galerio/field-display {"key":"work.description"} /-->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.image_credit"}}}},"textColor":"custom-lowlight","fontSize":"x-small"} -->
<p class="has-custom-lowlight-color has-text-color has-x-small-font-size"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"further-reading-work","tagName":"div"} /--></main>
<!-- /wp:group -->
