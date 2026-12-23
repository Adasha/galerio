<?php
/**
 * The last checked version of an item.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Fields\Featured_Image;
use Galerio\Core\Fields\Rest as Fields_Rest;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a copy of an item as a reviewer last checked it, Galerio's fields
 * included, which WordPress's revisions leave out. The flag page compares the
 * item with it, and can put parts of it back.
 *
 * An item flagged before anyone has checked it gets a copy of how it was then,
 * so there's still something to compare with. Items that are never flagged
 * have no copy.
 */
final class Checked {

	/**
	 * Meta holding the copy: the parts as JSON, who checked it, or 0 when
	 * nobody has, and when it was made.
	 */
	const META = '_galerio_review_checked';

	/**
	 * An item's copy.
	 *
	 * @param int $post_id Item.
	 * @return array{parts: array<string, mixed>, user: int, time: int}|null
	 */
	public static function get( $post_id ) {
		$copy  = get_post_meta( $post_id, self::META, true );
		$parts = is_array( $copy ) ? json_decode( $copy['parts'], true ) : null;

		if ( ! is_array( $parts ) ) {
			return null;
		}

		foreach ( $parts as $part => $value ) {
			$field = Parts::field( $part, get_post_type( $post_id ) );

			if ( $field ) {
				$parts[ $part ] = $field->normalise( $value );
			}
		}

		// Copies from before 0.1.2 hold the item's own image where it had no featured image.
		if ( ! empty( $parts['thumbnail'] ) && Featured_Image::own( $post_id ) === $parts['thumbnail'] && ! Featured_Image::stored( $post_id ) ) {
			$parts['thumbnail'] = 0;
		}

		return array( 'parts' => $parts ) + $copy;
	}

	/**
	 * Keep a copy, replacing any before it.
	 *
	 * @param int                  $post_id Item.
	 * @param array<string, mixed> $parts   Values by part, from Submissions::parts().
	 * @param int                  $user_id Who checked it, or 0 when nobody has.
	 * @param int                  $time    When, or 0 for now.
	 */
	public static function save( $post_id, array $parts, $user_id, $time = 0 ) {
		update_post_meta(
			$post_id,
			self::META,
			wp_slash(
				array(
					'parts' => wp_json_encode( $parts ),
					'user'  => $user_id,
					'time'  => $time ? $time : time(),
				)
			)
		);
	}

	/**
	 * Keep a copy of an item as it is now, as checked by the current user.
	 *
	 * @param int $post_id Item.
	 */
	public static function take( $post_id ) {
		self::save( $post_id, Submissions::parts( get_post( $post_id ) ), get_current_user_id() );
	}

	/**
	 * Count what a reviewer has just changed as checked. A part that someone
	 * else had already changed still shows as changed.
	 *
	 * @param int                  $post_id Item.
	 * @param array<string, mixed> $before  Its parts before.
	 * @param array<string, mixed> $after   Its parts now.
	 */
	public static function accept( $post_id, array $before, array $after ) {
		$copy = self::get( $post_id );

		if ( ! $copy ) {
			return;
		}

		$parts = $copy['parts'];

		foreach ( $after as $part => $value ) {
			if ( array_key_exists( $part, $parts ) && array_key_exists( $part, $before ) && Parts::same( $part, $parts[ $part ], $before[ $part ] ) ) {
				$parts[ $part ] = $value;
			}
		}

		self::save( $post_id, $parts, $copy['user'], $copy['time'] );
	}

	/**
	 * What differs between an item and its copy. Parts only one of them has
	 * are left out, such as a field added to Galerio since.
	 *
	 * @param WP_Post $post Item.
	 * @return array<string, array{checked: mixed, live: mixed}> By part.
	 */
	public static function differences( WP_Post $post ) {
		$copy        = self::get( $post->ID );
		$differences = array();

		foreach ( $copy ? Submissions::parts( $post ) : array() as $part => $live ) {
			if ( array_key_exists( $part, $copy['parts'] ) && ! Parts::same( $part, $copy['parts'][ $part ], $live ) ) {
				$differences[ $part ] = array(
					'checked' => $copy['parts'][ $part ],
					'live'    => $live,
				);
			}
		}

		return $differences;
	}

	/**
	 * Why the current user can't put a part back, if they can't: they can do
	 * here only what they could in the editor.
	 *
	 * @param string  $part  Part.
	 * @param WP_Post $post  Item.
	 * @param mixed   $value Value to put back.
	 * @return WP_Error|null
	 */
	public static function error( $part, WP_Post $post, $value ) {
		$field   = Parts::field( $part, $post->post_type );
		$allowed = current_user_can( 'edit_post', $post->ID );

		if ( $field && $allowed ) {
			return Fields_Rest::validate( array( $field ), array( $field->name => $value ), $post->ID );
		}

		if ( 0 === strpos( $part, 'terms:' ) ) {
			$taxonomy = get_taxonomy( substr( $part, 6 ) );
			$allowed  = $allowed && $taxonomy && current_user_can( $taxonomy->cap->assign_terms );
		} elseif ( 0 === strpos( $part, 'meta:' ) ) {
			$allowed = $allowed && current_user_can( 'edit_post_meta', $post->ID, substr( $part, 5 ) );
		}

		return $allowed ? null : new WP_Error( 'galerio_review_forbidden', __( 'You can’t edit this, so you can’t put it back.', 'galerio-review' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Put parts of an item back as they were in its copy.
	 *
	 * @param int      $post_id Item.
	 * @param string[] $parts   Parts.
	 * @param string   $version The Submissions::version() the reviewer was shown.
	 * @return true|WP_Error Nothing is put back when one of them can't be.
	 */
	public static function put_back( $post_id, array $parts, $version ) {
		$post = get_post( $post_id );

		if ( ! $post || ! Access::can_review( get_current_user_id(), $post->post_type ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'galerio_review_forbidden', __( 'Sorry, you are not allowed to do that.', 'galerio-review' ), array( 'status' => rest_authorization_required_code() ) );
		}

		if ( Submissions::version( $post ) !== $version ) {
			return self::changed_since();
		}

		$values = wp_list_pluck( array_intersect_key( self::differences( $post ), array_flip( $parts ) ), 'checked' );

		if ( ! $values ) {
			return new WP_Error( 'galerio_review_nothing_chosen', __( 'Tick what to put back first.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		foreach ( $values as $part => $value ) {
			$error = self::error( $part, $post, $value );

			if ( $error ) {
				return $error;
			}
		}

		return Changes::write( $post, $values );
	}

	/**
	 * The error for an item that's no longer as the reviewer was shown it.
	 *
	 * @return WP_Error
	 */
	public static function changed_since() {
		return new WP_Error( 'galerio_review_changed_since', __( 'This has been edited since you opened it. Look at it again first.', 'galerio-review' ), array( 'status' => 409 ) );
	}
}
