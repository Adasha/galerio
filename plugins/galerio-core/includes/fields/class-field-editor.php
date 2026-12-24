<?php
/**
 * Field editor.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Roles\Curators;

defined( 'ABSPATH' ) || exit;

/**
 * Shows an item's fields in a single meta box under the editor. Values are saved
 * through the `galerio_fields` REST property.
 */
final class Field_Editor {

	/**
	 * Meta box ID.
	 */
	const BOX = 'galerio-fields';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Object name of a post type with editable fields.
	 *
	 * @param string $post_type Post type.
	 * @return string Object name, or empty.
	 */
	private static function object_of( $post_type ) {
		$object_name = array_search( $post_type, Registry::OBJECTS, true );

		return false === $object_name || 'attachment' === $object_name ? '' : $object_name;
	}

	/**
	 * Add the meta box to Galerio's post types.
	 *
	 * @param string        $post_type Post type.
	 * @param \WP_Post|null $post      Post being edited.
	 */
	public static function add_box( $post_type, $post = null ) {
		if ( ! self::object_of( Edit_Screen::type_behind( $post_type, $post ) ) ) {
			return;
		}

		add_meta_box(
			self::BOX,
			__( 'Details', 'galerio-core' ),
			array( __CLASS__, 'render_box' ),
			$post_type,
			'normal',
			'high',
			array( '__block_editor_compatible_meta_box' => true )
		);
	}

	/**
	 * Print the mount element for the fields.
	 */
	public static function render_box() {
		echo '<div id="galerio-field-editor"></div>';
	}

	/**
	 * Post statuses the current user can select from in a relationship. Includes
	 * unpublished ones for users who can edit the type.
	 *
	 * @param string $post_type Post type.
	 * @return string[] Post statuses.
	 */
	private static function statuses( $post_type ) {
		$type = get_post_type_object( $post_type );

		return $type && current_user_can( $type->cap->edit_posts )
			? array( 'publish', 'future', 'draft', 'pending', 'private' )
			: array( 'publish' );
	}

	/**
	 * A field's display conditions, excluding fields the current user cannot
	 * edit, whose values the editor does not have.
	 *
	 * @param Field $field Field.
	 * @return array<string, true|string[]> Required values by field name.
	 */
	private static function show_if( $field ) {
		$conditions = array();

		foreach ( $field->show_if as $name => $wanted ) {
			$other = galerio_fields()->get( "{$field->object}.$name" );

			if ( $other && $other->can_edit() ) {
				$conditions[ $name ] = $wanted;
			}
		}

		return $conditions;
	}

	/**
	 * Groups and fields the current user can edit on an object.
	 *
	 * @param string $object_name Object name.
	 * @return array[] Groups, each with name, label and fields.
	 */
	public static function groups( $object_name ) {
		$groups = array();

		foreach ( galerio_fields()->groups( $object_name ) as $name => $label ) {
			$fields = array();

			foreach ( galerio_fields()->all( $object_name ) as $field ) {
				if ( $name === $field->group && ! $field->value_callback && $field->can_edit() ) {
					$fields[] = array(
						'name'        => $field->name,
						'label'       => $field->label,
						'description' => $field->description,
						'type'        => $field->type,
						'unit'        => $field->unit,
						'multiple'    => $field->multiple,
						'target'      => $field->target ? Registry::OBJECTS[ $field->target ] : '',
						// Sent with searches to limit results to the items this field offers.
						'offersFor'   => $field->offer_if || Curators::INVERSE === $field->key ? $field->key : '',
						'statuses'    => $field->target ? self::statuses( Registry::OBJECTS[ $field->target ] ) : array(),
						'options'     => $field->options,
						'emptyLabel'  => $field->empty_label,
						'asksOffline' => $field->asks_offline,
						// Switches control the visibility of other fields, so they are not marked
						// private.
						'private'     => ! $field->public && 'boolean' !== $field->type,
						'privateIf'   => $field->private_if,
						'showIf'      => (object) self::show_if( $field ),
						'reveal'      => $field->reveal,
						'meta'        => '',
					);

					if ( 'profile.show_portrait' === $field->key ) {
						$fields[] = array_merge( end( $fields ), Featured_Image::portrait_switch() );
					}
				}
			}

			if ( $fields ) {
				$groups[] = array(
					'name'   => $name,
					'label'  => $label,
					'fields' => $fields,
				);
			}
		}

		return $groups;
	}

	/**
	 * Enqueue the editor script on edit screens.
	 */
	public static function assets() {
		$object_name = self::object_of( Edit_Screen::edited_type() );
		$asset_file  = GALERIO_CORE_DIR . 'build/field-editor.asset.php';

		if ( ! $object_name || ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		// Formatted text uses the classic editor, and images the media picker.
		wp_enqueue_editor();
		wp_enqueue_media();

		wp_enqueue_script( 'galerio-field-editor', GALERIO_CORE_URL . 'build/field-editor.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'galerio-field-editor', GALERIO_CORE_URL . 'build/style-field-editor.css', array( 'wp-components' ), $asset['version'] );
		wp_set_script_translations( 'galerio-field-editor', 'galerio-core', GALERIO_CORE_DIR . 'languages' );

		$data = array(
			'groups' => self::groups( $object_name ),
			'units'  => (object) galerio_fields()->units( $object_name ),
		);
		wp_add_inline_script( 'galerio-field-editor', 'window.galerioFieldEditor = ' . wp_json_encode( $data ) . ';', 'before' );
	}
}
