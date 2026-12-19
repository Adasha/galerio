<?php
/**
 * Emails about reviews.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Aliases\Aliases;
use Galerio\Core\Settings\Settings_Page;
use WP_Post;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Tells people by email when their new item or change is approved or sent
 * back, or their published item flagged, unless it was their own doing. Where an address is set, tells it when
 * something is submitted.
 */
final class Emails {

	/**
	 * Option holding the address told of submissions. Empty for none.
	 */
	const OPTION = 'galerio_review_email';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		// After Auto_Flag adds the section.
		add_action( 'admin_init', array( __CLASS__, 'register' ), 21 );
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 20, 3 );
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
				'default'           => '',
				'sanitize_callback' => function ( $value ) {
					return sanitize_email( (string) $value );
				},
			)
		);

		add_settings_field( self::OPTION, __( 'Submissions email', 'galerio-review' ), array( __CLASS__, 'render' ), Settings_Page::SLUG, 'review', array( 'label_for' => self::OPTION ) );
	}

	/**
	 * Print the setting.
	 */
	public static function render() {
		printf(
			'<input type="email" class="regular-text" id="%1$s" name="%1$s" value="%2$s"><p class="description">%3$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( get_option( self::OPTION, '' ) ),
			esc_html__( 'Who to tell when a new item or changes are submitted for review. Leave empty for no emails: the Review menu shows how many are waiting either way. People are always emailed when their own work is approved or sent back, or flagged with the box to tell them ticked.', 'galerio-review' )
		);
	}

	/**
	 * A new item or a change was submitted, or a new item approved, here or in
	 * the editor.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       New item or change.
	 */
	public static function status_changed( $new_status, $old_status, $post ) {
		$is_item = in_array( $post->post_type, Aliases::TYPES, true );

		if ( $new_status === $old_status || ( ! $is_item && Changes::TYPE !== $post->post_type ) ) {
			return;
		}

		if ( 'pending' === $new_status ) {
			self::submitted( $post );
		} elseif ( $is_item && 'pending' === $old_status && in_array( $new_status, Flags::STATUSES, true ) ) {
			self::approved( $post );
		}
	}

	/**
	 * Tell the address in the settings that something is waiting.
	 *
	 * @param WP_Post $post New item or change.
	 */
	private static function submitted( WP_Post $post ) {
		$to   = get_option( self::OPTION, '' );
		$item = Queue::item( $post );
		$user = wp_get_current_user();

		if ( ! $to || ! $item || ! $user->exists() || Access::can_review( $user->ID, $item->post_type ) ) {
			return;
		}

		$switched = switch_to_locale( get_locale() );
		$title    = self::title( $item );
		$text     = Changes::TYPE === $post->post_type
			/* translators: 1: a person's name. 2: an item's title. */
			? sprintf( __( '%1$s submitted changes to “%2$s”.', 'galerio-review' ), $user->display_name, $title )
			/* translators: 1: a person's name. 2: an item's title. 3: the site's name for one item of a content type, such as "Work". */
			: sprintf( __( '%1$s submitted “%2$s” (%3$s: new).', 'galerio-review' ), $user->display_name, $title, get_post_type_object( $item->post_type )->labels->singular_name );

		self::send(
			$to,
			/* translators: %s: an item's title. */
			sprintf( __( 'Waiting for review: %s', 'galerio-review' ), $title ),
			array( $text, __( 'Review it here:', 'galerio-review' ) . "\n" . Screen::url( $post->ID ) ),
			'submitted',
			$post
		);

		if ( $switched ) {
			restore_previous_locale();
		}
	}

	/**
	 * Tell someone that their new item or change was approved.
	 *
	 * @param WP_Post      $item   Item, as published.
	 * @param WP_Post|null $change Change, if that's what was approved.
	 */
	public static function approved( WP_Post $item, $change = null ) {
		self::tell_author(
			$change ? $change : $item,
			'approved',
			function () use ( $item, $change ) {
				$title     = self::title( $item );
				$scheduled = 'future' === $item->post_status;

				if ( $change ) {
					$text = $scheduled
						/* translators: %s: an item's title. */
						? __( 'Your changes to “%s” were approved. They’ll be on the site when it’s published:', 'galerio-review' )
						/* translators: %s: an item's title. */
						: __( 'Your changes to “%s” were approved, and are on the site now:', 'galerio-review' );
				} else {
					$text = $scheduled
						/* translators: %s: an item's title. */
						? __( '“%s” was approved. It’s scheduled, and will be on the site here:', 'galerio-review' )
						/* translators: %s: an item's title. */
						: __( '“%s” was approved, and is on the site now:', 'galerio-review' );
				}

				return array(
					/* translators: %s: an item's title. */
					sprintf( __( 'Approved: %s', 'galerio-review' ), $title ),
					array( sprintf( $text, $title ) . "\n" . get_permalink( $item ) ),
				);
			}
		);
	}

	/**
	 * Tell someone that some of their change was approved, and the rest sent
	 * back.
	 *
	 * @param WP_Post  $item      Item.
	 * @param WP_Post  $change    Change.
	 * @param string[] $approved  Parts approved.
	 * @param string[] $sent_back Parts sent back.
	 * @param string   $note      The reviewer's note.
	 */
	public static function partly_approved( WP_Post $item, WP_Post $change, array $approved, array $sent_back, $note ) {
		self::tell_author(
			$change,
			'partly_approved',
			function () use ( $item, $approved, $sent_back, $note ) {
				$title = self::title( $item );
				$note  = trim( sanitize_textarea_field( $note ) );
				$list  = function ( array $parts ) use ( $item ) {
					$lines = array();

					foreach ( $parts as $part ) {
						$lines[] = '- ' . View::label( $part, $item->post_type );
					}

					return "\n" . implode( "\n", $lines );
				};

				return array(
					/* translators: %s: an item's title. */
					sprintf( __( 'Partly approved: %s', 'galerio-review' ), $title ),
					array_filter(
						array(
							/* translators: 1: a person's name. 2: an item's title. */
							sprintf( __( '%1$s approved some of your changes to “%2$s”, and sent the rest back.', 'galerio-review' ), wp_get_current_user()->display_name, $title ),
							__( 'Approved:', 'galerio-review' ) . $list( $approved ),
							__( 'Sent back:', 'galerio-review' ) . $list( $sent_back ),
							'' === $note ? '' : __( 'Their note:', 'galerio-review' ) . "\n" . $note,
							__( 'Edit it here, and submit it again when it’s ready:', 'galerio-review' ) . "\n" . Editor::url( $item->ID ),
						)
					),
				);
			}
		);
	}

	/**
	 * Tell someone that their new item or change was sent back.
	 *
	 * @param int    $post_id New item or change.
	 * @param string $note    The reviewer's note.
	 */
	public static function sent_back( $post_id, $note ) {
		$post = get_post( $post_id );
		$item = Queue::item( $post );

		self::tell_author(
			$post,
			'sent_back',
			function () use ( $post, $item, $note ) {
				$title    = self::title( $item );
				$reviewer = wp_get_current_user()->display_name;
				$note     = trim( sanitize_textarea_field( $note ) );
				$text     = Changes::TYPE === $post->post_type
					/* translators: 1: a person's name. 2: an item's title. */
					? __( '%1$s sent back your changes to “%2$s”. What’s published hasn’t changed.', 'galerio-review' )
					/* translators: 1: a person's name. 2: an item's title. */
					: __( '%1$s sent back “%2$s”.', 'galerio-review' );

				return array(
					/* translators: %s: an item's title. */
					sprintf( __( 'Sent back: %s', 'galerio-review' ), $title ),
					array_filter(
						array(
							sprintf( $text, $reviewer, $title ),
							'' === $note ? '' : __( 'Their note:', 'galerio-review' ) . "\n" . $note,
							__( 'Edit it here, and submit it again when it’s ready:', 'galerio-review' ) . "\n" . Editor::url( $item->ID ),
						)
					),
				);
			}
		);
	}

	/**
	 * Tell someone that their published item was flagged.
	 *
	 * @param WP_Post $item Item.
	 * @param string  $note The reviewer's note.
	 */
	public static function flagged( WP_Post $item, $note ) {
		self::tell_author(
			$item,
			'flagged',
			function () use ( $item, $note ) {
				$title = self::title( $item );

				return array(
					/* translators: %s: an item's title. */
					sprintf( __( 'Needs a look: %s', 'galerio-review' ), $title ),
					array_filter(
						array(
							/* translators: 1: a person's name. 2: an item's title. */
							sprintf( __( '%1$s flagged “%2$s” as needing a look. It’s still on the site, and visitors don’t see the flag.', 'galerio-review' ), wp_get_current_user()->display_name, $title ),
							'' === $note ? '' : __( 'Their note:', 'galerio-review' ) . "\n" . $note,
							// Some people can't change what they wrote once it's published.
							Access::can_change( (int) $item->post_author, $item->ID )
								? __( 'Edit it here:', 'galerio-review' ) . "\n" . Editor::url( $item->ID )
								: __( 'See it here:', 'galerio-review' ) . "\n" . get_permalink( $item ),
						)
					),
				);
			}
		);
	}

	/**
	 * Email the author of a new item or change, in their own language, unless
	 * they did it themselves.
	 *
	 * @param WP_Post  $post  New item or change.
	 * @param string   $event What happened.
	 * @param callable $words Gives the subject, and the message's paragraphs.
	 */
	private static function tell_author( WP_Post $post, $event, callable $words ) {
		$author = get_userdata( (int) $post->post_author );

		if ( ! $author instanceof WP_User || ! $author->user_email || get_current_user_id() === $author->ID ) {
			return;
		}

		$switched = switch_to_user_locale( $author->ID );

		list( $subject, $paragraphs ) = $words();
		self::send( $author->user_email, $subject, $paragraphs, $event, $post );

		if ( $switched ) {
			restore_previous_locale();
		}
	}

	/**
	 * An item's title, as plain text.
	 *
	 * @param WP_Post $item Item.
	 * @return string
	 */
	private static function title( WP_Post $item ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $item ) ), ENT_QUOTES, 'UTF-8' );

		return '' === $title ? __( '(no title)', 'galerio-review' ) : $title;
	}

	/**
	 * Send an email.
	 *
	 * @param string   $to         Address.
	 * @param string   $subject    Subject.
	 * @param string[] $paragraphs Message.
	 * @param string   $event      What happened: submitted, approved, partly_approved,
	 *                             sent_back or flagged.
	 * @param WP_Post  $post       New item or change.
	 */
	private static function send( $to, $subject, array $paragraphs, $event, WP_Post $post ) {
		$site  = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$email = array(
			'to'      => $to,
			'subject' => "[$site] $subject",
			'message' => implode( "\n\n", $paragraphs ) . "\n",
		);

		/**
		 * Filters an email about a review. Return false not to send it.
		 *
		 * @param array|false $email To, subject and message.
		 * @param string      $event What happened: submitted, approved, partly_approved, sent_back or flagged.
		 * @param WP_Post     $post  New item or change.
		 */
		$email = apply_filters( 'galerio_review_email', $email, $event, $post );

		if ( $email && ! wp_mail( $email['to'], $email['subject'], $email['message'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The site owner needs to know that people aren't being told.
			error_log( sprintf( 'Galerio Review: an email about %d (%s) could not be sent.', $post->ID, $event ) );
		}
	}
}
