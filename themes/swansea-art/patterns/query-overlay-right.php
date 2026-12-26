<?php
/**
 * Title: Overlay cards, centre right
 * Slug: swansea-art/query-overlay-right
 * Categories: galerio-cards
 * Block Types: core/query, core/query/galerio/works, core/query/galerio/profiles, core/query/galerio/collections, core/query/galerio/exhibitions
 * Viewport Width: 1000
 * Description: A list of cards with the picture filling each one, and the title and a button in a box at the centre right. Works for every content type.
 *
 * @package Swansea_Art
 */

?>
<!-- wp:query {"query":{"perPage":9,"pages":0,"offset":0,"postType":"galerio_work","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false},"metadata":{"galerioCards":true}} -->
<div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:template-part {"slug":"card-overlay-right","tagName":"div"} /-->
<!-- /wp:post-template -->

<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'Nothing to show yet.', 'swansea-art' ); ?></p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results --></div>
<!-- /wp:query -->
