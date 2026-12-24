<?php
/**
 * Redirects from an item's old slug.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Aliases;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects from a published item's previous slug.
 *
 * WordPress only does this for non-hierarchical post types. This covers
 * Galerio's hierarchical types, using the same `_wp_old_slug` meta.
 */
final class Old_Slugs {

	/**
	 * WordPress's old slug meta key, one value per slug.
	 */
	const META = '_wp_old_slug';

	/**
	 * Hook into WordPress.
	 *
	 * The redirect runs after the one for renamed types and before WordPress's
	 * URL guessing.
	 */
	public static function init() {
		add_action( 'post_updated', array( __CLASS__, 'record' ), 12, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 6 );
	}

	/**
	 * Whether WordPress does not handle old slugs for a post type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function handles( $post_type ) {
		return in_array( $post_type, Aliases::TYPES, true ) && is_post_type_hierarchical( $post_type );
	}

	/**
	 * Record the old slug of a published item.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $after   Post after the update.
	 * @param \WP_Post $before  Post before the update.
	 */
	public static function record( $post_id, $after, $before ) {
		if ( $after->post_name === $before->post_name || 'publish' !== $after->post_status || ! self::handles( $after->post_type ) ) {
			return;
		}

		$old = get_post_meta( $post_id, self::META, false );

		if ( '' !== $before->post_name && ! in_array( $before->post_name, $old, true ) ) {
			add_post_meta( $post_id, self::META, $before->post_name );
		}

		// The slug is back in use.
		if ( in_array( $after->post_name, $old, true ) ) {
			delete_post_meta( $post_id, self::META, $after->post_name );
		}
	}

	/**
	 * Current address of the item that previously had the requested one.
	 *
	 * @return string Empty when the request was found or nothing matches.
	 */
	public static function target() {
		if ( ! is_404() || ! Aliases::get()['redirect'] ) {
			return '';
		}

		$post_type = get_query_var( 'post_type' );

		if ( ! is_string( $post_type ) || ! self::handles( $post_type ) ) {
			return '';
		}

		// "parent/item" for a nested item, otherwise "item".
		$path = get_query_var( (string) get_post_type_object( $post_type )->query_var );
		$slug = is_string( $path ) ? sanitize_title_for_query( wp_basename( $path ) ) : '';

		if ( '' === $slug ) {
			return '';
		}

		$found = get_posts(
			array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only for a request that found nothing.
				'meta_value'  => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);

		return $found ? (string) get_permalink( $found[0] ) : '';
	}

	/**
	 * Redirect a request for an old address to the new one.
	 */
	public static function redirect() {
		$url = self::target();

		if ( '' === $url ) {
			return;
		}

		wp_safe_redirect( $url, 301, 'Galerio' );
		exit;
	}
}
