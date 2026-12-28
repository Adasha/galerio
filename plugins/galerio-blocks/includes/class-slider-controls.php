<?php
/**
 * Buttons shared by the Carousel and Gallery blocks.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Markup of a slider's controls, for src/shared/slider.js. Class names start with
 * the block's class.
 */
final class Slider_Controls {

	/**
	 * Previous and next buttons.
	 *
	 * @param string $block Block class.
	 * @param string $prev  Accessible name of the previous button.
	 * @param string $next  Accessible name of the next button.
	 * @return string
	 */
	public static function arrows( $block, $prev, $next ) {
		$icon = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="%s" fill="currentColor"/></svg>';

		return sprintf(
			'<div class="%1$s__nav"><button type="button" class="%1$s__prev" aria-label="%2$s">%3$s</button><button type="button" class="%1$s__next" aria-label="%4$s">%5$s</button></div>',
			esc_attr( $block ),
			esc_attr( $prev ),
			sprintf( $icon, 'M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z' ),
			esc_attr( $next ),
			sprintf( $icon, 'M10 6 8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z' )
		);
	}

	/**
	 * Pause button.
	 *
	 * @param string $block Block class.
	 * @param string $label Accessible name.
	 * @return string
	 */
	public static function pause( $block, $label ) {
		return sprintf(
			'<button type="button" class="%1$s__pause" aria-label="%2$s"><span aria-hidden="true"></span></button>',
			esc_attr( $block ),
			esc_attr( $label )
		);
	}

	/**
	 * Container for the dots, which slider.js adds.
	 *
	 * @param string $block Block class.
	 * @param string $label Accessible name.
	 * @return string
	 */
	public static function dots( $block, $label ) {
		return sprintf( '<div class="%1$s__dots" role="group" aria-label="%2$s"></div>', esc_attr( $block ), esc_attr( $label ) );
	}
}
