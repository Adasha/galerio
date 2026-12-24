<?php
/**
 * Upload privacy.
 *
 * @package Galerio\Media
 */

namespace Galerio\Media;

use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Limits users to their own uploads in the Media Library, media modal and block
 * editor when all their roles are selected on Settings → Media. Defaults to
 * roles that can upload but cannot edit others' posts. Administrators are never
 * limited.
 *
 * Only affects admin listings. Published files remain public.
 */
final class Own_Uploads {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'ajax_args' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'list_view' ) );
		add_filter( 'rest_attachment_query', array( __CLASS__, 'rest_args' ) );
	}

	/**
	 * Whether the current user is limited to their own uploads.
	 *
	 * @return bool
	 */
	public static function applies() {
		$roles = is_user_logged_in() ? wp_get_current_user()->roles : array();

		// Any role outside the list, such as administrator, grants full access.
		return $roles && ! array_diff( $roles, Settings::own_uploads_roles() );
	}

	/**
	 * Filter the Media Library grid and media modal queries.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function ajax_args( $args ) {
		if ( self::applies() ) {
			$args['author'] = get_current_user_id();
		}

		return $args;
	}

	/**
	 * Filter the Media Library's list view query.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function list_view( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'attachment' !== $query->get( 'post_type' ) || ! self::applies() ) {
			return;
		}

		global $pagenow;
		if ( 'upload.php' === $pagenow ) {
			$query->set( 'author', get_current_user_id() );
		}
	}

	/**
	 * Filter the REST API query used by the block editor. Only affects logged-in
	 * users.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function rest_args( $args ) {
		if ( self::applies() ) {
			$args['author'] = get_current_user_id();
		}

		return $args;
	}
}
