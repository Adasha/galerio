<?php
/**
 * Title: Single-item collection (project)
 * Slug: swansea-art/template-project
 * Inserter: no
 * Description: The main content of a collection presented as a single project, then Further reading. Used by the wp-custom-template-single-item-collection-project template.
 *
 * @package Swansea_Art
 */

?>
<!-- wp:group {"tagName":"main","metadata":{"name":"Main"},"layout":{"type":"default"}} -->
<main class="wp-block-group"><!-- wp:group {"className":"galerio-split","metadata":{"name":"Split"},"layout":{"type":"default"}} -->
<div class="wp-block-group galerio-split"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"75%"} -->
<div class="wp-block-column" style="flex-basis:75%"><!-- wp:post-content /-->

<!-- wp:galerio/field-display {"key":"collection.embeds"} /-->

<?php if ( galerio_theme_has_block( 'galerio/gallery' ) ) : ?>
<!-- wp:galerio/gallery {"field":"collection.images","layout":"linear","metadata":{"name":"Images"},"className":"galerio-template-gallery"} /-->
<?php else : ?>
<!-- wp:galerio/field-display {"key":"collection.images"} /-->
<?php endif; ?></div>
<!-- /wp:column -->

<!-- wp:column {"width":"25%","className":"is-style-stays-in-view"} -->
<div class="wp-block-column is-style-stays-in-view" style="flex-basis:25%"><!-- wp:post-title {"style":{"spacing":{"margin":{"bottom":"0"}}}} /-->

<!-- wp:post-terms {"term":"galerio_collection_category","className":"is-style-default","style":{"spacing":{"margin":{"top":"0"}}}} /-->

<?php if ( galerio_theme_has_block( 'galerio/exhibition-dates' ) ) : ?>
<!-- wp:galerio/exhibition-dates {"showStatus":true} /-->
<?php endif; ?>

<!-- wp:galerio/field-display {"key":"collection.description"} /-->

<!-- wp:separator -->
<hr class="wp-block-separator has-alpha-channel-opacity"/>
<!-- /wp:separator -->

<!-- wp:galerio/field-display {"key":"collection.notes"} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"further-reading-collection","tagName":"div"} /--></main>
<!-- /wp:group -->
