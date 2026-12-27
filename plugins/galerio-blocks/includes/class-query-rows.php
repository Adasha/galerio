<?php
/**
 * Rows for Query Loops.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the `galerioRows` attribute, which limits a Query Loop to a number of
 * rows.
 *
 * The view script (query-rows-view.js) counts rows from the rendered layout, so the limit follows
 * responsive column counts. It also runs in the editor canvas.
 *
 * Kept for lists that already use it. The Galerio List sets its rows with
 * WordPress's items per page instead, so no items are loaded and hidden.
 */
final class Query_Rows {

	/**
	 * Maximum rows offered in the panel.
	 */
	const MAX = 10;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'canvas_assets' ) );
		add_filter( 'register_block_type_args', array( __CLASS__, 'attributes' ), 10, 2 );
		add_filter( 'render_block_core/query', array( __CLASS__, 'render' ), 10, 2 );
	}

	/**
	 * Enqueue the Rows panel.
	 */
	public static function editor_assets() {
		wp_enqueue_script(
			'galerio-query-rows',
			plugins_url( 'assets/js/query-rows.js', GALERIO_BLOCKS_FILE ),
			array( 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			GALERIO_BLOCKS_VERSION,
			true
		);
		wp_set_script_translations( 'galerio-query-rows', 'galerio-blocks', GALERIO_BLOCKS_DIR . 'languages' );
	}

	/**
	 * Enqueue the row-counting script in the editor canvas.
	 */
	public static function canvas_assets() {
		if ( is_admin() ) {
			self::view_assets();
			wp_add_inline_script( 'galerio-query-rows-view', 'window.galerioQueryRowsEditor = true;', 'before' );
		}
	}

	/**
	 * Register the attributes server-side.
	 *
	 * @param array  $args Block type arguments.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function attributes( $args, $name ) {
		if ( 'core/query' === $name ) {
			$args['attributes']['galerioRows'] = array(
				'type'    => 'number',
				'default' => 0,
			);
		}

		return $args;
	}

	/**
	 * Mark a limited Query Loop and enqueue its script.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function render( $content, $block ) {
		$rows = isset( $block['attrs']['galerioRows'] ) ? (int) $block['attrs']['galerioRows'] : 0;

		if ( $rows < 1 || '' === $content ) {
			return $content;
		}

		$tags = new WP_HTML_Tag_Processor( $content );
		if ( ! $tags->next_tag() ) {
			return $content;
		}

		$tags->add_class( 'has-galerio-rows' );
		$tags->set_attribute( 'data-galerio-rows', (string) min( $rows, self::MAX ) );

		self::view_assets();

		return $tags->get_updated_html();
	}

	/**
	 * Enqueue the row-counting script and its styles.
	 */
	private static function view_assets() {
		if ( wp_script_is( 'galerio-query-rows-view' ) ) {
			return;
		}

		wp_enqueue_script(
			'galerio-query-rows-view',
			plugins_url( 'assets/js/query-rows-view.js', GALERIO_BLOCKS_FILE ),
			array(),
			GALERIO_BLOCKS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_register_style( 'galerio-query-rows', false, array(), GALERIO_BLOCKS_VERSION );
		wp_enqueue_style( 'galerio-query-rows' );
		wp_add_inline_style(
			'galerio-query-rows',
			'.has-galerio-rows .wp-block-post-template > [hidden] { display: none !important; }'
		);
	}
}
