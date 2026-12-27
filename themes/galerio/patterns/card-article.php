<?php
/**
 * Title: Article card
 * Slug: galerio/card-article
 * Inserter: no
 * Description: An article in lists of articles, one to a row: its picture beside the details, or above them when the card is narrow. The Article card details part supplies the words. Edit the template part in the Site Editor, or override parts/card-article.html in a child theme, and every place that uses it follows: archives, Query Loops and Galerio Carousels.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Card"},"className":"galerio-card galerio-card-side galerio-card-article","layout":{"type":"default"}} -->
<div class="wp-block-group galerio-card galerio-card-side galerio-card-article"><!-- wp:columns {"style":{"spacing":{"padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"bottom":{"color":"var:preset|color|custom-lowlight","style":"dotted","width":"1px"}}}} -->
<div class="wp-block-columns" style="border-bottom-color:var(--wp--preset--color--custom-lowlight);border-bottom-style:dotted;border-bottom-width:1px;padding-top:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:column {"width":"33.33%"} -->
<div class="wp-block-column" style="flex-basis:33.33%"><!-- wp:post-featured-image {"isLink":true,"aspectRatio":"4/3"} /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"66.66%"} -->
<div class="wp-block-column" style="flex-basis:66.66%"><!-- wp:template-part {"slug":"card-details-article","tagName":"div"} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
