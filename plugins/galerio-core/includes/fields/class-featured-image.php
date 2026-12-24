<?php
/**
 * Featured image fallback.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Aliases\Names;
use WP_Post;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Selects the image that represents an item wherever a featured image is used:
 * cards, archives, carousels, feeds, social previews and Schema.org data.
 *
 * An item can have a featured image and its own image: a work's definitive
 * image, a collection's first image or a profile's portrait.
 *
 * - Works, collections and articles use whichever exists. With both, the
 *   featured image is used unless "Use the … instead" is on.
 * - Profiles use the portrait only when the setting is on and the portrait is
 *   shown (Show portrait, and the site's Show portraits).
 *
 * A work's own page always shows the definitive image, through its template's
 * binding. The REST API's `featured_media` reports only a stored featured image.
 */
final class Featured_Image {

	/**
	 * Post meta: whether the item uses its own image instead of its featured
	 * image.
	 */
	const USE = 'galerio_use_own_image';

	/**
	 * Post meta of Galerio Core 0.5 and earlier: whether the item used its own
	 * image when it had no featured image. Read only for profiles, to preserve
	 * enabled portraits.
	 */
	const LEGACY = 'galerio_image_fallback';

	/**
	 * Post types whose own image is opt-in.
	 */
	const OPT_IN = array( 'galerio_profile' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'post_thumbnail_id', array( __CLASS__, 'thumbnail_id' ), 10, 2 );
		add_filter( 'default_post_metadata', array( __CLASS__, 'fallback' ), 10, 4 );
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );

		foreach ( array_keys( self::fallbacks() ) as $post_type ) {
			add_filter( "rest_prepare_{$post_type}", array( __CLASS__, 'rest_featured_media' ), 10, 2 );
		}
	}

	/**
	 * Own-image field of each post type.
	 *
	 * @return array<string, string> Post type => field key.
	 */
	public static function fallbacks() {
		/**
		 * Filters the own-image field of each post type. List fields use their
		 * first image.
		 *
		 * @param array<string, string> $fallbacks Post type => field key.
		 */
		return (array) apply_filters(
			'galerio_featured_image_fallbacks',
			array(
				'galerio_work'       => 'work.definitive_image',
				'galerio_profile'    => 'profile.portrait',
				'galerio_collection' => 'collection.images',
				'galerio_article'    => 'article.images',
			)
		);
	}

	/**
	 * Stored featured image, before selection.
	 *
	 * @param int $post_id Item.
	 * @return int Attachment ID, or 0.
	 */
	public static function stored( $post_id ) {
		return (int) get_metadata_raw( 'post', $post_id, '_thumbnail_id', true );
	}

	/**
	 * The item's own image, if it may be shown.
	 *
	 * @param int $post_id Item.
	 * @return int Attachment ID, or 0.
	 */
	public static function own( $post_id ) {
		$post_type = get_post_type( $post_id );
		$fallbacks = self::fallbacks();
		$field     = isset( $fallbacks[ $post_type ] ) ? galerio_fields()->get( $fallbacks[ $post_type ] ) : null;

		if ( ! $field ) {
			return 0;
		}

		// A hidden portrait must not be used as the item's image.
		if ( 'galerio_profile' === $post_type && ! galerio_get_field( 'profile.show_portrait', $post_id ) ) {
			return 0;
		}

		$value = galerio_fields()->value( $field, $post_id );
		$image = is_array( $value ) ? reset( $value ) : $value;

		return $image ? (int) $image : 0;
	}

	/**
	 * Whether the item prefers its own image to its featured image.
	 *
	 * @param int $post_id Item.
	 * @return bool
	 */
	public static function prefers_own( $post_id ) {
		$saved = get_metadata_raw( 'post', $post_id, self::USE, true );

		if ( null !== $saved ) {
			return (bool) $saved;
		}

		// Preserve portraits enabled under the legacy setting, which only applied without a
		// featured image.
		return in_array( get_post_type( $post_id ), self::OPT_IN, true )
			&& (bool) get_metadata_raw( 'post', $post_id, self::LEGACY, true )
			&& ! self::stored( $post_id );
	}

	/**
	 * Image that represents the item.
	 *
	 * @param int $post_id Item.
	 * @return int Attachment ID, or 0 for none.
	 */
	public static function image( $post_id ) {
		$featured = self::stored( $post_id );
		$own      = self::own( $post_id );

		if ( $own && ( self::prefers_own( $post_id ) || ( ! $featured && ! in_array( get_post_type( $post_id ), self::OPT_IN, true ) ) ) ) {
			return $own;
		}

		return $featured;
	}

	/**
	 * Apply the item's image choice wherever WordPress reads the featured image
	 * (get_post_thumbnail_id(), has_post_thumbnail() and their callers).
	 *
	 * Stored values are not modified, and the editor reads them directly.
	 *
	 * @param int|false    $thumbnail_id Stored featured image.
	 * @param WP_Post|null $post         Item.
	 * @return int|false
	 */
	public static function thumbnail_id( $thumbnail_id, $post ) {
		if ( ! $post || ! isset( self::fallbacks()[ $post->post_type ] ) ) {
			return $thumbnail_id;
		}

		$image = self::image( $post->ID );

		return $image ? $image : $thumbnail_id;
	}

	/**
	 * Supply the item's own image to code that reads `_thumbnail_id` directly,
	 * when no featured image is stored.
	 *
	 * @param mixed  $value     Default value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether a single value was requested.
	 * @return mixed
	 */
	public static function fallback( $value, $object_id, $meta_key, $single ) {
		if ( '_thumbnail_id' !== $meta_key || ! isset( self::fallbacks()[ get_post_type( $object_id ) ] ) ) {
			return $value;
		}

		$image = self::image( $object_id );

		if ( ! $image ) {
			return $value;
		}

		return $single ? $image : array( $image );
	}

	/**
	 * Report only a stored featured image in the REST API, as used by the
	 * editor's Featured image panel.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $post     Item.
	 * @return WP_REST_Response
	 */
	public static function rest_featured_media( $response, $post ) {
		if ( isset( $response->data['featured_media'] ) ) {
			$response->data['featured_media'] = self::stored( $post->ID );
		}

		return $response;
	}

	/**
	 * Register the per-item setting.
	 */
	public static function register_meta() {
		foreach ( array_keys( self::fallbacks() ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}

			// The editor only loads meta for types that support custom fields.
			add_post_type_support( $post_type, 'custom-fields' );

			register_post_meta(
				$post_type,
				self::USE,
				array(
					'type'          => 'boolean',
					'single'        => true,
					'default'       => false,
					'show_in_rest'  => true,
					'auth_callback' => function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	/**
	 * Switch for using a profile's portrait as its image, shown next to Show
	 * portrait.
	 *
	 * @return array Field, in the format of Field_Editor::groups(), saved as post meta.
	 */
	public static function portrait_switch() {
		return array(
			'name'        => self::USE,
			'meta'        => self::USE,
			'label'       => __( 'Use portrait in banner, lists and shared links', 'galerio-core' ),
			/* translators: Keep {profile} as it is: it becomes this site's name for profiles. */
			'description' => Names::expand( __( 'Replaces the featured image at the top of the {profile}’s page and in cards, lists, carousels, feeds and links shared on social media.', 'galerio-core' ) ),
			'type'        => 'boolean',
			'unit'        => 'portrait',
			'showIf'      => array(
				'portrait'      => true,
				'show_portrait' => true,
			),
		);
	}

	/**
	 * Enqueue the switch for the Featured image panel. Profiles have it in the
	 * pane under the editor instead.
	 */
	public static function editor_assets() {
		$post_type = Edit_Screen::edited_type();
		$fallbacks = self::fallbacks();

		if ( ! isset( $fallbacks[ $post_type ] ) || 'galerio_profile' === $post_type ) {
			return;
		}

		$field = galerio_fields()->get( $fallbacks[ $post_type ] );
		if ( ! $field ) {
			return;
		}

		wp_enqueue_script(
			'galerio-featured-image',
			GALERIO_CORE_URL . 'assets/js/featured-image.js',
			array( 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			GALERIO_CORE_VERSION,
			true
		);
		wp_set_script_translations( 'galerio-featured-image', 'galerio-core', GALERIO_CORE_DIR . 'languages' );

		wp_add_inline_script(
			'galerio-featured-image',
			'window.galerioFeaturedImage = ' . wp_json_encode(
				array(
					'meta'     => self::USE,
					'name'     => $field->name,
					'field'    => Names::expand( $field->label ),
					'multiple' => (bool) $field->multiple,
					'isWork'   => 'galerio_work' === $post_type,
				)
			) . ';',
			'before'
		);
	}
}
