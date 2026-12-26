<?php
/**
 * Title: Card details (matches each item’s type)
 * Slug: galerio/card-details
 * Inserter: no
 * Description: The words on a card: the title and a link. Items with their own type’s details, such as card-details-work, show those instead.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Details"},"className":"galerio-card-details","style":{"spacing":{"blockGap":"var:preset|spacing|10"}},"layout":{"type":"flex","orientation":"vertical","flexWrap":"nowrap"}} -->
<div class="wp-block-group galerio-card-details"><!-- wp:post-title {"level":2,"isLink":true,"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} /-->

<!-- wp:read-more {"content":<?php galerio_theme_attr( /* translators: Button on a card. */ __( 'View', 'galerio' ) ); ?>,"className":"wp-element-button"} /--></div>
<!-- /wp:group -->
