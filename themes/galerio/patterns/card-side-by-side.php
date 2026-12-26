<?php
/**
 * Title: Side by side card
 * Slug: galerio/card-side-by-side
 * Inserter: no
 * Description: The whole picture beside the details, or above them when the card is narrow. For lists. Works for every content type: the Card details part supplies the words. Edits apply to every list and carousel using it.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Card"},"className":"galerio-card galerio-card-side","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-card galerio-card-side"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:post-featured-image {"isLink":true,"aspectRatio":"auto","sizeSlug":"large"} /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:template-part {"slug":"card-details","tagName":"div"} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
