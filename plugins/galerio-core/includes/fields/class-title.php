<?php
/**
 * A work's two titles.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Chooses between a work's title and its definitive title.
 *
 * The definitive title is used where the full name matters: the work's own
 * page, cards, carousel slides, search engine data and enquiries. The title is
 * used in passing: links, menus, feeds and lists of names. When a work has only
 * one of them, that one is used everywhere.
 */
final class Title {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'the_title', array( __CLASS__, 'fill' ), 5, 2 );
		add_filter( 'single_post_title', array( __CLASS__, 'fill' ), 5, 2 );
	}

	/**
	 * An item's full name: a work's definitive title, or else the title.
	 *
	 * @param int|WP_Post|null $post Item, defaulting to the current one.
	 * @return string HTML, as get_the_title() returns.
	 */
	public static function full( $post = null ) {
		$post       = get_post( $post );
		$definitive = $post ? self::definitive( $post ) : '';

		return '' !== $definitive ? $definitive : get_the_title( $post );
	}

	/**
	 * Use the definitive title where a work has no title.
	 *
	 * @param string           $title Title.
	 * @param int|WP_Post|null $post  Item. Some callers don't say.
	 * @return string
	 */
	public static function fill( $title, $post = null ) {
		if ( ! $post || '' !== trim( (string) $title ) ) {
			return $title;
		}

		$post = get_post( $post );

		return $post ? self::definitive( $post ) : $title;
	}

	/**
	 * A work's definitive title.
	 *
	 * @param WP_Post $post Item.
	 * @return string Escaped, or empty.
	 */
	private static function definitive( WP_Post $post ) {
		return 'galerio_work' === $post->post_type ? trim( (string) galerio_get_field( 'work.definitive_title', $post, 'display' ) ) : '';
	}
}
