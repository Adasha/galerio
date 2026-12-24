<?php
/**
 * Edit screen adjustments for Galerio's content types.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Renames and styles the editor's meta box pane, e.g. "Work details", and sets
 * default switches on new items.
 */
final class Edit_Screen {

	/**
	 * Switches enabled on items created in the editor.
	 */
	const START_ON = array( 'profile.show_portrait', 'work.location_private' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'pane_label' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'wp_insert_post', array( __CLASS__, 'start_switches' ), 10, 3 );
	}

	/**
	 * Enable the default switches when the editor creates an item. Existing
	 * items, imports and REST API requests are not affected.
	 *
	 * @param int      $post_id Item.
	 * @param \WP_Post $post    Item.
	 * @param bool     $update  Whether the item already existed.
	 */
	public static function start_switches( $post_id, $post, $update ) {
		if ( $update || 'auto-draft' !== $post->post_status ) {
			return;
		}

		foreach ( self::START_ON as $key ) {
			$field = galerio_fields()->get( $key );

			if ( $field && Registry::OBJECTS[ $field->object ] === $post->post_type ) {
				add_post_meta( $post_id, $field->source, '1', true );
			}
		}
	}

	/**
	 * Post type being edited, allowing for plugins that edit items through a
	 * proxy post type.
	 *
	 * @return string Post type, or empty outside an edit screen.
	 */
	public static function edited_type() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen ? self::type_behind( $screen->post_type, get_post() ) : '';
	}

	/**
	 * Post type whose edit screen a post uses.
	 *
	 * @param string        $post_type Its post type.
	 * @param \WP_Post|null $post      Post, if any.
	 * @return string
	 */
	public static function type_behind( $post_type, $post = null ) {
		/**
		 * Filters the post type whose fields and settings the editor shows, for
		 * plugins that edit items through a proxy post type.
		 *
		 * @param string        $post_type Post type of the post being edited.
		 * @param \WP_Post|null $post      Post being edited.
		 */
		return (string) apply_filters( 'galerio_edited_post_type', (string) $post_type, $post );
	}

	/**
	 * Current screen's post type, if it is a Galerio type.
	 *
	 * @return string Post type, or empty.
	 */
	private static function post_type() {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = $screen && 'post' === $screen->base ? self::edited_type() : '';

		return 'attachment' !== $post_type && in_array( $post_type, Registry::OBJECTS, true ) ? $post_type : '';
	}

	/**
	 * Rename the editor's "Meta Boxes" pane, e.g. to "Work details".
	 */
	public static function pane_label() {
		$post_type = self::post_type();
		$object    = $post_type ? get_post_type_object( $post_type ) : null;

		if ( ! $object ) {
			return;
		}

		/* translators: %s: the site's name for one item of a content type, such as "Work". */
		$label = sprintf( __( '%s details', 'galerio-core' ), $object->labels->singular_name );

		// Loaded in the head so that the filter is registered before the editor renders the pane.
		wp_register_script( 'galerio-edit-screen', false, array( 'wp-hooks', 'wp-i18n' ), GALERIO_CORE_VERSION, false );
		wp_enqueue_script( 'galerio-edit-screen' );
		wp_add_inline_script(
			'galerio-edit-screen',
			sprintf(
				'wp.hooks.addFilter( "i18n.gettext_default", "galerio/meta-boxes-label", function ( translation, text ) { return "Meta Boxes" === text ? %s : translation; } );',
				wp_json_encode( $label )
			)
		);
	}

	/**
	 * Style the pane's title.
	 *
	 * @param string $hook_suffix Admin page.
	 */
	public static function styles( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! self::post_type() ) {
			return;
		}

		wp_register_style( 'galerio-edit-screen', false, array(), GALERIO_CORE_VERSION );
		wp_enqueue_style( 'galerio-edit-screen' );
		wp_add_inline_style(
			'galerio-edit-screen',
			'.edit-post-meta-boxes-main__presenter > button[aria-expanded] {
				font-size: 16px;
				font-weight: 600;
			}'
		);
	}
}
