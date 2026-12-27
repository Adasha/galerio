<?php
/**
 * Title: Feature
 * Slug: galerio/template-article-feature
 * Inserter: no
 * Description: A long read: the title and standfirst over a tall picture, then the text in one narrow column with nothing beside it. Used by the wp-custom-template-article-feature template; a child theme can override this pattern alone.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"tagName":"main","metadata":{"name":"Main"},"layout":{"type":"default"}} -->
<main class="wp-block-group"><!-- wp:cover {"useFeaturedImage":true,"customGradient":"linear-gradient(0deg,rgba(0,0,0,0.85) 0%,rgba(0,0,0,0.6) 55%,rgba(0,0,0,0) 100%)","minHeight":80,"minHeightUnit":"vh","contentPosition":"bottom center","className":"galerio-feature","style":{"color":{"text":"#ffffff"},"elements":{"link":{"color":{"text":"#ffffff"}}}},"layout":{"type":"constrained","contentSize":"44rem"}} -->
<div class="wp-block-cover has-custom-content-position is-position-bottom-center galerio-feature has-text-color has-link-color" style="color:#ffffff;min-height:80vh"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-100 has-background-dim has-background-gradient" style="background:linear-gradient(0deg,rgba(0,0,0,0.85) 0%,rgba(0,0,0,0.6) 55%,rgba(0,0,0,0) 100%)"></span><div class="wp-block-cover__inner-container"><!-- wp:post-terms {"term":"galerio_article_category","fontSize":"small"} /-->

<!-- wp:post-title {"level":1,"style":{"spacing":{"margin":{"top":"0"}},"typography":{"fontSize":"clamp(1.75rem, 1rem + 3.5vw, 4rem)","lineHeight":"1.1"}}} /-->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"article.standfirst"}}}},"fontSize":"large"} -->
<p class="has-large-font-size"></p>
<!-- /wp:paragraph --></div></div>
<!-- /wp:cover -->

<!-- wp:group {"metadata":{"name":"Byline"},"style":{"spacing":{"margin":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained","contentSize":"40rem"}} -->
<div class="wp-block-group" style="margin-top:var(--wp--preset--spacing--50);margin-bottom:var(--wp--preset--spacing--50)"><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"article.authors","prefix":<?php galerio_theme_attr( /* translators: Before the author's name. */ __( 'By ', 'galerio' ) ); ?>}}}},"fontSize":"medium"} -->
<p class="has-medium-font-size"></p>
<!-- /wp:paragraph -->

<!-- wp:post-date {"fontSize":"small"} /--></div>
<!-- /wp:group -->

<!-- wp:post-content {"fontSize":"medium","layout":{"type":"constrained","contentSize":"40rem","wideSize":"60rem"}} /-->

<!-- wp:template-part {"slug":"further-reading-article","tagName":"div"} /--></main>
<!-- /wp:group -->
