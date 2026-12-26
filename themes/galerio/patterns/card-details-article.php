<?php
/**
 * Title: Article card details
 * Slug: galerio/card-details-article
 * Inserter: no
 * Description: An article’s title, standfirst, date, authors and categories. The standfirst shows where the design has room. Every card design shows these details for its type.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Details"},"className":"galerio-card-details","style":{"spacing":{"blockGap":"var:preset|spacing|10"}},"layout":{"type":"flex","orientation":"vertical","flexWrap":"nowrap"}} -->
<div class="wp-block-group galerio-card-details"><!-- wp:post-title {"level":2,"isLink":true,"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} /-->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"article.standfirst"}}}},"className":"galerio-card-standfirst"} -->
<p class="galerio-card-standfirst"></p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Date and authors"},"style":{"spacing":{"blockGap":"0.3em"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group"><!-- wp:post-date /-->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"article.authors","prefix":<?php galerio_theme_attr( /* translators: Before the author's name in a list of articles. */ __( '· by ', 'galerio' ) ); ?>}}}}} -->
<p></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:post-terms {"term":"galerio_article_category","separator":" · "} /-->

<!-- wp:read-more {"content":<?php galerio_theme_attr( galerio_theme_text( /* translators: Button on a card. Keep {article} as it is: it becomes this site's name for an article. */ __( 'Read {article}', 'galerio' ) ) ); ?>,"className":"wp-element-button"} /--></div>
<!-- /wp:group -->
