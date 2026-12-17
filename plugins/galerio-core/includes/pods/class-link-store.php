<?php
/**
 * Pods' own copies of relationship and image lists.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Pods;

use Galerio\Core\Fields\Registry;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Brings Pods' copies of each list back in step with the lists Galerio keeps.
 *
 * Pods stores a relationship or image list three times: one post meta row per
 * item, which is all Galerio reads and writes, an ordered list under
 * "_pods_<field>", and rows in its wp_podsrel table. On native data the last
 * two fall behind, and Pods would bring back old links from them. So they're
 * rewritten before a site returns to Pods.
 *
 * It works from the database alone, because Pods must still be off: switched
 * on, it would answer post meta reads from the copies this is replacing.
 */
final class Link_Store {

	/**
	 * Rewrite whatever differs from the stored lists.
	 *
	 * @param bool $dry_run Count without writing.
	 * @return array|WP_Error Counts of lists checked and changed.
	 */
	public static function rebuild( $dry_run = false ) {
		global $wpdb;

		$counts    = array(
			'checked' => 0,
			'changed' => 0,
		);
		$has_table = self::has_table();

		foreach ( self::fields() as $field ) {
			$lists  = self::lists( $field );
			$orders = self::orders( $field );
			$rows   = $has_table ? self::table_rows( $field ) : array();

			foreach ( array_keys( $lists + $orders + $rows ) as $id ) {
				$list       = isset( $lists[ $id ] ) ? $lists[ $id ] : array();
				$order      = isset( $orders[ $id ] ) ? $orders[ $id ] : array();
				$order_same = $list ? $order === $list : ! isset( $orders[ $id ] );
				$rows_same  = ! $has_table || ( isset( $rows[ $id ] ) ? $rows[ $id ] : array() ) === self::expected_rows( $field, $list );

				++$counts['checked'];

				if ( $order_same && $rows_same ) {
					continue;
				}

				++$counts['changed'];

				if ( $dry_run ) {
					continue;
				}

				if ( ( ! $order_same && ! self::write_order( $field, $id, $list ) ) || ( ! $rows_same && ! self::write_rows( $field, $id, $list ) ) ) {
					return new WP_Error( 'galerio_link_store', sprintf( 'Could not rewrite %s of #%d: %s', $field['name'], $id, $wpdb->last_error ) );
				}
			}
		}

		return $counts;
	}

	/**
	 * Whether Pods' definitions of Galerio's fields are still in the database.
	 *
	 * @return bool
	 */
	public static function has_definitions() {
		return (bool) self::fields();
	}

	/**
	 * Whether the site has Pods' relationship table. Pods can run without it.
	 *
	 * @return bool
	 */
	private static function has_table() {
		global $wpdb;

		$table = $wpdb->prefix . 'podsrel';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- There's no API for this.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Galerio's fields that hold IDs, with the IDs of their Pods definitions.
	 *
	 * @return array[] Each with id, pod, name, post_type, sister and sister_pod.
	 */
	private static function fields() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads Pods' definitions while Pods is off.
		$definitions = $wpdb->get_results(
			"SELECT f.ID AS id, f.post_name AS name, p.ID AS pod, p.post_name AS pod_name FROM {$wpdb->posts} f
			INNER JOIN {$wpdb->posts} p ON p.ID = f.post_parent AND p.post_type = '_pods_pod' AND p.post_status = 'publish'
			WHERE f.post_type = '_pods_field' AND f.post_status = 'publish'
			ORDER BY f.ID",
			OBJECT_K
		);
		$ours        = array();
		$fields      = array();

		foreach ( galerio_fields()->all() as $field ) {
			if ( $field->holds_ids() && ! $field->value_callback && isset( Registry::OBJECTS[ $field->object ] ) ) {
				$ours[ Registry::OBJECTS[ $field->object ] ][ $field->source ] = true;
			}
		}

		foreach ( $definitions as $definition ) {
			$post_type = 'media' === $definition->pod_name ? 'attachment' : $definition->pod_name;

			if ( empty( $ours[ $post_type ][ $definition->name ] ) ) {
				continue;
			}

			$sister = (int) get_post_meta( (int) $definition->id, 'sister_id', true );
			$sister = isset( $definitions[ $sister ] ) ? $sister : 0;

			$fields[] = array(
				'id'         => (int) $definition->id,
				'pod'        => (int) $definition->pod,
				'name'       => $definition->name,
				'post_type'  => $post_type,
				'sister'     => $sister,
				'sister_pod' => $sister ? (int) $definitions[ $sister ]->pod : 0,
			);
		}

		return $fields;
	}

