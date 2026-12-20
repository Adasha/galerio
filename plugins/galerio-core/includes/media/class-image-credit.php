<?php
/**
 * Image credits.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Media;

use Galerio\Core\Settings\Features;

defined( 'ABSPATH' ) || exit;

/**
 * An image's Credit and Copyright as one line for visitors, such as
 * "Image: Rhys Parry. © Nia Morgan".
 *
 * Shown under a work's main image (`work.image_credit`), by the Field block
 * for image fields such as a portrait, and in the Gallery block's captions.
 * Settings → Galerio → Show image credits turns all of them off.
 */
final class Image_Credit {

	/**
	 * Wording that already says what the rights are, so needs no "©" before
	 * it. "© Public domain" would be wrong.
	 */
	const NOTICE = '/©|\(c\)|copyright|public domain|creative commons|\bcc0?\b|licen[cs]e|rights reserved|courtesy|hawlfraint|parth cyhoeddus/iu';

	/**
	 * An image's credit line.
	 *
	 * @param int    $id      Attachment ID.
	 * @param string $caption Caption shown with the image. Anything it already says is left out.
	 * @return string Plain text, or empty.
	 */
	public static function line( $id, $caption = '' ) {
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! Features::enabled( 'show_image_credits' ) ) {
			return '';
		}

		$credit    = self::text( galerio_get_field( 'attachment.credit', $id ) );
		$copyright = self::text( galerio_get_field( 'attachment.copyright', $id ) );
		$caption   = self::text( $caption );

		// The same name in both needs saying once.
		if ( '' !== $copyright && self::name( $credit ) === self::name( $copyright ) ) {
			$credit = '';
		}

		if ( '' !== $copyright && ! preg_match( self::NOTICE, $copyright ) ) {
			$copyright = '© ' . $copyright;
		}

		if ( '' !== $credit && false !== stripos( $caption, $credit ) ) {
			$credit = '';
		}

		if ( '' !== $copyright && false !== stripos( $caption, $copyright ) ) {
			$copyright = '';
		}

		// "Photo: Rhys Parry" has its own label.
		if ( '' !== $credit && false === strpos( $credit, ':' ) ) {
			/* translators: %s: who made the image. */
			$credit = sprintf( __( 'Image: %s', 'galerio-core' ), $credit );
		}

		if ( '' !== $credit && '' !== $copyright ) {
			$credit = rtrim( $credit, '.' ) . '. ';
		}

		/**
		 * Filters an image's credit line.
		 *
		 * @param string $line    Plain text, or empty for none.
		 * @param int    $id      Attachment ID.
		 * @param string $caption Caption shown with the image, if any.
		 */
		return (string) apply_filters( 'galerio_image_credit', $credit . $copyright, $id, $caption );
	}

	/**
	 * The credit lines of a field's images, each once, as paragraphs.
	 *
	 * @param int|int[] $ids Attachment IDs.
	 * @return string HTML, or empty.
	 */
	public static function paragraphs( $ids ) {
		$html = '';

		foreach ( array_unique( array_filter( array_map( array( __CLASS__, 'line' ), (array) $ids ) ) ) as $line ) {
			$html .= '<p class="galerio-image-credit has-small-font-size">' . esc_html( $line ) . '</p>';
		}

		return $html;
	}

	/**
	 * `work.image_credit`: the credit line of a work's main image, which is
	 * its definitive image or else its featured image.
	 *
	 * @param int $work_id Work.
	 * @return string
	 */
	public static function for_work( $work_id ) {
		$image = (int) galerio_get_field( 'work.definitive_image', $work_id );

		return self::line( $image ? $image : (int) get_post_meta( $work_id, '_thumbnail_id', true ) );
	}

	/**
	 * Text without markup, on one line.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $value, true ), ENT_QUOTES, 'UTF-8' );

		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The name in a credit or copyright, for comparing the two: "© 2021 Nia
	 * Morgan" and "Nia Morgan" are the same.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function name( $text ) {
		return strtolower( trim( preg_replace( '/©|\(c\)|\bcopyright\b|\b\d{4}\b/iu', '', $text ), " \t.,–-" ) );
	}
}
