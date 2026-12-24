<?php
/**
 * Review queue.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Lists new items and changes awaiting review, for the types the current user
 * reviews.
 */
final class Queue {

	/**
	 * Types the current user reviews.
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
	 * Whether any role can edit items of a type but not publish them.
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
	 * New items and changes awaiting review, oldest first.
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
	 * Item a pending post refers to: itself if new, or the item a change belongs
	 * to.
	 *
	 * @param WP_Post $post New item or change.
	 * @return WP_Post|null
	 */
	public static function item( WP_Post $post ) {
		return Changes::TYPE === $post->post_type ? Changes::item( $post->ID ) : $post;
	}
}
