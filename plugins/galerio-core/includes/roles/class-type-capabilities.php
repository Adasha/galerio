<?php
/**
 * Permissions of Galerio's content types.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Roles;

use Galerio\Core\Aliases\Aliases;
use WP_Role;

defined( 'ABSPATH' ) || exit;

/**
 * Gives each Galerio content type its own permissions, such as
 * `edit_galerio_profiles` and `publish_galerio_profiles`.
 *
 * The Pods package registers the types with page permissions, so anyone who
 * can edit pages could edit every type, and no one else could edit any. With
 * their own permissions, a role can be allowed to write profiles and works
 * without publishing them, or without touching pages: for example students
 * who submit their own profiles for review.
 *
 * The names are the ones PublishPress Capabilities uses for the same types, so
 * roles set up with it keep working, with or without it. Administrators and
 * editors are given every permission once, so they keep the access they had.
 * On a new site contributors and authors get what they can do with posts too:
 * contributors draft, authors publish. Contributors can upload files as well,
 * which WordPress doesn't let them do, as a work is little without its images.
 * Settings → Galerio access changes all of it.
 *
 * Roles hold the permissions themselves, so there's no setting to keep in
 * step: the levels here are only names for common sets of them.
 */
final class Type_Capabilities {

	/**
	 * Option recording which version of the role grants has run.
	 */
	const VERSION_OPTION = 'galerio_type_capabilities';

	/**
	 * Version of the role grants. Raise it to grant again.
	 */
	const VERSION = 1;

	/**
	 * Roles given every permission.
	 */
	const FULL_ROLES = array( 'administrator', 'editor' );

	/**
	 * What other roles are given on a new site.
	 */
	const DEFAULT_LEVELS = array(
		'author'      => 'publish',
		'contributor' => 'draft',
	);

	/**
	 * Every action a post type has a permission for.
	 */
	const ACTIONS = array( 'edit', 'edit_others', 'edit_private', 'edit_published', 'publish', 'read_private', 'delete', 'delete_others', 'delete_private', 'delete_published' );

	/**
	 * Levels of access, and the actions each allows.
	 */
	const LEVELS = array(
		'none'    => array(),
		'draft'   => array( 'edit', 'delete' ),
		'revise'  => array( 'edit', 'delete', 'edit_published' ),
		'publish' => array( 'edit', 'delete', 'edit_published', 'publish', 'delete_published' ),
		'all'     => self::ACTIONS,
	);

	/**
	 * Level of a role whose permissions match none of the levels.
	 */
	const CUSTOM = 'custom';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'register_post_type_args', array( __CLASS__, 'filter_post_type_args' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'grant' ), 20 );
	}

	/**
	 * Whether Galerio sets the types' permissions.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Filters whether Galerio gives its content types their own permissions.
		 * Return false to keep the permissions they're registered with.
		 *
		 * @param bool $enabled Whether to use Galerio's permissions.
		 */
		return (bool) apply_filters( 'galerio_type_capabilities', true );
	}

	/**
	 * Give a Galerio post type its own permissions as it is registered.
	 *
	 * @param array  $args      Registration arguments.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function filter_post_type_args( $args, $post_type ) {
		if ( ! in_array( $post_type, Aliases::TYPES, true ) || ! self::enabled() ) {
			return $args;
		}

		$args['capability_type'] = array( $post_type, $post_type . 's' );
		$args['map_meta_cap']    = true;
		unset( $args['capabilities'] );

		return $args;
	}

	/**
	 * Every permission of a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	public static function capabilities( $post_type ) {
		$plural = $post_type . 's';
		$caps   = array();

		foreach ( self::ACTIONS as $action ) {
			$caps[] = $action . '_' . $plural;
		}

		return $caps;
	}

	/**
	 * The actions a role may take with a post type.
	 *
	 * @param WP_Role $role      Role.
	 * @param string  $post_type Post type.
	 * @return string[]
	 */
	private static function allowed( WP_Role $role, $post_type ) {
		return array_values(
			array_filter(
				self::ACTIONS,
				function ( $action ) use ( $role, $post_type ) {
					return $role->has_cap( $action . '_' . $post_type . 's' );
				}
			)
		);
	}

	/**
	 * A role's level of access to a post type.
	 *
	 * @param WP_Role $role      Role.
	 * @param string  $post_type Post type.
	 * @return string One of LEVELS, or CUSTOM when its permissions match none.
	 */
	public static function level( WP_Role $role, $post_type ) {
		$allowed = self::allowed( $role, $post_type );

		foreach ( self::LEVELS as $level => $actions ) {
			if ( count( $allowed ) === count( $actions ) && ! array_diff( $allowed, $actions ) ) {
				return $level;
			}
		}

		return self::CUSTOM;
	}

	/**
	 * Give a role exactly the permissions of a level.
	 *
	 * @param WP_Role $role      Role.
	 * @param string  $post_type Post type.
	 * @param string  $level     One of LEVELS. Anything else changes nothing.
	 */
	public static function set_level( WP_Role $role, $post_type, $level ) {
		if ( ! isset( self::LEVELS[ $level ] ) ) {
			return;
		}

		$allowed = self::allowed( $role, $post_type );

		foreach ( array_diff( self::LEVELS[ $level ], $allowed ) as $action ) {
			$role->add_cap( $action . '_' . $post_type . 's' );
		}

		foreach ( array_diff( $allowed, self::LEVELS[ $level ] ) as $action ) {
			$role->remove_cap( $action . '_' . $post_type . 's' );
		}
	}

	/**
	 * Give administrators and editors every permission, once per version, and
	 * on a new site give contributors and authors theirs. A site that has run
	 * this before has its own arrangements, so those two are left alone there,
	 * as are roles another plugin has already given access.
	 */
	public static function grant() {
		if ( ! self::enabled() || (int) get_option( self::VERSION_OPTION ) >= self::VERSION ) {
			return;
		}

		foreach ( self::FULL_ROLES as $name ) {
			$role = get_role( $name );

			if ( ! $role ) {
				continue;
			}

			foreach ( Aliases::TYPES as $post_type ) {
				foreach ( self::capabilities( $post_type ) as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}

		if ( ! get_option( self::VERSION_OPTION ) ) {
			self::grant_defaults();
		}

		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Give contributors and authors their access on a new site.
	 */
	private static function grant_defaults() {
		foreach ( self::DEFAULT_LEVELS as $name => $level ) {
			$role = get_role( $name );

			if ( ! $role ) {
				continue;
			}

			foreach ( Aliases::TYPES as $post_type ) {
				if ( self::allowed( $role, $post_type ) ) {
					continue 2;
				}
			}

			foreach ( Aliases::TYPES as $post_type ) {
				self::set_level( $role, $post_type, $level );
			}

			$role->add_cap( 'upload_files' );
		}
	}
}
