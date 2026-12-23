<?php
/**
 * Fills in empty excerpts from an item's own details.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Works, profiles and collections keep their words in Galerio's fields, where
 * search results, link previews and SEO plugins don't look. They all know
 * WordPress's excerpt, so an empty one is given the start of the item's
 * description.
 *
 * It's saved in the excerpt itself, as most plugins read it from there. A
 * fingerprint of what was written tells it from a person's own: Galerio's
 * follows the description, and anyone else's is left alone. An item without
 * a description keeps an empty excerpt, which WordPress and SEO plugins fill
 * from the main text.
 */
final class Excerpt {

	/**
	 * Hidden post meta: a fingerprint of the excerpt Galerio wrote.
	 */
	const META = '_galerio_excerpt';

	/**
	 * Option: the version of the rules every item was last filled with.
	 */
	const VERSION_OPTION = 'galerio_excerpt_version';

	/**
	 * Raise when the rules change, so items are filled again.
	 */
	const VERSION = '1';

	/**
	 * Words in an excerpt, as in WordPress's own.
	 */
	const WORDS = 55;

	/**
	 * Fields an excerpt is taken from, by post type. The first with words wins.
	 */
	const FIELDS = array(
		'galerio_work'       => array( 'work.description' ),
		'galerio_profile'    => array( 'profile.bio' ),
		'galerio_collection' => array( 'collection.standfirst', 'collection.description' ),
	);

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'added_post_meta', array( __CLASS__, 'on_field' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_field' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_field' ), 10, 3 );
		// Before the revision is made, so it has the excerpt too.
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 5, 2 );
		add_action( 'admin_init', array( __CLASS__, 'fill_all' ) );
	}

	/**
	 * The excerpt a person wrote for an item, leaving out Galerio's.
	 *
	 * @param WP_Post $post Item.
	 * @return string Empty when nobody wrote one.
	 */
	public static function written( WP_Post $post ) {
		$text = $post->post_excerpt;

		return '' === trim( $text ) || self::fingerprint( $text ) === get_metadata_raw( 'post', $post->ID, self::META, true ) ? '' : $text;
	}

	/**
	 * Follow a field as it's saved, however that happens.
	 *
	 * @param int|int[] $meta_id Meta row or rows.
	 * @param int       $post_id Post.
	 * @param string    $key     Meta key.
	 */
	public static function on_field( $meta_id, $post_id, $key ) {
		foreach ( self::FIELDS[ get_post_type( $post_id ) ] ?? array() as $name ) {
			$field = galerio_fields()->get( $name );

			if ( $field && $field->source === $key ) {
				self::fill( $post_id );
				return;
			}
		}
	}

	/**
	 * Fill in an excerpt left or made empty.
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post, saved.
	 */
	public static function on_save( $post_id, $post ) {
		if ( ! isset( self::FIELDS[ $post->post_type ] ) ) {
			return;
		}

		self::fill( $post_id );

		// The editor is answered with this same object.
		$post->post_excerpt = get_post( $post_id )->post_excerpt;
	}

	/**
	 * Bring an item's excerpt up to date, unless a person wrote it.
	 *
	 * @param int $post_id Post.
	 */
	private static function fill( $post_id ) {
		global $wpdb;

		$post = get_post( $post_id );

		if ( ! $post || 'auto-draft' === $post->post_status ) {
			return;
		}

		if ( '' !== self::written( $post ) ) {
			delete_post_meta( $post_id, self::META );
			return;
		}

		$text = self::text( $post );

		if ( '' === $text ) {
			delete_post_meta( $post_id, self::META );
		} else {
			update_post_meta( $post_id, self::META, self::fingerprint( $text ) );
		}

		if ( self::fingerprint( $text ) === self::fingerprint( $post->post_excerpt ) ) {
			return;
		}

		// Not an edit of the item, so no new date, revision or round of save hooks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cache is cleared below.
		$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $text ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	/**
	 * The excerpt an item's description gives.
	 *
	 * @param WP_Post $post Item.
	 * @return string Plain text, safe as HTML. Empty when there's nothing to say.
	 */
	private static function text( WP_Post $post ) {
		$text = '';

		// Behind a password, the excerpt would give the words away.
		foreach ( '' === $post->post_password ? self::FIELDS[ $post->post_type ] : array() as $name ) {
			$field = galerio_fields()->get( $name );
			$text  = $field ? self::plain( (string) galerio_fields()->stored( $field, $post->ID ) ) : '';

			if ( '' !== $text ) {
				break;
			}
		}

		/**
		 * Filters the excerpt Galerio gives an item that has none of its own.
		 * Return an empty string to leave it empty.
		 *
		 * @param string  $text Plain text.
		 * @param WP_Post $post Work, profile or collection.
		 */
		return (string) apply_filters( 'galerio_excerpt', $text, $post );
	}

	/**
	 * The start of a formatted text, as plain text.
	 *
	 * @param string $html Formatted text.
	 * @return string
	 */
	private static function plain( $html ) {
		$html = preg_replace( '#</(?:p|h[1-6]|li|blockquote|div)>|<br\s*/?>#i', '$0 ', strip_shortcodes( $html ) );
		$text = html_entity_decode( wp_trim_words( $html, self::WORDS ), ENT_QUOTES, 'UTF-8' );

		// People see this in the Excerpt box, so only what could be read as a tag stays encoded.
		return trim( str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $text ) );
	}

	/**
	 * What tells one excerpt from another. WordPress encodes some characters
	 * when certain people save an item, which doesn't make it theirs.
	 *
	 * @param string $text Excerpt.
	 * @return string
	 */
	private static function fingerprint( $text ) {
		return md5( trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) ) );
	}

	/**
	 * Fill every item's empty excerpt once, for items saved before this or by
	 * older rules.
	 */
	public static function fill_all() {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) || ! galerio_fields()->adapter()->is_available() ) {
			return;
		}

		$ids = get_posts(
			array(
				'post_type'        => array_keys( self::FIELDS ),
				'post_status'      => array_diff( array_keys( get_post_stati() ), array( 'auto-draft', 'inherit' ) ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true, // Every item, whoever is looking.
			)
		);

		foreach ( $ids as $id ) {
			self::fill( $id );
		}

		update_option( self::VERSION_OPTION, self::VERSION );
	}
}
