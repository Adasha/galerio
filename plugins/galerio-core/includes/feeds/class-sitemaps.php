<?php
/**
 * Sitemap exclusions.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Excludes selected content types, taxonomies and users from WordPress's sitemap
 * (wp-sitemap.xml), as set on Settings → Reading. Nothing is excluded by
 * default.
 */
final class Sitemaps {

	/**
	 * Option: exclusions, as "post:{type}", "taxonomy:{taxonomy}" and "users".
	 */
	const OPTION = 'galerio_settings_sitemap_exclude';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'taxonomies' ) );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'provider' ), 10, 2 );
	}

	/**
	 * Current exclusions.
	 *
	 * @return string[]
	 */
	public static function excluded() {
		return array_values( array_filter( (array) get_option( self::OPTION, array() ), 'is_string' ) );
	}

	/**
	 * Keep only values that match a sitemap entry.
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize( $value ) {
		$choices = array_keys( self::choices() );

		return array_values( array_intersect( array_map( 'strval', (array) $value ), $choices ) );
	}

	/**
	 * Content types, taxonomies and users that can be excluded.
	 *
	 * @return array Key => label.
	 */
	public static function choices() {
		$choices = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$choices[ 'post:' . $type->name ] = $type->labels->name;
			}
		}

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( 'post_format' !== $taxonomy->name ) {
				$choices[ 'taxonomy:' . $taxonomy->name ] = $taxonomy->labels->name;
			}
		}

		$choices['users'] = __( 'Users (author pages)', 'galerio-core' );

		return $choices;
	}

	/**
	 * Filter the sitemap's content types.
	 *
	 * @param \WP_Post_Type[] $post_types By name.
	 * @return \WP_Post_Type[]
	 */
	public static function post_types( $post_types ) {
		foreach ( self::excluded() as $key ) {
			if ( 0 === strpos( $key, 'post:' ) ) {
				unset( $post_types[ substr( $key, 5 ) ] );
			}
		}

		return $post_types;
	}

	/**
	 * Filter the sitemap's taxonomies.
	 *
	 * @param \WP_Taxonomy[] $taxonomies By name.
	 * @return \WP_Taxonomy[]
	 */
	public static function taxonomies( $taxonomies ) {
		foreach ( self::excluded() as $key ) {
			if ( 0 === strpos( $key, 'taxonomy:' ) ) {
				unset( $taxonomies[ substr( $key, 9 ) ] );
			}
		}

		return $taxonomies;
	}

	/**
	 * Remove the users sitemap, if excluded.
	 *
	 * @param \WP_Sitemaps_Provider|false $provider Provider.
	 * @param string                      $name     Provider name.
	 * @return \WP_Sitemaps_Provider|false
	 */
	public static function provider( $provider, $name ) {
		return 'users' === $name && in_array( 'users', self::excluded(), true ) ? false : $provider;
	}
}
