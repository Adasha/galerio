<?php
/**
 * The archives, in the editor's link search.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Archives;

use Galerio\Core\Aliases\Aliases;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Offers the list of works, profiles, collections and articles by name when
 * adding a link, e.g. to a menu.
 *
 * WordPress's link search finds items and terms but not archives, so their
 * addresses had to be typed. The search is the REST API's /wp/v2/search. The
 * archives are added to its first page, only for people who can edit posts:
 * public searches are unchanged.
 *
 * Each one's ID is text, not a number. The editor requires an ID, but only
 * stores whole numbers, so what it saves is a plain link and never a link to
 * the post with that ID. Changing an existing link keeps the old item's ID,
 * which assets/js/archive-links.js removes.
 */
final class Archive_Links {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'add' ), 10, 3 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Load the editor script, with the archives' addresses.
	 */
	public static function enqueue() {
		$archives = array();

		foreach ( Aliases::TYPES as $post_type ) {
			$archives[ $post_type ] = (string) get_post_type_archive_link( $post_type );
		}

		wp_enqueue_script(
			'galerio-archive-links',
			GALERIO_CORE_URL . 'assets/js/archive-links.js',
			array( 'wp-block-editor', 'wp-data', 'wp-element', 'wp-hooks' ),
			GALERIO_CORE_VERSION,
			true
		);
		wp_add_inline_script( 'galerio-archive-links', 'window.galerioArchiveLinks = ' . wp_json_encode( $archives ) . ';', 'before' );
	}

	/**
	 * Put the matching archives before the items found.
	 *
	 * @param mixed           $response Response.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function add( $response, $handler, $request ) {
		if ( ! $response instanceof WP_REST_Response || '/wp/v2/search' !== $request->get_route() || 'GET' !== $request->get_method() ) {
			return $response;
		}

		if ( 'post' !== $request['type'] || 1 !== (int) $request['page'] || $request['include'] || ! current_user_can( 'edit_posts' ) ) {
			return $response;
		}

		$found = self::find( (string) $request['search'], (array) $request['subtype'] );

		if ( $found ) {
			$response->set_data( array_merge( $found, (array) $response->get_data() ) );
		}

		return $response;
	}

	/**
	 * The archives that match a search, as search results.
	 *
	 * @param string   $search   Words searched for, or '' for the suggestions shown before typing.
	 * @param string[] $subtypes Post types asked for; 'any' for all.
	 * @return array[]
	 */
	private static function find( $search, array $subtypes ) {
		$words = preg_split( '/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY );
		$words = $words ? $words : array();
		// Before typing, the menu editor asks for pages only.
		$all   = ! $subtypes || in_array( 'any', $subtypes, true ) || ( ! $words && in_array( 'page', $subtypes, true ) );
		$found = array();

		foreach ( Aliases::TYPES as $post_type ) {
			$type = get_post_type_object( $post_type );
			$url  = get_post_type_archive_link( $post_type );

			if ( ! $type || ! $url || ( ! $all && ! in_array( $post_type, $subtypes, true ) ) ) {
				continue;
			}

			$names = $type->labels->name . ' ' . $type->labels->singular_name;

			foreach ( $words as $word ) {
				if ( false === mb_stripos( $names, $word ) ) {
					continue 2;
				}
			}

			$found[] = array(
				'id'      => 'archive-' . $post_type,
				'title'   => esc_html( $type->labels->name ),
				'url'     => $url,
				'type'    => 'post',
				'subtype' => $post_type,
			);
		}

		return $found;
	}
}
