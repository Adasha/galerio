<?php
/**
 * Title: Work card details
 * Slug: galerio/card-details-work
 * Inserter: no
 * Description: A work’s title, creator, year, mediums and labels. Every card design shows these details for its type.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Details"},"className":"galerio-card-details","style":{"spacing":{"blockGap":"var:preset|spacing|10"}},"layout":{"type":"flex","orientation":"vertical","flexWrap":"nowrap"}} -->
<div class="wp-block-group galerio-card-details"><!-- wp:heading {"level":2,"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.definitive_title","fallback":"title","link":true}}}}} -->
<h2 class="wp-block-heading"></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.creator","omitCurrent":true}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"galerio/field","args":{"key":"work.date_label"}}}}} -->
<p></p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Terms"},"className":"galerio-card-terms","style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group galerio-card-terms"><!-- wp:post-terms {"term":"galerio_medium","separator":" · "} /-->

<!-- wp:post-terms {"term":"galerio_label","separator":" · "} /--></div>
<!-- /wp:group -->

<!-- wp:read-more {"content":<?php galerio_theme_attr( galerio_theme_text( /* translators: Button on a card. Keep {work} as it is: it becomes this site's name for a work. */ __( 'View {work}', 'galerio' ) ) ); ?>,"className":"wp-element-button"} /--></div>
<!-- /wp:group -->
