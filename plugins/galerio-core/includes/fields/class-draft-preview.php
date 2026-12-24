<?php
/**
 * Linked drafts in previews.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Determines whether a page may show a linked item.
 *
 * Published items are always shown. Previews of a single item also show linked
 * unpublished items, marked as such, to users who can edit them. Code that
 * outputs linked items must call visible() or galerio_get_related().
 */
final class Draft_Preview {

	/**
	 * Unpublished statuses allowed in previews. Excludes trash and auto-draft.
	 */
	const STATUSES = array( 'draft', 'pending', 'future', 'private' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
	}

	/**
	 * Whether the page is a preview of a single item for a logged-in user.
	 * visible() also checks permission for each linked item.
	 *
	 * @return bool
	 */
	public static function active() {
		// Previews only apply to front-end pages, after the main query.
		if ( ! did_action( 'wp' ) || ! is_user_logged_in() || ! is_singular() || is_feed() ) {
			return false;
		}

		/**
		 * Filters whether the page is a preview, for plugins with custom
		 * previews. Permission to edit each unpublished item is still required.
		 *
		 * @param bool $preview Whether the page is a preview.
		 */
		return (bool) apply_filters( 'galerio_is_preview', is_preview() );
	}

	/**
	 * Whether the page may show a linked item.
	 *
	 * @param int $post_id Linked item.
	 * @return bool
	 */
	public static function visible( $post_id ) {
		$status = get_post_status( $post_id );

		return 'publish' === $status
			|| ( in_array( $status, self::STATUSES, true ) && self::active() && current_user_can( 'edit_post', $post_id ) );
	}

	/**
	 * A linked item's title, with its status if unpublished.
	 *
	 * @param int $post_id Linked item.
	 * @return string Title, which may contain WordPress title markup.
	 */
	public static function title( $post_id ) {
		$title = get_the_title( $post_id );
		$words = array(
			'draft'   => __( 'draft', 'galerio-core' ),
			'pending' => __( 'pending', 'galerio-core' ),
			'future'  => __( 'scheduled', 'galerio-core' ),
			// WordPress already prefixes private titles with "Private:".
		);
		$status = get_post_status( $post_id );

		return isset( $words[ $status ] )
			/* translators: 1: item's title, 2: its status, such as "draft". */
			? sprintf( __( '%1$s (%2$s)', 'galerio-core' ), $title, $words[ $status ] )
			: $title;
	}

	/**
	 * Mark unpublished items in lists and carousels, using their status class.
	 */
	public static function styles() {
		if ( ! self::active() ) {
			return;
		}

		$marks = array(
			'draft'   => __( 'Draft: not visible to visitors', 'galerio-core' ),
			'pending' => __( 'Pending: not visible to visitors', 'galerio-core' ),
			'future'  => __( 'Scheduled: not visible to visitors', 'galerio-core' ),
			'private' => __( 'Private: not visible to visitors', 'galerio-core' ),
		);
		$css   = '';

		foreach ( $marks as $status => $text ) {
			$css .= sprintf(
				':is(.wp-block-post, .wp-block-galerio-carousel__slide).status-%1$s::before { content: "%2$s"; }',
				$status,
				// Escape for a CSS string.
				str_replace( array( '\\', '"', "\n" ), array( '', '”', ' ' ), wp_strip_all_tags( $text ) )
			);
		}

		$css .= ':is(.wp-block-post, .wp-block-galerio-carousel__slide):is(.status-draft, .status-pending, .status-future, .status-private)::before {
			background: #1d2327;
			color: #fff;
			display: block;
			font: 13px/1.5 sans-serif;
			margin-bottom: 8px;
			padding: 4px 8px;
		}
		.wp-block-galerio-carousel__slide:is(.status-draft, .status-pending, .status-future, .status-private)::before {
			left: 0;
			position: absolute;
			top: 0;
			z-index: 3;
		}';

		wp_register_style( 'galerio-draft-preview', false, array(), GALERIO_CORE_VERSION );
		wp_enqueue_style( 'galerio-draft-preview' );
		wp_add_inline_style( 'galerio-draft-preview', $css );
	}
}
