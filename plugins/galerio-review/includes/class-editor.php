<?php
/**
 * Editor integration for changes.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects users whose changes are held from a published item to its change,
 * and presents the change in the editor as the item.
 *
 * Links always use the item's own edit URL. The target depends on the user's
 * permissions.
 */
final class Editor {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'load-post.php', array( __CLASS__, 'open' ) );
		add_filter( 'galerio_edited_post_type', array( __CLASS__, 'edited_type' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'assets' ) );

		// WordPress denies access to this list before it loads, as no role has the type's
		// capabilities.
		add_action( 'load-edit.php', array( __CLASS__, 'leave' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'leave' ) );
	}

	/**
	 * URL for editing an item or its change.
	 *
	 * @param int $post_id Item.
	 * @return string
	 */
	public static function url( $post_id ) {
		return add_query_arg(
			array(
				'post'   => $post_id,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Redirect users whose changes are held to the item's change, and label the
	 * screen after the item.
	 */
	public static function open() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- As for a new post, opening the editor makes the copy it edits; permission is checked.
		$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$post   = isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? get_post( absint( $_GET['post'] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $post || 'edit' !== $action ) {
			return;
		}

		if ( Changes::TYPE === $post->post_type ) {
			self::name_screen( $post );
			return;
		}

		if ( ! Access::is_held( get_current_user_id(), $post ) || ! Access::can_change( get_current_user_id(), $post->ID ) ) {
			return;
		}

		$change = Changes::start( $post->ID );

		if ( is_wp_error( $change ) ) {
			wp_die( esc_html( $change->get_error_message() ) );
		}

		wp_safe_redirect( self::url( $change ) );
		exit;
	}

	/**
	 * Label the change with the site's type name, e.g. "Profile changes".
	 *
	 * @param WP_Post $change Change.
	 */
	private static function name_screen( WP_Post $change ) {
		$item = Changes::item( $change->ID );

		if ( ! $item ) {
			return;
		}

		/* translators: %s: the site's name for one item of a content type, such as "Profile". */
		$name   = sprintf( __( '%s changes', 'galerio-review' ), get_post_type_object( $item->post_type )->labels->singular_name );
		$labels = get_post_type_object( Changes::TYPE )->labels;

		$labels->singular_name = $name;
		$labels->edit_item     = $name;
	}

	/**
	 * Use the item's type for a change's fields and settings.
	 *
	 * @param string       $post_type Post type being edited.
	 * @param WP_Post|null $post      Post being edited.
	 * @return string
	 */
	public static function edited_type( $post_type, $post ) {
		$item = Changes::TYPE === $post_type && $post ? Changes::item( $post->ID ) : null;

		return $item ? $item->post_type : $post_type;
	}

	/**
	 * Enqueue the editor script for changes, and for returned or flagged items.
	 */
	public static function assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$change = get_post();

		if ( ! $screen || 'post' !== $screen->base || ! $change ) {
			return;
		}

		// Items that are neither returned nor flagged do not need the script.
		$is_change = Changes::TYPE === $change->post_type;
		$sent_back = self::sent_back( $change->ID );
		$item      = $is_change ? Changes::item( $change->ID ) : $change;
		$flag      = $item && in_array( $item->post_type, Aliases::TYPES, true ) ? self::flag( $item ) : null;

		if ( ! $item || ( ! $is_change && ! $flag && ( ! $sent_back || ! in_array( $item->post_type, Aliases::TYPES, true ) ) ) ) {
			return;
		}

		wp_enqueue_script(
			'galerio-review-editor',
			GALERIO_REVIEW_URL . 'assets/js/editor.js',
			array( 'wp-api-fetch', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-notices', 'wp-plugins' ),
			GALERIO_REVIEW_VERSION,
			true
		);
		wp_set_script_translations( 'galerio-review-editor', 'galerio-review', GALERIO_REVIEW_DIR . 'languages' );

		wp_add_inline_script(
			'galerio-review-editor',
			'window.galerioReviewEditor = ' . wp_json_encode(
				array(
					'isChange' => $is_change,
					'type'     => Changes::TYPE,
					'itemType' => $item->post_type,
					'title'    => html_entity_decode( wp_strip_all_tags( get_the_title( $item ) ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
					'url'      => $is_change && 'publish' === $item->post_status ? get_permalink( $item ) : '',
					'preview'  => $is_change ? Preview::url( $change->ID ) : '',
					'review'   => $is_change && Access::can_review( get_current_user_id(), $item->post_type ) ? Screen::url( $change->ID ) : '',
					'sentBack' => $sent_back,
					'flag'     => $flag,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Reviewer's note on a returned change or new item.
	 *
	 * @param int $change_id Change or new item.
	 * @return array{name: string, note: string}|null
	 */
	private static function sent_back( $change_id ) {
		$note = get_post_meta( $change_id, Changes::NOTE, true );

		if ( ! is_array( $note ) ) {
			return null;
		}

		$reviewer = get_userdata( $note['user'] );

		return array(
			'name' => $reviewer ? $reviewer->display_name : '',
			'note' => $note['note'],
		);
	}

	/**
	 * An item's flag, if visible to the current user.
	 *
	 * @param WP_Post $item Item.
	 * @return array{name: string, note: string, url: string}|null
	 */
	private static function flag( WP_Post $item ) {
		$flag = in_array( $item->post_status, Flags::STATUSES, true ) ? Flags::get( $item->ID ) : null;

		if ( ! $flag ) {
			return null;
		}

		$reviewer = $flag['event'] && '' === $flag['note'] ? null : get_userdata( $flag['user'] );

		return array(
			'name' => $reviewer ? $reviewer->display_name : '',
			'note' => $flag['note'],
			'url'  => Access::can_review( get_current_user_id(), $item->post_type ) ? Screen::flag_url( $item->ID ) : '',
		);
	}

	/**
	 * Changes have no list screen, so redirect to the list of the item's type
	 * after leaving or discarding one.
	 */
	public static function leave() {
		global $pagenow, $typenow;

		if ( 'edit.php' !== $pagenow || Changes::TYPE !== $typenow ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses which list to show.
		$id = isset( $_GET['ids'] ) && is_scalar( $_GET['ids'] ) ? absint( $_GET['ids'] ) : 0;

		if ( ! $id ) {
			wp_parse_str( (string) wp_parse_url( (string) wp_get_referer(), PHP_URL_QUERY ), $from );
			$id = isset( $from['post'] ) && is_scalar( $from['post'] ) ? absint( $from['post'] ) : 0;
		}

		$item = Changes::item( $id );
		$url  = $item ? admin_url( "edit.php?post_type={$item->post_type}" ) : admin_url();

		wp_safe_redirect( $item && isset( $_GET['trashed'] ) ? add_query_arg( Lists::DISCARDED, 1, $url ) : $url );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		exit;
	}
}
