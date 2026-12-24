<?php
/**
 * Item parts covered by a change.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Fields\Excerpt;
use Galerio\Core\Fields\Field;
use Galerio\Core\Fields\Registry;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, compares, merges and writes an item by part: title, content, excerpt,
 * featured image, taxonomy terms (`terms:…`), editable post meta (`meta:…`) and
 * Galerio fields (`field:…`).
 *
 * Slug, author, date, order and template are not covered, so changes never
 * modify them.
 */
final class Parts {

	/**
	 * Parts stored in post columns.
	 */
	const COLUMNS = array(
		'title'   => 'post_title',
		'content' => 'post_content',
		'excerpt' => 'post_excerpt',
	);

	/**
	 * All parts of an item except its fields.
	 *
	 * @param WP_Post $post      Item, or a change to one.
	 * @param string  $post_type Type of the item.
	 * @return array<string, mixed> Values by part.
	 */
	public static function read( WP_Post $post, $post_type ) {
		$parts = array();

		foreach ( self::COLUMNS as $part => $column ) {
			$parts[ $part ] = $post->$column;
		}

		// Generated excerpts are ignored, as they follow their source field.
		if ( class_exists( Excerpt::class ) ) {
			$parts['excerpt'] = Excerpt::written( $post );
		}

		// Read the stored value, bypassing Galerio Core's fallback to the item's own image.
		$parts['thumbnail'] = (int) get_metadata_raw( 'post', $post->ID, '_thumbnail_id', true );

		foreach ( get_object_taxonomies( $post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );

			$parts[ "terms:$taxonomy" ] = is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
		}

		foreach ( self::meta_keys( $post_type ) as $key ) {
			// Stored values only, excluding registered defaults.
			$parts[ "meta:$key" ] = (array) get_metadata_raw( 'post', $post->ID, $key, false );
		}

		return $parts;
	}

