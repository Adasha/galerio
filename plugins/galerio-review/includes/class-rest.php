<?php
/**
 * REST support for editing a change.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use Galerio\Core\Fields\Rest as Core_Rest;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Gives a change the same REST properties as the item it's for, so the editor
 * works on it as it would on the item: Galerio's fields, the terms of each
 * taxonomy, and the settings saved as post meta.
 */
final class Rest {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		// After plugins have registered their meta.
		add_action( 'init', array( __CLASS__, 'register_meta' ), 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'rest_pre_insert_' . Changes::TYPE, array( __CLASS__, 'check' ), 10, 2 );
		add_action( 'rest_after_insert_' . Changes::TYPE, array( __CLASS__, 'after_save' ) );
		add_filter( 'rest_prepare_' . Changes::TYPE, array( __CLASS__, 'add_term_links' ), 10, 3 );
	}

	/**
	 * Register the items' editor settings for changes too, as they are for the
	 * items: checked and cleaned the same way.
	 */
	public static function register_meta() {
		foreach ( Aliases::TYPES as $post_type ) {
			foreach ( get_registered_meta_keys( 'post', $post_type ) as $key => $args ) {
				if ( ! empty( $args['show_in_rest'] ) && ! registered_meta_key_exists( 'post', $key, Changes::TYPE ) ) {
					register_post_meta( Changes::TYPE, $key, $args );
				}
			}
		}
	}

	/**
	 * Register the fields and the taxonomies' terms.
	 */
	public static function register() {
		register_rest_field(
			Changes::TYPE,
			'galerio_fields',
			array(
				'get_callback'    => function ( $data ) {
					return (object) self::fields( $data['id'] );
				},
				'update_callback' => function ( $values, $change ) {
					return Changes::save_fields( $change->ID, (array) $values );
				},
				'schema'          => array(
					'description' => __( 'Galerio field values.', 'galerio-review' ),
					'type'        => 'object',
					'context'     => array( 'edit' ),
				),
			)
		);

		foreach ( self::taxonomies( array_values( Aliases::TYPES ) ) as $base => $taxonomy ) {
			register_rest_field(
				Changes::TYPE,
				$base,
				array(
					'get_callback'    => function ( $data ) use ( $taxonomy ) {
						$terms = wp_get_object_terms( $data['id'], $taxonomy->name, array( 'fields' => 'ids' ) );

						return is_wp_error( $terms ) ? array() : $terms;
					},
					'update_callback' => function ( $terms, $change ) use ( $taxonomy ) {
						$result = wp_set_object_terms( $change->ID, array_map( 'intval', $terms ), $taxonomy->name );

						return is_wp_error( $result ) ? $result : true;
					},
					'schema'          => array(
						'description' => $taxonomy->labels->name,
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'context'     => array( 'edit' ),
					),
				)
			);
		}
	}

	/**
	 * The taxonomies the editor offers for some types, by their REST name.
	 *
	 * @param string[] $post_types Post types.
	 * @return array<string, WP_Taxonomy>
	 */
	private static function taxonomies( array $post_types ) {
		$found = array();

		foreach ( $post_types as $post_type ) {
			foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
				if ( $taxonomy->show_in_rest ) {
					$found[ $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name ] = $taxonomy;
				}
			}
		}

		return $found;
	}

	/**
	 * A change's fields: the item's values, with the changed ones in place.
	 * Fields the current user can't edit are left out when they're private.
	 *
	 * @param int $change_id Change.
	 * @return array<string, mixed> Values by field name.
	 */
	private static function fields( $change_id ) {
		$item = Changes::item( $change_id );

		if ( ! $item || ! current_user_can( 'edit_post', $change_id ) ) {
			return array();
		}

		$held   = Changes::held_fields( $change_id );
		$values = array();

		foreach ( galerio_fields()->all( galerio_fields()->object_of( $item ) ) as $field ) {
			if ( ! $field->public && ! $field->can_edit() ) {
				continue;
			}

			if ( $field->value_callback || ! $field->can_edit() ) {
				$values[ $field->name ] = Core_Rest::visible_value( $field, galerio_fields()->value( $field, $item->ID ), $item->ID );
			} elseif ( isset( $held[ $field->name ] ) ) {
				$values[ $field->name ] = $held[ $field->name ]['value'];
			} else {
				$values[ $field->name ] = galerio_fields()->stored( $field, $item->ID );
			}
		}

		return $values;
	}

	/**
	 * Check a request before anything is saved, so a bad one changes nothing.
	 *
	 * @param object          $prepared Post to be saved.
	 * @param WP_REST_Request $request  Request.
	 * @return object|WP_Error
	 */
	public static function check( $prepared, $request ) {
		$change = get_post( (int) $request['id'] );
		$item   = $change ? Changes::item( $change->ID ) : null;

		if ( ! $item ) {
			return new WP_Error( 'galerio_review_no_item', __( 'The published item no longer exists.', 'galerio-review' ), array( 'status' => 404 ) );
		}

		$error = Core_Rest::validate( galerio_fields()->all( galerio_fields()->object_of( $item ) ), $request['galerio_fields'] ?? array(), $item->ID );

		if ( $error ) {
			return $error;
		}

		foreach ( array_keys( self::taxonomies( array_values( Aliases::TYPES ) ) ) as $base ) {
			foreach ( (array) $request[ $base ] as $term ) {
				if ( ! current_user_can( 'assign_term', (int) $term ) ) {
					return new WP_Error( 'galerio_review_forbidden_term', __( 'Sorry, you are not allowed to assign the provided terms.', 'galerio-review' ), array( 'status' => rest_authorization_required_code() ) );
				}
			}
		}

		if ( self::submits_nothing( $change, $request ) ) {
			return new WP_Error( 'galerio_review_nothing_changed', __( 'Nothing has been changed yet.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		return $prepared;
	}

	/**
	 * Whether a request only submits a change, and there's nothing in it. The
	 * editor sends the content with every save, changed or not.
	 *
	 * @param WP_Post         $change  Change.
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function submits_nothing( WP_Post $change, $request ) {
		if ( 'pending' !== $request['status'] || 'pending' === $change->post_status ) {
			return false;
		}

		$sent = array_diff_key( (array) $request->get_json_params() + $request->get_body_params(), array_flip( array( 'id', 'status', 'content' ) ) );

		return ! $sent
			&& ( null === $request['content'] || $request['content'] === $change->post_content )
			&& ! Changes::differences( $change->ID );
	}

	/**
	 * A reviewer's note has been dealt with once the change is submitted again.
	 *
	 * @param WP_Post $change Change.
	 */
	public static function after_save( $change ) {
		if ( 'pending' === $change->post_status ) {
			delete_post_meta( $change->ID, Changes::NOTE );
		}
	}

	/**
	 * Tell the editor which terms this person can assign and create, as
	 * WordPress does for the taxonomies of a post's own type.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $change   Change.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public static function add_term_links( $response, $change, $request ) {
		$item = Changes::item( $change->ID );

		if ( ! $item || 'edit' !== $request['context'] ) {
			return $response;
		}

		$href = rest_url( rest_get_route_for_post( $change ) );

		foreach ( self::taxonomies( array( $item->post_type ) ) as $base => $taxonomy ) {
			if ( current_user_can( $taxonomy->cap->assign_terms ) ) {
				$response->add_link( "https://api.w.org/action-assign-$base", $href );
			}

			if ( current_user_can( $taxonomy->hierarchical ? $taxonomy->cap->edit_terms : $taxonomy->cap->assign_terms ) ) {
				$response->add_link( "https://api.w.org/action-create-$base", $href );
			}
		}

		return $response;
	}
}
