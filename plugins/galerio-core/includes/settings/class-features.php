<?php
/**
 * Site-wide display switches.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Settings;

use Galerio\Core\Fields\Field;
use WP_Block;
use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Display switches on Settings → Galerio.
 *
 * Switches affect output only. Fields remain editable, keep their values and can
 * still be used directly, e.g. in a Field block. Unsaved switches default to on.
 *
 * - Featured images: omitted from the item's own page. Cards, archives and
 *   carousels are unaffected.
 * - Image credits: omitted everywhere (Galerio\Core\Media\Image_Credit).
 * - Nationality and birth/death years: omitted everywhere, overriding the
 *   profile's own switches.
 * - Portraits: omitted from the profile's own page, including when used as its
 *   featured image. Cards are unaffected.
 * - Collective fields: Is a collective, Members and Member of are omitted from
 *   profile pages.
 *
 * The catalogue switch is on the same page but defaults to off
 * (Galerio\Core\Catalogue).
 *
 * Stored as galerio_settings_{name} options.
 */
final class Features {

	/**
	 * Option name prefix.
	 */
	const PREFIX = 'galerio_settings_';

	/**
	 * Switches that override a profile's own display switch: switch => field.
	 */
	const PROFILE_SWITCHES = array(
		'show_nationality'        => 'profile.show_nationality',
		'show_birth_death_fields' => 'profile.show_lifespan',
		'show_portraits'          => 'profile.show_portrait',
	);

	/**
	 * Fields omitted from profile pages while a switch is off: switch => fields.
	 */
	const PROFILE_PAGE_FIELDS = array(
		'show_collective_fields' => array( 'profile.is_collective', 'profile.members', 'profile.member_of' ),
	);

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'galerio_field_value', array( __CLASS__, 'field_value' ), 10, 3 );
		add_filter( 'render_block', array( __CLASS__, 'profile_page_block' ), 10, 2 );
		add_filter( 'render_block_core/cover', array( __CLASS__, 'cover' ), 10, 3 );
		add_filter( 'render_block_core/post-featured-image', array( __CLASS__, 'featured_image' ), 10, 3 );
	}

	/**
	 * Whether a switch is on.
	 *
	 * @param string $name Switch, e.g. show_featured_images.
	 * @return bool
	 */
	public static function enabled( $name ) {
		$value = get_option( self::PREFIX . $name, null );
		$on    = null === $value || '' === $value || (bool) (int) $value;

		/**
		 * Filters whether a display switch is on.
		 *
		 * @param bool   $on   Whether the switch is on.
		 * @param string $name Switch, e.g. show_featured_images.
		 */
		return (bool) apply_filters( 'galerio_feature_enabled', $on, $name );
	}

	/**
	 * Switches that only apply on the profile's own page.
	 */
	const OWN_PAGE_ONLY = array( 'show_portraits' );

	/**
	 * Turn off a profile's display switch while the site's is off.
	 *
	 * @param mixed $value     Value.
	 * @param Field $field     Field.
	 * @param int   $object_id Post ID.
	 * @return mixed
	 */
	public static function field_value( $value, $field, $object_id = 0 ) {
		$name = array_search( $field->key, self::PROFILE_SWITCHES, true );

		if ( false === $name || self::enabled( $name ) ) {
			return $value;
		}

		if ( in_array( $name, self::OWN_PAGE_ONLY, true ) && ! ( is_singular( 'galerio_profile' ) && (int) get_queried_object_id() === (int) $object_id ) ) {
			return $value;
		}

		return false;
	}

	/**
	 * Fields omitted from profile pages.
	 *
	 * @return string[]
	 */
	public static function hidden_on_profile_pages() {
		$keys = array();

		foreach ( self::PROFILE_PAGE_FIELDS as $name => $fields ) {
			if ( ! self::enabled( $name ) ) {
				$keys = array_merge( $keys, $fields );
			}
		}

		return $keys;
	}

	/**
	 * Remove Field blocks and bound blocks that show a hidden field on a
	 * profile's page.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function profile_page_block( $content, $block ) {
		if ( ! is_singular( 'galerio_profile' ) ) {
			return $content;
		}

		$hidden = self::hidden_on_profile_pages();

		if ( ! $hidden ) {
			return $content;
		}

		$keys = array();

		if ( 'galerio/field-display' === $block['blockName'] && ! empty( $block['attrs']['key'] ) ) {
			$keys[] = $block['attrs']['key'];
		}

		foreach ( (array) ( $block['attrs']['metadata']['bindings'] ?? array() ) as $binding ) {
			if ( 'galerio/field' === ( $binding['source'] ?? '' ) && ! empty( $binding['args']['key'] ) ) {
				$keys[] = $binding['args']['key'];
			}
		}

		foreach ( $keys as $key ) {
			$key = false === strpos( $key, '.' ) ? 'profile.' . $key : $key;

			if ( in_array( $key, $hidden, true ) ) {
				return '';
			}
		}

		return $content;
	}

	/**
	 * Whether a block shows the current page's featured image.
	 *
	 * @param WP_Block $instance Block instance.
	 * @return bool
	 */
	private static function is_own_featured_image( $instance ) {
		if ( ! is_singular() || self::enabled( 'show_featured_images' ) ) {
			return false;
		}

		$post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : (int) get_the_ID();

		return (int) get_queried_object_id() === $post_id;
	}

	/**
	 * Remove the image from a Cover showing the page's own featured image, or
	 * the whole block if it has no other content.
	 *
	 * @param string   $content  Rendered cover.
	 * @param array    $block    Parsed block.
	 * @param WP_Block $instance Block instance.
	 * @return string
	 */
	public static function cover( $content, $block, $instance ) {
		if ( empty( $block['attrs']['useFeaturedImage'] ) || ! self::is_own_featured_image( $instance ) ) {
			return $content;
		}

		$content = preg_replace( '/<img\b[^>]*\bwp-block-cover__image-background\b[^>]*>/', '', $content );

		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return '';
		}

		$cover = new WP_HTML_Tag_Processor( $content );
		if ( $cover->next_tag( array( 'class_name' => 'wp-block-cover' ) ) ) {
			$cover->add_class( 'galerio-cover-no-image' );
		}

		return $cover->get_updated_html();
	}

	/**
	 * Remove a Post Featured Image block showing the page's own item.
	 *
	 * @param string   $content  Rendered block.
	 * @param array    $block    Parsed block.
	 * @param WP_Block $instance Block instance.
	 * @return string
	 */
	public static function featured_image( $content, $block, $instance ) {
		return self::is_own_featured_image( $instance ) ? '' : $content;
	}
}
