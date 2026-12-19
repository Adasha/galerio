<?php
/**
 * Linked drafts in previews.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a page may show an item that another links to.
 *
 * Published items always show. While a single item is previewed, its linked
 * items that aren't published show too, marked, to people who can edit them,
 * so a whole exhibition can be prepared and looked at before any of it is
 * public. Everything that shows linked items asks visible() or uses
 * galerio_get_related(), which does.
 */
final class Draft_Preview {

	/**
	 * Statuses of items that aren't public but can show in a preview. Items in
	 * the bin, and ones the editor has only just started, never do.
	 */
	const STATUSES = array( 'draft', 'pending', 'future', 'private' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
	}

	/**
	 * Whether the page is a preview of a single item, for someone signed in.
	 * This alone shows nothing: visible() also checks each linked item.
	 *
	 * @return bool
	 */
	public static function active() {
		// Before the page's query, and outside pages (the REST API, feeds, WP-CLI), there's no preview.
		if ( ! did_action( 'wp' ) || ! is_user_logged_in() || ! is_singular() || is_feed() ) {
			return false;
		}

		/**
		 * Filters whether the page is a preview, for plugins with previews of
		 * their own. People still see only the unpublished items they can edit.
		 *
		 * @param bool $preview Whether it is.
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
	 * A linked item's name, saying so if it isn't published, as the editor's
	 * relationship fields do.
	 *
	 * @param int $post_id Linked item.
	 * @return string Plain title, which may hold WordPress's own title markup.
	 */
	public static function title( $post_id ) {
		$title = get_the_title( $post_id );
		$words = array(
			'draft'   => __( 'draft', 'galerio-core' ),
			'pending' => __( 'pending', 'galerio-core' ),
			'future'  => __( 'scheduled', 'galerio-core' ),
			// WordPress itself puts "Private:" before private titles.
		);
		$status = get_post_status( $post_id );

		return isset( $words[ $status ] )
			/* translators: 1: item's title, 2: its status, such as "draft". */
			? sprintf( __( '%1$s (%2$s)', 'galerio-core' ), $title, $words[ $status ] )
			: $title;
	}

	/**
	 * Mark unpublished items in lists and carousels, by the status class that
	 * WordPress and Galerio's carousel give each.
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
				// A CSS string: no quotes, backslashes, tags or new lines of its own.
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
