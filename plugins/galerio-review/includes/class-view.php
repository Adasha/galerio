<?php
/**
 * Rendering of item parts for review.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Fields\Display;
use Galerio\Core\Fields\Featured_Image;
use Galerio\Core\Fields\Field;
use Galerio\Core\Styles\Page_Style;

defined( 'ABSPATH' ) || exit;

/**
 * Formats values for the review screen. Links to unpublished items are shown,
 * with their status.
 */
final class View {

	/**
	 * Label of a part.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @return string
	 */
	public static function label( $part, $post_type ) {
		$field = Parts::field( $part, $post_type );

		if ( $field ) {
			return galerio_expand_names( $field->label );
		}

		if ( 0 === strpos( $part, 'terms:' ) ) {
			$taxonomy = get_taxonomy( substr( $part, 6 ) );

			return $taxonomy ? $taxonomy->labels->name : substr( $part, 6 );
		}

		$names = array(
			'title'                       => __( 'Title', 'galerio-review' ),
			'content'                     => __( 'Content', 'galerio-review' ),
			'excerpt'                     => __( 'Excerpt', 'galerio-review' ),
			'thumbnail'                   => __( 'Featured image', 'galerio-review' ),
			'meta:' . Page_Style::META    => __( 'Page style', 'galerio-review' ),
			'meta:' . Featured_Image::USE => __( 'Use its own image instead of the featured image', 'galerio-review' ),
		);

		return isset( $names[ $part ] ) ? $names[ $part ] : preg_replace( '/^meta:/', '', $part );
	}

	/**
	 * Whether a part is empty.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_empty( $value ) {
		return null === $value || '' === $value || array() === $value || 0 === $value || false === $value;
	}

	/**
	 * Whether the current user may see a part. Private fields can be limited to
	 * certain roles.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @return bool
	 */
	public static function can_see( $part, $post_type ) {
		$field = Parts::field( $part, $post_type );

		return ! $field || $field->public || $field->can_edit();
	}

	/**
	 * Render a part's value.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @param mixed  $value     Value.
	 * @return string HTML.
	 */
	public static function value( $part, $post_type, $value ) {
		if ( self::is_empty( $value ) && ! self::is_switch( $part, $post_type ) ) {
			return '<em>' . esc_html__( 'Nothing', 'galerio-review' ) . '</em>';
		}

		if ( self::is_text( $part, $post_type ) ) {
			return wpautop( esc_html( self::plain( $value ) ) );
		}

		return Parts::is_list( $part, $post_type )
			? self::entries( $part, $post_type, $value )
			: self::entry( $part, $post_type, $value );
	}

	/**
	 * Render the difference between two values of a part.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @param mixed  $before    Value before.
	 * @param mixed  $after     Value after.
	 * @return string HTML.
	 */
	public static function difference( $part, $post_type, $before, $after ) {
		if ( self::is_text( $part, $post_type ) ) {
			return self::text_difference( (string) $before, (string) $after );
		}

		if ( ! Parts::is_list( $part, $post_type ) ) {
			return self::two( self::value( $part, $post_type, $before ), self::value( $part, $post_type, $after ) );
		}

		$added   = self::missing( $after, $before );
		$removed = self::missing( $before, $after );

		// Only the order differs.
		if ( ! $added && ! $removed ) {
			return self::two( self::value( $part, $post_type, $before ), self::value( $part, $post_type, $after ) );
		}

		$html = '';

		if ( $added ) {
			$html .= '<p><strong>' . esc_html__( 'Added', 'galerio-review' ) . '</strong></p>' . self::entries( $part, $post_type, $added );
		}

		if ( $removed ) {
			$html .= '<p><strong>' . esc_html__( 'Removed', 'galerio-review' ) . '</strong></p>' . self::entries( $part, $post_type, $removed );
		}

		return $html;
	}

	/**
	 * Render a word-level text diff. If the words are identical, compares the
	 * markup instead.
	 *
	 * @param string $before Text before.
	 * @param string $after  Text after.
	 * @return string HTML.
	 */
	private static function text_difference( $before, $after ) {
		$titles = array(
			'title_left'  => __( 'Before', 'galerio-review' ),
			'title_right' => __( 'After', 'galerio-review' ),
		);
		$diff   = wp_text_diff( self::plain( $before ), self::plain( $after ), $titles );

		if ( $diff && self::media( $before ) === self::media( $after ) ) {
			return $diff;
		}

		$code = wp_text_diff( $before, $after, $titles );

		return $diff . sprintf(
			'<details%1$s><summary>%2$s</summary>%3$s</details>',
			$diff ? '' : ' open',
			$diff
				? esc_html__( 'Images, links or embeds changed too. Show the code.', 'galerio-review' )
				: esc_html__( 'The words are the same: formatting, images, links or blocks changed.', 'galerio-review' ),
			$code ? $code : '<p>' . esc_html__( 'Only spacing changed.', 'galerio-review' ) . '</p>'
		);
	}

