<?php
/**
 * Title: Standard cards
 * Slug: galerio/query-card
 * Categories: galerio-cards
 * Block Types: core/query, core/query/galerio/list, core/query/galerio/list-by-date
 * Viewport Width: 1000
 * Description: A list of cards in their content type’s own design, as in its archive.
 *
 * @package Galerio
 */

?>
<!-- wp:query {"query":{"perPage":9,"pages":0,"offset":0,"postType":"galerio_work","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false},"metadata":{"galerioCards":true}} -->
<div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:template-part {"slug":"card","tagName":"div"} /-->
<!-- /wp:post-template -->

<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'Nothing to show yet.', 'galerio' ); ?></p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results --></div>
<!-- /wp:query -->
