<?php
/**
 * Ways into the editor for people whose changes are held.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use WP_Admin_Bar;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Puts back the Edit links that WordPress leaves out for items someone can't
 * edit themselves, and says in the admin's lists which items have a change.
 */
final class Lists {

	/**
	 * Query argument set after a change is discarded.
	 */
	const DISCARDED = 'galerio_change_discarded';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'states' ), 10, 2 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'removable_query_args', array( __CLASS__, 'removable' ) );
	}

	/**
	 * Whether the current user edits an item through a change.
	 *
	 * @param WP_Post $post Item.
	 * @return bool
	 */
	private static function through_change( WP_Post $post ) {
		return Access::is_held( get_current_user_id(), $post ) && Access::can_change( get_current_user_id(), $post->ID );
	}

	/**
	 * Add Edit to an item's row.
	 *
	 * @param array<string, string> $actions Links.
	 * @param WP_Post               $post    Item.
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! self::through_change( $post ) ) {
			return self::put_after_edit( $actions, self::review_actions( $post ) );
		}

		$edit = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( Editor::url( $post->ID ) ),
			/* translators: %s: an item's title. */
			esc_attr( sprintf( __( 'Edit “%s”', 'galerio-review' ), get_the_title( $post ) ) ),
			esc_html__( 'Edit', 'galerio-review' )
		);

		return array( 'edit' => $edit ) + $actions;
	}

	/**
	 * Add links to an item's row: Review first, as it's what's wanted, and the
	 * rest before View.
	 *
	 * @param array<string, string> $actions Links.
	 * @param array<string, string> $added   Links to add.
	 * @return array<string, string>
	 */
	private static function put_after_edit( array $actions, array $added ) {
		$first = array_intersect_key( $added, array( 'galerio_review' => 0 ) );
		$view  = array_intersect_key( $actions, array( 'view' => 0 ) );

		return $first + array_diff_key( $actions, $view ) + $added + $view;
	}

	/**
	 * Links to review an item that's waiting, or has a change that is, and to
	 * flag a published one.
	 *
	 * @param WP_Post $post Item.
	 * @return array<string, string>
	 */
	private static function review_actions( WP_Post $post ) {
		if ( ! Access::can_review( get_current_user_id(), $post->post_type ) ) {
			return array();
		}

		$actions = array();

		if ( in_array( $post->post_status, Flags::STATUSES, true ) ) {
			$actions['galerio_flag'] = sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( Screen::flag_url( $post->ID ) ),
				/* translators: %s: an item's title. */
				esc_attr( sprintf( Flags::get( $post->ID ) ? __( 'See the flag on “%s”', 'galerio-review' ) : __( 'Flag “%s” for review', 'galerio-review' ), get_the_title( $post ) ) ),
				Flags::get( $post->ID ) ? esc_html__( 'See flag', 'galerio-review' ) : esc_html__( 'Flag', 'galerio-review' )
			);
		}

		$waiting = 'pending' === $post->post_status ? $post : Changes::find( $post->ID );

		if ( ! $waiting || 'pending' !== $waiting->post_status ) {
			return $actions;
		}

		return array(
			'galerio_review' => sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( Screen::url( $waiting->ID ) ),
				/* translators: %s: an item's title. */
				esc_attr( sprintf( __( 'Review “%s”', 'galerio-review' ), get_the_title( $post ) ) ),
				esc_html__( 'Review', 'galerio-review' )
			),
		) + $actions;
	}

	/**
	 * Say that an item has a change, to those who can work on it. One that
	 * nobody has altered yet isn't worth mentioning.
	 *
	 * @param array<string, string> $states States.
	 * @param WP_Post               $post   Item.
	 * @return array<string, string>
	 */
	public static function states( $states, $post ) {
		if ( 'draft' === $post->post_status && in_array( $post->post_type, Aliases::TYPES, true ) && current_user_can( 'edit_post', $post->ID ) && get_post_meta( $post->ID, Changes::NOTE, true ) ) {
			$states['galerio_change'] = __( 'Sent back', 'galerio-review' );
		}

		// Shown to reviewers, and to its author when the reviewer chose to.
		if ( in_array( $post->post_status, Flags::STATUSES, true ) && Flags::get( $post->ID ) ) {
			$states['galerio_flag'] = __( 'Flagged', 'galerio-review' );
		}

		if ( ! in_array( $post->post_type, Aliases::TYPES, true ) || ! in_array( $post->post_status, Access::LIVE, true ) || ! Access::can_change( get_current_user_id(), $post->ID ) ) {
			return $states;
		}

		$change = Changes::find( $post->ID );

		if ( ! $change ) {
			return $states;
		}

		if ( 'pending' === $change->post_status ) {
			$states['galerio_change'] = __( 'Changes waiting for review', 'galerio-review' );
		} elseif ( get_post_meta( $change->ID, Changes::NOTE, true ) ) {
			$states['galerio_change'] = __( 'Changes sent back', 'galerio-review' );
		} elseif ( Changes::differences( $change->ID ) ) {
			$states['galerio_change'] = __( 'Changes not submitted yet', 'galerio-review' );
		}

		return $states;
	}

	/**
	 * Add the toolbar's Edit link on an item's page.
	 *
	 * @param WP_Admin_Bar $bar Toolbar.
	 */
	public static function admin_bar( $bar ) {
		$post = ! is_admin() && is_singular( array_values( Aliases::TYPES ) ) ? get_queried_object() : null;

		if ( ! $post instanceof WP_Post || ! self::through_change( $post ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'edit',
				'title' => get_post_type_object( $post->post_type )->labels->edit_item,
				'href'  => Editor::url( $post->ID ),
			)
		);
	}

	/**
	 * Confirm that a change was discarded, as the list shows nothing of it.
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
		if ( isset( $_GET[ self::DISCARDED ] ) ) {
			wp_admin_notice(
				esc_html__( 'Changes discarded. What’s published hasn’t changed.', 'galerio-review' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}
	}

	/**
	 * Let WordPress tidy the message out of the address.
	 *
	 * @param string[] $args Query arguments.
	 * @return string[]
	 */
	public static function removable( $args ) {
		$args[] = self::DISCARDED;

		return $args;
	}
}
