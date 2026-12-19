<?php
/**
 * The editor, on a change.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Opens a change in place of a published item for people whose changes are
 * held, and makes WordPress's editor show it as the item it's for.
 *
 * Every way in is the item's own edit address, so links, bookmarks and emails
 * need no special case: someone who can publish gets the item, and someone who
 * can't gets its held change.
 */
final class Editor {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'load-post.php', array( __CLASS__, 'open' ) );
		add_filter( 'galerio_edited_post_type', array( __CLASS__, 'edited_type' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'assets' ) );

		// WordPress refuses this list before loading it, as no role has the type's permissions.
		add_action( 'load-edit.php', array( __CLASS__, 'leave' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'leave' ) );
	}

	/**
	 * The address that opens an item, or its change, for editing.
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
	 * On the way to the editor: send someone whose changes are held to the
	 * item's change, and name the screen after the item.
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
	 * Call the change "Profile changes" and the like, in the site's own words.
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
	 * The type whose fields and settings a change is edited with: its item's.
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
	 * Load the editor's script on a change, and on an item sent back or flagged.
	 */
	public static function assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$change = get_post();

		if ( ! $screen || 'post' !== $screen->base || ! $change ) {
			return;
		}

		// An item itself needs nothing from here unless it was sent back or flagged.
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
	 * The reviewer's note on a change or new item they sent back.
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
	 * An item's flag, as the current user may see it.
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
	 * Changes have no list of their own, so leaving the editor, or discarding
	 * a change there, goes to the list of the items it's for.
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
