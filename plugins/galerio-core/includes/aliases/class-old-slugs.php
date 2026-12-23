<?php
/**
 * Redirects from an item's old slug.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Aliases;

defined( 'ABSPATH' ) || exit;

/**
 * Sends visitors on when a published item's own slug has changed.
 *
 * WordPress does this for post types that can't be nested, which covers
 * profiles, but not for the others. This does the same for them, with the same
 * `_wp_old_slug` record. Anything beyond an item's own slug, such as a
 * redirect from an address of your choice, is left to a redirect plugin.
 */
final class Old_Slugs {

	/**
	 * Meta key WordPress keeps old slugs in, one value for each.
	 */
	const META = '_wp_old_slug';

	/**
	 * Hook into WordPress.
	 *
	 * The redirect runs after the one for a renamed type, and before
	 * WordPress guesses at a similar address.
	 */
	public static function init() {
		add_action( 'post_updated', array( __CLASS__, 'record' ), 12, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 6 );
	}

	/**
	 * Whether WordPress leaves a post type's old slugs to Galerio.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function handles( $post_type ) {
		return in_array( $post_type, Aliases::TYPES, true ) && is_post_type_hierarchical( $post_type );
	}

	/**
	 * Remember the old slug of a published item.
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

		// A slug that is back in use is no longer an old one.
		if ( in_array( $after->post_name, $old, true ) ) {
			delete_post_meta( $post_id, self::META, $after->post_name );
		}
	}

	/**
	 * The address of the item that used to be at the one requested.
	 *
	 * @return string Empty when the request was found, or nothing matches.
	 */
	public static function target() {
		if ( ! is_404() || ! Aliases::get()['redirect'] ) {
			return '';
		}

		$post_type = get_query_var( 'post_type' );

		if ( ! is_string( $post_type ) || ! self::handles( $post_type ) ) {
			return '';
		}

		// "parent/item" for a nested item, else "item".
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
