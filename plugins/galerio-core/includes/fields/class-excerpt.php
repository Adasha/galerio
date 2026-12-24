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
 * It's saved in the excerpt itself, as most plugins read it from there.
 * Fingerprints of what Galerio wrote tell it from a person's own: Galerio's
 * follows the description, and anyone else's is left alone. Earlier ones are
 * kept too, as an old excerpt can come back, from a revision or from an editor
 * that was open meanwhile. An item without a description keeps an empty
 * excerpt, which WordPress and SEO plugins fill from the main text.
 */
final class Excerpt {

	/**
	 * Hidden post meta: a fingerprint of each excerpt Galerio wrote that could
	 * still come back, one a row, oldest first.
	 */
	const META = '_galerio_excerpt';

	/**
	 * Latest fingerprints kept whether or not a revision has their excerpt, for
	 * editors left open, failed saves and sites without revisions.
	 */
	const KEEP = 5;

	/**
	 * Option: the version of the rules every item was last filled with. While
	 * they're being filled, it's followed by a colon and the last ID done.
	 */
	const VERSION_OPTION = 'galerio_excerpt_version';

	/**
	 * Raise when the rules change, so items are filled again.
	 */
	const VERSION = '2';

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
		add_action( 'admin_init', array( __CLASS__, 'on_admin_page' ) );
	}

	/**
	 * The excerpt a person wrote for an item, leaving out Galerio's.
	 *
	 * @param WP_Post $post Item.
	 * @return string Empty when nobody wrote one.
	 */
	public static function written( WP_Post $post ) {
		$text = $post->post_excerpt;

		return '' === trim( $text ) || self::is_known( $post->ID, $text ) ? '' : $text;
	}

	/**
	 * The excerpt an item gets while nobody has written one.
	 *
	 * @param WP_Post $post Item.
	 * @return string Plain text, safe as HTML. Empty when there's nothing to say.
	 */
	public static function made( WP_Post $post ) {
		return isset( self::FIELDS[ $post->post_type ] ) ? self::text( $post ) : '';
	}

	/**
	 * Whether Galerio gave an item this excerpt, now or before.
	 *
	 * @param int    $post_id Post.
	 * @param string $text    Excerpt.
	 * @return bool
	 */
	private static function is_known( $post_id, $text ) {
		return in_array( self::fingerprint( $text ), (array) get_metadata_raw( 'post', $post_id, self::META, false ), true );
	}

	/**
	 * Follow a field, and the switches that hide it, as they're saved, however
	 * that happens.
	 *
	 * @param int|int[] $meta_id Meta row or rows.
	 * @param int       $post_id Post.
	 * @param string    $key     Meta key.
	 */
	public static function on_field( $meta_id, $post_id, $key ) {
		foreach ( self::FIELDS[ get_post_type( $post_id ) ] ?? array() as $name ) {
			$field = galerio_fields()->get( $name );

			foreach ( $field ? array( $field, self::other( $field, $field->private_if ), self::other( $field, $field->shown_by ) ) : array() as $source ) {
				if ( $source && $source->source === $key ) {
					self::fill( $post_id );
					return;
				}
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
			return;
		}

		$text = self::text( $post );

		$mark  = self::fingerprint( $text );
		$marks = (array) get_metadata_raw( 'post', $post_id, self::META, false );

		// Noted first: if the excerpt then can't be saved, both it and the old one are known.
		// One used before becomes the latest again, so it isn't forgotten first.
		if ( '' !== $text && end( $marks ) !== $mark ) {
			delete_post_meta( $post_id, self::META, $mark );
			add_post_meta( $post_id, self::META, $mark );
			self::forget( $post );
		}

		if ( self::fingerprint( $post->post_excerpt ) === $mark ) {
			return;
		}

		// Not an edit of the item, so no new date, revision or round of save hooks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cache is cleared below.
		$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $text ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	/**
	 * Drop the fingerprints of excerpts that can't come back: not among the
	 * latest, and no longer in any of the item's revisions. WordPress deletes
	 * revisions over the site's limit, so this follows that limit too.
	 *
	 * @param WP_Post $post Item, with the excerpt it has until the new one is saved.
	 */
	private static function forget( WP_Post $post ) {
		global $wpdb;

		$old = array_slice( (array) get_metadata_raw( 'post', $post->ID, self::META, false ), 0, -self::KEEP );

		if ( ! $old ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only the excerpts, not whole revisions, and as they are now.
		$excerpts   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_excerpt FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision'", $post->ID ) );
		$excerpts[] = $post->post_excerpt;

		foreach ( array_diff( $old, array_map( array( __CLASS__, 'fingerprint' ), $excerpts ) ) as $fingerprint ) {
			delete_post_meta( $post->ID, self::META, $fingerprint );
		}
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
			$text  = $field ? self::plain( self::shown( $field, $post->ID ) ) : '';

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
	 * A field's text, unless visitors don't see it: an excerpt is public.
	 *
	 * @param Field $field   Field.
	 * @param int   $post_id Item.
	 * @return string
	 */
	private static function shown( Field $field, $post_id ) {
		$switch = self::other( $field, $field->shown_by );

		if ( ! $field->public || ( $switch && ! galerio_fields()->value( $switch, $post_id ) ) ) {
			return '';
		}

		return (string) galerio_fields()->value( $field, $post_id );
	}

	/**
	 * Another field of the same item.
	 *
	 * @param Field  $field Field.
	 * @param string $name  The other's name, or an empty string.
	 * @return Field|null
	 */
	private static function other( Field $field, $name ) {
		return $name ? galerio_fields()->get( "{$field->object}.$name" ) : null;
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
	 * Fill items as an administrator or editor opens admin pages. Visitors can
	 * reach admin-ajax.php and admin-post.php, and shouldn't set it off.
	 */
	public static function on_admin_page() {
		if ( ! wp_doing_ajax() && current_user_can( 'edit_others_posts' ) ) {
			self::fill_all();
		}
	}

	/**
	 * Fill every item's empty excerpt once, for items saved before this or by
	 * older rules. A large site takes several calls, each going on from the last.
	 *
	 * @param float $seconds When to stop, after the batch being filled.
	 * @param int   $batch   Items in a batch.
	 */
	public static function fill_all( $seconds = 2, $batch = 50 ) {
		global $wpdb;

		$state = (string) get_option( self::VERSION_OPTION );

		if ( self::VERSION === $state || ! galerio_fields()->adapter()->is_available() ) {
			return;
		}

		list( $version, $last ) = explode( ':', $state . ':0' );

		$last  = self::VERSION === $version ? (int) $last : 0;
		$types = array_keys( self::FIELDS );
		$marks = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$until = microtime( true ) + $seconds;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Every item once, whoever is looking.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( $marks ) AND post_status NOT IN ( 'auto-draft', 'inherit' ) AND ID > %d ORDER BY ID LIMIT %d", array_merge( $types, array( $last, $batch ) ) ) );

			_prime_post_caches( $ids, false, true );

			foreach ( $ids as $id ) {
				self::fill( (int) $id );
				$last = (int) $id;
			}

			$done = count( $ids ) < $batch;
			update_option( self::VERSION_OPTION, $done ? self::VERSION : self::VERSION . ":$last" );
		} while ( ! $done && microtime( true ) < $until );
	}
}
