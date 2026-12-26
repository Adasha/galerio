<?php
/**
 * Title: Overlay card
 * Slug: galerio/card-overlay
 * Inserter: no
 * Description: The picture fills the card, with the details in a box over it. Works for every content type: the Card details part supplies the words. Edits apply to every list and carousel using it.
 *
 * @package Galerio
 */

?>
<!-- wp:cover {"useFeaturedImage":true,"dimRatio":0,"isUserOverlayColor":true,"contentPosition":"bottom right","isDark":false,"className":"galerio-card galerio-card-overlay","layout":{"type":"default"}} -->
<div class="wp-block-cover is-light has-custom-content-position is-position-bottom-right galerio-card galerio-card-overlay"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-0 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:group {"metadata":{"name":"Caption"},"className":"galerio-veil galerio-card-caption","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","right":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|40"}}},"textColor":"contrast","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-veil galerio-card-caption has-contrast-color has-text-color" style="padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40)"><!-- wp:template-part {"slug":"card-details","tagName":"div"} /--></div>
<!-- /wp:group --></div></div>
<!-- /wp:cover -->
