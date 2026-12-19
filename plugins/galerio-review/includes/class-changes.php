<?php
/**
 * Changes held for review.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Holds one change per published item, as a post of a hidden type under it.
 *
 * The change is a copy of the item, with a record of how the item was when the
 * copy was made, so approving it writes only what was changed. Galerio's fields
 * aren't copied: the ones that were changed are kept as plain data in a single
 * entry, so a held change is never part of a relationship and no other item
 * lists it.
 *
 * A change is a draft while it's being worked on and pending once submitted.
 */
final class Changes {

	/**
	 * Post type of a change.
	 */
	const TYPE = 'galerio_change';

	/**
	 * Permission to use the editor on changes. No role has it; see Access.
	 */
	const EDIT_CAP = 'edit_galerio_changes';

	/**
	 * Meta holding the item's parts as they were when the change was started.
	 */
	const BASE = '_galerio_change_base';

	/**
	 * Meta holding the changed fields: the value each had, and has.
	 */
	const FIELDS = '_galerio_change_fields';

	/**
	 * Meta holding a reviewer's note on a change they sent back.
	 */
	const NOTE = '_galerio_review_note';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		// After Galerio's types and taxonomies.
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
		add_action( 'before_delete_post', array( __CLASS__, 'tidy' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_author' ), 10, 2 );
	}

	/**
	 * Register the hidden type. It has the editor's screen and REST routes, but
	 * no menu or list. Access decides who can edit a change, so the type's own
	 * permissions are ones no role has, and nobody can make or publish one
	 * over REST. The taxonomies aren't told of it, as archives
	 * treat one that serves a single type differently; see Rest.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'label'            => __( 'Held changes', 'galerio-review' ),
				'public'           => false,
				'show_ui'          => true,
				'show_in_menu'     => false,
				'show_in_rest'     => true,
				'capability_type'  => self::TYPE,
				'capabilities'     => array(
					'edit_posts'    => self::EDIT_CAP,
					'create_posts'  => 'do_not_allow',
					'publish_posts' => 'do_not_allow',
				),
				'map_meta_cap'     => true,
				'supports'         => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
				'can_export'       => false,
				'delete_with_user' => false,
				'rewrite'          => false,
				'query_var'        => false,
			)
		);
	}

	/**
	 * Keep a change the person's who started it. Saving the editor's meta boxes
	 * gives a post to whoever saves it, unless its type supports authors.
	 *
	 * @param array $data    Post data, slashed.
	 * @param array $postarr Arguments of the save.
	 * @return array
	 */
	public static function keep_author( $data, $postarr ) {
		$change = self::TYPE === $data['post_type'] && ! empty( $postarr['ID'] ) ? get_post( $postarr['ID'] ) : null;

		if ( $change ) {
			$data['post_author'] = $change->post_author;
		}

		return $data;
	}

	/**
	 * The change held for an item.
	 *
	 * @param int $post_id Item.
	 * @return WP_Post|null
	 */
	public static function find( $post_id ) {
		$changes = self::all( $post_id, array( 'draft', 'pending' ) );

		return $changes ? $changes[0] : null;
	}

	/**
	 * Changes under an item, oldest first.
	 *
	 * @param int      $post_id  Item.
	 * @param string[] $statuses Statuses.
	 * @return WP_Post[]
	 */
	private static function all( $post_id, array $statuses ) {
		return get_posts(
			array(
				'post_type'   => self::TYPE,
				'post_status' => $statuses,
				'post_parent' => $post_id,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'numberposts' => -1,
			)
		);
	}

	/**
	 * The item's change to work on, started if there isn't one. It's shared by
	 * everyone who can change the item.
	 *
	 * @param int $post_id Item.
	 * @return int|WP_Error Change ID.
	 */
	public static function start( $post_id ) {
		$item = get_post( $post_id );

		if ( ! $item || ! in_array( $item->post_type, Aliases::TYPES, true ) || ! in_array( $item->post_status, Access::LIVE, true ) ) {
			return new WP_Error( 'galerio_review_not_published', __( 'Only published items have changes held for review.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		if ( ! Access::can_change( get_current_user_id(), $item->ID ) ) {
			return self::forbidden();
		}

		$change = self::find( $item->ID );
		$parts  = Parts::read( $item, $item->post_type );

		if ( $change && self::is_stale( $change, $parts ) ) {
			wp_delete_post( $change->ID, true );
			$change = null;
		}

		if ( $change ) {
			return $change->ID;
		}

		$id = self::insert_copy( $item, $parts );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		// If two people started at the same moment, both get the first one.
		$first = self::find( $item->ID );

		if ( $first && $first->ID !== $id ) {
			wp_delete_post( $id, true );
			return $first->ID;
		}

		return $id;
	}

	/**
	 * Whether a change is an old copy that nobody has altered, left from someone
	 * opening the editor and leaving. Starting again shows them the item as it
	 * is now.
	 *
	 * @param WP_Post              $change Change.
	 * @param array<string, mixed> $parts  The item's parts as they are now.
	 * @return bool
	 */
	private static function is_stale( WP_Post $change, array $parts ) {
		if ( 'draft' !== $change->post_status || get_post_meta( $change->ID, self::BASE, true ) === wp_json_encode( $parts ) ) {
			return false;
		}

		// Someone else may have it open, with edits not yet saved.
		$locked = function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $change->ID );

		return ! $locked && ! self::differences( $change->ID );
	}

	/**
	 * Copy an item into a new change, exactly: the copy is what was published,
	 * so it isn't filtered by what this person may write.
	 *
	 * @param WP_Post              $item  Item.
	 * @param array<string, mixed> $parts Its parts.
	 * @return int|WP_Error
	 */
	private static function insert_copy( WP_Post $item, array $parts ) {
		$filtering = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );

		if ( $filtering ) {
			kses_remove_filters();
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::TYPE,
					'post_status'  => 'draft',
					'post_parent'  => $item->ID,
					'post_author'  => get_current_user_id(),
					'post_title'   => $item->post_title,
					'post_content' => $item->post_content,
					'post_excerpt' => $item->post_excerpt,
					'meta_input'   => array( self::BASE => wp_json_encode( $parts ) ),
				)
			),
			true
		);