	/**
	 * URLs of images, links and embeds, which are not visible in plain text.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	private static function media( $html ) {
		preg_match_all( '/(?:src|href|"url")\s*[=:]\s*["\']([^"\']+)/i', $html, $found );

		return $found[1];
	}

	/**
	 * Plain text of formatted text, one line per paragraph.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function plain( $html ) {
		$text = preg_replace( '/<!--.*?-->/s', '', $html );
		$text = preg_replace( '#(<br\s*/?>|</(p|h[1-6]|li|blockquote|figure|figcaption|div|tr)>)#i', "$1\n", $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );

		return trim( preg_replace( '/[ \t]*\n\s*/', "\n", $text ) );
	}

	/**
	 * Render two values side by side.
	 *
	 * @param string $before HTML.
	 * @param string $after  HTML.
	 * @return string HTML.
	 */
	private static function two( $before, $after ) {
		return sprintf(
			'<div class="galerio-review-two"><div><p><strong>%1$s</strong></p>%2$s</div><div><p><strong>%3$s</strong></p>%4$s</div></div>',
			esc_html__( 'Before', 'galerio-review' ),
			$before,
			esc_html__( 'After', 'galerio-review' ),
			$after
		);
	}

	/**
	 * Entries of one list that are missing from another.
	 *
	 * @param array $of   List.
	 * @param array $from Other list.
	 * @return array
	 */
	private static function missing( array $of, array $from ) {
		$from = array_map( 'wp_json_encode', $from );

		return array_values(
			array_filter(
				$of,
				function ( $entry ) use ( $from ) {
					return ! in_array( wp_json_encode( $entry ), $from, true );
				}
			)
		);
	}

	/**
	 * Whether a part is compared as text.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @return bool
	 */
	private static function is_text( $part, $post_type ) {
		$field = Parts::field( $part, $post_type );

		return $field
			? ! $field->multiple && in_array( $field->type, array( 'text', 'textarea', 'html' ), true )
			: isset( Parts::COLUMNS[ $part ] );
	}

	/**
	 * Whether a part is a switch, where off counts as a value.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @return bool
	 */
	private static function is_switch( $part, $post_type ) {
		$field = Parts::field( $part, $post_type );

		return $field && 'boolean' === $field->type;
	}

	/**
	 * Render a list of entries.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @param array  $entries   Entries.
	 * @return string HTML.
	 */
	private static function entries( $part, $post_type, array $entries ) {
		$html = '';

		foreach ( $entries as $entry ) {
			$html .= '<li>' . self::entry( $part, $post_type, $entry ) . '</li>';
		}

		return '<ul class="galerio-review-entries">' . $html . '</ul>';
	}

	/**
	 * Render an entry of a part.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @param mixed  $value     Value.
	 * @return string HTML.
	 */
	private static function entry( $part, $post_type, $value ) {
		if ( 'thumbnail' === $part ) {
			return self::image( $value );
		}

		if ( 0 === strpos( $part, 'terms:' ) ) {
			$term = get_term( $value );

			return esc_html( $term && ! is_wp_error( $term ) ? $term->name : "#$value" );
		}

		$field = Parts::field( $part, $post_type );

		return $field ? self::field_entry( $field, $value ) : self::setting( $value );
	}

	/**
	 * Render a field value.
	 *
	 * @param Field $field Field.
	 * @param mixed $value Value.
	 * @return string HTML.
	 */
	private static function field_entry( Field $field, $value ) {
		switch ( $field->type ) {
			case 'image':
				return self::image( $value );

			case 'relation':
				return self::related( $value );

			// Not loaded, as embeds run third-party code.
			case 'embed':
			case 'url':
				return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $value ), esc_html( $value ) );

			case 'link':
				return sprintf( '%1$s <a href="%2$s">%3$s</a>', esc_html( $value['label'] ?? '' ), esc_url( $value['url'] ?? '' ), esc_html( $value['url'] ?? '' ) );

			case 'text':
			case 'textarea':
			case 'html':
				return nl2br( esc_html( self::plain( $value ) ) );
		}

		$items = Display::items( $field, $field->multiple ? array( $value ) : $value );

		return $items ? $items[0] : esc_html( (string) $value );
	}

	/**
	 * Render a linked item, with its status if unpublished.
	 *
	 * @param int $post_id Item.
	 * @return string HTML.
	 */
	private static function related( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return esc_html__( 'Deleted since', 'galerio-review' );
		}

		$status = get_post_status_object( $post->post_status );

		return esc_html( get_the_title( $post ) ) . ( 'publish' === $post->post_status || ! $status ? '' : ' (' . esc_html( $status->label ) . ')' );
	}

	/**
	 * Render a thumbnail.
	 *
	 * @param int $image_id Attachment.
	 * @return string HTML.
	 */
	private static function image( $image_id ) {
		$image = wp_get_attachment_image( $image_id, 'thumbnail' );

		return $image ? $image . '<br>' . esc_html( get_the_title( $image_id ) ) : esc_html__( 'Deleted since', 'galerio-review' );
	}

	/**
	 * Render an editor setting's stored rows.
	 *
	 * @param mixed $value Rows.
	 * @return string HTML.
	 */
	private static function setting( $value ) {
		$row = is_array( $value ) && 1 === count( $value ) ? reset( $value ) : $value;

		if ( ! is_array( $row ) ) {
			$switch = array(
				''  => __( 'Off', 'galerio-review' ),
				'0' => __( 'Off', 'galerio-review' ),
				'1' => __( 'On', 'galerio-review' ),
			);

			return esc_html( $switch[ (string) $row ] ?? (string) $row );
		}

		return '<pre>' . esc_html( wp_json_encode( $row, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
	}
}
