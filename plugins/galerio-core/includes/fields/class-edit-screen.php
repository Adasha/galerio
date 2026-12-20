<?php
/**
 * Small changes to the edit screens of Galerio's content types.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Names the editor's meta box pane after the content type ("Work details",
 * using the site's name for works), gives its title more weight, keeps the
 * accolades fields short, and turns some switches on for new items.
 */
final class Edit_Screen {

	/**
	 * Switches that are on for items started in the editor: new portraits show,
	 * and where a work is kept stays off the site until someone decides otherwise.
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
	 * Turn on the switches that start on, as the editor starts an item. Items
	 * that already exist, and those made by an import or the REST API, keep what
	 * they're given.
	 *
	 * @param int      $post_id Item.
	 * @param \WP_Post $post    Item.
	 * @param bool     $update  Whether it already existed.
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
	 * The post type whose editing screen this is. It's the screen's own post
	 * type, unless a plugin edits items through posts of another type.
	 *
	 * @return string Post type, or empty outside an editing screen.
	 */
	public static function edited_type() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen ? self::type_behind( $screen->post_type, get_post() ) : '';
	}

	/**
	 * The post type whose editing screen a post uses.
	 *
	 * @param string        $post_type Its post type.
	 * @param \WP_Post|null $post      Post, if there is one.
	 * @return string
	 */
	public static function type_behind( $post_type, $post = null ) {
		/**
		 * Filters the post type whose fields and settings the editor shows, for
		 * a plugin that edits items through posts of a type of its own.
		 *
		 * @param string        $post_type Post type of the post being edited.
		 * @param \WP_Post|null $post      Post being edited.
		 */
		return (string) apply_filters( 'galerio_edited_post_type', (string) $post_type, $post );
	}

	/**
	 * The current screen's post type when it is one of Galerio's.
	 *
	 * @return string Post type, or empty.
	 */
	private static function post_type() {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = $screen && 'post' === $screen->base ? self::edited_type() : '';

		return 'attachment' !== $post_type && in_array( $post_type, Registry::OBJECTS, true ) ? $post_type : '';
	}

	/**
	 * Rename the pane under the editor that holds the meta boxes, which
	 * WordPress calls "Meta Boxes", to "Work details" and the like.
	 */
	public static function pane_label() {
		$post_type = self::post_type();
		$object    = $post_type ? get_post_type_object( $post_type ) : null;

		if ( ! $object ) {
			return;
		}

		/* translators: %s: the site's name for one item of a content type, such as "Work". */
		$label = sprintf( __( '%s details', 'galerio-core' ), $object->labels->singular_name );

		// In the head, so the filter is in place before the editor first draws the pane.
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
	 * Styles for the meta boxes: the pane's title stands out, and accolades
	 * start as one line, as each is usually short, and grow as they're typed in.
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
			}
			textarea.pods-form-ui-field.pods-form-ui-field-type-paragraph[name^="pods_meta_accolades"] {
				min-height: 0;
				height: auto;
				field-sizing: content;
				resize: vertical;
			}'
		);
	}
}