	/**
	 * Post meta rows of a field's own post type, in order.
	 *
	 * @param array  $field Field, from fields().
	 * @param string $key   Meta key.
	 * @return object[] Rows with post_id and meta_value.
	 */
	private static function meta( array $field, $key ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads what's stored, whatever filters get_post_meta().
		return $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s ORDER BY m.meta_id", $key, $field['post_type'] ) );
	}

	/**
	 * A list of IDs, cleaned as Pods cleans it.
	 *
	 * @param mixed $values Stored values.
	 * @return int[]
	 */
	private static function ids( $values ) {
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $values ) ) ) );
	}

	/**
	 * The lists Galerio keeps.
	 *
	 * @param array $field Field, from fields().
	 * @return array<int, int[]> IDs by item.
	 */
	private static function lists( array $field ) {
		$lists = array();

		foreach ( self::meta( $field, $field['name'] ) as $row ) {
			$lists[ (int) $row->post_id ][] = $row->meta_value;
		}

		return array_filter( array_map( array( __CLASS__, 'ids' ), $lists ) );
	}

	/**
	 * Pods' ordered lists.
	 *
	 * @param array $field Field, from fields().
	 * @return array<int, int[]> IDs by item.
	 */
	private static function orders( array $field ) {
		$orders = array();

		foreach ( self::meta( $field, '_pods_' . $field['name'] ) as $row ) {
			$orders[ (int) $row->post_id ] = self::ids( maybe_unserialize( $row->meta_value ) );
		}

		return $orders;
	}

	/**
	 * The rows Pods' table has for a field.
	 *
	 * @param array $field Field, from fields().
	 * @return array<int, array[]> Rows by item, each the related item, pod and field.
	 */
	private static function table_rows( array $field ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Pods' own table.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, related_item_id, related_pod_id, related_field_id FROM {$wpdb->prefix}podsrel WHERE pod_id = %d AND field_id = %d ORDER BY weight, id", $field['pod'], $field['id'] ) );
		$rows  = array();

		foreach ( $found as $row ) {
			$rows[ (int) $row->item_id ][] = array( (int) $row->related_item_id, (int) $row->related_pod_id, (int) $row->related_field_id );
		}

		return $rows;
	}

	/**
	 * The rows Pods' table should have for a list.
	 *
	 * @param array $field Field, from fields().
	 * @param int[] $ids   IDs.
	 * @return array[]
	 */
	private static function expected_rows( array $field, array $ids ) {
		return array_map(
			function ( $id ) use ( $field ) {
				return array( $id, $field['sister_pod'], $field['sister'] );
			},
			$ids
		);
	}

	/**
	 * Replace an item's ordered list. Pods keeps none for an empty list.
	 *
	 * @param array $field Field, from fields().
	 * @param int   $item  Item.
	 * @param int[] $ids   IDs.
	 * @return bool Whether it was written.
	 */
	private static function write_order( array $field, $item, array $ids ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- Written directly, so nothing syncs the change.
		$written = false !== $wpdb->delete(
			$wpdb->postmeta,
			array(
				'post_id'  => $item,
				'meta_key' => '_pods_' . $field['name'],
			)
		);

		if ( $written && $ids ) {
			$written = (bool) $wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $item,
					'meta_key'   => '_pods_' . $field['name'],
					'meta_value' => maybe_serialize( $ids ),
				)
			);
		}
		// phpcs:enable

		wp_cache_delete( $item, 'post_meta' );

		return $written;
	}

	/**
	 * Replace an item's rows in Pods' table.
	 *
	 * @param array $field Field, from fields().
	 * @param int   $item  Item.
	 * @param int[] $ids   IDs.
	 * @return bool Whether they were written.
	 */
	private static function write_rows( array $field, $item, array $ids ) {
		global $wpdb;

		$table = $wpdb->prefix . 'podsrel';
		$key   = array(
			'pod_id'   => $field['pod'],
			'field_id' => $field['id'],
			'item_id'  => $item,
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Pods' own table, while Pods is off.
		$written = false !== $wpdb->delete( $table, $key );

		foreach ( $ids as $weight => $related ) {
			$written = $written && $wpdb->insert(
				$table,
				$key + array(
					'related_pod_id'   => $field['sister_pod'],
					'related_field_id' => $field['sister'],
					'related_item_id'  => $related,
					'weight'           => $weight,
				)
			);
		}
		// phpcs:enable

		return $written;
	}
}
