<?php
/**
 * Media folders.
 *
 * @package Galerio\Media
 */

namespace Galerio\Media;

use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Media Library folders, stored as a hierarchical taxonomy on attachments.
 *
 * - Shared folders are visible to everyone who can upload, and managed by
 *   selected roles.
 * - Personal folders (optional, Settings → Media) are visible to and managed by
 *   their owner only. They sit under a hidden root folder per user, so names can
 *   repeat between users.
 *
 * A file can be in one shared folder and in one folder per user. Folders do not
 * affect file locations on disk, except as described in Folder_Directories.
 */
final class Folders {

	/**
	 * Taxonomy.
	 */
	const TAXONOMY = 'galerio_media_folder';

	/**
	 * Term meta: owner's user ID, or 0 for shared folders.
	 */
	const OWNER = 'galerio_owner';

	/**
	 * Term meta: marks a user's hidden root folder.
	 */
	const ROOT = 'galerio_root';

	/**
	 * Term meta: position among siblings.
	 */
	const ORDER = 'galerio_order';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'get_terms_args', array( __CLASS__, 'scope_admin_screen' ), 10, 2 );
		add_filter( 'rest_' . self::TAXONOMY . '_query', array( __CLASS__, 'scope' ) );
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap' ), 10, 4 );
		add_filter( 'pre_insert_term', array( __CLASS__, 'check_new' ), 10, 3 );
		add_action( 'created_' . self::TAXONOMY, array( __CLASS__, 'set_owner' ), 10, 3 );
	}

	/**
	 * Register the taxonomy and its term meta.
	 */
	public static function register() {
		register_taxonomy(
			self::TAXONOMY,
			'attachment',
			array(
				'labels'                => array(
					'name'          => __( 'Folders', 'galerio-media' ),
					'singular_name' => __( 'Folder', 'galerio-media' ),
					'add_new_item'  => __( 'Add folder', 'galerio-media' ),
					'edit_item'     => __( 'Edit folder', 'galerio-media' ),
					'search_items'  => __( 'Search folders', 'galerio-media' ),
					'all_items'     => __( 'All folders', 'galerio-media' ),
					'parent_item'   => __( 'Parent folder', 'galerio-media' ),
					'not_found'     => __( 'No folders yet.', 'galerio-media' ),
				),
				'hierarchical'          => true,
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_admin_column'     => false,
				'show_in_rest'          => true,
				'rest_base'             => 'media-folders',
				'query_var'             => false,
				'rewrite'               => false,
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array(
					'manage_terms' => 'upload_files',
					'edit_terms'   => 'upload_files',
					'delete_terms' => 'upload_files',
					'assign_terms' => 'upload_files',
				),
			)
		);

		foreach ( array( self::OWNER, self::ROOT, self::ORDER ) as $key ) {
			register_term_meta(
				self::TAXONOMY,
				$key,
				array(
					'type'              => 'integer',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'absint',
					'auth_callback'     => '__return_false',
				)
			);
		}
	}

	/**
	 * Whether a user can manage shared folders.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function can_manage_shared( $user_id ) {
		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return false;
		}

		// Administrators, or the roles selected on Settings → Media.
		return in_array( 'administrator', $user->roles, true ) || (bool) array_intersect( $user->roles, Settings::folder_managers() );
	}

	/**
	 * A folder's owner: a user ID, or 0 for shared folders.
	 *
	 * @param int $term_id Folder.
	 * @return int
	 */
	public static function owner( $term_id ) {
		return (int) get_term_meta( $term_id, self::OWNER, true );
	}

	/**
	 * A user's hidden root folder.
	 *
	 * @param int  $user_id User.
	 * @param bool $create  Whether to create it if missing.
	 * @return int Term ID, or 0.
	 */
	public static function user_root( $user_id, $create = false ) {
		$user_id = (int) $user_id;

		if ( ! $user_id ) {
			return 0;
		}

		$roots = get_terms(
			array(
				'taxonomy'    => self::TAXONOMY,
				'hide_empty'  => false,
				'fields'      => 'ids',
				'galerio_all' => true,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One small lookup.
					array(
						'key'   => self::ROOT,
						'value' => $user_id,
					),
				),
			)
		);

		if ( $roots && ! is_wp_error( $roots ) ) {
			return (int) $roots[0];
		}

		if ( ! $create ) {
			return 0;
		}

		$term = wp_insert_term(
			'galerio-user-' . $user_id,
			self::TAXONOMY,
			array(
				'slug'                => 'galerio-user-' . $user_id,
				'galerio_owner'       => $user_id,
				'galerio_skip_checks' => true,
			)
		);

		if ( is_wp_error( $term ) ) {
			return 0;
		}

		update_term_meta( $term['term_id'], self::ROOT, $user_id );
		update_term_meta( $term['term_id'], self::OWNER, $user_id );

		return (int) $term['term_id'];
	}

	/**
	 * Limit folder lists in the REST API and admin screen to shared folders and
	 * the user's own.
	 *
	 * Lookups by ID are not limited, so that assigning folders preserves those
	 * of other users.
	 *
	 * @param array $args get_terms() or REST query arguments.
	 * @return array
	 */
	public static function scope( $args ) {
		$owners = array( 0 );
		if ( Settings::personal_folders() && get_current_user_id() ) {
			$owners[] = get_current_user_id();
		}

		$scope = array(
			'relation' => 'OR',
			array(
				'key'     => self::OWNER,
				'value'   => $owners,
				'compare' => 'IN',
			),
			array(
				'key'     => self::OWNER,
				'compare' => 'NOT EXISTS',
			),
		);

		$args['meta_query'] = empty( $args['meta_query'] ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Folder lists are short.
			? $scope
			: array(
				'relation' => 'AND',
				$args['meta_query'],
				$scope,
			);

		return $args;
	}

	/**
	 * Limit the folder list on the admin screen.
	 *
	 * @param array    $args       get_terms() arguments.
	 * @param string[] $taxonomies Taxonomies.
	 * @return array
	 */
	public static function scope_admin_screen( $args, $taxonomies ) {
		global $pagenow;

		if ( is_admin() && in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) && array( self::TAXONOMY ) === array_values( (array) $taxonomies ) && empty( $args['object_ids'] ) && empty( $args['include'] ) ) {
			return self::scope( $args );
		}

		return $args;
	}

	/**
	 * Map per-folder capabilities. Shared folders are managed by the roles
	 * selected on Settings → Media, personal ones by their owner. Users who can
	 * upload can assign files to any folder visible to them.
	 *
	 * @param string[] $caps    Primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User.
	 * @param array    $args    Extra arguments; the first is the term ID.
	 * @return string[]
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_term', 'delete_term', 'assign_term' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}

		$term = get_term( (int) $args[0] );

		if ( ! $term instanceof WP_Term || self::TAXONOMY !== $term->taxonomy ) {
			return $caps;
		}

		$owner = self::owner( $term->term_id );

		if ( $owner && (int) $user_id !== $owner ) {
			return array( 'do_not_allow' );
		}

		if ( get_term_meta( $term->term_id, self::ROOT, true ) && 'assign_term' !== $cap ) {
			return array( 'do_not_allow' );
		}

		if ( ! $owner && 'assign_term' !== $cap ) {
			return self::can_manage_shared( $user_id ) ? array( 'upload_files' ) : array( 'do_not_allow' );
		}

		return array( 'upload_files' );
	}

	/**
	 * Validate a new folder: personal folders must be enabled, and shared ones
	 * require permission to manage them.
	 *
	 * @param string|WP_Error $term     Folder name.
	 * @param string          $taxonomy Taxonomy.
	 * @param array           $args     Arguments, including `parent` and `galerio_owner`.
	 * @return string|WP_Error
	 */
	public static function check_new( $term, $taxonomy, $args = array() ) {
		if ( self::TAXONOMY !== $taxonomy || is_wp_error( $term ) || ! empty( $args['galerio_skip_checks'] ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return $term;
		}

		$parent = isset( $args['parent'] ) ? (int) $args['parent'] : 0;
		$owner  = $parent ? self::owner( $parent ) : 0;
		$user   = get_current_user_id();

		if ( $owner && $owner !== $user ) {
			return new WP_Error( 'galerio_media_folder_owner', __( 'That folder belongs to someone else.', 'galerio-media' ) );
		}

		if ( ! $owner && ! self::can_manage_shared( $user ) ) {
			return new WP_Error( 'galerio_media_shared_folder', __( 'You can’t add shared folders.', 'galerio-media' ) );
		}

		return $term;
	}

	/**
	 * Set a new folder's owner to that of its parent.
	 *
	 * @param int   $term_id Folder.
	 * @param int   $tt_id   Term taxonomy ID.
	 * @param array $args    Arguments passed to wp_insert_term().
	 */
	public static function set_owner( $term_id, $tt_id, $args = array() ) {
		if ( isset( $args['galerio_owner'] ) ) {
			$owner = (int) $args['galerio_owner'];
		} else {
			$parent = (int) get_term_field( 'parent', $term_id, self::TAXONOMY );
			$owner  = $parent ? self::owner( $parent ) : 0;
		}

		update_term_meta( $term_id, self::OWNER, $owner );
	}

	/**
	 * Assign a file to a folder, replacing any other folder in the same space
	 * (shared, or the owner's).
	 *
	 * @param int $attachment_id File.
	 * @param int $term_id       Folder, or 0 to remove the file from its folder.
	 * @param int $owner         With $term_id 0: owner of the space to remove it from, or 0 for shared.
	 * @return bool
	 */
	public static function file( $attachment_id, $term_id, $owner = 0 ) {
		$owner = $term_id ? self::owner( $term_id ) : (int) $owner;

		// Includes other users' folders, which must be preserved.
		$current = wp_get_object_terms(
			$attachment_id,
			self::TAXONOMY,
			array(
				'fields'      => 'ids',
				'galerio_all' => true,
			)
		);

		if ( is_wp_error( $current ) ) {
			return false;
		}

		$keep = array_filter(
			$current,
			function ( $id ) use ( $owner ) {
				return self::owner( $id ) !== $owner;
			}
		);

		if ( $term_id ) {
			$keep[] = (int) $term_id;
		}

		return ! is_wp_error( wp_set_object_terms( $attachment_id, array_values( array_map( 'intval', $keep ) ), self::TAXONOMY ) );
	}

	/**
	 * Move a folder and its descendants within its space, or to the top level
	 * with $parent_id 0.
	 *
	 * Requires permission to manage the folder. Folders cannot move between
	 * shared and personal spaces.
	 *
	 * @param int $term_id   Folder.
	 * @param int $parent_id New parent folder, or 0 for the top level.
	 * @return true|WP_Error
	 */
	public static function move( $term_id, $parent_id ) {
		$term = get_term( $term_id, self::TAXONOMY );

		if ( ! $term instanceof WP_Term || ! current_user_can( 'edit_term', $term_id ) ) {
			return new WP_Error( 'galerio_media_folder_forbidden', __( 'You can’t move that folder.', 'galerio-media' ), array( 'status' => 403 ) );
		}

		$owner = self::owner( $term_id );

		if ( ! $parent_id ) {
			$parent_id = $owner ? self::user_root( $owner, true ) : 0;
		} elseif ( self::owner( $parent_id ) !== $owner || ! get_term( $parent_id, self::TAXONOMY ) instanceof WP_Term || ( ! $owner && get_term_meta( $parent_id, self::ROOT, true ) ) ) {
			return new WP_Error( 'galerio_media_folder_space', __( 'Shared folders can only move among shared folders, and your own among yours.', 'galerio-media' ), array( 'status' => 400 ) );
		}

		// Prevent moving a folder into itself or a descendant.
		for ( $id = (int) $parent_id; $id; $id = (int) get_term_field( 'parent', $id, self::TAXONOMY ) ) {
			if ( (int) $term_id === $id ) {
				return new WP_Error( 'galerio_media_folder_loop', __( 'A folder can’t go inside itself.', 'galerio-media' ), array( 'status' => 400 ) );
			}
		}

		if ( (int) $term->parent === (int) $parent_id ) {
			return true;
		}

		$result = wp_update_term( $term_id, self::TAXONOMY, array( 'parent' => (int) $parent_id ) );

		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		return true;
	}

	/**
	 * Tax query for files in a folder visible to the current user, or in no
	 * shared folder.
	 *
	 * @param int|string $folder Folder ID, "unfiled", or 0 for all files.
	 * @return array|null Tax query, or null for no restriction.
	 */
	public static function tax_query( $folder ) {
		if ( 'unfiled' === $folder ) {
			$shared = get_terms(
				array(
					'taxonomy'    => self::TAXONOMY,
					'hide_empty'  => false,
					'fields'      => 'ids',
					'galerio_all' => true,
					'meta_key'    => self::OWNER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Shared folders.
					'meta_value'  => 0, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Shared folders.
				)
			);

			return array(
				array(
					'taxonomy' => self::TAXONOMY,
					'terms'    => is_wp_error( $shared ) || ! $shared ? array( 0 ) : $shared,
					'operator' => 'NOT IN',
				),
			);
		}

		$folder = absint( $folder );
		if ( ! $folder || ! current_user_can( 'assign_term', $folder ) ) {
			return null;
		}

		return array(
			array(
				'taxonomy'         => self::TAXONOMY,
				'terms'            => $folder,
				'include_children' => false,
			),
		);
	}

	/**
	 * Parse a folder parameter: "unfiled", or a folder ID (0 for none).
	 *
	 * @param mixed $value Raw value.
	 * @return int|string
	 */
	public static function parse_choice( $value ) {
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';

		return 'unfiled' === $value ? 'unfiled' : absint( $value );
	}

	/**
	 * Folders visible to a user, as a flat list in tree order for dropdowns.
	 *
	 * @param int $user_id User.
	 * @return array[] Each with `id`, `name`, `depth` and `owner`.
	 */
	public static function tree( $user_id ) {
		$owners = array( 0 );
		if ( Settings::personal_folders() && $user_id ) {
			$owners[] = (int) $user_id;
		}

		$terms = get_terms(
			array(
				'taxonomy'    => self::TAXONOMY,
				'hide_empty'  => false,
				'galerio_all' => true,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$children = array();
		foreach ( $terms as $term ) {
			if ( in_array( self::owner( $term->term_id ), $owners, true ) ) {
				$children[ $term->parent ][] = $term;
			}
		}

		foreach ( $children as $parent => $list ) {
			usort(
				$list,
				function ( $a, $b ) {
					// Personal folders before shared ones.
					$root = (int) (bool) get_term_meta( $b->term_id, self::ROOT, true ) - (int) (bool) get_term_meta( $a->term_id, self::ROOT, true );
					if ( $root ) {
						return $root;
					}
					$order = (int) get_term_meta( $a->term_id, self::ORDER, true ) - (int) get_term_meta( $b->term_id, self::ORDER, true );
					return $order ? $order : strnatcasecmp( $a->name, $b->name );
				}
			);
			$children[ $parent ] = $list;
		}

		$flat = array();
		$walk = function ( $parent_id, $depth ) use ( &$walk, &$flat, $children ) {
			foreach ( isset( $children[ $parent_id ] ) ? $children[ $parent_id ] : array() as $term ) {
				$root   = (int) get_term_meta( $term->term_id, self::ROOT, true );
				$flat[] = array(
					'id'    => $term->term_id,
					'name'  => $root ? __( 'My folders', 'galerio-media' ) : $term->name,
					'depth' => $depth,
					'owner' => self::owner( $term->term_id ),
					'root'  => (bool) $root,
				);
				$walk( $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );

		return $flat;
	}
}
