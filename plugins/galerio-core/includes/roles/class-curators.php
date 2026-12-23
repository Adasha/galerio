<?php
/**
 * What a collection's curators may do with it.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Roles;

use Galerio\Core\Fields\Field;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Lets people edit the collections they curate as if they had added them.
 *
 * A collection has no author: it's credited to its curators, who are profiles.
 * A profile belongs to whoever is its author, so a person curates a collection
 * when a profile of theirs is among its curators. Their role still decides
 * what they can do, as it does with their own: nothing without access to
 * collections, and with Galerio Review their changes are held if they can't
 * publish. Deleting stays with whoever added the collection, and with people
 * who can delete others'.
 *
 * Only the collection's own list counts, which takes permission to edit it.
 * The other side, a profile's curated collections, saves to that list too, so
 * it accepts only collections the person can already edit.
 */
final class Curators {

	/**
	 * The collection's list of curators.
	 */
	const FIELD = 'collection.curators';

	/**
	 * The other side of it, on profiles.
	 */
	const INVERSE = 'profile.curated_collections';

	/**
	 * Post type they curate.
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
	 * Whether a person is among a collection's curators.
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
		 * Filters whether a person may edit a collection as one of its curators.
		 * Return false to make curators a credit only.
		 *
		 * @param bool    $is      Whether a profile of theirs is among its curators.
		 * @param int     $user_id User.
		 * @param WP_Post $post    Collection.
		 */
		return (bool) apply_filters( 'galerio_curator_can_edit', $is, (int) $user_id, $post );
	}

	/**
	 * The collections a person curates.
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
	 * Ask of a curator what WordPress asks of an item's author.
	 *
	 * @param string[] $caps    Permissions needed.
	 * @param string   $cap     Permission asked about.
	 * @param int      $user_id User.
	 * @param array    $args    The item, first.
	 * @return string[]
	 */
	public static function filter_caps( $caps, $cap, $user_id, $args ) {
		if ( empty( $args[0] ) || ! in_array( $cap, array( 'edit_post', 'edit_page', 'read_post', 'read_page' ), true ) ) {
			return $caps;
		}

		$post = get_post( $args[0] );

		// Permission on a revision or an autosave is permission on its item.
		if ( $post && 'revision' === $post->post_type ) {
			$post = get_post( $post->post_parent );
		}

		if ( ! $post || self::TYPE !== $post->post_type || 'trash' === $post->post_status || (int) $post->post_author === (int) $user_id ) {
			return $caps;
		}

		// Everyone can read what's published.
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

		// Those who may edit everyone's keep the permissions they have.
		foreach ( $caps as $needed ) {
			if ( ! user_can( $user_id, $needed ) ) {
				return array( $own );
			}
		}

		return $caps;
	}

	/**
	 * Keep whose collection it is when a curator saves it. WordPress's quick
	 * edit would make it theirs, as collections have no author box to send.
	 *
	 * @param array $data    Post data to be saved.
	 * @param array $postarr Post data as given.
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
	 * Let a curator save the boxes other plugins add under the editor. Their
	 * form names the item's author, which WordPress refuses from someone who
	 * can't edit others' items. The author is kept by keep_author().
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
	 * A collection that saving a profile's list would add or remove, when the
	 * current user can't edit it. Without this, people could make themselves
	 * curators.
	 *
	 * @param Field $field Field being saved.
	 * @param mixed $value New value.
	 * @param int   $id    Profile being saved, or 0 for a new one.
	 * @return int Collection ID, or 0 when there's none.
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
