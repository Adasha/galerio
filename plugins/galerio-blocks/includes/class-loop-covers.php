<?php
/**
 * Covers with the featured image in Query Loops.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Loads loop-covers.js in the editor. It prevents an infinite render loop caused
 * by Covers in a Query Loop setting `isDark` from each item's featured image.
 */
final class Loop_Covers {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	/**
	 * Enqueue the editor script.
	 */
	public static function editor_assets() {
		wp_enqueue_script(
			'galerio-loop-covers',
			plugins_url( 'assets/js/loop-covers.js', GALERIO_BLOCKS_FILE ),
			array( 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks' ),
			GALERIO_BLOCKS_VERSION,
			true
		);
	}
}
