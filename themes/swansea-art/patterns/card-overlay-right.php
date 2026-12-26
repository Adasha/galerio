<?php
/**
 * Title: Overlay card, centre right
 * Slug: swansea-art/card-overlay-right
 * Inserter: no
 * Description: The picture fills the card, with the title and a button in a box at the centre right. Works for every content type: the Card details part supplies the words. Edits apply to every list and carousel using it.
 *
 * @package Swansea_Art
 */

?>
<!-- wp:group {"metadata":{"name":"Card"},"className":"galerio-card swansea-art-card","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-card swansea-art-card"><!-- wp:post-featured-image {"isLink":true,"sizeSlug":"full"} /-->

<!-- wp:group {"metadata":{"name":"Caption"},"className":"galerio-veil galerio-card-caption","textColor":"contrast","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-veil galerio-card-caption has-contrast-color has-text-color"><!-- wp:template-part {"slug":"card-details","tagName":"div"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
