<?php
/**
 * REST exposure of fields.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Roles\Curators;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a `galerio_fields` property to each Galerio post type's REST
 * responses, holding the raw values of its public fields. The block editor
 * reads it for binding previews and the field editor, so people editing an
 * item get values as stored, even those the site hides. Everyone else gets
 * hidden ones as empty. Sending the property back with a create or update request saves the fields it names, through the field registry, so it
 * works whichever storage the fields use. Fields worked out from others can't
 * be saved.
 */
final class Rest {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );

		// Check the fields before the post is written, so a bad request changes nothing.
		foreach ( Registry::OBJECTS as $object => $post_type ) {
			add_filter(
				"rest_pre_insert_{$post_type}",
				function ( $prepared, $request ) use ( $object ) {
					$error = self::validate( galerio_fields()->all( $object ), $request['galerio_fields'] ?? array(), (int) $request['id'] );
					return $error ? $error : $prepared;
				},
				10,
				2
			);
			add_filter( "rest_{$post_type}_query", array( __CLASS__, 'only_readable' ) );
			add_filter( "rest_{$post_type}_query", array( __CLASS__, 'only_offered' ), 10, 2 );
		}

		add_filter( 'posts_where', array( __CLASS__, 'readable_where' ), 10, 2 );
	}

	/**
	 * Mark a list that asks for unpublished items. WordPress leaves out those
	 * the person can't read, but still counts them, and the editor shows nothing
	 * when fewer arrive than were counted.
	 *
	 * @param array $args WP_Query arguments.
	 * @return array
	 */
	public static function only_readable( $args ) {
		if ( array_diff( (array) ( $args['post_status'] ?? array() ), array( 'publish', 'inherit' ) ) ) {
			$args['galerio_only_readable'] = true;
		}

		return $args;
	}

	/**
	 * Limit a list to the items a relationship field offers, when the request
	 * names the field in `galerio_offers_for`.
	 *
	 * @param array            $args    WP_Query arguments.
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function only_offered( $args, $request ) {
		$key   = $request['galerio_offers_for'];
		$field = is_string( $key ) ? galerio_fields()->get( $key ) : null;

		if ( ! $field || ! $field->can_edit() ) {
			return $args;
		}

		if ( Curators::INVERSE === $field->key ) {
			$args['galerio_only_own'] = true;
		}

		foreach ( $field->offer_if as $name => $wanted ) {
			$other = galerio_fields()->get( "{$field->target}.$name" );

			if ( $other ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only the editor's searches ask for this.
				$args['meta_query'][] = array(
					'key'   => $other->source,
					'value' => Meta_Adapter::rows( $other, $wanted )[0],
				);
			}
		}

		return $args;
	}

	/**
	 * Leave unpublished items the current user can't read out of a marked list,
	 * by the same rules as the read_post permission. Also keep a list to the
	 * collections they can edit, when they choose which ones they curate.
	 *
	 * @param string    $where SQL conditions.
	 * @param \WP_Query $query Query.
	 * @return string
	 */
	public static function readable_where( $where, $query ) {
		global $wpdb;

		$user    = get_current_user_id();
		$curated = array();

		if ( Curators::TYPE === $query->get( 'post_type' ) && ( $query->get( 'galerio_only_own' ) || $query->get( 'galerio_only_readable' ) )
			&& ! current_user_can( get_post_type_object( Curators::TYPE )->cap->edit_others_posts ) ) {
			$curated = Curators::curated( $user );
		}

		$curated = $curated ? " OR {$wpdb->posts}.ID IN ( " . implode( ', ', $curated ) . ' )' : '';

		if ( $query->get( 'galerio_only_own' ) && ! current_user_can( get_post_type_object( Curators::TYPE )->cap->edit_others_posts ) ) {
			$where .= $wpdb->prepare( " AND ( {$wpdb->posts}.post_author = %d", $user ) . "$curated )";
		}

		$type = $query->get( 'galerio_only_readable' ) ? get_post_type_object( (string) $query->get( 'post_type' ) ) : null;

		if ( ! $type ) {
			return $where;
		}

		$private = current_user_can( $type->cap->read_private_posts );
		$others  = current_user_can( $type->cap->edit_others_posts );

		if ( $private && $others ) {
			return $where;
		}

		$allowed = $wpdb->prepare( "{$wpdb->posts}.post_status = 'publish' OR {$wpdb->posts}.post_author = %d", $user ) . $curated;

		if ( $private ) {
			$allowed .= " OR {$wpdb->posts}.post_status = 'private'";
		}

		if ( $others ) {
			$allowed .= " OR {$wpdb->posts}.post_status <> 'private'";
		}

		return "$where AND ( $allowed )";
	}

	/**
	 * Register the REST field on every object's post type.
	 */
	public static function register() {
		foreach ( Registry::OBJECTS as $object => $post_type ) {
			$fields = galerio_fields()->all( $object );

			if ( ! $fields ) {
				continue;
			}

			register_rest_field(
				$post_type,
				'galerio_fields',
				array(
					'get_callback'    => function ( $data, $name, $request ) use ( $fields ) {
						$editing = 'edit' === $request['context'] && current_user_can( 'edit_post', $data['id'] );
						$values  = array();
						foreach ( $fields as $field ) {
							$own = $editing && $field->can_edit();
							// Private fields are only for the editor.
							if ( $field->public || $own ) {
								$value = $own && ! $field->value_callback
									? galerio_fields()->stored( $field, $data['id'] )
									: galerio_fields()->value( $field, $data['id'] );

								$values[ $field->name ] = self::visible_value( $field, $value, $data['id'] );
							}
						}
						return (object) $values;
					},
					'update_callback' => function ( $values, $post ) use ( $fields ) {
						return self::save( $fields, $values, $post );
					},
					'schema'          => array(
						'description' => __( 'Galerio field values.', 'galerio-core' ),
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'properties'  => array_combine(
							wp_list_pluck( $fields, 'name' ),
							array_map( array( __CLASS__, 'schema' ), array_values( $fields ) )
						),
					),
				)
			);
		}
	}

	/**
	 * A field's value as the current user may see it. Links to unpublished
	 * items, and values the item's own switches hide, are for people who can
	 * edit the item that holds them.
	 *
	 * @param Field $field Field.
	 * @param mixed $value Normalised value.
	 * @param int   $id    Item holding the field.
	 * @return mixed
	 */
	public static function visible_value( Field $field, $value, $id ) {
		if ( ! $field->holds_ids() && ! $field->shown_by ) {
			return $value;
		}

		if ( current_user_can( 'edit_post', $id ) ) {
			return $value;
		}

		$switch = $field->shown_by ? galerio_fields()->get( $field->object . '.' . $field->shown_by ) : null;

		if ( $switch && ! galerio_fields()->value( $switch, $id ) ) {
			return $field->empty_value();
		}

		if ( ! $field->holds_ids() ) {
			return $value;
		}

		$visible = array_values(
			array_filter(
				(array) $value,
				function ( $target ) {
					return in_array( get_post_status( $target ), array( 'publish', 'inherit' ), true );
				}
			)
		);

		if ( $field->multiple ) {
			return $visible;
		}

		return $visible ? $visible[0] : $field->empty_value();
	}

	/**
	 * Check that a request names only fields that exist and can be saved.
	 *
	 * @param Field[] $fields Fields of the post's object.
	 * @param mixed   $values Field values by name.
	 * @param int     $id     Item being saved, or 0 for a new one.
	 * @return \WP_Error|null Null when the request is fine.
	 */
	public static function validate( array $fields, $values, $id ) {
		$by_name = array();
		foreach ( $fields as $field ) {
			$by_name[ $field->name ] = $field;
		}

		foreach ( (array) $values as $name => $value ) {
			if ( ! isset( $by_name[ $name ] ) || $by_name[ $name ]->value_callback ) {
				return new \WP_Error(
					'galerio_unsaveable_field',
					/* translators: %s: field name. */
					sprintf( __( 'The field %s doesn\'t exist or can\'t be saved.', 'galerio-core' ), $name ),
					array( 'status' => 400 )
				);
			}

			if ( ! $by_name[ $name ]->can_edit() ) {
				return new \WP_Error(
					'galerio_forbidden_field',
					/* translators: %s: field name. */
					sprintf( __( 'You can\'t edit the field %s.', 'galerio-core' ), $name ),
					array( 'status' => rest_authorization_required_code() )
				);
			}

			$refused = Curators::refused( $by_name[ $name ], $value, $id );

			if ( $refused ) {
				return new \WP_Error(
					'galerio_not_curator',
					sprintf(
						/* translators: 1: title of a collection, 2: field name. */
						__( '“%1$s” can’t be added to or removed from %2$s: you can’t edit it.', 'galerio-core' ),
						current_user_can( 'read_post', $refused ) ? get_the_title( $refused ) : "#$refused",
						$by_name[ $name ]->label
					),
					array( 'status' => rest_authorization_required_code() )
				);
			}

			$taken = self::taken( $by_name[ $name ], $value, $id );

			if ( $taken ) {
				return new \WP_Error(
					'galerio_taken_item',
					sprintf(
						/* translators: 1: title of an item, 2: field name. */
						__( '“%1$s” can’t be added to %2$s: it belongs to another item, and you can’t edit it.', 'galerio-core' ),
						current_user_can( 'read_post', $taken ) ? get_the_title( $taken ) : "#$taken",
						$by_name[ $name ]->label
					),
					array( 'status' => rest_authorization_required_code() )
				);
			}
		}

		return null;
	}

	/**
	 * An item that saving a list would take from another item, when the current
	 * user can't edit it. A work has one creator, so adding it to a profile's
	 * works changes the work itself.
	 *
	 * @param Field $field Field being saved.
	 * @param mixed $value New value.
	 * @param int   $id    Item being saved, or 0 for a new one.
	 * @return int Item ID, or 0 when there's none.
	 */
	private static function taken( Field $field, $value, $id ) {
		$inverse = 'relation' === $field->type && $field->inverse ? galerio_fields()->get( $field->inverse ) : null;

		if ( ! $inverse || $inverse->multiple ) {
			return 0;
		}

		$held = $id ? (array) galerio_fields()->stored( $field, $id ) : array();

		foreach ( array_diff( (array) $field->normalise( $value ), $held ) as $target ) {
			$holder = galerio_fields()->stored( $inverse, $target );

			if ( $holder && $holder !== $id && get_post( $holder ) && ! current_user_can( 'edit_post', $target ) ) {
				return $target;
			}
		}

		return 0;
	}

	/**
	 * Save the fields named in a REST request.
	 *
	 * @param Field[]  $fields Fields of the post's object.
	 * @param mixed    $values Field values by name, already validated.
	 * @param \WP_Post $post   Post being saved.
	 * @return true|\WP_Error
	 */
	private static function save( array $fields, $values, $post ) {
		$by_name = array();
		foreach ( $fields as $field ) {
			$by_name[ $field->name ] = $field;
		}

		foreach ( (array) $values as $name => $value ) {
			if ( ! isset( $by_name[ $name ] ) || ! galerio_fields()->save( $by_name[ $name ], $post->ID, $value ) ) {
				return new \WP_Error(
					'galerio_field_not_saved',
					/* translators: %s: field name. */
					sprintf( __( 'The field %s could not be saved.', 'galerio-core' ), $name ),
					array( 'status' => 500 )
				);
			}
		}

		return true;
	}

	/**
	 * JSON schema for one field.
	 *
	 * @param Field $field Field.
	 * @return array
	 */
	private static function schema( Field $field ) {
		switch ( $field->type ) {
			case 'boolean':
				$type = 'boolean';
				break;
			case 'year':
				$type = array( 'integer', 'null' );
				break;
			case 'number':
				$type = array( 'number', 'null' );
				break;
			case 'image':
			case 'relation':
				$type = 'integer';
				break;
			default:
				$type = 'string';
		}

		if ( 'choice' === $field->type ) {
			$type = array( 'string', 'null' );
		}

		$item = 'link' === $field->type
			? array(
				'type'       => array( 'object', 'null' ),
				'properties' => array(
					'url'     => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'label'   => array( 'type' => 'string' ),
					'offline' => array( 'type' => 'boolean' ),
				),
			)
			: array( 'type' => $type );

		if ( 'choice' === $field->type ) {
			$item['enum'] = array_merge( array_map( 'strval', array_keys( $field->options ) ), array( null ) );
		}

		$schema = $field->multiple
			? array(
				'type'  => 'array',
				'items' => $item,
			)
			: $item;

		$schema['description'] = $field->label;

		if ( $field->value_callback ) {
			$schema['readonly'] = true;
		}

		if ( ! $field->public ) {
			$schema['context'] = array( 'edit' );
		}

		return $schema;
	}
}
