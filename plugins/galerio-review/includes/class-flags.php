<?php
/**
 * Flags on published items.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Marks a published item as needing a look, for sites that check things after
 * they're published. The flag is kept beside the item and isn't a status, so
 * the item stays on the site, and nothing public shows it.
 */
final class Flags {

	/**
	 * Meta holding an item's flag.
	 */
	const META = '_galerio_review_flag';

	/**
	 * Flag an item, replacing any flag it has.
	 *
	 * @param int    $post_id    Item.
	 * @param string $note       What needs attention.
	 * @param bool   $tell_owner Whether the item's author is to see the flag.
	 * @return true|WP_Error
	 */
	public static function raise( $post_id, $note = '', $tell_owner = true ) {
		$error = self::error( $post_id );

		if ( $error ) {
			return $error;
		}

		if ( ! in_array( get_post_status( $post_id ), array( 'publish', 'future', 'private' ), true ) ) {
			return new WP_Error( 'galerio_review_not_published', __( 'Only published items can be flagged.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		update_post_meta(
			$post_id,
			self::META,
			wp_slash(
				array(
					'note'       => sanitize_textarea_field( $note ),
					'tell_owner' => (bool) $tell_owner,
					'user'       => get_current_user_id(),
					'time'       => time(),
				)
			)
		);

		return true;
	}

	/**
	 * An item's flag, if the current user may know of it: reviewers, and the
	 * item's author when they're to be told.
	 *
	 * @param int $post_id Item.
	 * @return array|null Note, tell_owner, user and time.
	 */
	public static function get( $post_id ) {
		$flag = get_post_meta( $post_id, self::META, true );

		if ( ! is_array( $flag ) ) {
			return null;
		}

		$user  = get_current_user_id();
		$owner = $user && (int) get_post_field( 'post_author', $post_id ) === $user;

		return Access::can_review( $user, get_post_type( $post_id ) ) || ( $owner && $flag['tell_owner'] ) ? $flag : null;
	}

	/**
	 * Clear an item's flag: it has been checked.
	 *
	 * @param int $post_id Item.
	 * @return true|WP_Error
	 */
	public static function clear( $post_id ) {
		$error = self::error( $post_id );

		if ( $error ) {
			return $error;
		}

		delete_post_meta( $post_id, self::META );

		return true;
	}

	/**
	 * Why the current user can't flag an item, if they can't.
	 *
	 * @param int $post_id Item.
	 * @return WP_Error|null
	 */
	private static function error( $post_id ) {
		return Access::can_review( get_current_user_id(), get_post_type( $post_id ) )
			? null
			: new WP_Error( 'galerio_review_forbidden', __( 'Sorry, you are not allowed to do that.', 'galerio-review' ), array( 'status' => rest_authorization_required_code() ) );
	}
}
