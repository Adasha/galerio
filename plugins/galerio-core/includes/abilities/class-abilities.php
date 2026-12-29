<?php
/**
 * Abilities for AI agents and other API clients.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Abilities;

use Galerio\Core\Catalogue\Catalogue;
use Galerio\Core\Fields\Display;
use Galerio\Core\Fields\Field;
use Galerio\Core\Fields\Registry;
use Galerio\Core\Fields\Rest;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Galerio's abilities with the Abilities API (WordPress 6.9+) and
 * formats items for them.
 *
 * Abilities are read-only, need a signed-in user and return fields as visitors
 * see them. Private fields are left out for everyone, so that an agent signed in
 * as an editor doesn't pass them on.
 */
final class Abilities {

	/**
	 * Ability category.
	 */
	const CATEGORY = 'galerio';

	/**
	 * Most related items or images returned for a field.
	 */
	const MAX_LIST = 100;

	/**
	 * Hook into WordPress, from version 6.9.
	 */
	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the category.
	 */
	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Galerio', 'galerio-core' ),
				'description' => __( 'Abilities that find and read works, profiles, collections and articles with their Galerio fields.', 'galerio-core' ),
			)
		);
	}

	/**
	 * Register the abilities.
	 */
	public static function register() {
		$shared = array(
			'category'            => self::CATEGORY,
			'permission_callback' => 'is_user_logged_in',
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				// Not implied by `public` before WordPress 7.1.
				'show_in_rest' => true,
			),
		);

		wp_register_ability( 'galerio/items-query', $shared + Items_Query::definition() );
		wp_register_ability( 'galerio/item-get', $shared + Item_Get::definition() );
	}

	/**
	 * Content types available to the abilities.
	 *
	 * @return array<string, string> Post type => the site's name for it.
	 */
	public static function types() {
		$types = array();

		foreach ( Registry::OBJECTS as $post_type ) {
			if ( 'attachment' !== $post_type && post_type_exists( $post_type ) ) {
				$types[ $post_type ] = get_post_type_object( $post_type )->labels->name;
			}
		}

		return $types;
	}

	/**
	 * The site's names for the types, for descriptions.
	 *
	 * @return string For example "galerio_work: Artworks; galerio_profile: Artists".
	 */
	public static function type_names() {
		$names = array();

		foreach ( self::types() as $post_type => $name ) {
			$names[] = "$post_type: $name";
		}

		return implode( '; ', $names );
	}

	/**
	 * An item's identity.
	 *
	 * @param WP_Post $post Item.
	 * @return array{id: int, type: string, title: string, link: string}
	 */
	public static function identity( WP_Post $post ) {
		return array(
			'id'    => $post->ID,
			'type'  => $post->post_type,
			'title' => self::plain( get_the_title( $post ) ),
			'link'  => (string) get_permalink( $post ),
		);
	}

	/**
	 * JSON schema of identity().
	 *
	 * @return array<string, array>
	 */
	public static function identity_schema() {
		return array(
			'id'    => array( 'type' => 'integer' ),
			'type'  => array( 'type' => 'string' ),
			'title' => array( 'type' => 'string' ),
			'link'  => array( 'type' => 'string' ),
		);
	}

	/**
	 * An item's fields as visitors see them. Empty ones are left out.
	 *
	 * @param WP_Post       $post  Item.
	 * @param string[]|null $names Field names, or null for all.
	 * @return array|object Values by field name. An empty object when there are none.
	 */
	public static function fields( WP_Post $post, $names = null ) {
		$fields   = galerio_fields()->all( galerio_fields()->object_of( $post ) );
		$switches = array_filter( wp_list_pluck( $fields, 'shown_by' ) );
		$values   = array();

		foreach ( $fields as $field ) {
			if ( ( null !== $names && ! in_array( $field->name, $names, true ) )
				|| ! $field->public
				|| $field->deprecated
				|| in_array( $field->name, $switches, true )
				|| ( ! Catalogue::enabled() && in_array( $field->key, Catalogue::FIELDS, true ) ) ) {
				continue;
			}

			$value = Rest::visible_value( $field, galerio_fields()->value( $field, $post->ID ), $post->ID, true );
			$value = $field->empty_value() === $value && 'boolean' !== $field->type ? null : self::format( $field, $value );

			if ( null !== $value && array() !== $value ) {
				$values[ $field->name ] = $value;
			}
		}

		return $values ? $values : (object) array();
	}

	/**
	 * Format a value: related items and images as objects, HTML as displayed.
	 *
	 * @param Field $field Field.
	 * @param mixed $value Normalised value, not empty.
	 * @return mixed Null for nothing to show.
	 */
	private static function format( Field $field, $value ) {
		if ( 'html' === $field->type ) {
			$items = Display::items( $field, $value );
		} elseif ( $field->holds_ids() ) {
			$ids = array_slice( (array) $value, 0, self::MAX_LIST );
			_prime_post_caches( $ids, false );
			$items = array_values( array_filter( array_map( array( __CLASS__, 'image' === $field->type ? 'image' : 'related' ), $ids ) ) );
		} else {
			return $value;
		}

		if ( $field->multiple ) {
			return $items;
		}

		return $items ? $items[0] : null;
	}

	/**
	 * A related item.
	 *
	 * @param int $id Item.
	 * @return array|null
	 */
	private static function related( $id ) {
		$post = get_post( $id );

		return $post ? self::identity( $post ) : null;
	}

	/**
	 * An image.
	 *
	 * @param int $id Attachment.
	 * @return array|null
	 */
	public static function image( $id ) {
		$url = $id ? wp_get_attachment_image_url( $id, 'large' ) : false;

		return $url
			? array(
				'id'  => (int) $id,
				'url' => $url,
				'alt' => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			)
			: null;
	}

	/**
	 * Plain text of rendered text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function plain( $html ) {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
