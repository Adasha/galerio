<?php
/**
 * Display formatting for field values.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Media\Focal_Point;

defined( 'ABSPATH' ) || exit;

/**
 * Converts raw field values to escaped HTML.
 */
final class Display {

	/**
	 * Render a field's value for output.
	 *
	 * @param Field $field     Field.
	 * @param mixed $raw       Normalised raw value.
	 * @param int   $object_id Post ID the value belongs to.
	 * @return string Escaped HTML, or an empty string.
	 */
	public static function render( Field $field, $raw, $object_id ) {
		// Applies the item type's default focal point.
		if ( 'image' === $field->type ) {
			Focal_Point::enter( $object_id );
		}

		if ( $field->display_callback ) {
			$html = (string) call_user_func( $field->display_callback, $raw, $field, $object_id );
		} elseif ( $field->multiple ) {
			$items = self::items( $field, $raw );
			$html  = 'link' === $field->type && $items
				? '<ul class="galerio-links"><li>' . implode( '</li><li>', $items ) . '</li></ul>'
				: implode( self::separator( $field ), $items );
		} else {
			$html = self::render_one( $field, $raw );
		}

		if ( 'image' === $field->type ) {
			Focal_Point::leave();
		}

		/**
		 * Filters a field's display HTML.
		 *
		 * @param string $html      Escaped HTML.
		 * @param Field  $field     Field.
		 * @param mixed  $raw       Raw value.
		 * @param int    $object_id Post ID.
		 */
		return (string) apply_filters( 'galerio_field_display', $html, $field, $raw, $object_id );
	}

	/**
	 * Render each value of a field separately, for list layouts.
	 *
	 * @param Field $field Field.
	 * @param mixed $raw   Normalised raw value.
	 * @return string[] Escaped HTML for each non-empty value.
	 */
	public static function items( Field $field, $raw ) {
		$items = array();

		foreach ( $field->multiple ? $raw : array( $raw ) as $value ) {
			$items[] = self::render_one( $field, $value );
		}

		return array_values( array_filter( $items ) );
	}

	/**
	 * Render one value.
	 *
	 * @param Field $field Field.
	 * @param mixed $value Single normalised value.
	 * @return string
	 */
	private static function render_one( Field $field, $value ) {
		if ( $field->empty_value() === $value && 'boolean' !== $field->type ) {
			return '';
		}

		switch ( $field->type ) {
			case 'textarea':
				return wpautop( esc_html( $value ) );

			case 'html':
				return wp_kses_post( self::captions( wpautop( $value ) ) );

			case 'url':
				return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $value ), esc_html( self::url_label( $value ) ) );

			case 'link':
				return self::link( $value );

			case 'embed':
				$embed = wp_oembed_get( $value );
				// WordPress post embeds stay hidden without the host script.
				$embed = $embed ? wp_maybe_enqueue_oembed_host_js( $embed ) : '';
				return $embed ? $embed : sprintf( '<a href="%1$s">%1$s</a>', esc_url( $value ) );

			case 'date':
				return esc_html( mysql2date( get_option( 'date_format' ), $value ) );

			case 'year':
				return esc_html( Dates::year( $value ) );

			case 'number':
				return esc_html( number_format_i18n( $value, floor( $value ) === $value ? 0 : 2 ) );

			case 'boolean':
				return $value ? esc_html__( 'Yes', 'galerio-core' ) : esc_html__( 'No', 'galerio-core' );

			case 'choice':
				return esc_html( isset( $field->options[ $value ] ) ? $field->options[ $value ] : $value );

			case 'image':
				return wp_get_attachment_image( $value, 'large' );

			case 'relation':
				if ( ! Draft_Preview::visible( $value ) ) {
					return '';
				}
				return sprintf( '<a href="%1$s">%2$s</a>', esc_url( get_permalink( $value ) ), esc_html( Draft_Preview::title( $value ) ) );

			default:
				return esc_html( $value );
		}
	}

	/**
	 * Render the caption shortcodes that the field editor adds with images.
	 * Block templates only process shortcodes inside the post's content. Other
	 * shortcodes are left as they are.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function captions( $html ) {
		if ( false === strpos( $html, '[caption' ) ) {
			return $html;
		}

		$pattern = '/' . get_shortcode_regex( array( 'caption' ) ) . '/s';

		return (string) preg_replace_callback( $pattern, 'do_shortcode_tag', shortcode_unautop( $html ) );
	}

	/**
	 * Services shown by name for links without display text, keyed by host
	 * without "www.".
	 *
	 * @var array<string, string>
	 */
	const SERVICES = array(
		'axisweb.org'   => 'Axisweb',
		'bsky.app'      => 'Bluesky',
		'facebook.com'  => 'Facebook',
		'instagram.com' => 'Instagram',
		'linkedin.com'  => 'LinkedIn',
		'threads.net'   => 'Threads',
		'tiktok.com'    => 'TikTok',
		'twitter.com'   => 'X',
		'vimeo.com'     => 'Vimeo',
		'x.com'         => 'X',
		'youtu.be'      => 'YouTube',
		'youtube.com'   => 'YouTube',
	);

	/**
	 * Service name for a URL, e.g. "Instagram".
	 *
	 * @param string $url URL.
	 * @return string Empty for unknown services.
	 */
	public static function service( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host = preg_replace( '/^(www|m)\./', '', $host );

		/**
		 * Filters the services shown by name.
		 *
		 * @param array<string, string> $services Service names keyed by host.
		 */
		$services = apply_filters( 'galerio_link_services', self::SERVICES );

		return isset( $services[ $host ] ) ? $services[ $host ] : '';
	}

	/**
	 * Link text: the display text, the service name, or the URL without its
	 * scheme.
	 *
	 * @param array $link Link with url and label.
	 * @return string Plain text.
	 */
	public static function link_text( array $link ) {
		if ( '' !== $link['label'] ) {
			return $link['label'];
		}

		$service = self::service( $link['url'] );

		return '' !== $service ? $service : self::url_label( $link['url'] );
	}

	/**
	 * Render a link. Offline links are rendered as text.
	 *
	 * @param array $link Link with url, label and offline.
	 * @return string
	 */
	private static function link( array $link ) {
		$service = sanitize_html_class( strtolower( self::service( $link['url'] ) ) );
		$class   = 'galerio-link' . ( $service ? ' galerio-link--' . $service : '' );

		if ( $link['offline'] ) {
			return sprintf( '<span class="%1$s is-offline">%2$s</span>', esc_attr( $class ), esc_html( self::link_text( $link ) ) );
		}

		return sprintf( '<a class="%1$s" href="%2$s">%3$s</a>', esc_attr( $class ), esc_url( $link['url'] ), esc_html( self::link_text( $link ) ) );
	}

	/**
	 * Separator between the values of a multiple field.
	 *
	 * @param Field $field Field.
	 * @return string
	 */
	private static function separator( Field $field ) {
		return in_array( $field->type, array( 'relation', 'url', 'text', 'year' ), true ) ? ', ' : "\n";
	}

	/**
	 * Shorten a URL to its host and path.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url_label( $url ) {
		return untrailingslashit( preg_replace( '#^https?://(www\.)?#i', '', $url ) );
	}
}
