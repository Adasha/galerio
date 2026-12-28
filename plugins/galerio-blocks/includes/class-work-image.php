<?php
/**
 * The main image on a work's page.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Opens a work's main image in the Gallery block's lightbox, together with the
 * work's other images, instead of in WordPress's own.
 *
 * Applies to an Image block showing `work.definitive_image` on the work's own
 * page, if it isn't a link and its lightbox is on, as it is in the Galerio theme.
 */
final class Work_Image {

	/**
	 * Field shown by the Image block.
	 */
	const FIELD = 'work.definitive_image';

	/**
	 * Marks the block between the two filters.
	 */
	const FLAG = 'galerioLightbox';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		// After the theme's own changes to the lightbox setting.
		add_filter( 'render_block_data', array( __CLASS__, 'claim' ), 20 );
		add_filter( 'render_block_core/image', array( __CLASS__, 'link' ), 10, 2 );
	}

	/**
	 * Name of the set of images that share a lightbox: all of those on a work's own
	 * page, in its text and its template.
	 *
	 * @param int $post_id Item whose images they are.
	 * @return string Empty elsewhere, where each gallery is separate.
	 */
	public static function set_name( $post_id ) {
		return self::is_own_page( $post_id ) ? 'work-' . $post_id : '';
	}

	/**
	 * Whether the current page is a work's own.
	 *
	 * @param int $post_id Work.
	 * @return bool False for other content types, and for works listed on the page
	 *              of another.
	 */
	private static function is_own_page( $post_id ) {
		return $post_id && is_singular( 'galerio_work' ) && get_queried_object_id() === (int) $post_id;
	}

	/**
	 * Turn off WordPress's lightbox for the main image.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	public static function claim( $block ) {
		if ( 'core/image' !== $block['blockName'] || ! function_exists( 'galerio_get_field' ) || ! self::is_own_page( get_the_ID() ) ) {
			return $block;
		}

		$attrs = $block['attrs'];

		if (
			self::FIELD !== ( $attrs['metadata']['bindings']['url']['args']['key'] ?? '' )
			|| 'none' !== ( $attrs['linkDestination'] ?? 'none' )
			|| ! self::has_lightbox( $attrs )
		) {
			return $block;
		}

		$block['attrs']['lightbox']   = array( 'enabled' => false );
		$block['attrs'][ self::FLAG ] = true;

		return $block;
	}

	/**
	 * Link the main image to its file, for view.js to open in the lightbox.
	 *
	 * @param string $html  Rendered block.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public static function link( $html, $block ) {
		if ( empty( $block['attrs'][ self::FLAG ] ) ) {
			return $html;
		}

		$work = get_the_ID();
		$id   = (int) galerio_get_field( self::FIELD, $work );
		$id   = $id ? $id : (int) get_post_meta( $work, '_thumbnail_id', true );
		$full = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;

		if ( ! $full ) {
			return $html;
		}

		if ( ! preg_match( '/^(.*?)(<figure\b)(.*?)(<img\b[^>]*>)(.*)$/is', $html, $parts ) ) {
			return $html;
		}

		wp_enqueue_script( 'galerio-gallery-view-script' );
		wp_enqueue_style( 'galerio-gallery-style' );

		$caption = Gallery_Block::caption( $id, 'caption' );
		$link    = sprintf(
			'<a class="galerio-lightbox-link" href="%1$s" data-width="%2$d" data-height="%3$d"%4$s%5$s>%6$s</a>',
			esc_url( $full[0] ),
			(int) $full[1],
			(int) $full[2],
			'' === $caption ? '' : ' data-caption="' . esc_attr( $caption ) . '"',
			Gallery_Block::link_label( $id, 1 ),
			$parts[4]
		);

		return $parts[1] . $parts[2] . Gallery_Block::lightbox_attribute( true, self::set_name( $work ) ) . $parts[3] . $link . $parts[5];
	}

	/**
	 * Whether an Image block would open in WordPress's lightbox.
	 *
	 * @param array $attrs Block attributes.
	 * @return bool
	 */
	private static function has_lightbox( $attrs ) {
		if ( isset( $attrs['lightbox']['enabled'] ) ) {
			return (bool) $attrs['lightbox']['enabled'];
		}

		return true === wp_get_global_settings( array( 'lightbox', 'enabled' ), array( 'block_name' => 'core/image' ) );
	}
}
