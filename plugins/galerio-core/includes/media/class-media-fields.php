<?php
/**
 * Attachment fields.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Shows Galerio's attachment fields in the Media Library, the media modal and
 * the attachment edit screen.
 */
final class Media_Fields {

	/**
	 * Form field name prefix.
	 */
	const PREFIX = 'galerio_field_';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'fields' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Attachment fields the current user can edit.
	 *
	 * @return \Galerio\Core\Fields\Field[]
	 */
	private static function editable() {
		return array_filter(
			galerio_fields()->all( 'attachment' ),
			function ( $field ) {
				return $field->group && ! $field->value_callback && $field->can_edit();
			}
		);
	}

	/**
	 * Add the fields to the attachment details.
	 *
	 * @param array    $fields Fields.
	 * @param \WP_Post $post   Attachment.
	 * @return array
	 */
	public static function fields( $fields, $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}

		foreach ( self::editable() as $field ) {
			$fields[ self::PREFIX . $field->name ] = array(
				'label' => $field->label,
				'input' => 'text',
				'value' => (string) galerio_fields()->value( $field, $post->ID ),
				'helps' => $field->description,
			);
		}

		return $fields;
	}

	/**
	 * Save the submitted attachment fields.
	 *
	 * @param array $post       Attachment data.
	 * @param array $attachment Submitted fields.
	 * @return array
	 */
	public static function save( $post, $attachment ) {
		if ( empty( $post['ID'] ) || ! current_user_can( 'edit_post', $post['ID'] ) ) {
			return $post;
		}

		foreach ( self::editable() as $field ) {
			if ( isset( $attachment[ self::PREFIX . $field->name ] ) ) {
				galerio_fields()->save( $field, $post['ID'], $attachment[ self::PREFIX . $field->name ] );
			}
		}

		return $post;
	}
}
