<?php
/**
 * Title: Side by side cards
 * Slug: galerio/query-side-by-side
 * Categories: galerio-cards
 * Block Types: core/query, core/query/galerio/works, core/query/galerio/profiles, core/query/galerio/collections, core/query/galerio/exhibitions
 * Viewport Width: 1000
 * Description: A list of cards with the whole picture beside the details. Works for every content type.
 *
 * @package Galerio
 */

?>
<!-- wp:query {"query":{"perPage":9,"pages":0,"offset":0,"postType":"galerio_work","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false},"metadata":{"galerioCards":true}} -->
<div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":null,"minimumColumnWidth":"32rem"}} -->
<!-- wp:template-part {"slug":"card-side-by-side","tagName":"div"} /-->
<!-- /wp:post-template -->

<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'Nothing to show yet.', 'galerio' ); ?></p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results --></div>
<!-- /wp:query -->
