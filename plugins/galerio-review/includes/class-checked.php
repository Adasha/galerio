<?php
/**
 * Last checked version of an item.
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
 * Stores a copy of an item as last checked by a reviewer, including Galerio's
 * fields, which revisions omit. The flag page compares the item with it and can
 * restore parts.
 *
 * Items flagged before their first check store their state at that time. Items
 * never flagged have no copy.
 */
final class Checked {

	/**
	 * Meta: the parts as JSON, the reviewer (0 if unchecked) and the time.
	 */
	const META = '_galerio_review_checked';

	/**
	 * An item's checked copy.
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

		// Copies made before 0.1.2 stored the item's own image when there was no featured image.
		if ( ! empty( $parts['thumbnail'] ) && Featured_Image::own( $post_id ) === $parts['thumbnail'] && ! Featured_Image::stored( $post_id ) ) {
			$parts['thumbnail'] = 0;
		}

		return array( 'parts' => $parts ) + $copy;
	}

	/**
	 * Store a copy, replacing any existing one.
	 *
	 * @param int                  $post_id Item.
	 * @param array<string, mixed> $parts   Values by part, from Submissions::parts().
	 * @param int                  $user_id Reviewer, or 0 if unchecked.
	 * @param int                  $time    Timestamp, or 0 for now.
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
	 * Store an item's current state as checked by the current user.
	 *
	 * @param int $post_id Item.
	 */
	public static function take( $post_id ) {
		self::save( $post_id, Submissions::parts( get_post( $post_id ) ), get_current_user_id() );
	}

	/**
	 * Add a reviewer's own changes to the checked copy. Parts already changed by
	 * others still count as unchecked.
	 *
	 * @param int                  $post_id Item.
	 * @param array<string, mixed> $before  Parts before the change.
	 * @param array<string, mixed> $after   Parts after the change.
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
	 * Differences between an item and its checked copy. Parts missing from
	 * either, such as newly added fields, are ignored.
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
	 * Reason the current user cannot restore a part, if any. Requires the same
	 * permissions as the editor.
	 *
	 * @param string  $part  Part.
	 * @param WP_Post $post  Item.
	 * @param mixed   $value Value to restore.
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
	 * Restore parts of an item from its checked copy.
	 *
	 * @param int      $post_id Item.
	 * @param string[] $parts   Parts.
	 * @param string   $version Submissions::version() shown to the reviewer.
	 * @return true|WP_Error True, or an error if nothing was restored.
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
	 * Error for an item modified since the reviewer loaded it.
	 *
	 * @return WP_Error
	 */
	public static function changed_since() {
		return new WP_Error( 'galerio_review_changed_since', __( 'This has been edited since you opened it. Look at it again first.', 'galerio-review' ), array( 'status' => 409 ) );
	}
}