	/**
	 * Post meta editable in the editor, from any plugin.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	public static function meta_keys( $post_type ) {
		$registered = get_registered_meta_keys( 'post', '' ) + get_registered_meta_keys( 'post', $post_type );
		$keys       = array();

		foreach ( $registered as $key => $args ) {
			if ( ! empty( $args['show_in_rest'] ) ) {
				$keys[] = $key;
			}
		}

		/**
		 * Filters the post meta covered by held changes.
		 *
		 * @param string[] $keys      Meta keys. Defaults to all that the editor can save.
		 * @param string   $post_type Type of the item.
		 */
		return array_values( array_unique( apply_filters( 'galerio_review_meta_keys', $keys, $post_type ) ) );
	}

	/**
	 * Field represented by a part.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @return Field|null
	 */
	public static function field( $part, $post_type ) {
		return 0 === strpos( $part, 'field:' )
			? galerio_fields()->get( array_search( $post_type, Registry::OBJECTS, true ) . '.' . substr( $part, 6 ) )
			: null;
	}

	/**
	 * Current value of a part.
	 *
	 * @param string               $part Part.
	 * @param WP_Post              $post Item.
	 * @param array<string, mixed> $read Parts from read().
	 * @return mixed
	 */
	public static function current( $part, WP_Post $post, array $read ) {
		$field = self::field( $part, $post->post_type );

		if ( $field ) {
			return galerio_fields()->stored( $field, $post->ID );
		}

		return isset( $read[ $part ] ) ? $read[ $part ] : null;
	}

	/**
	 * Whether two values of a part are equal.
	 *
	 * @param string $part Part.
	 * @param mixed  $a    Value.
	 * @param mixed  $b    Value.
	 * @return bool
	 */
	public static function same( $part, $a, $b ) {
		if ( self::is_terms( $part ) ) {
			sort( $a );
			sort( $b );
		}

		return wp_json_encode( $a ) === wp_json_encode( $b );
	}

	/**
	 * Whether a part was left unchanged.
	 *
	 * On save, WordPress strips markup the user is not allowed to write, such as
	 * an embed added by an administrator. Text that differs only by that
	 * filtering counts as unchanged, so that approval does not remove the
	 * markup.
	 *
	 * @param string $part     Part.
	 * @param mixed  $base     Original value.
	 * @param mixed  $proposed New value.
	 * @return bool
	 */
	public static function untouched( $part, $base, $proposed ) {
		if ( self::same( $part, $base, $proposed ) ) {
			return true;
		}

		return isset( self::COLUMNS[ $part ] ) && wp_kses( $base, 'title' === $part ? 'data' : 'post' ) === $proposed;
	}

	/**
	 * Whether a part is a list that supports merging.
	 *
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 * @return bool
	 */
	public static function is_list( $part, $post_type ) {
		$field = self::field( $part, $post_type );

		return self::is_terms( $part ) || ( $field && $field->multiple );
	}

	/**
	 * Whether a part holds a taxonomy's terms.
	 *
	 * @param string $part Part.
	 * @return bool
	 */
	private static function is_terms( $part ) {
		return 0 === strpos( $part, 'terms:' );
	}

	/**
	 * Three-way merge of a list: the proposed order, without entries removed
	 * from the live list, followed by entries added to it.
	 *
	 * @param array $base     Original list.
	 * @param array $proposed Proposed list.
	 * @param array $live     Current list.
	 * @return array
	 */
	public static function merge( array $base, array $proposed, array $live ) {
		$removed = self::without( $base, $live );
		$added   = self::without( self::without( $live, $base ), $proposed );

		return array_merge( self::without( $proposed, $removed ), $added );
	}

	/**
	 * Array difference that supports array entries, such as links.
	 *
	 * @param array $entries Entries.
	 * @param array $drop    Entries to remove.
	 * @return array
	 */
	private static function without( array $entries, array $drop ) {
		$drop = array_map( 'wp_json_encode', $drop );

		return array_values(
			array_filter(
				$entries,
				function ( $entry ) use ( $drop ) {
					return ! in_array( wp_json_encode( $entry ), $drop, true );
				}
			)
		);
	}

	/**
	 * Write a part that is not a post column.
	 *
	 * @param string  $part  Part.
	 * @param WP_Post $post  Item, or a change to one.
	 * @param mixed   $value Value.
	 * @return bool Whether it was written.
	 */
	public static function write( $part, WP_Post $post, $value ) {
		if ( 'thumbnail' === $part ) {
			if ( ! $value ) {
				delete_post_meta( $post->ID, '_thumbnail_id' );
			} elseif ( get_post( $value ) ) {
				update_post_meta( $post->ID, '_thumbnail_id', $value );
			}

			return true;
		}

		list( $kind, $name ) = explode( ':', $part, 2 );

		switch ( $kind ) {
			case 'terms':
				return ! is_wp_error( wp_set_object_terms( $post->ID, $value, $name ) );

			case 'meta':
				// Updating in place lets filters compare against the old value, as for page CSS.
				if ( 1 === count( $value ) && 1 === count( get_post_meta( $post->ID, $name, false ) ) ) {
					update_post_meta( $post->ID, $name, wp_slash( $value[0] ) );
					return true;
				}

				delete_post_meta( $post->ID, $name );
				foreach ( $value as $row ) {
					add_post_meta( $post->ID, $name, wp_slash( $row ) );
				}

				return true;

			case 'field':
				$field = self::field( $part, $post->post_type );

				// The field may no longer be registered.
				return ! $field || galerio_fields()->save( $field, $post->ID, self::existing( $field, $value ) );
		}

		return false;
	}

	/**
	 * Remove deleted items from a field's value.
	 *
	 * @param Field $field Field.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function existing( Field $field, $value ) {
		return $field->holds_ids() ? array_filter( (array) $value, 'get_post' ) : $value;
	}
}
