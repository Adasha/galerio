<?php
/**
 * Theme functions for swansea.art, a Galerio child theme.
 *
 * @package Swansea_Art
 */

/**
 * Enqueue the stylesheet after Galerio's. Block themes do not load a child
 * theme's style.css automatically.
 */
function swansea_art_enqueue_styles() {
	$theme = wp_get_theme();
	wp_enqueue_style( 'swansea-art', get_stylesheet_uri(), array( 'global-styles' ), $theme->get( 'Version' ) );
}
add_action( 'wp_enqueue_scripts', 'swansea_art_enqueue_styles' );

/**
 * Load the stylesheet in the editor.
 */
function swansea_art_editor_styles() {
	add_editor_style( 'style.css' );
}
add_action( 'after_setup_theme', 'swansea_art_editor_styles' );

/**
 * Register swansea.art's profile review checklist. Private and limited to
 * editors.
 *
 * To review: Galerio Review may make these fields redundant.
 *
 * @param Galerio\Core\Fields\Registry $registry Field registry.
 */
function swansea_art_review_fields( $registry ) {
	$registry->register_group( 'profile', 'review', __( 'Review', 'swansea-art' ) );

	$registry->register(
		'profile.edited_bio',
		array(
			'group'  => 'review',
			'unit'   => 'review',
			'roles'  => array( 'administrator', 'editor' ),
			'type'   => 'boolean',
			'label'  => __( 'Edited bio', 'swansea-art' ),
			'public' => false,
		)
	);
	$registry->register(
		'profile.edited_gallery',
		array(
			'group'  => 'review',
			'unit'   => 'review',
			'roles'  => array( 'administrator', 'editor' ),
			'type'   => 'boolean',
			'label'  => __( 'Edited gallery', 'swansea-art' ),
			'public' => false,
		)
	);
	$registry->register(
		'profile.editing_comments',
		array(
			'group'  => 'review',
			'unit'   => 'review',
			'roles'  => array( 'administrator', 'editor' ),
			'type'   => 'textarea',
			'label'  => __( 'Editing comments', 'swansea-art' ),
			'public' => false,
		)
	);
}
add_action( 'galerio_register_fields', 'swansea_art_review_fields' );

/**
 * Open images in Kadence's Advanced Gallery in its lightbox by default,
 * consistent with Galerio's galleries.
 *
 * @param array $block Parsed block.
 * @return array
 */
function swansea_art_kadence_gallery_lightbox( $block ) {
	if ( 'kadence/advancedgallery' !== $block['blockName'] || ! function_exists( 'galerio_lightbox_post_types' ) || ! in_array( get_post_type(), galerio_lightbox_post_types(), true ) ) {
		return $block;
	}

	$attrs = $block['attrs'];

	if ( ! empty( $attrs['lightbox'] ) && 'none' !== $attrs['lightbox'] ) {
		return $block;
	}

	// Images with other link targets are unchanged.
	if ( isset( $attrs['linkTo'] ) && ! in_array( $attrs['linkTo'], array( 'none', 'media' ), true ) ) {
		return $block;
	}

	$block['attrs']['linkTo']   = 'media';
	$block['attrs']['lightbox'] = 'magnific';

	return $block;
}
add_filter( 'render_block_data', 'swansea_art_kadence_gallery_lightbox' );
