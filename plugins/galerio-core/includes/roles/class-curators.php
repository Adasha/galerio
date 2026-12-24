<?php
/**
 * Curators' access to collections.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Roles;

use Galerio\Core\Fields\Field;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Lets curators edit the collections they curate as if they were the author.
 *
 * A user curates a collection when a profile they authored is among its
 * curators. The user's role still determines what they can do, and deletion
 * still requires being the author or having delete_others.
 *
 * Only the collection's own list is checked. The reverse field on profiles also
 * writes to that list, so it only accepts collections the user can already edit.
 */
final class Curators {

	/**
	 * Field listing a collection's curators.
	 */
	const FIELD = 'collection.curators';

	/**
	 * Reverse field on profiles.
	 */
	const INVERSE = 'profile.curated_collections';

	/**
	 * Curated post type.
	 */
	const TYPE = 'galerio_collection';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'map_meta_cap', array( __CLASS__, 'filter_caps' ), 10, 4 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_author' ), 10, 2 );
		add_action( 'load-post.php', array( __CLASS__, 'drop_sent_author' ) );
	}

	/**
	 * Whether a user curates a collection.
	 *
	 * @param int         $user_id User.
	 * @param int|WP_Post $post    Collection.
	 * @return bool
	 */
	public static function is_curator( $user_id, $post ) {
		$post = get_post( $post );

		if ( ! $user_id || ! $post || self::TYPE !== $post->post_type ) {
			return false;
		}

		$field = galerio_fields()->get( self::FIELD );
		$is    = false;

		foreach ( $field ? (array) galerio_fields()->stored( $field, $post->ID ) : array() as $id ) {
			$profile = get_post( $id );

			if ( $profile && (int) $profile->post_author === (int) $user_id && 'trash' !== $profile->post_status ) {
				$is = true;
				break;
			}
		}

		/**
		 * Filters whether a user may edit a collection as a curator. Return
		 * false to make curators a credit only.
		 *
		 * @param bool    $is      Whether the user curates the collection.
		 * @param int     $user_id User.
		 * @param WP_Post $post    Collection.
		 */
		return (bool) apply_filters( 'galerio_curator_can_edit', $is, (int) $user_id, $post );
	}

	/**
	 * Collections a user curates.
	 *
	 * @param int $user_id User.
	 * @return int[]
	 */
	public static function curated( $user_id ) {
		$field = galerio_fields()->get( self::INVERSE );

		if ( ! $user_id || ! $field ) {
			return array();
		}

		$profiles = get_posts(
			array(
				'post_type'   => 'galerio_profile',
				'post_status' => 'any',
				'author'      => $user_id,
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$ids      = array();

		foreach ( $profiles as $profile ) {
			$ids = array_merge( $ids, (array) galerio_fields()->stored( $field, $profile ) );
		}

		return array_values(
			array_filter(
				array_unique( array_map( 'intval', $ids ) ),
				function ( $id ) use ( $user_id ) {
					return self::is_curator( $user_id, $id );
				}
			)
		);
	}

	/**
	 * Map a curator's capabilities to those of the item's author.
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User.
	 * @param array    $args    Arguments; the first is the item.
	 * @return string[]
	 */
	public static function filter_caps( $caps, $cap, $user_id, $args ) {
		if ( empty( $args[0] ) || ! in_array( $cap, array( 'edit_post', 'edit_page', 'read_post', 'read_page' ), true ) ) {
			return $caps;
		}

		$post = get_post( $args[0] );

		// Revisions and autosaves use the parent's permissions.
		if ( $post && 'revision' === $post->post_type ) {
			$post = get_post( $post->post_parent );
		}

		if ( ! $post || self::TYPE !== $post->post_type || 'trash' === $post->post_status || (int) $post->post_author === (int) $user_id ) {
			return $caps;
		}

		// Published items are readable by everyone.
		if ( 0 === strpos( $cap, 'read_' ) && 'publish' === $post->post_status ) {
			return $caps;
		}

		if ( ! self::is_curator( $user_id, $post ) ) {
			return $caps;
		}

		$type = get_post_type_object( $post->post_type );
		$own  = in_array( $post->post_status, array( 'publish', 'future', 'private' ), true )
			? $type->cap->edit_published_posts
			: $type->cap->edit_posts;

		// Users with edit_others keep their existing capabilities.
		foreach ( $caps as $needed ) {
			if ( ! user_can( $user_id, $needed ) ) {
				return array( $own );
			}
		}

		return $caps;
	}

	/**
	 * Preserve the author when a curator saves a collection. Quick Edit would
	 * otherwise assign it to the curator, as collections have no author field.
	 *
	 * @param array $data    Post data to save.
	 * @param array $postarr Submitted post data.
	 * @return array
	 */
	public static function keep_author( $data, $postarr ) {
		$post = empty( $postarr['ID'] ) || self::TYPE !== $data['post_type'] ? null : get_post( $postarr['ID'] );
		$user = get_current_user_id();

		if ( $post && $user && self::TYPE === $post->post_type
			&& (int) $post->post_author !== $user
			&& (int) $data['post_author'] === $user
			&& ! user_can( $user, get_post_type_object( self::TYPE )->cap->edit_others_posts ) ) {
			$data['post_author'] = $post->post_author;
		}

		return $data;
	}

	/**
	 * Drop the submitted author when a curator saves legacy meta boxes.
	 * WordPress rejects the request from users without edit_others.
	 * keep_author() preserves the value.
	 */
	public static function drop_sent_author() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only removes a value, before WordPress checks the form.
		$id = isset( $_POST['post_ID'] ) && is_scalar( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;

		if ( $id && isset( $_POST['post_author'] ) && self::is_curator( get_current_user_id(), $id )
			&& ! current_user_can( get_post_type_object( self::TYPE )->cap->edit_others_posts ) ) {
			unset( $_POST['post_author'] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Find a collection that saving a profile's list would add or remove but the
	 * current user cannot edit. Prevents users from making themselves curators.
	 *
	 * @param Field $field Field being saved.
	 * @param mixed $value New value.
	 * @param int   $id    Profile being saved, or 0 when new.
	 * @return int Collection ID, or 0 for none.
	 */
	public static function refused( Field $field, $value, $id ) {
		if ( self::INVERSE !== $field->key ) {
			return 0;
		}

		$new = (array) $field->normalise( $value );
		$old = $id ? (array) galerio_fields()->stored( $field, $id ) : array();

		foreach ( array_merge( array_diff( $new, $old ), array_diff( $old, $new ) ) as $collection ) {
			if ( get_post( $collection ) && ! current_user_can( 'edit_post', $collection ) ) {
				return (int) $collection;
			}
		}

		return 0;
	}
}
