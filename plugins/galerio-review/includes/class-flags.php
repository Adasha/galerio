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
	 * Statuses of items that can be flagged.
	 */
	const STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * Flag an item, replacing any flag it has. An automatic flag keeps saying
	 * what raised it, and gets the note as well.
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

		if ( ! in_array( get_post_status( $post_id ), self::STATUSES, true ) ) {
			return new WP_Error( 'galerio_review_not_published', __( 'Only published items can be flagged.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		$note = sanitize_textarea_field( $note );
		$flag = self::get( $post_id );

		if ( $flag && $flag['event'] ) {
			if ( '' === $note ) {
				return new WP_Error( 'galerio_review_no_note', __( 'Write what needs attention first.', 'galerio-review' ), array( 'status' => 400 ) );
			}

			self::save(
				$post_id,
				array(
					'note'       => $note,
					'tell_owner' => (bool) $tell_owner,
					'user'       => get_current_user_id(),
				) + $flag
			);
			self::tell( $post_id, $flag );

			return true;
		}

		// Without a checked version, what's shown later is what changed since now.
		if ( ! Checked::get( $post_id ) ) {
			Checked::save( $post_id, Submissions::parts( get_post( $post_id ) ), 0 );
		}

		self::save(
			$post_id,
			array(
				'note'       => $note,
				'tell_owner' => (bool) $tell_owner,
			)
		);
		self::tell( $post_id, $flag );

		return true;
	}

	/**
	 * Email an item's author about its flag, if they're to see it and haven't
	 * been told the same already.
	 *
	 * @param int        $post_id Item.
	 * @param array|null $before  Its flag before.
	 */
	private static function tell( $post_id, $before ) {
		$flag = self::get( $post_id );

		if ( $flag['tell_owner'] && ! ( $before && $before['tell_owner'] && $before['note'] === $flag['note'] ) ) {
			Emails::flagged( get_post( $post_id ), $flag['note'] );
		}
	}

	/**
	 * Flag an item because its author published or changed it. Only reviewers
	 * see the flag. See Auto_Flag for when.
	 *
	 * @param int    $post_id Item.
	 * @param string $event   What its author did: published or changed.
	 */
	public static function raise_automatically( $post_id, $event ) {
		self::save(
			$post_id,
			array(
				'event'      => $event,
				'event_user' => get_current_user_id(),
			)
		);
	}

	/**
	 * Store a flag.
	 *
	 * @param int   $post_id Item.
	 * @param array $flag    What differs from a flag raised now, without a note.
	 */
	private static function save( $post_id, array $flag ) {
		update_post_meta(
			$post_id,
			self::META,
			wp_slash(
				$flag + array(
					'note'       => '',
					'tell_owner' => false,
					'user'       => get_current_user_id(),
					'time'       => time(),
					'event'      => '',
					'event_user' => 0,
				)
			)
		);
	}

	/**
	 * Whether an item is flagged, whoever may know of it.
	 *
	 * @param int $post_id Item.
	 * @return bool
	 */
	public static function exists( $post_id ) {
		return is_array( get_post_meta( $post_id, self::META, true ) );
	}

	/**
	 * An item's flag, if the current user may know of it: reviewers, and the
	 * item's author when they're to be told.
	 *
	 * @param int $post_id Item.
	 * @return array|null Note, tell_owner, user, time, and for an automatic
	 *                    flag its event, published or changed, and event_user,
	 *                    who did that.
	 */
	public static function get( $post_id ) {
		if ( ! self::exists( $post_id ) ) {
			return null;
		}

		$flag  = get_post_meta( $post_id, self::META, true ) + array(
			'event'      => '',
			'event_user' => 0,
		);
		$user  = get_current_user_id();
		$owner = $user && (int) get_post_field( 'post_author', $post_id ) === $user;

		return Access::can_review( $user, get_post_type( $post_id ) ) || ( $owner && $flag['tell_owner'] ) ? $flag : null;
	}

	/**
	 * Flagged items of the types the current user reviews, longest flagged first.
	 *
	 * @return \WP_Post[]
	 */
	public static function all() {
		$types = Queue::types();

		if ( ! $types ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => self::STATUSES,
				'meta_key'         => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Flags are few, and only reviewers' admin pages ask.
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);

		usort(
			$posts,
			function ( $a, $b ) {
				return get_post_meta( $a->ID, self::META, true )['time'] <=> get_post_meta( $b->ID, self::META, true )['time'];
			}
		);

		return $posts;
	}

	/**
	 * Clear an item's flag: it has been checked, as it is now.
	 *
	 * @param int         $post_id Item.
	 * @param string|null $version The Submissions::version() the reviewer was
	 *                             shown. It isn't checked if it's no longer that.
	 * @return true|WP_Error
	 */
	public static function clear( $post_id, $version = null ) {
		$error = self::error( $post_id );

		if ( $error ) {
			return $error;
		}

		if ( null !== $version && Submissions::version( get_post( $post_id ) ) !== $version ) {
			return Checked::changed_since();
		}

		Checked::take( $post_id );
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
