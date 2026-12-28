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
 * mosaic, linear, slideshow and filmstrip, with captions and a lightbox. For the
 * lightbox, images link to the full-size file, and slides scroll, so JavaScript is
 * optional.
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
	const LAYOUTS = array( 'grid', 'masonry', 'tiles', 'mosaic', 'linear', 'slideshow', 'filmstrip' );

	/**
	 * Layouts that move sideways, with the default height of their images: at most
	 * for slideshows, exact for filmstrips. Same as in style.scss.
	 */
	const SLIDES = array(
		'slideshow' => '80vh',
		'filmstrip' => '20rem',
	);

	/**
	 * Handle of slides.js, the second view script in block.json.
	 */
	const SLIDES_SCRIPT = 'galerio-gallery-view-script-2';

	/**
	 * Widest shape of a slideshow of uncropped images. Wider images get space above
	 * and below, so that a panorama doesn't make the others small.
	 */
	const WIDEST_FRAME = 16 / 9;

	/**
	 * Layouts that can crop, with their default aspect ratio.
	 */
	const CROPPED = array(
		'grid'      => '1',
		'mosaic'    => '1',
		'linear'    => 'auto',
		'slideshow' => 'auto',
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

		$type = register_block_type( $dir, array( 'render_callback' => array( __CLASS__, 'render' ) ) );

		if ( $type ) {
			// Without slides.js, which render() adds for the layouts that need it.
			$type->view_script_handles = array_values( array_diff( $type->view_script_handles, array( self::SLIDES_SCRIPT ) ) );
		}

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
					/* translators: Keep {work} as it is: it becomes this site's name for a work. */
					'click'         => __( 'Opens the {work}’s page', 'galerio-blocks' ),
					/* translators: Keep {works} as it is: it becomes this site's name for works. */
					'clickHelp'     => __( 'For definitive and featured images of {works}. Other images do nothing.', 'galerio-blocks' ),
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
		$ids = array();

		foreach ( self::works( $post_id ) as $work ) {
			$image = (int) galerio_get_field( 'work.definitive_image', $work );
			$ids[] = $image && wp_attachment_is_image( $image ) ? $image : (int) get_post_thumbnail_id( $work );
		}

		return $ids;
	}

	/**
	 * Works of a collection or profile.
	 *
	 * @param int $post_id Current item.
	 * @return \WP_Post[] Empty for other content types.
	 */
	private static function works( $post_id ) {
		$post_type = get_post_type( $post_id );

		return isset( self::WORKS[ $post_type ] ) && function_exists( 'galerio_get_related' ) ? galerio_get_related( self::WORKS[ $post_type ], $post_id ) : array();
	}

	/**
	 * The work that each image shows, as its definitive or featured image. Works of
	 * the current item take precedence over others with the same image.
	 *
	 * @param int[] $ids     Attachment IDs.
	 * @param int   $post_id Current item, which is left out.
	 * @return int[] Work IDs, keyed by attachment ID.
	 */
	public static function works_shown( $ids, $post_id ) {
		if ( ! $ids || ! function_exists( 'galerio_fields' ) ) {
			return array();
		}

		$definitive = galerio_fields()->get( 'work.definitive_image' );
		$clauses    = array( 'relation' => 'OR' );

		foreach ( array( $definitive->source, '_thumbnail_id' ) as $key ) {
			$clauses[] = array(
				'key'     => $key,
				'value'   => $ids,
				'compare' => 'IN',
			);
		}

		$others = get_posts(
			array(
				'post_type'        => 'galerio_work',
				'post_status'      => 'publish',
				'posts_per_page'   => 2 * count( $ids ),
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_query'       => $clauses, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only for galleries that link to works.
			)
		);
		$shown  = array();

		foreach ( array_merge( self::works( $post_id ), $others ) as $work ) {
			if ( $post_id === $work->ID ) {
				continue;
			}

			foreach ( array( (int) galerio_get_field( 'work.definitive_image', $work ), (int) get_post_thumbnail_id( $work ) ) as $image ) {
				$shown += array( $image => $work->ID );
			}
		}

		return array_intersect_key( $shown, array_flip( $ids ) );
	}

	/**
	 * What clicking an image does.
	 *
	 * Galleries saved before the setting existed have a `lightbox` switch, which
	 * left links to the files when off.
	 *
	 * @param array $attributes Block attributes.
	 * @return string "lightbox", "work", "file" or "none".
	 */
	private static function click( $attributes ) {
		if ( in_array( $attributes['click'], array( 'lightbox', 'work', 'file', 'none' ), true ) ) {
			return $attributes['click'];
		}

		return $attributes['lightbox'] ? 'lightbox' : 'file';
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
		$slides  = isset( self::SLIDES[ $layout ] );
		$columns = $slides || 'linear' === $layout ? 1 : max( self::min_columns( $layout ), min( 8, (int) $attributes['columns'] ) );
		$ratio   = self::ratio( $attributes['aspectRatio'], $layout );
		$gap     = self::gap( $attributes, 'galerio/gallery' );
		$gap     = $slides ? preg_replace( '/^([\d.]+)%$/', '$1cqi', $gap ) : $gap;
		$radius  = self::radius( $attributes );
		$click   = self::click( $attributes );
		$small   = $attributes['singleOnPhones'] ? 1 : min( 2, $columns );
		$classes = array( 'is-layout-' . $layout );
		$style   = '--galerio-gallery-columns:' . $columns . ';';

		if ( $small < min( 2, $columns ) ) {
			$style .= '--galerio-gallery-columns-small:1;';
		}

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

		if ( 'lightbox' === $click ) {
			$classes[] = 'has-lightbox';
		}

		$places = $slides ? self::arrange_slides( $ids, $layout, $attributes ) : self::arrange( $ids, $layout, $columns, $small );
		$works  = 'work' === $click ? self::works_shown( $ids, $post_id ) : array();
		$number = 0;
		$items  = '';
		foreach ( $places as $id => $place ) {
			$place += array(
				'number' => ++$number,
				'work'   => isset( $works[ $id ] ) ? $works[ $id ] : 0,
			);
			$items .= self::item( $id, $place, $attributes, $slides ? 'div' : 'li' );
		}

		if ( $slides ) {
			$style .= self::slides_style( $ids, $layout, $ratio, $attributes );

			if ( self::per_view( $attributes, $layout ) > 1 ) {
				$classes[] = 'has-several-in-view';
			}
		}

		$extra = array(
			'class' => implode( ' ', $classes ),
			'style' => $style,
		);

		if ( $slides && count( $ids ) > 1 ) {
			$extra += array(
				'role'                 => 'region',
				'aria-roledescription' => __( 'carousel', 'galerio-blocks' ),
				'aria-label'           => '' !== trim( $attributes['label'] ) ? $attributes['label'] : __( 'Images', 'galerio-blocks' ),
				'data-galerio-slides'  => wp_json_encode( self::slides_settings( $layout, $attributes ) ),
			);
			wp_enqueue_script( self::SLIDES_SCRIPT );
		}

		$wrapper = get_block_wrapper_attributes( $extra );

		return sprintf(
			'<div %1$s%2$s>%3$s</div>',
			$wrapper,
			'lightbox' === $click ? self::lightbox_attribute( (bool) $attributes['lightboxThumbnails'], Work_Image::set_name( $post_id ) ) : '',
			$slides ? self::slides( $items, $ids, $layout, $attributes ) : '<ul class="wp-block-galerio-gallery__items">' . $items . '</ul>'
		);
	}

	/**
	 * Translated labels and settings for the lightbox in view.js.
	 *
	 * @param bool   $strip Whether to show thumbnails.
	 * @param string $set   Name shared by elements whose images are shown together,
	 *                      or empty.
	 * @return string Attribute with a leading space.
	 */
	public static function lightbox_attribute( $strip, $set ) {
		$settings = array(
			'dialog' => __( 'Image viewer', 'galerio-blocks' ),
			'close'  => __( 'Close', 'galerio-blocks' ),
			'prev'   => __( 'Previous image', 'galerio-blocks' ),
			'next'   => __( 'Next image', 'galerio-blocks' ),
			'zoom'   => __( 'Zoom', 'galerio-blocks' ),
			'thumbs' => __( 'Thumbnails', 'galerio-blocks' ),
			'choose' => __( 'Choose an image', 'galerio-blocks' ),
			/* translators: %d: image number. */
			'goTo'   => __( 'Go to image %d', 'galerio-blocks' ),
			/* translators: 1: image number, 2: number of images. */
			'count'  => __( '%1$d of %2$d', 'galerio-blocks' ),
			'strip'  => $strip,
			'set'    => $set,
		);

		return ' data-galerio-lightbox="' . esc_attr( wp_json_encode( $settings ) ) . '"';
	}

	/**
	 * Slides and their controls.
	 *
	 * @param string $items      Rendered images.
	 * @param int[]  $ids        Attachment IDs.
	 * @param string $layout     Layout.
	 * @param array  $attributes Block attributes.
	 * @return string
	 */
	private static function slides( $items, $ids, $layout, $attributes ) {
		$block    = 'wp-block-galerio-gallery';
		$controls = '';
		$below    = '';

		if ( count( $ids ) > 1 ) {
			if ( $attributes['autoplay'] ) {
				$controls .= Slider_Controls::pause( $block, __( 'Pause the slideshow', 'galerio-blocks' ) );
			}
			if ( $attributes['showArrows'] ) {
				$controls .= Slider_Controls::arrows( $block, __( 'Previous image', 'galerio-blocks' ), __( 'Next image', 'galerio-blocks' ) );
			}

			$navigation = self::navigation( $attributes, $layout );
			if ( 'thumbnails' === $navigation ) {
				$below = self::thumbnails( $ids );
			} elseif ( 'dots' === $navigation ) {
				$below = Slider_Controls::dots( $block, __( 'Choose an image', 'galerio-blocks' ) );
			}
		}

		return sprintf(
			'<div class="%1$s__stage">%2$s<div class="%1$s__viewport"><div class="%1$s__items">%3$s</div></div></div>%4$s',
			$block,
			$controls,
			$items,
			$below
		);
	}

	/**
	 * A button with a small picture for each image.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return string
	 */
	private static function thumbnails( $ids ) {
		$buttons = '';

		foreach ( $ids as $i => $id ) {
			$buttons .= sprintf(
				'<button type="button" class="wp-block-galerio-gallery__thumb" aria-label="%1$s">%2$s</button>',
				/* translators: %d: image number. */
				esc_attr( sprintf( __( 'Go to image %d', 'galerio-blocks' ), $i + 1 ) ),
				wp_get_attachment_image(
					$id,
					'medium',
					false,
					array(
						'alt'     => '',
						'loading' => 'lazy',
						'sizes'   => '8rem',
					)
				)
			);
		}

		return sprintf(
			'<div class="wp-block-galerio-gallery__thumbs" role="group" aria-label="%1$s">%2$s</div>',
			esc_attr__( 'Choose an image', 'galerio-blocks' ),
			$buttons
		);
	}

	/**
	 * What is shown below the slides. Thumbnails need one image at a time.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $layout     Layout.
	 * @return string "dots", "thumbnails" or "none".
	 */
	private static function navigation( $attributes, $layout ) {
		if ( 'thumbnails' === $attributes['navigation'] ) {
			return 'slideshow' === $layout && 1 === self::per_view( $attributes, $layout ) ? 'thumbnails' : 'dots';
		}

		return 'none' === $attributes['navigation'] ? 'none' : 'dots';
	}

	/**
	 * Images in view at once. Always 1 for fades and filmstrips, whose images have
	 * their own widths.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $layout     Layout.
	 * @return int
	 */
	private static function per_view( $attributes, $layout ) {
		return 'slideshow' !== $layout || 'fade' === $attributes['transition'] ? 1 : max( 1, min( 6, (int) $attributes['perView'] ) );
	}

	/**
	 * Height set for the slides, if valid.
	 *
	 * @param array $attributes Block attributes.
	 * @return string CSS length, or empty.
	 */
	private static function height( $attributes ) {
		$height = trim( $attributes['height'] );

		return preg_match( '/^\d+(\.\d+)?(px|em|rem|vh|svh|lvh|dvh|vw)$/', $height ) ? $height : '';
	}

	/**
	 * Custom properties of a layout with slides.
	 *
	 * @param int[]  $ids        Attachment IDs.
	 * @param string $layout     Layout.
	 * @param string $ratio      Aspect ratio that images are cropped to, or "auto".
	 * @param array  $attributes Block attributes.
	 * @return string
	 */
	private static function slides_style( $ids, $layout, $ratio, $attributes ) {
		$style  = '';
		$height = self::height( $attributes );

		if ( '' !== $height ) {
			$style .= '--galerio-gallery-height:' . $height . ';';
		}

		if ( 'slideshow' === $layout ) {
			$style .= '--galerio-gallery-per-view:' . self::per_view( $attributes, $layout ) . ';';

			if ( 'auto' === $ratio ) {
				$widest = max( array_map( array( __CLASS__, 'image_ratio' ), $ids ) );
				$style .= '--galerio-gallery-ratio:' . self::number( min( self::WIDEST_FRAME, $widest ) ) . ';';
			}
		}

		return $style;
	}

	/**
	 * Motion settings and translated labels for slides.js.
	 *
	 * @param string $layout     Layout.
	 * @param array  $attributes Block attributes.
	 * @return array
	 */
	private static function slides_settings( $layout, $attributes ) {
		$filmstrip = 'filmstrip' === $layout;

		if ( $filmstrip ) {
			/* translators: %d: number of a group of images. */
			$go_to = __( 'Go to group %d', 'galerio-blocks' );
		} else {
			/* translators: %d: image number. */
			$go_to = __( 'Go to image %d', 'galerio-blocks' );
		}

		return array(
			'layout'     => $layout,
			'transition' => ! $filmstrip && 'fade' === $attributes['transition'] ? 'fade' : 'slide',
			'loop'       => (bool) $attributes['loop'],
			'autoplay'   => (bool) $attributes['autoplay'],
			'interval'   => max( 2000, min( 30000, (int) $attributes['interval'] ) ),
			// The images themselves are often links.
			'hoverPause' => 'anywhere',
			'labels'     => array(
				'role'  => __( 'slide', 'galerio-blocks' ),
				'goTo'  => $go_to,
				/* translators: 1: image number, 2: number of images. */
				'slide' => __( '%1$d of %2$d', 'galerio-blocks' ),
				'pause' => __( 'Pause the slideshow', 'galerio-blocks' ),
				'play'  => __( 'Play the slideshow', 'galerio-blocks' ),
			),
		);
	}

	/**
	 * Each image's shape and `sizes` attribute in a layout with slides.
	 *
	 * @param int[]  $ids        Attachment IDs.
	 * @param string $layout     Layout.
	 * @param array  $attributes Block attributes.
	 * @return array[] As from arrange(). All but the first image have `hidden` set
	 *                 when one shows at a time.
	 */
	private static function arrange_slides( $ids, $layout, $attributes ) {
		$places   = array();
		$height   = self::height( $attributes );
		$height   = '' === $height ? self::SLIDES[ $layout ] : $height;
		$per_view = self::per_view( $attributes, $layout );
		$cropped  = 'slideshow' === $layout && 'auto' !== self::ratio( $attributes['aspectRatio'], $layout );

		foreach ( $ids as $i => $id ) {
			$ratio = self::number( self::image_ratio( $id ) );

			if ( $per_view > 1 ) {
				$sizes = sprintf( '(max-width: 599px) 87vw, (max-width: 1024px) 50vw, %dvw', ceil( 100 / $per_view ) );
			} else {
				$sizes = $cropped ? '100vw' : sprintf( 'min(100vw, calc(%s * %s))', $height, $ratio );
			}

			$places[ $id ] = array(
				'style'  => '--galerio-tile-ratio:' . $ratio,
				'sizes'  => $sizes,
				'hidden' => $i > 0 && 'slideshow' === $layout && 1 === $per_view,
			);
		}

		return $places;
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
	 * arrangement for phones.
	 *
	 * @param int[]  $ids     Attachment IDs.
	 * @param string $layout  Layout.
	 * @param int    $columns Columns.
	 * @param int    $phone   Columns on phones: 1 or 2.
	 * @return array[] Keyed by attachment ID: `style` (inline CSS) and `sizes` (the
	 *                 image's `sizes` attribute).
	 */
	private static function arrange( $ids, $layout, $columns, $phone ) {
		$places = array();

		if ( 'tiles' === $layout ) {
			$ratios = array_map( array( __CLASS__, 'image_ratio' ), $ids );
			$wide   = Gallery_Layouts::tiles( $ratios, $columns );
			$small  = Gallery_Layouts::tiles( $ratios, $phone );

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
			$small = Gallery_Layouts::mosaic( count( $ids ), $phone );

			foreach ( $ids as $i => $id ) {
				$places[ $id ] = array(
					'style' => sprintf(
						'--galerio-tile-columns:%d;--galerio-tile-rows:%d;--galerio-tile-columns-small:%d;--galerio-tile-rows-small:%d',
						$wide[ $i ]['columns'],
						$wide[ $i ]['rows'],
						$small[ $i ]['columns'],
						$small[ $i ]['rows']
					),
					'sizes' => self::sizes( $wide[ $i ]['columns'] / $columns, $small[ $i ]['columns'] / $phone ),
				);
			}

			return $places;
		}

		return array_fill_keys(
			$ids,
			array(
				'style' => '',
				'sizes' => 1 === $columns ? '100vw' : self::sizes( 1 / $columns, 1 / $phone ),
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
	 * @param int    $id         Attachment ID.
	 * @param array  $place      Place in the layout, from arrange() or arrange_slides(),
	 *                           with the image's `number` and `work`.
	 * @param array  $attributes Block attributes.
	 * @param string $tag        Element name: "li" or "div".
	 * @return string
	 */
	private static function item( $id, $place, $attributes, $tag ) {
		$attr = array(
			'class' => 'wp-block-galerio-gallery__image',
			'sizes' => $place['sizes'],
		);

		if ( ! empty( $place['hidden'] ) ) {
			$attr['loading']       = 'lazy';
			$attr['fetchpriority'] = 'low';
		}

		$image = wp_get_attachment_image( $id, $attributes['imageSize'], false, $attr );

		if ( ! $image ) {
			return '';
		}

		$image   = self::link( $image, $id, $place, self::click( $attributes ) );
		$caption = self::caption( $id, $attributes['caption'] );

		// Slides shorten long captions, which needs an inner element.
		if ( '' !== $caption && isset( self::SLIDES[ $attributes['layout'] ] ) ) {
			$caption = '<div class="wp-block-galerio-gallery__caption-text">' . $caption . '</div>';
		}

		return sprintf(
			'<%4$s class="wp-block-galerio-gallery__item"%3$s><figure class="wp-block-galerio-gallery__figure">%1$s%2$s</figure></%4$s>',
			$image,
			$caption ? '<figcaption class="wp-block-galerio-gallery__caption">' . $caption . '</figcaption>' : '',
			$place['style'] ? ' style="' . esc_attr( $place['style'] ) . '"' : '',
			$tag
		);
	}

	/**
	 * Wrap an image in its link, or in a plain element, which layouts need too.
	 *
	 * @param string $image Rendered image.
	 * @param int    $id    Attachment ID.
	 * @param array  $place The image's `number` and `work`.
	 * @param string $click From click().
	 * @return string
	 */
	private static function link( $image, $id, $place, $click ) {
		if ( 'work' === $click && $place['work'] ) {
			return sprintf(
				'<a class="wp-block-galerio-gallery__link" href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( get_permalink( $place['work'] ) ),
				esc_attr( wp_strip_all_tags( get_the_title( $place['work'] ) ) ),
				$image
			);
		}

		$full = in_array( $click, array( 'lightbox', 'file' ), true ) ? wp_get_attachment_image_src( $id, 'full' ) : false;

		if ( ! $full ) {
			return '<span class="wp-block-galerio-gallery__link">' . $image . '</span>';
		}

		return sprintf(
			'<a class="wp-block-galerio-gallery__link" href="%1$s" data-width="%2$d" data-height="%3$d"%4$s>%5$s</a>',
			esc_url( $full[0] ),
			(int) $full[1],
			(int) $full[2],
			self::link_label( $id, $place['number'] ),
			$image
		);
	}

	/**
	 * Accessible name of a link to an image without alt text, which would otherwise
	 * have none: the caption, or the image's number.
	 *
	 * @param int $id     Attachment ID.
	 * @param int $number Position in the gallery, from 1.
	 * @return string Attribute with a leading space, or empty.
	 */
	public static function link_label( $id, $number ) {
		if ( '' !== trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
			return '';
		}

		$label = wp_trim_words( wp_get_attachment_caption( $id ), 15 );

		if ( '' === $label ) {
			/* translators: %d: image number. */
			$label = sprintf( __( 'Image %d', 'galerio-blocks' ), $number );
		}

		return ' aria-label="' . esc_attr( $label ) . '"';
	}

	/**
	 * Image caption, followed by its credit line (Galerio Core 0.23.0+).
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $kind "none", "caption" or "title".
	 * @return string HTML, or empty.
	 */
	public static function caption( $id, $kind ) {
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
