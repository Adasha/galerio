<?php
/**
 * The Gallery block.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the `galerio/gallery` block.
 *
 * Images come from an image-list field of the current item, read through Galerio
 * Core, or from a selection in the block. Layouts are grid, masonry, tiles,
 * mosaic and linear, with captions and a lightbox. Images link to the full-size file, so JavaScript
 * is optional.
 */
final class Gallery_Block {

	/**
	 * Aspect ratios for cropping. "auto" disables cropping.
	 */
	const RATIOS = array( 'auto', '1', '4/3', '3/4', '3/2', '2/3', '16/9', '9/16' );

	/**
	 * Works fields of the content types whose galleries include works by default.
	 */
	const WORKS = array(
		'galerio_collection' => 'collection.works',
		'galerio_profile'    => 'profile.works',
	);

	/**
	 * Layouts.
	 */
	const LAYOUTS = array( 'grid', 'masonry', 'tiles', 'mosaic', 'linear' );

	/**
	 * Layouts that can crop, with their default aspect ratio.
	 */
	const CROPPED = array(
		'grid'   => '1',
		'mosaic' => '1',
		'linear' => 'auto',
	);

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
	}

	/**
	 * Register the block from its compiled metadata.
	 */
	public static function register() {
		$dir = GALERIO_BLOCKS_DIR . 'build/gallery';

		if ( ! file_exists( $dir . '/block.json' ) ) {
			return;
		}

		register_block_type( $dir, array( 'render_callback' => array( __CLASS__, 'render' ) ) );
		wp_set_script_translations( 'galerio-gallery-editor-script', 'galerio-blocks', GALERIO_BLOCKS_DIR . 'languages' );
	}

	/**
	 * Image-list fields, when Galerio Core is active.
	 *
	 * @return array[] Each with `key`, `label`, `postType` and `typeLabel`.
	 */
	public static function fields() {
		if ( ! function_exists( 'galerio_fields' ) ) {
			return array();
		}

		$fields = array();
		$types  = \Galerio\Core\Fields\Registry::OBJECTS;

		foreach ( galerio_fields()->all() as $field ) {
			if ( 'image' === $field->type && $field->multiple && $field->public && isset( $types[ $field->object ] ) ) {
				$type     = get_post_type_object( $types[ $field->object ] );
				$fields[] = array(
					'key'       => $field->key,
					'label'     => $field->label,
					'postType'  => $types[ $field->object ],
					'typeLabel' => $type ? $type->labels->name : $types[ $field->object ],
				);
			}
		}

		return $fields;
	}

	/**
	 * Pass the image-list fields, and texts with the site's content type names, to
	 * the editor script.
	 */
	public static function editor_data() {
		$data = array( 'fields' => self::fields() );

		if ( function_exists( 'galerio_expand_names' ) ) {
			$data['labels'] = array_map(
				'galerio_expand_names',
				array(
					/* translators: Keep {works} as it is: it becomes this site's name for works. */
					'withWorks'     => __( 'Images and {works}', 'galerio-blocks' ),
					/* translators: Keep {collection} and {work} as they are: they become this site's names for a collection and a work. */
					'withWorksHelp' => __( 'The {collection}’s images, then the definitive or featured image of each {work}.', 'galerio-blocks' ),
					'works'         => '{Works}',
					/* translators: Keep {work} as it is: it becomes this site's name for a work. */
					'worksHelp'     => __( 'The definitive or featured image of each {work}.', 'galerio-blocks' ),
					/* translators: Keep {Collections}, {profiles} and {works} as they are: they become this site's names for collections, profiles and works. */
					'anyItemHelp'   => __( 'The images of the item being shown. {Collections} and {profiles} include their {works}.', 'galerio-blocks' ),
				)
			);
		}

		wp_add_inline_script(
			'galerio-gallery-editor-script',
			'window.galerioGallery = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * Field a gallery reads: the selected one, or the first image list of the
	 * current item's type.
	 *
	 * @param string $key       Selected field key, or empty.
	 * @param string $post_type Current item's post type.
	 * @return string Field key, or empty for none.
	 */
	public static function field_for( $key, $post_type ) {
		$fields = self::fields();

		foreach ( $fields as $field ) {
			if ( $key === $field['key'] ) {
				return $key;
			}
		}

		foreach ( $fields as $field ) {
			if ( '' === $key && $post_type === $field['postType'] ) {
				return $field['key'];
			}
		}

		return '';
	}

	/**
	 * Images of the works of a collection or profile: each work's definitive image,
	 * or its featured image.
	 *
	 * @param int $post_id Current item.
	 * @return int[] Empty for other content types.
	 */
	private static function work_images( $post_id ) {
		$post_type = get_post_type( $post_id );

		if ( ! isset( self::WORKS[ $post_type ] ) || ! function_exists( 'galerio_get_related' ) ) {
			return array();
		}

		$ids = array();

		foreach ( galerio_get_related( self::WORKS[ $post_type ], $post_id ) as $work ) {
			$image = (int) galerio_get_field( 'work.definitive_image', $work );
			$ids[] = $image && wp_attachment_is_image( $image ) ? $image : (int) get_post_thumbnail_id( $work );
		}

		return $ids;
	}

	/**
	 * The gallery's image IDs, in display order.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $post_id    Current item.
	 * @return int[]
	 */
	public static function image_ids( $attributes, $post_id ) {
		$ids = array();

		if ( 'media' === $attributes['source'] ) {
			$ids = (array) $attributes['ids'];
		} elseif ( $post_id ) {
			$key = self::field_for( $attributes['field'], get_post_type( $post_id ) );
			$ids = $key ? (array) galerio_get_field( $key, $post_id ) : array();

			if ( '' === $attributes['field'] ) {
				$ids = array_merge( $ids, self::work_images( $post_id ) );
			}
		}

		$ids = array_values(
			array_filter(
				array_unique( array_map( 'absint', $ids ) ),
				function ( $id ) {
					return wp_attachment_is_image( $id );
				}
			)
		);

		$shuffle = 'random' === $attributes['order'];

		// Automatic order follows the collection's "Shuffle images" switch.
		if ( 'auto' === $attributes['order'] && $post_id && 'galerio_collection' === get_post_type( $post_id ) && function_exists( 'galerio_get_field' ) ) {
			$shuffle = (bool) galerio_get_field( 'collection.shuffle_images', $post_id );
		}

		if ( $shuffle ) {
			shuffle( $ids );
		}

		/**
		 * Filters a gallery's images.
		 *
		 * @param int[] $ids        Attachment IDs, in display order.
		 * @param array $attributes Block attributes.
		 * @param int   $post_id    Current item, or 0.
		 */
		return apply_filters( 'galerio_gallery_images', $ids, $attributes, $post_id );
	}

	/**
	 * Render the block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Inner content (unused).
	 * @param WP_Block $block      Block instance.
	 * @return string Empty when there are no images.
	 */
	public static function render( $attributes, $content, $block ) {
		$attributes = wp_parse_args( $attributes, self::defaults() );
		$post_id    = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
		$ids        = self::image_ids( $attributes, $post_id );

		if ( ! $ids ) {
			return self::in_editor() ? '<p>' . esc_html__( 'No images to show yet.', 'galerio-blocks' ) . '</p>' : '';
		}

		$layout  = in_array( $attributes['layout'], self::LAYOUTS, true ) ? $attributes['layout'] : 'grid';
		$columns = 'linear' === $layout ? 1 : max( self::min_columns( $layout ), min( 8, (int) $attributes['columns'] ) );
		$ratio   = self::ratio( $attributes['aspectRatio'], $layout );
		$gap     = self::gap( $attributes, 'galerio/gallery' );
		$radius  = self::radius( $attributes );
		$classes = array( 'is-layout-' . $layout );
		$style   = '--galerio-gallery-columns:' . $columns . ';';

		if ( 'auto' !== $ratio ) {
			$classes[] = 'is-cropped';
			$style    .= '--galerio-gallery-ratio:' . $ratio . ';';
		}

		if ( '' !== $gap ) {
			$classes[] = 'has-gap';
			$style    .= '--galerio-gallery-gap:' . $gap . ';';
		}

		if ( '' !== $radius ) {
			$classes[] = 'has-radius';
			$style    .= '--galerio-gallery-radius:' . $radius . ';';
		}

		if ( $attributes['lightbox'] ) {
			$classes[] = 'has-lightbox';
		}

		$items = '';
		foreach ( self::arrange( $ids, $layout, $columns ) as $id => $place ) {
			$items .= self::item( $id, $place, $attributes );
		}

		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => implode( ' ', $classes ),
				'style' => $style,
			)
		);

		$labels = array(
			'dialog' => __( 'Image viewer', 'galerio-blocks' ),
			'close'  => __( 'Close', 'galerio-blocks' ),
			'prev'   => __( 'Previous image', 'galerio-blocks' ),
			'next'   => __( 'Next image', 'galerio-blocks' ),
			/* translators: 1: image number, 2: number of images. */
			'count'  => __( '%1$d of %2$d', 'galerio-blocks' ),
		);

		return sprintf(
			'<div %1$s%2$s><ul class="wp-block-galerio-gallery__items">%3$s</ul></div>',
			$wrapper,
			$attributes['lightbox'] ? ' data-galerio-lightbox="' . esc_attr( wp_json_encode( $labels ) ) . '"' : '',
			$items
		);
	}

	/**
	 * Fewest columns a layout works with.
	 *
	 * @param string $layout Layout.
	 * @return int
	 */
	private static function min_columns( $layout ) {
		return in_array( $layout, array( 'tiles', 'mosaic' ), true ) ? 2 : 1;
	}

	/**
	 * Each image's place in the layout. Tiles and mosaics have a second
	 * arrangement for phones, with two columns.
	 *
	 * @param int[]  $ids     Attachment IDs.
	 * @param string $layout  Layout.
	 * @param int    $columns Columns.
	 * @return array[] Keyed by attachment ID: `style` (inline CSS) and `sizes` (the
	 *                 image's `sizes` attribute).
	 */
	private static function arrange( $ids, $layout, $columns ) {
		$places = array();

		if ( 'tiles' === $layout ) {
			$ratios = array_map( array( __CLASS__, 'image_ratio' ), $ids );
			$wide   = Gallery_Layouts::tiles( $ratios, $columns );
			$small  = Gallery_Layouts::tiles( $ratios, 2 );

			foreach ( $ids as $i => $id ) {
				$places[ $id ] = array(
					'style' => sprintf(
						'--galerio-tile-ratio:%s;--galerio-tile-share:%s;--galerio-tile-count:%d;--galerio-tile-share-small:%s;--galerio-tile-count-small:%d',
						self::number( $ratios[ $i ] ),
						self::number( $wide[ $i ]['share'] ),
						$wide[ $i ]['count'],
						self::number( $small[ $i ]['share'] ),
						$small[ $i ]['count']
					),
					'sizes' => self::sizes( $wide[ $i ]['share'], $small[ $i ]['share'] ),
				);
			}

			return $places;
		}

		if ( 'mosaic' === $layout ) {
			$wide  = Gallery_Layouts::mosaic( count( $ids ), $columns );
			$small = Gallery_Layouts::mosaic( count( $ids ), 2 );

			foreach ( $ids as $i => $id ) {
				$places[ $id ] = array(
					'style' => sprintf(
						'--galerio-tile-columns:%d;--galerio-tile-rows:%d;--galerio-tile-columns-small:%d;--galerio-tile-rows-small:%d',
						$wide[ $i ]['columns'],
						$wide[ $i ]['rows'],
						$small[ $i ]['columns'],
						$small[ $i ]['rows']
					),
					'sizes' => self::sizes( $wide[ $i ]['columns'] / $columns, $small[ $i ]['columns'] / 2 ),
				);
			}

			return $places;
		}

		return array_fill_keys(
			$ids,
			array(
				'style' => '',
				'sizes' => 1 === $columns ? '100vw' : self::sizes( 1 / $columns, 0.5 ),
			)
		);
	}

	/**
	 * An image's width divided by its height.
	 *
	 * @param int $id Attachment ID.
	 * @return float 1 if unknown.
	 */
	private static function image_ratio( $id ) {
		$image = wp_get_attachment_image_src( $id, 'full' );

		return $image && $image[1] && $image[2] ? $image[1] / $image[2] : 1.0;
	}

	/**
	 * A number for CSS, rounded down so that shares don't exceed a full row.
	 *
	 * @param float $number Number.
	 * @return string
	 */
	private static function number( $number ) {
		return number_format( floor( $number * 100000 ) / 100000, 5, '.', '' );
	}

	/**
	 * An image's `sizes` attribute.
	 *
	 * @param float $wide  Fraction of the width it takes up.
	 * @param float $small The same, on phones.
	 * @return string
	 */
	private static function sizes( $wide, $small ) {
		return sprintf( '(max-width: 781px) %dvw, %dvw', ceil( 100 * $small ), ceil( 100 * $wide ) );
	}

	/**
	 * Aspect ratio that images are cropped to.
	 *
	 * @param string $ratio  Selected ratio, or empty for the layout's default.
	 * @param string $layout Layout.
	 * @return string Ratio, or "auto" for no cropping.
	 */
	private static function ratio( $ratio, $layout ) {
		if ( ! isset( self::CROPPED[ $layout ] ) ) {
			return 'auto';
		}

		// A mosaic's images always fill their tiles.
		if ( ! in_array( $ratio, self::RATIOS, true ) || ( 'mosaic' === $layout && 'auto' === $ratio ) ) {
			return self::CROPPED[ $layout ];
		}

		return $ratio;
	}

	/**
	 * Space between a gallery's images or a carousel's slides: the block's own, or
	 * the one set for all blocks of its type in Styles.
	 *
	 * WordPress only outputs block spacing for blocks with layout support.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $block_name Block type.
	 * @return string CSS length, or empty for the stylesheet's default.
	 */
	public static function gap( $attributes, $block_name ) {
		$gap = $attributes['style']['spacing']['blockGap'] ?? null;

		if ( null === $gap || '' === $gap ) {
			$gap = wp_get_global_styles( array( 'spacing', 'blockGap' ), array( 'block_name' => $block_name ) );
		}

		if ( is_array( $gap ) ) {
			$gap = $gap['top'] ?? '';
		}

		$gap = self::css_value( $gap );

		// calc() needs a unit.
		return '0' === $gap ? '0px' : $gap;
	}

	/**
	 * Corner radius of the images. A radius set in Styles is output by WordPress.
	 *
	 * @param array $attributes Block attributes.
	 * @return string CSS border-radius value, or empty.
	 */
	private static function radius( $attributes ) {
		$radius = $attributes['style']['border']['radius'] ?? '';

		if ( ! is_array( $radius ) ) {
			return self::css_value( $radius );
		}

		$corners = array();
		foreach ( array( 'topLeft', 'topRight', 'bottomRight', 'bottomLeft' ) as $corner ) {
			$value     = self::css_value( $radius[ $corner ] ?? '' );
			$corners[] = '' === $value ? '0' : $value;
		}

		return array_filter( $corners ) ? implode( ' ', $corners ) : '';
	}

	/**
	 * A block style value as CSS, with presets as custom properties.
	 *
	 * @param mixed $value Value, e.g. "1rem" or "var:preset|spacing|30".
	 * @return string CSS value, or empty if invalid.
	 */
	private static function css_value( $value ) {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		if ( preg_match( '/^var:preset\|([a-z-]+)\|([\w-]+)$/', $value, $preset ) ) {
			return 'var(--wp--preset--' . $preset[1] . '--' . _wp_to_kebab_case( $preset[2] ) . ')';
		}

		return preg_match( '/^[\w.%+*\/(), -]+$/', $value ) && ! str_contains( $value, '/*' ) ? $value : '';
	}

	/**
	 * Render an image.
	 *
	 * @param int   $id         Attachment ID.
	 * @param array $place      Place in the layout, from arrange().
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function item( $id, $place, $attributes ) {
		$image = wp_get_attachment_image(
			$id,
			$attributes['imageSize'],
			false,
			array(
				'class' => 'wp-block-galerio-gallery__image',
				'sizes' => $place['sizes'],
			)
		);

		if ( ! $image ) {
			return '';
		}

		$full    = wp_get_attachment_image_src( $id, 'full' );
		$caption = self::caption( $id, $attributes['caption'] );

		if ( $full ) {
			$image = sprintf(
				'<a class="wp-block-galerio-gallery__link" href="%1$s" data-width="%2$d" data-height="%3$d">%4$s</a>',
				esc_url( $full[0] ),
				(int) $full[1],
				(int) $full[2],
				$image
			);
		}

		return sprintf(
			'<li class="wp-block-galerio-gallery__item"%3$s><figure class="wp-block-galerio-gallery__figure">%1$s%2$s</figure></li>',
			$image,
			$caption ? '<figcaption class="wp-block-galerio-gallery__caption">' . $caption . '</figcaption>' : '',
			$place['style'] ? ' style="' . esc_attr( $place['style'] ) . '"' : ''
		);
	}

	/**
	 * Image caption, followed by its credit line (Galerio Core 0.23.0+).
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $kind "none", "caption" or "title".
	 * @return string HTML, or empty.
	 */
	private static function caption( $id, $kind ) {
		if ( 'none' === $kind ) {
			return '';
		}

		$caption = wp_kses_post( wp_get_attachment_caption( $id ) );
		$credit  = function_exists( 'galerio_image_credit' ) ? galerio_image_credit( $id, $caption ) : '';

		if ( 'title' === $kind ) {
			$title   = esc_html( get_the_title( $id ) );
			$caption = $title ? '<strong class="wp-block-galerio-gallery__title">' . $title . '</strong>' . ( $caption ? ' ' . $caption : '' ) : $caption;
		}

		if ( '' !== $credit ) {
			$caption .= ' <span class="wp-block-galerio-gallery__credit">' . esc_html( $credit ) . '</span>';
		}

		return trim( $caption );
	}

	/**
	 * Attribute defaults from the block metadata.
	 *
	 * @return array
	 */
	private static function defaults() {
		$defaults = array();
		$type     = \WP_Block_Type_Registry::get_instance()->get_registered( 'galerio/gallery' );

		foreach ( $type ? $type->attributes : array() as $name => $schema ) {
			if ( array_key_exists( 'default', $schema ) ) {
				$defaults[ $name ] = $schema['default'];
			}
		}

		return $defaults;
	}

	/**
	 * Whether the block is being rendered for the editor.
	 *
	 * @return bool
	 */
	private static function in_editor() {
		return wp_is_serving_rest_request() && current_user_can( 'edit_posts' );
	}
}
