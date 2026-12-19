<?php
/**
 * What's waiting for review.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Lists new items and changes to published ones together, for the types the
 * current user reviews.
 */
final class Queue {

	/**
	 * The types the current user reviews.
	 *
	 * @return string[]
	 */
	public static function types() {
		return array_values(
			array_filter(
				Aliases::TYPES,
				function ( $post_type ) {
					return Access::can_review( get_current_user_id(), $post_type );
				}
			)
		);
	}

	/**
	 * Whether any role can write items of a type but not publish them, so that
	 * there can be something to review.
	 *
	 * @return bool
	 */
	public static function in_use() {
		foreach ( Aliases::TYPES as $post_type ) {
			$type = get_post_type_object( $post_type );

			foreach ( $type ? wp_roles()->role_objects : array() as $role ) {
				if ( $role->has_cap( $type->cap->edit_posts ) && ! $role->has_cap( $type->cap->publish_posts ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * What's waiting, longest first: new items, and changes.
	 *
	 * @return WP_Post[]
	 */
	public static function waiting() {
		$types = self::types();

		if ( ! $types ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => array_merge( $types, array( Changes::TYPE ) ),
				'post_status'      => 'pending',
				'orderby'          => array(
					'modified' => 'ASC',
					'ID'       => 'ASC',
				),
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);

		return array_values(
			array_filter(
				$posts,
				function ( $post ) use ( $types ) {
					$item = self::item( $post );

					return $item && 'trash' !== $item->post_status && in_array( $item->post_type, $types, true );
				}
			)
		);
	}

	/**
	 * The item a waiting post is about: itself when new, or the published item
	 * a change is for.
	 *
	 * @param WP_Post $post New item or change.
	 * @return WP_Post|null
	 */
	public static function item( WP_Post $post ) {
		return Changes::TYPE === $post->post_type ? Changes::item( $post->ID ) : $post;
	}
}
