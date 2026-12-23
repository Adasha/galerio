<?php
/**
 * The parts of an item that a change can hold.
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
 * Reads, compares, merges and writes an item part by part: its title, content,
 * excerpt and featured image, the terms of each taxonomy (`terms:…`), each
 * setting the editor saves as post meta (`meta:…`) and each Galerio field
 * (`field:…`).
 *
 * An item's address, author, date, order and template aren't among them, so a
 * held change never touches those.
 */
final class Parts {

	/**
	 * Parts kept in the post itself, and their columns.
	 */
	const COLUMNS = array(
		'title'   => 'post_title',
		'content' => 'post_content',
		'excerpt' => 'post_excerpt',
	);

	/**
	 * Every part of an item except its fields.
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

		// One Galerio Core made from a field isn't anyone's work, and follows the field by itself.
		if ( class_exists( Excerpt::class ) ) {
			$parts['excerpt'] = Excerpt::written( $post );
		}

		// As stored: Galerio Core answers with the item's own image when there's none.
		$parts['thumbnail'] = (int) get_metadata_raw( 'post', $post->ID, '_thumbnail_id', true );

		foreach ( get_object_taxonomies( $post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );

			$parts[ "terms:$taxonomy" ] = is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
		}

		foreach ( self::meta_keys( $post_type ) as $key ) {
			// Only what's stored: a setting's default isn't a value of its own.
			$parts[ "meta:$key" ] = (array) get_metadata_raw( 'post', $post->ID, $key, false );
		}

		return $parts;
	}

	/**
	 * Settings the editor saves as post meta, from Galerio or any other plugin.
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
		 * Filters which post meta a held change covers.
		 *
		 * @param string[] $keys      Meta keys, by default all the editor can save.
		 * @param string   $post_type Type of the item.
		 */
		return array_values( array_unique( apply_filters( 'galerio_review_meta_keys', $keys, $post_type ) ) );
	}

	/**
	 * The field a part stands for.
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
	 * One part of an item as it is now.
	 *
	 * @param string               $part Part.
	 * @param WP_Post              $post Item.
	 * @param array<string, mixed> $read The item's parts, from read().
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
	 * Whether two values of a part are the same.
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
	 * Whether someone left a part as it was.
	 *
	 * WordPress takes out of a text what a person isn't allowed to write, such
	 * as an embed an administrator put there, whenever they save any part of
	 * the item. A text that differs only by that is one they didn't touch, and
	 * must not cost the published item its embed.
	 *
	 * @param string $part     Part.
	 * @param mixed  $base     Value before.
	 * @param mixed  $proposed Value now.
	 * @return bool
	 */
	public static function untouched( $part, $base, $proposed ) {
		if ( self::same( $part, $base, $proposed ) ) {
			return true;
		}

		return isset( self::COLUMNS[ $part ] ) && wp_kses( $base, 'title' === $part ? 'data' : 'post' ) === $proposed;
	}

	/**
	 * Whether a part is a list that two people can add to without clashing.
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
	 * Whether a part is a taxonomy's terms.
	 *
	 * @param string $part Part.
	 * @return bool
	 */
	private static function is_terms( $part ) {
		return 0 === strpos( $part, 'terms:' );
	}

	/**
	 * Bring a changed list together with what others did to it meanwhile: the
	 * proposed list in its order, without what they removed and followed by
	 * what they added.
	 *
	 * @param array $base     List the change started from.
	 * @param array $proposed List as changed.
	 * @param array $live     List as it is now.
	 * @return array
	 */
	public static function merge( array $base, array $proposed, array $live ) {
		$removed = self::without( $base, $live );
		$added   = self::without( self::without( $live, $base ), $proposed );

		return array_merge( self::without( $proposed, $removed ), $added );
	}

	/**
	 * A list without the entries another has. Entries can be links, which are
	 * arrays.
	 *
	 * @param array $entries Entries.
	 * @param array $drop    Entries to leave out.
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
	 * Write a part that isn't one of the post's own columns.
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
				// Replacing a value lets filters weigh it against the old one, as for a page's own CSS.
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

				// A field that a plugin no longer provides has nowhere to go.
				return ! $field || galerio_fields()->save( $field, $post->ID, self::existing( $field, $value ) );
		}

		return false;
	}

	/**
	 * A field's value without items deleted since it was chosen.
	 *
	 * @param Field $field Field.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function existing( Field $field, $value ) {
		return $field->holds_ids() ? array_filter( (array) $value, 'get_post' ) : $value;
	}
}
