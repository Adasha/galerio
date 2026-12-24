<?php
/**
 * Capabilities of Galerio's content types.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Roles;

use Galerio\Core\Aliases\Aliases;
use WP_Role;

defined( 'ABSPATH' ) || exit;

/**
 * Gives each Galerio content type its own capabilities, e.g.
 * `edit_galerio_profiles`, instead of the page capabilities it is registered
 * with.
 *
 * Names match those of PublishPress Capabilities, so existing roles remain
 * valid. Administrators and editors are granted all capabilities once. On new
 * sites, contributors can draft and authors can publish, and contributors can
 * also upload files. Settings → Galerio access changes these.
 *
 * Capabilities are stored in the roles. The levels defined here are only names
 * for common sets.
 */
final class Type_Capabilities {

	/**
	 * Option: version of the role grants last applied.
	 */
	const VERSION_OPTION = 'galerio_type_capabilities';

	/**
	 * Role grants version. Increment to grant again.
	 */
	const VERSION = 1;

	/**
	 * Roles granted all capabilities.
	 */
	const FULL_ROLES = array( 'administrator', 'editor' );

	/**
	 * Default levels of other roles on a new site.
	 */
	const DEFAULT_LEVELS = array(
		'author'      => 'publish',
		'contributor' => 'draft',
	);

	/**
	 * Actions with a capability.
	 */
	const ACTIONS = array( 'edit', 'edit_others', 'edit_private', 'edit_published', 'publish', 'read_private', 'delete', 'delete_others', 'delete_private', 'delete_published' );

	/**
	 * Access levels and their allowed actions.
	 */
	const LEVELS = array(
		'none'    => array(),
		'draft'   => array( 'edit', 'delete' ),
		'revise'  => array( 'edit', 'delete', 'edit_published' ),
		'publish' => array( 'edit', 'delete', 'edit_published', 'publish', 'delete_published' ),
		'all'     => self::ACTIONS,
	);

	/**
	 * Level of a role whose capabilities match no other level.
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
	 * Whether Galerio manages the types' capabilities.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Filters whether Galerio's content types have their own capabilities.
		 * Return false to keep those they are registered with.
		 *
		 * @param bool $enabled Whether to use Galerio's capabilities.
		 */
		return (bool) apply_filters( 'galerio_type_capabilities', true );
	}

	/**
	 * Set a Galerio post type's capabilities at registration.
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
	 * All capabilities of a post type.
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
	 * Actions a role is allowed for a post type.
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
	 * A role's access level for a post type.
	 *
	 * @param WP_Role $role      Role.
	 * @param string  $post_type Post type.
	 * @return string One of LEVELS, or CUSTOM.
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
	 * Set a role's capabilities to those of a level.
	 *
	 * @param WP_Role $role      Role.
	 * @param string  $post_type Post type.
	 * @param string  $level     One of LEVELS. Other values are ignored.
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
	 * Grant all capabilities to administrators and editors, once per version.
	 *
	 * On new sites, also grant contributors and authors their defaults. Existing
	 * sites, and roles already configured by another plugin, are unchanged.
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
	 * Grant contributors and authors their defaults on a new site.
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
