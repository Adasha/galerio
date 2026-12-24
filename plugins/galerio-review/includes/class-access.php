<?php
/**
 * Review permissions.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Prevents users without publishing rights from changing published items.
 *
 * Users who can edit published items of a type but not publish them are denied
 * the edit and delete capabilities for the item, and granted editing of a held
 * change instead (see Changes). Filtering capabilities covers all editing
 * routes: the editor, Quick Edit, the REST API and revision restore.
 */
final class Access {

	/**
	 * Statuses of public items, and of scheduled ones.
	 */
	const LIVE = array( 'publish', 'future' );

	/**
	 * Meta capabilities that are filtered.
	 */
	const CAPS = array( 'edit_post', 'edit_page', 'delete_post', 'delete_page', 'read_post', 'read_page' );

	/**
	 * Whether capability filtering is disabled.
	 *
	 * @var bool
	 */
	private static $paused = false;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'map_meta_cap', array( __CLASS__, 'filter_caps' ), 20, 4 );
		add_filter( 'galerio_access_levels', array( __CLASS__, 'reword_levels' ) );
	}

	/**
	 * Disable or re-enable capability filtering.
	 *
	 * @param bool $paused Whether to disable it.
	 */
	public static function pause( $paused ) {
		self::$paused = (bool) $paused;
	}

	/**
	 * Whether a user's changes to an item are held for review.
	 *
	 * @param int     $user_id User.
	 * @param WP_Post $post    Item.
	 * @return bool
	 */
	public static function is_held( $user_id, WP_Post $post ) {
		return in_array( $post->post_type, Aliases::TYPES, true )
			&& in_array( $post->post_status, self::LIVE, true )
			&& ! self::can_publish( $user_id, $post->post_type );
	}

	/**
	 * Whether a user reviews a type. Requires permission to publish it and edit
	 * others' items.
	 *
	 * @param int    $user_id   User.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function can_review( $user_id, $post_type ) {
		$type = in_array( $post_type, Aliases::TYPES, true ) ? get_post_type_object( $post_type ) : null;

		return $type && self::can_publish( $user_id, $post_type ) && user_can( $user_id, $type->cap->edit_others_posts );
	}

	/**
	 * Whether a user's roles allow publishing a type.
	 *
	 * Avoids current_user_can(), which is unreliable here: while a published
	 * item is being edited, PublishPress Capabilities grants publishing to
	 * anyone who can edit it, which would bypass review.
	 *
	 * @param int    $user_id   User.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function can_publish( $user_id, $post_type ) {
		$user = get_userdata( $user_id );
		$cap  = get_post_type_object( $post_type )->cap->publish_posts;

		if ( ! $user || ! user_can( $user, $cap ) ) {
			return false;
		}

		return ! empty( $user->allcaps[ $cap ] ) || ( is_multisite() && is_super_admin( $user->ID ) );
	}

	/**
	 * Whether a user can work on a change to an item. Requires permission to
	 * edit the item, disregarding review.
	 *
	 * @param int $user_id User.
	 * @param int $post_id Item.
	 * @return bool
	 */
	public static function can_change( $user_id, $post_id ) {
		foreach ( self::unheld_caps( $user_id, $post_id ) as $cap ) {
			if ( ! user_can( $user_id, $cap ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Primitive capabilities required to edit an item, without this plugin's
	 * filtering.
	 *
	 * @param int $user_id User.
	 * @param int $post_id Item.
	 * @return string[]
	 */
	private static function unheld_caps( $user_id, $post_id ) {
		$was          = self::$paused;
		self::$paused = true;

		try {
			return map_meta_cap( 'edit_post', $user_id, $post_id );
		} finally {
			self::$paused = $was;
		}
	}

	/**
	 * Deny editing of held items, and allow editing of a change to users who
	 * could otherwise edit its item.
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User.
	 * @param array    $args    Arguments; the first is the item.
	 * @return string[]
	 */
	public static function filter_caps( $caps, $cap, $user_id, $args ) {
		if ( Changes::EDIT_CAP === $cap ) {
			return self::editor_caps( $user_id );
		}

		if ( self::$paused || empty( $args[0] ) || ! in_array( $cap, self::CAPS, true ) ) {
			return $caps;
		}

		$post = get_post( $args[0] );

		// Revisions and autosaves use the parent's permissions.
		if ( $post && 'revision' === $post->post_type ) {
			$post = get_post( $post->post_parent );
		}

		if ( ! $post ) {
			return $caps;
		}

		if ( Changes::TYPE === $post->post_type ) {
			return get_post( $post->post_parent ) ? self::unheld_caps( $user_id, $post->post_parent ) : array( 'do_not_allow' );
		}

		if ( 0 !== strpos( $cap, 'read_' ) && self::is_held( $user_id, $post ) ) {
			return array( 'do_not_allow' );
		}

		return $caps;
	}

	/**
	 * Capability to use the editor on changes, required to load its sidebar.
	 * Based on edit access to any of the item types. Access to each change is
	 * checked through its item.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	private static function editor_caps( $user_id ) {
		foreach ( Aliases::TYPES as $post_type ) {
			$type = get_post_type_object( $post_type );

			if ( $type && user_can( $user_id, $type->cap->edit_posts ) ) {
				return array( $type->cap->edit_posts );
			}
		}

		return array( 'do_not_allow' );
	}

	/**
	 * Mention approval in the level descriptions on Settings → Galerio access.
	 *
	 * @param array<string, string[]> $levels Name and description of each level.
	 * @return array<string, string[]>
	 */
	public static function reword_levels( $levels ) {
		if ( isset( $levels['revise'] ) ) {
			$levels['revise'][1] = __( 'As Draft, plus changing their own once published. Changes need approval.', 'galerio-review' );
		}

		return $levels;
	}
}
