<?php
/**
 * Galerio's own content types and taxonomies.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Types;

use Galerio\Core\Fields\Relations;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the types and taxonomies. Aliases and capabilities are applied
 * through the registration filters.
 */
final class Content_Types {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		register_activation_hook( GALERIO_CORE_FILE, array( __CLASS__, 'forget_addresses' ) );

		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'before_delete_post', array( Relations::class, 'forget' ) );
	}

	/**
	 * Flush the rewrite rules on the next request, after the types are
	 * registered.
	 */
	public static function forget_addresses() {
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Whether Galerio registers its own types. Always true; used by Galerio
	 * Review 0.1.4 and earlier.
	 *
	 * @deprecated 0.29.0
	 *
	 * @return bool
	 */
	public static function active() {
		return true;
	}

	/**
	 * Register the taxonomies and post types.
	 */
	public static function register() {
		foreach ( self::taxonomies() as $taxonomy => $definition ) {
			register_taxonomy( $taxonomy, $definition['object_type'], $definition['args'] );
		}

		foreach ( self::post_types() as $post_type => $args ) {
			register_post_type( $post_type, $args );
		}
	}

	/**
	 * Post types, in menu order.
	 *
	 * @return array<string, array> Registration arguments by post type.
	 */
	public static function post_types() {
		$types = array(
			'galerio_article'    => array(
				'label'      => array( __( 'Article', 'galerio-core' ), __( 'Articles', 'galerio-core' ) ),
				'slug'       => 'article',
				'archive'    => 'articles',
				'menu_icon'  => 'dashicons-welcome-write-blog',
				'supports'   => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments', 'revisions', 'page-attributes', 'quick-edit', 'custom-fields' ),
				'taxonomies' => array( 'category', 'post_tag', 'galerio_article_category', 'galerio_label' ),
			),
			'galerio_collection' => array(
				'label'      => array( __( 'Collection', 'galerio-core' ), __( 'Collections', 'galerio-core' ) ),
				'slug'       => 'collection',
				'archive'    => 'collections',
				'menu_icon'  => 'dashicons-layout',
				'supports'   => array( 'title', 'editor', 'thumbnail', 'excerpt', 'comments', 'revisions', 'page-attributes', 'quick-edit', 'custom-fields' ),
				'taxonomies' => array( 'galerio_collection_category', 'galerio_group', 'galerio_label', 'galerio_medium' ),
			),
			'galerio_profile'    => array(
				'label'            => array( __( 'Profile', 'galerio-core' ), __( 'Profiles', 'galerio-core' ) ),
				'slug'             => 'profile',
				'archive'          => 'profiles',
				'menu_icon'        => 'dashicons-id',
				'description'      => __( 'Profile page for creators.', 'galerio-core' ),
				'hierarchical'     => false,
				'delete_with_user' => true,
				'supports'         => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions', 'page-attributes', 'quick-edit', 'custom-fields' ),
				'taxonomies'       => array( 'galerio_group', 'galerio_label', 'galerio_medium', 'galerio_role' ),
			),
			'galerio_work'       => array(
				'label'      => array( __( 'Work', 'galerio-core' ), __( 'Works', 'galerio-core' ) ),
				'slug'       => 'work',
				'archive'    => 'works',
				'menu_icon'  => 'dashicons-art',
				'supports'   => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions', 'page-attributes', 'quick-edit', 'custom-fields' ),
				'taxonomies' => array( 'galerio_label', 'galerio_medium' ),
			),
		);

		$args = array();

		foreach ( $types as $post_type => $type ) {
			list( $singular, $plural ) = $type['label'];

			$args[ $post_type ] = array(
				'label'             => $plural,
				'labels'            => self::post_type_labels( $singular, $plural ),
				'description'       => isset( $type['description'] ) ? $type['description'] : '',
				'public'            => true,
				'hierarchical'      => isset( $type['hierarchical'] ) ? $type['hierarchical'] : true,
				'show_in_rest'      => true,
				// Lets AI agents read items through WordPress's abilities. WordPress 7.2+.
				'show_in_abilities' => true,
				'rest_base'         => $post_type,
				'menu_icon'         => $type['menu_icon'],
				'capability_type'   => 'page',
				'map_meta_cap'      => true,
				'supports'          => $type['supports'],
				'taxonomies'        => $type['taxonomies'],
				'has_archive'       => $type['archive'],
				'rewrite'           => array(
					'slug'       => $type['slug'],
					'with_front' => false,
					'feeds'      => true,
					'pages'      => true,
				),
				'query_var'         => $post_type,
				'delete_with_user'  => isset( $type['delete_with_user'] ) ? $type['delete_with_user'] : false,
			);
		}

		return $args;
	}

	/**
	 * Taxonomies.
	 *
	 * @return array<string, array> The object_type and args of each taxonomy.
	 */
	public static function taxonomies() {
		$taxonomies = array(
			'galerio_article_category'    => array(
				'label'        => array( __( 'Article category', 'galerio-core' ), __( 'Article categories', 'galerio-core' ) ),
				'slug'         => 'article-category',
				'description'  => __( 'The kind of article, such as Interview, Review or Opinion.', 'galerio-core' ),
				'object_type'  => array( 'galerio_article' ),
				'admin_column' => true,
			),
			'galerio_collection_category' => array(
				'label'        => array( __( 'Collection category', 'galerio-core' ), __( 'Collection categories', 'galerio-core' ) ),
				'slug'         => 'collection-category',
				'description'  => __( 'Category taxonomy for Galerio Collections.', 'galerio-core' ),
				'object_type'  => array( 'galerio_collection' ),
				'admin_column' => true,
			),
			'galerio_group'               => array(
				'label'        => array( __( 'Group', 'galerio-core' ), __( 'Groups', 'galerio-core' ) ),
				'slug'         => 'group',
				'description'  => __( 'Groups of which the profile owner is a member.', 'galerio-core' ),
				'object_type'  => array( 'post', 'galerio_collection', 'galerio_profile' ),
				'admin_column' => true,
			),
			'galerio_label'               => array(
				'label'        => array( __( 'Label', 'galerio-core' ), __( 'Labels', 'galerio-core' ) ),
				'slug'         => 'label',
				'description'  => __( 'Labels to define and categorise works & collections.', 'galerio-core' ),
				'object_type'  => array( 'galerio_article', 'galerio_collection', 'galerio_profile', 'galerio_work' ),
				'hierarchical' => false,
			),
			'galerio_medium'              => array(
				'label'       => array( __( 'Medium', 'galerio-core' ), __( 'Mediums', 'galerio-core' ) ),
				'slug'        => 'medium',
				'description' => __( 'Materials and processes used to create works.', 'galerio-core' ),
				'object_type' => array( 'galerio_collection', 'galerio_profile', 'galerio_work' ),
			),
			'galerio_role'                => array(
				'label'        => array( __( 'Role', 'galerio-core' ), __( 'Roles', 'galerio-core' ) ),
				'slug'         => 'role',
				'description'  => '',
				'object_type'  => array( 'galerio_profile' ),
				// Term hierarchy in URLs, e.g. /role/staff/technician/.
				'nested_slugs' => true,
			),
		);

		$definitions = array();

		foreach ( $taxonomies as $taxonomy => $definition ) {
			list( $singular, $plural ) = $definition['label'];

			$nested = ! empty( $definition['nested_slugs'] );

			$definitions[ $taxonomy ] = array(
				'object_type' => $definition['object_type'],
				'args'        => array(
					'label'             => $plural,
					'labels'            => self::taxonomy_labels( $singular, $plural ),
					'description'       => $definition['description'],
					'public'            => true,
					'hierarchical'      => isset( $definition['hierarchical'] ) ? $definition['hierarchical'] : true,
					'show_in_rest'      => true,
					'rest_base'         => $taxonomy,
					'show_admin_column' => ! empty( $definition['admin_column'] ),
					'sort'              => false,
					'query_var'         => $taxonomy,
					'rewrite'           => array(
						'slug'         => $definition['slug'],
						'with_front'   => $nested,
						'hierarchical' => $nested,
					),
				),
			);
		}

		return $definitions;
	}

	/**
	 * Post type labels.
	 *
	 * @param string $singular Singular name.
	 * @param string $plural   Plural name.
	 * @return array<string, string>
	 */
	private static function post_type_labels( $singular, $plural ) {
		/* phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Each %s is the content type's name. */
		return array(
			'name'                     => $plural,
			'singular_name'            => $singular,
			'menu_name'                => $plural,
			'name_admin_bar'           => $singular,
			'add_new'                  => sprintf( __( 'Add new %s', 'galerio-core' ), self::lower( $singular ) ),
			'add_new_item'             => sprintf( __( 'Add new %s', 'galerio-core' ), self::lower( $singular ) ),
			'edit_item'                => sprintf( __( 'Edit %s', 'galerio-core' ), self::lower( $singular ) ),
			'new_item'                 => sprintf( __( 'New %s', 'galerio-core' ), self::lower( $singular ) ),
			'view_item'                => sprintf( __( 'View %s', 'galerio-core' ), self::lower( $singular ) ),
			'view_items'               => sprintf( __( 'View %s', 'galerio-core' ), self::lower( $plural ) ),
			'search_items'             => sprintf( __( 'Search %s', 'galerio-core' ), self::lower( $plural ) ),
			'not_found'                => sprintf( __( 'No %s found', 'galerio-core' ), self::lower( $plural ) ),
			'not_found_in_trash'       => sprintf( __( 'No %s found in Trash', 'galerio-core' ), self::lower( $plural ) ),
			'parent_item_colon'        => sprintf( __( 'Parent %s:', 'galerio-core' ), self::lower( $singular ) ),
			'all_items'                => sprintf( __( 'All %s', 'galerio-core' ), self::lower( $plural ) ),
			'archives'                 => sprintf( __( '%s archives', 'galerio-core' ), $singular ),
			'attributes'               => sprintf( __( '%s attributes', 'galerio-core' ), $singular ),
			'insert_into_item'         => sprintf( __( 'Insert into %s', 'galerio-core' ), self::lower( $singular ) ),
			'uploaded_to_this_item'    => sprintf( __( 'Uploaded to this %s', 'galerio-core' ), self::lower( $singular ) ),
			'filter_items_list'        => sprintf( __( 'Filter %s lists', 'galerio-core' ), self::lower( $plural ) ),
			'items_list_navigation'    => sprintf( __( '%s navigation', 'galerio-core' ), $plural ),
			'items_list'               => sprintf( __( '%s list', 'galerio-core' ), $plural ),
			'item_published'           => sprintf( __( '%s published', 'galerio-core' ), $singular ),
			'item_published_privately' => sprintf( __( '%s published privately', 'galerio-core' ), $singular ),
			'item_reverted_to_draft'   => sprintf( __( '%s reverted to draft', 'galerio-core' ), $singular ),
			'item_trashed'             => sprintf( __( '%s trashed.', 'galerio-core' ), $singular ),
			'item_scheduled'           => sprintf( __( '%s scheduled', 'galerio-core' ), $singular ),
			'item_updated'             => sprintf( __( '%s updated', 'galerio-core' ), $singular ),
			'item_link'                => sprintf( __( '%s link', 'galerio-core' ), $singular ),
			'item_link_description'    => sprintf( __( 'A link to a %s.', 'galerio-core' ), self::lower( $singular ) ),
		);
		/* phpcs:enable */
	}

	/**
	 * Taxonomy labels.
	 *
	 * @param string $singular Singular name.
	 * @param string $plural   Plural name.
	 * @return array<string, string>
	 */
	private static function taxonomy_labels( $singular, $plural ) {
		/* phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Each %s is the taxonomy's name. */
		return array(
			'name'                       => $plural,
			'singular_name'              => $singular,
			'menu_name'                  => $plural,
			'search_items'               => sprintf( __( 'Search %s', 'galerio-core' ), self::lower( $plural ) ),
			'popular_items'              => sprintf( __( 'Popular %s', 'galerio-core' ), self::lower( $plural ) ),
			'all_items'                  => sprintf( __( 'All %s', 'galerio-core' ), self::lower( $plural ) ),
			'parent_item'                => sprintf( __( 'Parent %s', 'galerio-core' ), self::lower( $singular ) ),
			'parent_item_colon'          => sprintf( __( 'Parent %s:', 'galerio-core' ), self::lower( $singular ) ),
			'edit_item'                  => sprintf( __( 'Edit %s', 'galerio-core' ), self::lower( $singular ) ),
			'view_item'                  => sprintf( __( 'View %s', 'galerio-core' ), self::lower( $singular ) ),
			'update_item'                => sprintf( __( 'Update %s', 'galerio-core' ), self::lower( $singular ) ),
			'add_new_item'               => sprintf( __( 'Add new %s', 'galerio-core' ), self::lower( $singular ) ),
			'new_item_name'              => sprintf( __( 'New %s name', 'galerio-core' ), self::lower( $singular ) ),
			'separate_items_with_commas' => sprintf( __( 'Separate %s with commas', 'galerio-core' ), self::lower( $plural ) ),
			'add_or_remove_items'        => sprintf( __( 'Add or remove %s', 'galerio-core' ), self::lower( $plural ) ),
			'choose_from_most_used'      => sprintf( __( 'Choose from the most used %s', 'galerio-core' ), self::lower( $plural ) ),
			'not_found'                  => sprintf( __( 'No %s found.', 'galerio-core' ), self::lower( $plural ) ),
			'no_terms'                   => sprintf( __( 'No %s', 'galerio-core' ), self::lower( $plural ) ),
			'filter_by_item'             => sprintf( __( 'Filter by %s', 'galerio-core' ), self::lower( $plural ) ),
			'items_list_navigation'      => sprintf( __( '%s navigation', 'galerio-core' ), $plural ),
			'items_list'                 => sprintf( __( '%s list', 'galerio-core' ), $plural ),
		);
		/* phpcs:enable */
	}

	/**
	 * Lower-case a name for use mid-sentence.
	 *
	 * @param string $text Name.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}
}
