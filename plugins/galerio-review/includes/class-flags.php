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
 * Marks published items for attention. The flag is stored as meta, not as a
 * status, so the item stays published. It is not shown publicly.
 */
final class Flags {

	/**
	 * Meta: an item's flag.
	 */
	const META = '_galerio_review_flag';

	/**
	 * Statuses of items that can be flagged.
	 */
	const STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * Flag an item, replacing any existing flag. An automatic flag keeps its
	 * event and gains the note.
	 *
	 * @param int    $post_id    Item.
	 * @param string $note       Reviewer's note.
	 * @param bool   $tell_owner Whether the flag is visible to the item's author.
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

		// Without a checked version, use the current state as the baseline.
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
	 * Email the author about a flag, if visible to them and changed.
	 *
	 * @param int        $post_id Item.
	 * @param array|null $before  Previous flag.
	 */
	private static function tell( $post_id, $before ) {
		$flag = self::get( $post_id );

		if ( $flag['tell_owner'] && ! ( $before && $before['tell_owner'] && $before['note'] === $flag['note'] ) ) {
			Emails::flagged( get_post( $post_id ), $flag['note'] );
		}
	}

	/**
	 * Flag an item after its author published or changed it. Only visible to
	 * reviewers. See Auto_Flag.
	 *
	 * @param int    $post_id Item.
	 * @param string $event   Author's action: published or changed.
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
	 * @param array $flag    Values that override the defaults (current user and time, no note).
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
	 * Whether an item is flagged, regardless of visibility.
	 *
	 * @param int $post_id Item.
	 * @return bool
	 */
	public static function exists( $post_id ) {
		return is_array( get_post_meta( $post_id, self::META, true ) );
	}

	/**
	 * An item's flag, if visible to the current user: reviewers, and the author
	 * when tell_owner is set.
	 *
	 * @param int $post_id Item.
	 * @return array|null Note, tell_owner, user and time. Automatic flags add event (published
	 *                    or changed) and event_user.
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
	 * Flagged items of the types the current user reviews, oldest flag first.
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
	 * Clear an item's flag and mark its current state as checked.
	 *
	 * @param int         $post_id Item.
	 * @param string|null $version Submissions::version() shown to the reviewer. If it no longer matches, the item is not marked as checked.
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
	 * Reason the current user cannot flag an item, if any.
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
