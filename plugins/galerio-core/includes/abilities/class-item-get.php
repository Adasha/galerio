<?php
/**
 * Ability: get an item.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Abilities;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * `galerio/item-get`: one item with its fields, images, terms and related items.
 */
final class Item_Get {

	/**
	 * Registration arguments.
	 *
	 * @return array
	 */
	public static function definition() {
		$item = array(
			'type'       => 'object',
			'properties' => Abilities::identity_schema(),
		);

		/* translators: %d: number of items. */
		$description = sprintf( __( 'Gets a work, profile, collection or article with its fields, images, terms and related items, as visitors see them. Private fields, such as valuations, are never included. Lists hold up to %d entries.', 'galerio-core' ), Abilities::MAX_LIST );

		// WordPress 7.2+.
		if ( class_exists( 'WP_Abilities_Content' ) ) {
			$description .= ' ' . __( 'The main text is not included: use core/content-query for it.', 'galerio-core' );
		}

		return array(
			'label'            => __( 'Get a Galerio item', 'galerio-core' ),
			'description'      => $description,
			'input_schema'     => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The item’s ID, as galerio/items-query returns it.', 'galerio-core' ),
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'properties' => $item['properties'] + array(
					'status'         => array( 'type' => 'string' ),
					'protected'      => array(
						'type'        => 'boolean',
						'description' => __( 'Whether a password hides the details.', 'galerio-core' ),
					),
					'modified'       => array(
						'type'        => 'string',
						'description' => __( 'Last change, in ISO 8601 format.', 'galerio-core' ),
					),
					'excerpt'        => array( 'type' => 'string' ),
					'featured_image' => array(
						'type'       => array( 'object', 'null' ),
						'properties' => array(
							'id'  => array( 'type' => 'integer' ),
							'url' => array( 'type' => 'string' ),
							'alt' => array( 'type' => 'string' ),
						),
					),
					'terms'          => array(
						'type'                 => 'object',
						'description'          => __( 'Terms by taxonomy.', 'galerio-core' ),
						'additionalProperties' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'   => array( 'type' => 'integer' ),
									'name' => array( 'type' => 'string' ),
									'slug' => array( 'type' => 'string' ),
								),
							),
						),
					),
					'fields'         => array(
						'type'        => 'object',
						'description' => __( 'Fields by name. Empty ones are left out. Related items have an id, type, title and link.', 'galerio-core' ),
					),
				),
			),
			'execute_callback' => array( __CLASS__, 'execute' ),
		);
	}

	/**
	 * Get an item.
	 *
	 * @param mixed $input Input, validated against the schema.
	 * @return array|WP_Error
	 */
	public static function execute( $input ) {
		$input = rest_sanitize_object( $input );
		$post  = isset( $input['id'] ) ? get_post( (int) $input['id'] ) : null;

		if ( ! $post || ! self::can_read( $post ) ) {
			return new WP_Error(
				'galerio_not_found',
				__( 'There is no such item, or you can’t read it.', 'galerio-core' ),
				array( 'status' => 404 )
			);
		}

		$locked = '' !== $post->post_password && ! current_user_can( 'edit_post', $post->ID );
		$item   = Abilities::identity( $post ) + array(
			'status'    => $post->post_status,
			'protected' => $locked,
			'modified'  => (string) get_post_modified_time( 'c', false, $post ),
		);

		if ( $locked ) {
			return $item;
		}

		return $item + array(
			'excerpt'        => Abilities::plain( $post->post_excerpt ),
			'featured_image' => Abilities::image( get_post_thumbnail_id( $post ) ),
			'terms'          => self::terms( $post ),
			'fields'         => Abilities::fields( $post ),
		);
	}

	/**
	 * Whether the current user can read an item.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function can_read( WP_Post $post ) {
		$status = get_post_status_object( $post->post_status );

		// Internal statuses include trash and auto-drafts.
		if ( ! isset( Abilities::types()[ $post->post_type ] ) || ! $status || $status->internal ) {
			return false;
		}

		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * An item's terms in public taxonomies.
	 *
	 * @param WP_Post $post Item.
	 * @return array|object Lists of terms by taxonomy. An empty object when there are none.
	 */
	private static function terms( WP_Post $post ) {
		$found = array();

		foreach ( get_object_taxonomies( $post, 'objects' ) as $taxonomy ) {
			$terms = $taxonomy->public ? get_the_terms( $post, $taxonomy->name ) : false;

			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$found[ $taxonomy->name ][] = array(
					'id'   => $term->term_id,
					'name' => Abilities::plain( $term->name ),
					'slug' => $term->slug,
				);
			}
		}

		return $found ? $found : (object) array();
	}
}
