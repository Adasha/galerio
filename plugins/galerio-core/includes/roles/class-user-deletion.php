<?php
/**
 * User deletion and Galerio's content.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Roles;

use Galerio\Core\Fields\Field;
use Galerio\Core\Fields\Registry;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Limits "Delete all content" to content that belongs only to the deleted user,
 * and reassigns the rest to the user performing the deletion.
 *
 * - Works and articles are deleted unless another user's profile is credited.
 * - Collections are deleted when every curator is one of the user's profiles,
 *   regardless of author.
 * - Profiles are deleted, except collectives with members owned by others.
 * - Uploads are deleted unless used by remaining content.
 *
 * "Attribute all content to another user" and multisite user deletion are
 * unchanged.
 */
final class User_Deletion {

	/**
	 * Credit field of each type.
	 */
	const CREDITS = array(
		'galerio_work'       => 'work.creator',
		'galerio_article'    => 'article.authors',
		'galerio_collection' => 'collection.curators',
	);

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'delete_user', array( __CLASS__, 'delete' ), 10, 2 );
		add_action( 'delete_user_form', array( __CLASS__, 'explain' ), 10, 2 );
	}

	/**
	 * Determine which content is deleted and kept.
	 *
	 * @param int $user_id User.
	 * @return array{delete: array<string, int[]>, keep: array<string, int[]>} Item IDs by post type.
	 */
	public static function plan( $user_id ) {
		$delete = array();
		$keep   = array();

		list( $own, $shared ) = self::profiles( $user_id );

		foreach ( self::CREDITS as $type => $key ) {
			$field = galerio_fields()->get( $key );
			$ids   = self::added( $user_id, $type );

			// Ownership cannot be determined without the field, so keep the item.
			if ( ! $field ) {
				$keep[ $type ] = $ids;
				continue;
			}

			$curated = 'galerio_collection' === $type;

			if ( $curated ) {
				$ids = array_values( array_unique( array_merge( $ids, self::listed( Curators::INVERSE, $own ) ) ) );
			}

			foreach ( $ids as $id ) {
				$credited = self::credited( $field, $id );
				$alone    = ! array_diff( $credited, $own ) && ( $credited || ! $curated );

				if ( $alone ) {
					$delete[ $type ][] = $id;
				} elseif ( (int) get_post_field( 'post_author', $id ) === (int) $user_id ) {
					$keep[ $type ][] = $id;
				}
			}
		}

		$delete['galerio_profile'] = $own;
		$keep['galerio_profile']   = $shared;

		$uploads = self::added( $user_id, 'attachment' );
		$going   = array_merge( array(), ...array_values( $delete ) );
		$going   = array_merge( $going, self::added( $user_id, 'post' ), self::added( $user_id, 'page' ) );
		$used    = $uploads ? array_intersect( $uploads, self::used_images( $uploads, $going ) ) : array();

		$delete['attachment'] = array_values( array_diff( $uploads, $used ) );
		$keep['attachment']   = array_values( $used );

		return array(
			'delete' => array_filter( $delete ),
			'keep'   => array_filter( $keep ),
		);
	}

	/**
	 * Delete or reassign the user's content before WordPress deletes the rest.
	 *
	 * @param int      $user_id  User being deleted.
	 * @param int|null $reassign User to reassign content to, or null to delete it.
	 */
	public static function delete( $user_id, $reassign ) {
		if ( null !== $reassign ) {
			return;
		}

		$plan = self::plan( $user_id );
		$heir = self::heir( $user_id );

		if ( $heir ) {
			self::hand_over( array_merge( array(), ...array_values( $plan['keep'] ) ), $heir );
		}

		foreach ( array_keys( self::CREDITS ) as $type ) {
			foreach ( isset( $plan['delete'][ $type ] ) ? $plan['delete'][ $type ] : array() as $id ) {
				wp_delete_post( $id, true );
			}
		}
	}

	/**
	 * Explain the effect of "Delete all content" on the Delete Users screen.
	 *
	 * @param WP_User $current_user User performing the deletion.
	 * @param int[]   $user_ids     Users being deleted.
	 */
	public static function explain( $current_user, $user_ids ) {
		foreach ( (array) $user_ids as $user_id ) {
			$user = get_userdata( (int) $user_id );

			if ( ! $user || (int) $user->ID === (int) $current_user->ID ) {
				continue;
			}

			$plan = self::plan( $user->ID );

			if ( ! $plan['delete'] && ! $plan['keep'] ) {
				continue;
			}

			echo '<div class="galerio-user-deletion">';
			/* translators: %s: a user's login name. */
			echo '<h2>' . esc_html( sprintf( __( 'If you delete all content of %s', 'galerio-core' ), $user->user_login ) ) . '</h2>';

			if ( $plan['delete'] ) {
				echo '<p><strong>' . esc_html__( 'Deleted permanently:', 'galerio-core' ) . '</strong></p>';
				self::print_items( $plan['delete'] );
			}

			if ( $plan['keep'] ) {
				echo '<p><strong>' . esc_html__( 'Kept, and given to you:', 'galerio-core' ) . '</strong> ' . esc_html__( 'Other people are credited or belong to these, nobody is credited as curator, or they are files still in use.', 'galerio-core' ) . '</p>';
				self::print_items( $plan['keep'] );
			}

			echo '</div>';
		}
	}

	/**
	 * List items by type: titles, or a count for files.
	 *
	 * @param array<string, int[]> $items Item IDs by post type.
	 */
	private static function print_items( array $items ) {
		echo '<ul class="ul-disc">';

		foreach ( $items as $type => $ids ) {
			$object = get_post_type_object( $type );
			$label  = $object ? $object->labels->name : $type;

			if ( 'attachment' === $type ) {
				$text = number_format_i18n( count( $ids ) );
			} else {
				$names = array_map(
					function ( $id ) {
						$title = html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );

						return '' !== trim( $title ) ? $title : "#$id";
					},
					$ids
				);
				$text  = implode( ', ', $names );
			}

			echo '<li>' . esc_html( $label . ': ' . $text ) . '</li>';
		}

		echo '</ul>';
	}

	/**
	 * A user's profiles, split into those owned solely by the user and
	 * collectives with members owned by others.
	 *
	 * @param int $user_id User.
	 * @return array{0: int[], 1: int[]}
	 */
	private static function profiles( $user_id ) {
		$all     = self::added( $user_id, 'galerio_profile' );
		$members = galerio_fields()->get( 'profile.members' );
		$own     = array();
		$shared  = array();

		foreach ( $all as $id ) {
			if ( $members && array_diff( self::credited( $members, $id ), $all ) ) {
				$shared[] = $id;
			} else {
				$own[] = $id;
			}
		}

		return array( $own, $shared );
	}

	/**
	 * Items of a type authored by a user, in any status.
	 *
	 * @param int    $user_id User.
	 * @param string $type    Post type.
	 * @return int[]
	 */
	private static function added( $user_id, $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Everything, whatever other plugins hide from queries, as WordPress does here.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_author = %d AND post_type = %s AND post_status <> 'auto-draft' ORDER BY ID", $user_id, $type ) ) );
	}

	/**
	 * Existing profiles in a relationship field.
	 *
	 * @param Field $field Field.
	 * @param int   $id    Item.
	 * @return int[]
	 */
	private static function credited( Field $field, $id ) {
		return array_values(
			array_filter(
				array_map( 'intval', (array) galerio_fields()->stored( $field, $id ) ),
				function ( $profile ) use ( $field ) {
					return $profile && get_post_type( $profile ) === Registry::OBJECTS[ $field->target ];
				}
			)
		);
	}

	/**
	 * All values of a field across several items.
	 *
	 * @param string $key Field key.
	 * @param int[]  $ids Items.
	 * @return int[]
	 */
	private static function listed( $key, array $ids ) {
		$field = galerio_fields()->get( $key );
		$found = array();

		foreach ( $field ? $ids : array() as $id ) {
			$found = array_merge( $found, self::credited( $field, $id ) );
		}

		return $found;
	}

	/**
	 * Uploads used by remaining content: as an item's image, within its content,
	 * or as the site logo or icon.
	 *
	 * @param int[] $uploads Attachments to check.
	 * @param int[] $going   Items being deleted.
	 * @return int[]
	 */
	private static function used_images( array $uploads, array $going ) {
		global $wpdb;

		$used = array( (int) get_option( 'site_logo' ), (int) get_option( 'site_icon' ), (int) get_theme_mod( 'custom_logo' ) );
		$keys = array( '_thumbnail_id' );

		foreach ( galerio_fields()->all() as $field ) {
			if ( 'image' === $field->type && ! $field->value_callback ) {
				$keys[] = $field->source;
			}
		}

		$going = array_fill_keys( $going, true );
		$keys  = array_values( array_unique( $keys ) );
		$marks = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- A one-off check of what's stored; $marks holds only placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ( $marks ) AND p.post_type <> 'revision'", $keys ) );

		foreach ( $rows as $row ) {
			if ( ! isset( $going[ (int) $row->post_id ] ) ) {
				$used[] = (int) $row->meta_value;
			}
		}

		// Batched to limit memory use.
		$last = 0;
		do {
			$texts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ( 'revision', 'attachment' ) AND post_content <> '' ORDER BY ID LIMIT 200", $last ) );
			$more  = 200 === count( $texts );

			foreach ( $texts as $text ) {
				$last = (int) $text->ID;

				if ( ! isset( $going[ $last ] ) ) {
					$used = array_merge( $used, self::ids_in( $text->post_content ) );
				}
			}
		} while ( $more );
		// phpcs:enable

		return array_values( array_intersect( $uploads, $used ) );
	}

	/**
	 * Possible attachment IDs in content: image classes, block attributes and
	 * gallery shortcodes. False positives only cause a file to be kept.
	 *
	 * @param string $content Post content.
	 * @return int[]
	 */
	private static function ids_in( $content ) {
		$ids = array();

		if ( preg_match_all( '/wp-image-(\d+)|"\w*id":"?(\d+)|"\w*ids":\[([\d,"\s]*)\]|\bids=["\']([\d,\s]+)/i', $content, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $match ) {
				$ids = array_merge( $ids, array_map( 'intval', preg_split( '/\D+/', end( $match ), -1, PREG_SPLIT_NO_EMPTY ) ) );
			}
		}

		return $ids;
	}

	/**
	 * User who receives the kept content: the user performing the deletion, or
	 * the first administrator (e.g. under WP-CLI).
	 *
	 * @param int $user_id User being deleted.
	 * @return int 0 for none.
	 */
	private static function heir( $user_id ) {
		$current = get_current_user_id();

		if ( $current && $current !== (int) $user_id ) {
			return $current;
		}

		$admins = get_users(
			array(
				'role'    => 'administrator',
				'exclude' => array( (int) $user_id ),
				'orderby' => 'ID',
				'number'  => 1,
				'fields'  => 'ID',
			)
		);

		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Reassign items to another user, equivalent to WordPress's content
	 * attribution.
	 *
	 * @param int[] $ids     Items.
	 * @param int   $user_id New author.
	 */
	private static function hand_over( array $ids, $user_id ) {
		global $wpdb;

		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the owner changes; the cache is cleared below.
			$wpdb->update( $wpdb->posts, array( 'post_author' => $user_id ), array( 'ID' => $id ) );
			clean_post_cache( $id );
		}
	}
}
