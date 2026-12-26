<?php
/**
 * Title: Collection card details
 * Slug: galerio/card-details-collection
 * Inserter: no
 * Description: A collection’s title, dates and categories. Every card design shows these details for its type.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Details"},"className":"galerio-card-details","style":{"spacing":{"blockGap":"var:preset|spacing|10"}},"layout":{"type":"flex","orientation":"vertical","flexWrap":"nowrap"}} -->
<div class="wp-block-group galerio-card-details"><!-- wp:post-title {"level":2,"isLink":true,"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} /-->

<!-- wp:galerio/exhibition-dates {"format":"short","showStatus":true} /-->

<!-- wp:post-terms {"term":"galerio_collection_category","separator":" · "} /-->

<!-- wp:read-more {"content":<?php galerio_theme_attr( galerio_theme_text( /* translators: Button on a card. Keep {collection} as it is: it becomes this site's name for a collection. */ __( 'View {collection}', 'galerio' ) ) ); ?>,"className":"wp-element-button"} /--></div>
<!-- /wp:group -->
