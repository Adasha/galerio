<?php
/**
 * New items waiting for review.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reviews items submitted for the first time. These are WordPress's own pending
 * posts and stay so: approving one publishes it, as the editor's Publish button
 * does, and sending it back makes it a draft again with a note for its author.
 */
final class Submissions {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'clear_note' ), 10, 3 );
	}

	/**
	 * Everything in a new item that a reviewer should see.
	 *
	 * @param WP_Post $post Item.
	 * @return array<string, mixed> Values by part.
	 */
	public static function parts( WP_Post $post ) {
		$parts = Parts::read( $post, $post->post_type );

		foreach ( galerio_fields()->all( galerio_fields()->object_of( $post ) ) as $field ) {
			if ( ! $field->value_callback ) {
				$parts[ "field:{$field->name}" ] = galerio_fields()->stored( $field, $post->ID );
			}
		}

		return $parts;
	}

	/**
	 * A fingerprint of a new item, so a reviewer publishes what they were shown.
	 *
	 * @param WP_Post $post Item.
	 * @return string
	 */
	public static function version( WP_Post $post ) {
		return md5( wp_json_encode( self::parts( $post ) ) );
	}

	/**
	 * Publish a new item, or schedule it when it's dated in the future.
	 *
	 * @param int    $post_id Item.
	 * @param string $version The version() the reviewer was shown.
	 * @return true|WP_Error
	 */
	public static function approve( $post_id, $version ) {
		$error = self::error( $post_id );

		if ( $error ) {
			return $error;
		}

		if ( self::version( get_post( $post_id ) ) !== $version ) {
			return new WP_Error( 'galerio_review_changed_since', __( 'This has been edited since you opened it. Look at it again before approving it.', 'galerio-review' ), array( 'status' => 409 ) );
		}

		return self::set_status( $post_id, 'publish' );
	}

	/**
	 * Send a new item back to its author to work on.
	 *
	 * @param int    $post_id Item.
	 * @param string $note    What needs doing.
	 * @return true|WP_Error
	 */
	public static function send_back( $post_id, $note = '' ) {
		$error  = self::error( $post_id );
		$result = $error ? $error : self::set_status( $post_id, 'draft' );

		if ( true === $result ) {
			Changes::save_note( $post_id, $note );
			Emails::sent_back( $post_id, $note );
		}

		return $result;
	}

	/**
	 * A note has been dealt with once the item is submitted again or published.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Item.
	 */
	public static function clear_note( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && in_array( $new_status, array( 'pending', 'publish', 'future', 'private' ), true ) && in_array( $post->post_type, Aliases::TYPES, true ) ) {
			delete_post_meta( $post->ID, Changes::NOTE );
		}
	}

	/**
	 * Why the current user can't review an item now, if they can't.
	 *
	 * @param int $post_id Item.
	 * @return WP_Error|null
	 */
	private static function error( $post_id ) {
		if ( ! Access::can_review( get_current_user_id(), (string) get_post_type( $post_id ) ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'galerio_review_forbidden', __( 'Sorry, you are not allowed to do that.', 'galerio-review' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return 'pending' === get_post_status( $post_id )
			? null
			: new WP_Error( 'galerio_review_not_submitted', __( 'This isn’t waiting for review any more.', 'galerio-review' ), array( 'status' => 409 ) );
	}

	/**
	 * Change an item's status.
	 *
	 * @param int    $post_id Item.
	 * @param string $status  Status.
	 * @return true|WP_Error
	 */
	private static function set_status( $post_id, $status ) {
		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $status,
			),
			true
		);

		return is_wp_error( $result ) ? $result : true;
	}
}
