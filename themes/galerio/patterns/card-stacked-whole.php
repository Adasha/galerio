<?php
/**
 * Title: Stacked card, whole picture
 * Slug: galerio/card-stacked-whole
 * Inserter: no
 * Description: The whole picture in a square, above the details. Works for every content type: the Card details part supplies the words. Edits apply to every list and carousel using it.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Card"},"className":"galerio-card galerio-card-stacked galerio-card-whole","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-card galerio-card-stacked galerio-card-whole"><!-- wp:post-featured-image {"isLink":true,"aspectRatio":"1","scale":"contain","style":{"spacing":{"margin":{"top":"0","bottom":"var:preset|spacing|30"}}}} /-->

<!-- wp:template-part {"slug":"card-details","tagName":"div"} /--></div>
<!-- /wp:group -->
