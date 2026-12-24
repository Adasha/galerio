<?php
/**
 * The Field block.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Aliases\Names;
use Galerio\Core\Media\Image_Credit;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the `galerio/field-display` block.
 *
 * Covers cases block bindings do not support: formatted text, lists, and
 * sections that are omitted when empty. Outputs the same HTML as
 * galerio_get_field( $key, $post, 'display' ), plus image credits.
 */
final class Field_Block {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the block from its metadata.
	 */
	public static function register() {
		register_block_type(
			GALERIO_CORE_DIR . 'blocks/field-display',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Render the block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Inner content (unused).
	 * @param WP_Block $block      Block instance.
	 * @return string Empty when the field is empty, private, switched off or unreadable.
	 */
	public static function render( $attributes, $content, $block ) {
		$post_id = isset( $block->context['postId'] ) ? $block->context['postId'] : get_the_ID();
		$post    = Bindings::readable_post( $post_id );

		if ( ! $post || empty( $attributes['key'] ) || ! Bindings::switched_on( $attributes['showIf'], $post ) ) {
			return '';
		}

		$field = galerio_fields()->resolve( $attributes['key'], $post );

		if ( ! $field || ! $field->public ) {
			return '';
		}

		$raw = galerio_fields()->value( $field, $post->ID );

		if ( $field->empty_value() === $raw ) {
			return '';
		}

		// The Buttons style requires one link per item, so it always uses a list.
		$buttons = isset( $attributes['className'] ) && preg_match( '/(^|\s)is-style-buttons(\s|$)/', $attributes['className'] );

		if ( 'list' === $attributes['layout'] || $buttons ) {
			$items = Display::items( $field, $raw );
			$html  = $items ? '<ul class="wp-block-galerio-field-display__list"><li>' . implode( '</li><li>', $items ) . '</li></ul>' : '';
		} else {
			$html = Display::render( $field, $raw, $post->ID );
		}

		if ( '' === trim( $html ) ) {
			return '';
		}

		if ( 'image' === $field->type ) {
			$html .= Image_Credit::paragraphs( $raw );
		}

		$label = self::label( $attributes['label'], $field );
		$label = '' !== $label
			? sprintf( '<h4 class="wp-block-galerio-field-display__label">%s</h4>', esc_html( $label ) )
			: '';

		return sprintf(
			'<div %1$s>%2$s<div class="wp-block-galerio-field-display__value">%3$s</div></div>',
			get_block_wrapper_attributes( array( 'class' => 'is-type-' . $field->type ) ),
			$label,
			$html
		);
	}

	/**
	 * Heading text. "{field}" is replaced with the field's label, and name
	 * tokens with the site's type names.
	 *
	 * @param string $text  Heading saved in the block.
	 * @param Field  $field Displayed field.
	 * @return string
	 */
	public static function label( $text, Field $field ) {
		return Names::expand( str_replace( '{field}', $field->label, (string) $text ) );
	}
}
