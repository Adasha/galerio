<?php
/**
 * Title: Profile card details
 * Slug: galerio/card-details-profile
 * Inserter: no
 * Description: A profile’s name, roles and groups. Every card design shows these details for its type.
 *
 * @package Galerio
 */

?>
<!-- wp:group {"metadata":{"name":"Details"},"className":"galerio-card-details","style":{"spacing":{"blockGap":"var:preset|spacing|10"}},"layout":{"type":"flex","orientation":"vertical","flexWrap":"nowrap"}} -->
<div class="wp-block-group galerio-card-details"><!-- wp:post-title {"level":2,"isLink":true,"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} /-->

<!-- wp:group {"metadata":{"name":"Terms"},"className":"galerio-card-terms","style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group galerio-card-terms"><!-- wp:post-terms {"term":"galerio_role","separator":" · "} /-->

<!-- wp:post-terms {"term":"galerio_group","separator":" · "} /--></div>
<!-- /wp:group -->

<!-- wp:read-more {"content":<?php galerio_theme_attr( galerio_theme_text( /* translators: Button on a card. Keep {profile} as it is: it becomes this site's name for a profile. */ __( 'View {profile}', 'galerio' ) ) ); ?>,"className":"wp-element-button"} /--></div>
<!-- /wp:group -->
