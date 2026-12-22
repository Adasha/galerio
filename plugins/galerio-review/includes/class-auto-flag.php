<?php
/**
 * Flags raised without anyone asking.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use Galerio\Core\Roles\Curators;
use Galerio\Core\Settings\Settings_Page;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Where the setting is on, flags an item when someone who can publish a type
 * but not edit others' publishes or changes their own, or a collection they
 * curate. Like any flag it leaves the item on the site.
 *
 * Saves are watched from before anything is written until everything is, as
 * fields and terms are saved after the post itself. What reviewers write
 * themselves counts as checked, whether or not the setting is on.
 */
final class Auto_Flag {

	/**
	 * Option holding the setting: '1' when it's on.
	 */
	const OPTION = 'galerio_review_auto_flag';

	/**
	 * Parts of the published items being saved, as they were before.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $before = array();

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		// After Galerio Core's own settings.
		add_action( 'admin_init', array( __CLASS__, 'register' ), 20 );
		add_action( 'pre_post_update', array( __CLASS__, 'before' ) );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after' ), 20, 4 );
	}

	/**
	 * Whether the setting is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return '1' === get_option( self::OPTION, '0' );
	}

	/**
	 * Add the setting to Settings → Galerio.
	 */
	public static function register() {
		register_setting(
			Settings_Page::SLUG,
			self::OPTION,
			array(
				'type'              => 'string',
				'default'           => '0',
				'sanitize_callback' => function ( $value ) {
					return empty( $value ) ? '0' : '1';
				},
			)
		);

		add_settings_section( 'review', __( 'Review', 'galerio-review' ), '__return_null', Settings_Page::SLUG );
		add_settings_field( self::OPTION, __( 'Flag automatically', 'galerio-review' ), array( __CLASS__, 'render' ), Settings_Page::SLUG, 'review', array( 'label_for' => self::OPTION ) );
	}

	/**
	 * Print the setting.
	 */
	public static function render() {
		printf(
			'<label><input type="checkbox" id="%1$s" name="%1$s" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( self::enabled(), true, false ),
			esc_html__( 'On', 'galerio-review' ),
			esc_html__( 'Flags items on the Review screen when people with Publish access publish or change their own. Items stay live, and authors aren’t told.', 'galerio-review' )
		);
	}

	/**
	 * Whether a user's work on an item is to be checked afterwards.
	 *
	 * @param int     $user_id User.
	 * @param WP_Post $post    Item.
	 * @return bool
	 */
	private static function applies( $user_id, WP_Post $post ) {
		$type = get_post_type_object( $post->post_type );

		return self::enabled()
			&& $user_id
			&& ( (int) $post->post_author === $user_id || ( class_exists( Curators::class ) && Curators::is_curator( $user_id, $post ) ) )
			&& Access::can_publish( $user_id, $post->post_type )
			&& ! user_can( $user_id, $type->cap->edit_others_posts );
	}

	/**
	 * Note how a published item is before it's saved, when that will matter.
	 *
	 * @param int $post_id Post about to be saved.
	 */
	public static function before( $post_id ) {
		$post = get_post( $post_id );
		$user = get_current_user_id();

		if ( ! $post || isset( self::$before[ $post_id ] ) || ! in_array( $post->post_type, Aliases::TYPES, true ) || ! in_array( $post->post_status, Flags::STATUSES, true ) ) {
			return;
		}

		if ( self::applies( $user, $post ) || ( Access::can_review( $user, $post->post_type ) && Checked::get( $post_id ) ) ) {
			self::$before[ $post_id ] = Submissions::parts( $post );
		}
	}

	/**
	 * Once an item is saved, flag it, or count a reviewer's work as checked.
	 *
	 * @param int          $post_id     Post.
	 * @param WP_Post      $post        Post, saved.
	 * @param bool         $update      Whether it existed.
	 * @param WP_Post|null $post_before Post before.
	 */
	public static function after( $post_id, $post, $update, $post_before ) {
		$before = self::$before[ $post_id ] ?? null;
		$user   = get_current_user_id();
		unset( self::$before[ $post_id ] );

		if ( ! in_array( $post->post_type, Aliases::TYPES, true ) || ! in_array( $post->post_status, Flags::STATUSES, true ) ) {
			return;
		}

		$published = ! $post_before
			|| ! in_array( $post_before->post_status, Flags::STATUSES, true )
			|| ( 'private' === $post_before->post_status && 'private' !== $post->post_status );

		if ( self::applies( $user, $post ) ) {
			self::flag( $post, $published, $before );
		} elseif ( Access::can_review( $user, $post->post_type ) && Checked::get( $post_id ) ) {
			if ( $published ) {
				Checked::take( $post_id );
			} elseif ( $before ) {
				Checked::accept( $post_id, $before, Submissions::parts( get_post( $post_id ) ) );
			}
		}
	}

	/**
	 * Flag an item that was published, or whose content changed, unless it's
	 * flagged already.
	 *
	 * @param WP_Post                   $post      Item.
	 * @param bool                      $published Whether it has just been published.
	 * @param array<string, mixed>|null $before    Its parts before, if it was on the site.
	 */
	private static function flag( WP_Post $post, $published, $before ) {
		if ( Flags::exists( $post->ID ) ) {
			return;
		}

		if ( ! $published ) {
			if ( ! $before || ! self::changed( $before, Submissions::parts( get_post( $post->ID ) ) ) ) {
				return;
			}

			// Nobody has questioned it until now, so compare with how it was.
			if ( ! Checked::get( $post->ID ) ) {
				Checked::save( $post->ID, $before, 0 );
			}
		}

		Flags::raise_automatically( $post->ID, $published ? 'published' : 'changed' );
	}

	/**
	 * Whether any part differs.
	 *
	 * @param array<string, mixed> $before Parts before.
	 * @param array<string, mixed> $after  Parts now.
	 * @return bool
	 */
	private static function changed( array $before, array $after ) {
		foreach ( $after as $part => $value ) {
			if ( ! array_key_exists( $part, $before ) || ! Parts::same( $part, $before[ $part ], $value ) ) {
				return true;
			}
		}

		return false;
	}
}