		if ( $filtering ) {
			kses_init_filters();
		}

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$change = get_post( $id );

		foreach ( array_diff_key( $parts, Parts::COLUMNS ) as $part => $value ) {
			if ( 0 === strpos( $part, 'meta:' ) ) {
				self::copy_meta( $id, substr( $part, 5 ), $value );
			} else {
				Parts::write( $part, $change, $value );
			}
		}

		return $id;
	}

	/**
	 * Copy post meta straight into the table. Saving it the usual way drops what
	 * this person may not write, such as a page's own CSS, and approving the
	 * change would then drop it from the published item.
	 *
	 * @param int    $change_id Change.
	 * @param string $key       Meta key.
	 * @param array  $rows      Values.
	 */
	private static function copy_meta( $change_id, $key, array $rows ) {
		global $wpdb;

		foreach ( $rows as $row ) {
			// phpcs:disable WordPress.DB.SlowDBQuery -- An insert, not a query.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- An exact copy, which filters must not touch.
			$wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $change_id,
					'meta_key'   => $key,
					'meta_value' => maybe_serialize( $row ),
				)
			);
			// phpcs:enable WordPress.DB.SlowDBQuery
		}

		wp_cache_delete( $change_id, 'post_meta' );
	}

	/**
	 * Save fields into a change. One set back to what the item had is no longer
	 * a change.
	 *
	 * @param int                  $change_id Change.
	 * @param array<string, mixed> $values    Values by field name.
	 * @return true|WP_Error Nothing is saved when there's an error.
	 */
	public static function save_fields( $change_id, array $values ) {
		$item = self::item( $change_id );

		if ( ! $item || ! current_user_can( 'edit_post', $change_id ) ) {
			return self::forbidden();
		}

		$held = self::held_fields( $change_id );

		foreach ( $values as $name => $value ) {
			$field = Parts::field( "field:$name", $item->post_type );

			if ( ! $field || $field->value_callback || ! $field->can_edit() ) {
				return new WP_Error(
					'galerio_forbidden_field',
					/* translators: %s: field name. */
					sprintf( __( 'You can’t edit the field %s.', 'galerio-review' ), $name ),
					array( 'status' => rest_authorization_required_code() )
				);
			}

			$base  = isset( $held[ $name ] ) ? $held[ $name ]['base'] : galerio_fields()->stored( $field, $item->ID );
			$value = galerio_fields()->sanitize( $field, $value );

			if ( Parts::same( "field:$name", $base, $value ) ) {
				unset( $held[ $name ] );
			} else {
				$held[ $name ] = array(
					'base'  => $base,
					'value' => $value,
				);
			}
		}

		update_post_meta( $change_id, self::FIELDS, wp_slash( wp_json_encode( $held ) ) );

		return true;
	}

	/**
	 * The changed fields of a change.
	 *
	 * @param int $change_id Change.
	 * @return array<string, array{base: mixed, value: mixed}> By field name.
	 */
	public static function held_fields( $change_id ) {
		$fields = json_decode( (string) get_post_meta( $change_id, self::FIELDS, true ), true );
		$item   = self::item( $change_id );
		$held   = array();

		foreach ( is_array( $fields ) ? $fields : array() as $name => $values ) {
			$field = $item ? Parts::field( "field:$name", $item->post_type ) : null;

			if ( $field ) {
				$held[ $name ] = array_map( array( $field, 'normalise' ), $values );
			}
		}

		return $held;
	}

	/**
	 * The item a change is for.
	 *
	 * @param int $change_id Change.
	 * @return WP_Post|null
	 */
	public static function item( $change_id ) {
		$change = get_post( $change_id );

		return $change && self::TYPE === $change->post_type && $change->post_parent ? get_post( $change->post_parent ) : null;
	}

	/**
	 * What a change changes.
	 *
	 * @param int $change_id Change.
	 * @return array<string, array> By part: base (as it was), proposed, live (as
	 *                              it is now), result (what approving writes) and
	 *                              conflict, true when someone has since changed
	 *                              the same thing differently.
	 */
	public static function differences( $change_id ) {
		$item = self::item( $change_id );

		if ( ! $item ) {
			return array();
		}

		$base     = (array) json_decode( (string) get_post_meta( $change_id, self::BASE, true ), true );
		$proposed = array_intersect_key( Parts::read( get_post( $change_id ), $item->post_type ), $base );
		$read     = Parts::read( $item, $item->post_type );

		foreach ( self::held_fields( $change_id ) as $name => $values ) {
			$base[ "field:$name" ]     = $values['base'];
			$proposed[ "field:$name" ] = $values['value'];
		}

		$differences = array();

		foreach ( $proposed as $part => $value ) {
			if ( Parts::untouched( $part, $base[ $part ], $value ) ) {
				continue;
			}

			$live  = Parts::current( $part, $item, $read );
			$moved = ! Parts::same( $part, $live, $base[ $part ] ) && ! Parts::same( $part, $live, $value );
			$list  = Parts::is_list( $part, $item->post_type );

			$differences[ $part ] = array(
				'base'     => $base[ $part ],
				'proposed' => $value,
				'live'     => $live,
				'result'   => $moved && $list ? Parts::merge( $base[ $part ], $value, $live ) : $value,
				'conflict' => $moved && ! $list,
			);
		}

		return $differences;
	}

	/**
	 * A fingerprint of what a change proposes, so a reviewer approves what they
	 * were shown and not something saved since.
	 *
	 * @param int $change_id Change.
	 * @return string
	 */
	public static function version( $change_id ) {
		return md5( wp_json_encode( wp_list_pluck( self::differences( $change_id ), 'proposed' ) ) );
	}

	/**
	 * Send a change to be reviewed.
	 *
	 * @param int $change_id Change.
	 * @return true|WP_Error
	 */
	public static function submit( $change_id ) {
		if ( ! self::item( $change_id ) || ! current_user_can( 'edit_post', $change_id ) ) {
			return self::forbidden();
		}

		if ( ! self::differences( $change_id ) ) {
			return new WP_Error( 'galerio_review_nothing_changed', __( 'Nothing has been changed yet.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		$result = self::set_status( $change_id, 'pending' );

		if ( true === $result ) {
			delete_post_meta( $change_id, self::NOTE );
		}

		return $result;
	}

	/**
	 * Send a submitted change back to be worked on.
	 *
	 * @param int    $change_id Change.
	 * @param string $note      What needs doing.
	 * @return true|WP_Error
	 */
	public static function send_back( $change_id, $note = '' ) {
		$error = self::review_error( $change_id );

		if ( $error ) {
			return $error;
		}

		$result = self::set_status( $change_id, 'draft' );

		if ( true === $result ) {
			self::save_note( $change_id, $note );
			Emails::sent_back( $change_id, $note );
		}

		return $result;
	}

	/**
	 * Keep a reviewer's note with a change or a new item they sent back.
	 *
	 * @param int    $post_id Change or new item.
	 * @param string $note    Note.
	 */
	public static function save_note( $post_id, $note ) {
		update_post_meta(
			$post_id,
			self::NOTE,
			wp_slash(
				array(
					'note' => sanitize_textarea_field( $note ),
					'user' => get_current_user_id(),
					'time' => time(),
				)
			)
		);
	}

	/**
	 * Drop a change. It goes to the bin, so WordPress deletes it in time.
	 *
	 * @param int $change_id Change.
	 * @return true|WP_Error
	 */
	public static function discard( $change_id ) {
		if ( ! self::item( $change_id ) || ! current_user_can( 'edit_post', $change_id ) ) {
			return self::forbidden();
		}

		return wp_trash_post( $change_id ) ? true : self::not_saved();
	}

	/**
	 * Put a submitted change on the site.
	 *
	 * @param int   $change_id Change.
	 * @param array $options   {
	 *     Optional.
	 *
	 *     @type string $version    The version() the reviewer was shown. Approval
	 *                              fails if the change is no longer that.
	 *     @type bool   $overwrite  Replace what others have changed meanwhile.
	 *     @type bool   $clear_flag Also clear the item's flag.
	 *     @type array  $send_back  Parts to leave out, which stay in the change
	 *                              and go back to its author.
	 *     @type string $note       What needs doing to those parts.
	 * }
	 * @return true|WP_Error The change stays held when there's an error.
	 */
	public static function approve( $change_id, array $options = array() ) {
		$error = self::review_error( $change_id );

		if ( $error ) {
			return $error;
		}

		$item = self::item( $change_id );

		if ( 'trash' === $item->post_status ) {
			return new WP_Error( 'galerio_review_in_bin', __( 'The published item is in the bin. Restore it first.', 'galerio-review' ), array( 'status' => 409 ) );
		}

		if ( isset( $options['version'] ) && self::version( $change_id ) !== $options['version'] ) {
			return new WP_Error( 'galerio_review_changed_since', __( 'This change has been edited since you opened it. Look at it again before approving it.', 'galerio-review' ), array( 'status' => 409 ) );
		}

		$differences = self::differences( $change_id );
		$sent_back   = array_intersect_key( $differences, array_flip( $options['send_back'] ?? array() ) );
		$differences = array_diff_key( $differences, $sent_back );

		if ( $sent_back && ! $differences ) {
			return new WP_Error( 'galerio_review_nothing_left', __( 'You’ve ticked everything, so there’s nothing left to approve. To return it all, use “Send it all back”.', 'galerio-review' ), array( 'status' => 400 ) );
		}

		$conflicts = array_keys( array_filter( wp_list_pluck( $differences, 'conflict' ) ) );

		if ( $conflicts && empty( $options['overwrite'] ) ) {
			return new WP_Error(
				'galerio_review_conflict',
				__( 'Someone has changed the same parts of the published item since this change was started.', 'galerio-review' ),
				array(
					'status' => 409,
					'parts'  => $conflicts,
				)
			);
		}

		$result = self::write( $item, wp_list_pluck( $differences, 'result' ) );

		if ( true !== $result ) {
			return $result;
		}

		$change = get_post( $change_id );
		$note   = $options['note'] ?? '';

		if ( $sent_back ) {
			$result = self::keep_only( $change, array_keys( $differences ) );

			if ( true !== $result ) {
				return $result;
			}

			self::save_note( $change_id, $note );
		} else {
			wp_delete_post( $change_id, true );
		}

		if ( ! empty( $options['clear_flag'] ) ) {
			Flags::clear( $item->ID );
		}

		if ( $sent_back ) {
			Emails::partly_approved( get_post( $item->ID ), $change, array_keys( $differences ), array_keys( $sent_back ), $note );
		} else {
			Emails::approved( get_post( $item->ID ), $change );
		}

		return true;
	}

	/**
	 * Make a change one to work on again, without the parts just approved:
	 * those become as they now are on the site, and no longer count as changed.
	 *
	 * @param WP_Post  $change   Change.
	 * @param string[] $approved Parts.
	 * @return true|WP_Error
	 */
	private static function keep_only( WP_Post $change, array $approved ) {
		$item    = self::item( $change->ID );
		$live    = array_intersect_key( Parts::read( $item, $item->post_type ), array_flip( $approved ) );
		$columns = array(
			'ID'          => $change->ID,
			'post_status' => 'draft',
		);

		foreach ( array_intersect_key( $live, Parts::COLUMNS ) as $part => $value ) {
			$columns[ Parts::COLUMNS[ $part ] ] = $value;
		}

		$result = wp_update_post( wp_slash( $columns ), true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		foreach ( array_diff_key( $live, Parts::COLUMNS ) as $part => $value ) {
			if ( 0 === strpos( $part, 'meta:' ) ) {
				delete_post_meta( $change->ID, substr( $part, 5 ) );
				self::copy_meta( $change->ID, substr( $part, 5 ), $value );
			} else {
				Parts::write( $part, $change, $value );
			}
		}

		$fields = self::held_fields( $change->ID );

		foreach ( $approved as $part ) {
			if ( 0 === strpos( $part, 'field:' ) ) {
				unset( $fields[ substr( $part, 6 ) ] );
			}
		}

		$base = (array) json_decode( (string) get_post_meta( $change->ID, self::BASE, true ), true );
		$now  = Parts::read( get_post( $change->ID ), $item->post_type );

		update_post_meta( $change->ID, self::FIELDS, wp_slash( wp_json_encode( $fields ) ) );
		update_post_meta( $change->ID, self::BASE, wp_slash( wp_json_encode( array_intersect_key( $now, $live ) + $base ) ) );

		return true;
	}

	/**
	 * Write parts to an item in the order the editor saves them, so plugins
	 * that act on a save, and WordPress's revision, see the finished item.
	 *
	 * @param WP_Post              $item  Item.
	 * @param array<string, mixed> $parts Values by part.
	 * @return true|WP_Error
	 */
	public static function write( WP_Post $item, array $parts ) {
		$columns = array( 'ID' => $item->ID );

		foreach ( array_intersect_key( $parts, Parts::COLUMNS ) as $part => $value ) {
			$columns[ Parts::COLUMNS[ $part ] ] = $value;
		}

		$before = clone $item;
		$id     = wp_update_post( wp_slash( $columns ), true, false );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$written = true;

		foreach ( array_diff_key( $parts, Parts::COLUMNS ) as $part => $value ) {
			$written = Parts::write( $part, $item, $value ) && $written;
		}

		wp_after_insert_post( $item->ID, true, $before );

		return $written ? true : self::not_saved();
	}

	/**
	 * Delete an item's changes along with it, and a change's terms with it,
	 * which WordPress leaves behind as it doesn't know the type has any.
	 *
	 * @param int $post_id Post being deleted.
	 */
	public static function tidy( $post_id ) {
		if ( self::TYPE === get_post_type( $post_id ) ) {
			wp_delete_object_term_relationships( $post_id, get_object_taxonomies( array_values( Aliases::TYPES ) ) );
			return;
		}

		if ( ! in_array( get_post_type( $post_id ), Aliases::TYPES, true ) ) {
			return;
		}

		foreach ( self::all( $post_id, array( 'draft', 'pending', 'trash' ) ) as $change ) {
			wp_delete_post( $change->ID, true );
		}
	}

	/**
	 * Why the current user can't review a change now, if they can't.
	 *
	 * @param int $change_id Change.
	 * @return WP_Error|null
	 */
	private static function review_error( $change_id ) {
		$item = self::item( $change_id );

		if ( ! $item || ! Access::can_review( get_current_user_id(), $item->post_type ) ) {
			return self::forbidden();
		}

		return 'pending' === get_post_status( $change_id )
			? null
			: new WP_Error( 'galerio_review_not_submitted', __( 'This change isn’t waiting for review.', 'galerio-review' ), array( 'status' => 409 ) );
	}

	/**
	 * Move a change between being worked on and waiting for review.
	 *
	 * @param int    $change_id Change.
	 * @param string $status    Status.
	 * @return true|WP_Error
	 */
	private static function set_status( $change_id, $status ) {
		$result = wp_update_post(
			array(
				'ID'          => $change_id,
				'post_status' => $status,
			),
			true
		);

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The error for someone who may not do this.
	 *
	 * @return WP_Error
	 */
	private static function forbidden() {
		return new WP_Error( 'galerio_review_forbidden', __( 'Sorry, you are not allowed to do that.', 'galerio-review' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * The error for a save that failed part of the way. Trying again is safe.
	 *
	 * @return WP_Error
	 */
	private static function not_saved() {
		return new WP_Error( 'galerio_review_not_saved', __( 'Something couldn’t be saved. Please try again.', 'galerio-review' ), array( 'status' => 500 ) );
	}
}
