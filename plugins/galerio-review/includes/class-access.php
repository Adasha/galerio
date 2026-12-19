<?php
/**
 * Who is reviewed, and by whom.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps people who can't publish from changing what's published.
 *
 * Someone who may edit published items of a type but not publish them is
 * refused WordPress's permission to edit or delete those items themselves, and
 * gets permission to edit a held change to them instead (see Changes). As it's
 * the permission that's refused, every way of editing that asks for it is
 * covered: the editor, quick edit, the REST API, restoring a revision.
 */
final class Access {

	/**
	 * Statuses of items the public sees, or will without anyone acting.
	 */
	const LIVE = array( 'publish', 'future' );

	/**
	 * Permissions on one item that are refused or passed on.
	 */
	const CAPS = array( 'edit_post', 'edit_page', 'delete_post', 'delete_page', 'read_post', 'read_page' );

	/**
	 * Whether to answer as WordPress would without this plugin.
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
	 * Answer as WordPress would without this plugin, or stop doing so.
	 *
	 * @param bool $paused Whether to.
	 */
	public static function pause( $paused ) {
		self::$paused = (bool) $paused;
	}

	/**
	 * Whether changes to an item by a user are held for review.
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
	 * Whether a user reviews a type: they can publish it, and edit what others
	 * made. Reviewers approve changes and flag items.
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
	 * Whether a user may publish a type, by the permissions they hold.
	 *
	 * Asking WordPress alone isn't enough. While someone edits a published item,
	 * PublishPress Capabilities answers that anyone who may edit it may also
	 * publish, to please the editor, which would let their changes go live.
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
	 * Whether a user may work on a change to an item: anyone their role would
	 * let edit the item, were changes not held.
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
	 * The permissions WordPress asks for to edit an item, without this plugin.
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
	 * Refuse editing of held items, and open a change to whoever could
	 * otherwise edit the item it's for.
	 *
	 * @param string[] $caps    Permissions needed.
	 * @param string   $cap     Permission asked about.
	 * @param int      $user_id User.
	 * @param array    $args    The item, first.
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

		// Permission on a revision or an autosave is permission on its item.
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
	 * The permission that lets someone use the editor on changes at all: that
	 * of any of the items' types. The editor needs it to describe its sidebar.
	 * It opens no change by itself, as each is checked through its item.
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
	 * Say on Settings → Galerio access that changes wait for approval.
	 *
	 * @param array<string, string[]> $levels Name and explanation of each level.
	 * @return array<string, string[]>
	 */
	public static function reword_levels( $levels ) {
		if ( isset( $levels['revise'] ) ) {
			$levels['revise'][1] = __( 'As Draft, plus changing their own once published. Changes need approval.', 'galerio-review' );
		}

		return $levels;
	}
}
