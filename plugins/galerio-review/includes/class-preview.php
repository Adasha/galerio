<?php
/**
 * Previews of held changes.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Fields\Excerpt;
use Galerio\Core\Fields\Meta_Adapter;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Previews a published item with a held change applied, for users who can edit
 * the change.
 *
 * The change is overlaid through filters for the current request. Nothing is
 * saved, and overlaid data bypasses the object cache, which may be persistent
 * and shared.
 */
final class Preview {

	/**
	 * Query argument with the change ID.
	 */
	const ARG = 'galerio_preview';

	/**
	 * Change being previewed.
	 *
	 * @var WP_Post|null
	 */
	private static $change = null;

	/**
	 * Item with the change applied.
	 *
	 * @var WP_Post|null
	 */
	private static $item = null;

	/**
	 * Overlaid post meta: rows by key.
	 *
	 * @var array<string, array>
	 */
	private static $meta = array();

	/**
	 * Overlaid terms: IDs by taxonomy.
	 *
	 * @var array<string, int[]>
	 */
	private static $terms = array();

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'start' ) );
		add_action( 'wp', array( __CLASS__, 'show' ), 1 );
		add_filter( 'rest_dispatch_request', array( __CLASS__, 'block' ), 10, 3 );
	}

	/**
	 * URL of a change's preview.
	 *
	 * @param int $change_id Change.
	 * @return string
	 */
	public static function url( $change_id ) {
		$item = Changes::item( $change_id );

		return $item ? add_query_arg( self::ARG, $change_id, get_permalink( $item ) ) : '';
	}

	/**
	 * Check permissions and disable page caching before the main query.
	 */
	public static function start() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows something, to people with permission.
		$id = isset( $_GET[ self::ARG ] ) && is_scalar( $_GET[ self::ARG ] ) ? absint( $_GET[ self::ARG ] ) : 0;

		self::$change = null;

		if ( ! $id ) {
			return;
		}

		nocache_headers();

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- What caching plugins look for.
		}

		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}

		if ( ! Changes::item( $id ) || 'trash' === get_post_status( $id ) ) {
			wp_die( esc_html__( 'These changes have been approved or discarded, so there’s nothing to preview.', 'galerio-review' ), '', array( 'response' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to preview these changes.', 'galerio-review' ), '', array( 'response' => 403 ) );
		}

		self::$change = get_post( $id );

		// Scheduled items require edit access, which the user only has through the change.
		Access::pause( true );
		add_filter( 'redirect_canonical', '__return_false' );
	}

	/**
	 * Overlay the change after the main query.
	 */
	public static function show() {
		global $wp_query, $post;

		if ( ! self::$change ) {
			return;
		}

		Access::pause( false );

		$item = Changes::item( self::$change->ID );

		if ( ! is_singular() || get_queried_object_id() !== $item->ID || ! $wp_query->posts ) {
			wp_safe_redirect( self::url( self::$change->ID ) );
			exit;
		}

		self::lay_over( self::$change->ID );

		$wp_query->posts          = array( self::$item );
		$wp_query->post           = self::$item;
		$wp_query->queried_object = self::$item;
		$post                     = self::$item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The page's own post, as it will be.

		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		// Show linked unpublished items, as in core previews.
		add_filter( 'galerio_is_preview', '__return_true' );
		add_action( 'wp_body_open', array( __CLASS__, 'banner' ) );
	}

	/**
	 * Render server-side blocks for a change's editor from the item with the
	 * change overlaid, since changed fields are stored separately.
	 *
	 * WordPress has already checked edit permission. Output reflects the last
	 * saved state of the change.
	 *
	 * @param mixed            $result  Null, unless already handled.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $route   Route.
	 * @return mixed
	 */
	public static function block( $result, $request, $route ) {
		if ( null !== $result || 0 !== strpos( $route, '/wp/v2/block-renderer/' ) ) {
			return $result;
		}

		$change_id = (int) $request['post_id'];
		$item      = $change_id ? Changes::item( $change_id ) : null;

		if ( $item && current_user_can( 'edit_post', $change_id ) ) {
			$request->set_param( 'post_id', $item->ID );
			self::lay_over( $change_id );
		}

		return $result;
	}

	/**
	 * Overlay a change on its item.
	 *
	 * @param int $change_id Change.
	 */
	public static function lay_over( $change_id ) {
		// Cloned to avoid modifying the cached object.
		self::$item  = clone Changes::item( $change_id );
		self::$meta  = array();
		self::$terms = array();

		foreach ( wp_list_pluck( Changes::differences( $change_id ), 'result' ) as $part => $value ) {
			$field = Parts::field( $part, self::$item->post_type );

			if ( $field ) {
				self::$meta[ $field->source ] = Meta_Adapter::rows( $field, $value );
			} elseif ( isset( Parts::COLUMNS[ $part ] ) ) {
				self::$item->{Parts::COLUMNS[ $part ]} = $value;
			} elseif ( 'thumbnail' === $part ) {
				self::$meta['_thumbnail_id'] = $value ? array( (string) $value ) : array();
			} elseif ( 0 === strpos( $part, 'terms:' ) ) {
				self::$terms[ substr( $part, 6 ) ] = $value;
			} else {
				self::$meta[ substr( $part, 5 ) ] = $value;
			}
		}

		add_filter( 'get_post_metadata', array( __CLASS__, 'meta' ), 5, 4 );
		add_filter( 'get_the_terms', array( __CLASS__, 'terms' ), 5, 3 );
		add_filter( 'the_title', array( __CLASS__, 'title' ), 1, 2 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'excerpt' ), 1, 2 );

		// Regenerate a generated excerpt from the overlaid fields.
		if ( method_exists( Excerpt::class, 'made' ) && '' === Excerpt::written( self::$item ) ) {
			self::$item->post_excerpt = Excerpt::made( self::$item );
		}
	}

	/**
	 * Filter the item's post meta, including fields.
	 *
	 * @param mixed  $value  Null, unless already handled.
	 * @param int    $id     Post.
	 * @param string $key    Meta key.
	 * @param bool   $single Whether only the first row is requested.
	 * @return mixed
	 */
	public static function meta( $value, $id, $key, $single ) {
		if ( (int) $id !== self::$item->ID || ! isset( self::$meta[ $key ] ) ) {
			return $value;
		}

		// WordPress returns the first row itself and requires one to exist.
		return $single && ! self::$meta[ $key ] ? array( '' ) : self::$meta[ $key ];
	}

	/**
	 * Filter the item's terms.
	 *
	 * @param \WP_Term[]|false|\WP_Error $terms    Terms.
	 * @param int                        $id       Post.
	 * @param string                     $taxonomy Taxonomy.
	 * @return \WP_Term[]|false|\WP_Error
	 */
	public static function terms( $terms, $id, $taxonomy ) {
		if ( (int) $id !== self::$item->ID || ! isset( self::$terms[ $taxonomy ] ) ) {
			return $terms;
		}

		$found = array_filter(
			array_map( 'get_term', self::$terms[ $taxonomy ] ),
			function ( $term ) {
				return $term instanceof \WP_Term;
			}
		);

		return $found ? array_values( $found ) : false;
	}

	/**
	 * Filter the item's title when requested by ID.
	 *
	 * @param string $title Title.
	 * @param int    $id    Post.
	 * @return string
	 */
	public static function title( $title, $id = 0 ) {
		return (int) $id === self::$item->ID ? self::$item->post_title : $title;
	}

	/**
	 * Filter the item's excerpt when requested by ID: its own, or one generated
	 * from its content.
	 *
	 * @param string       $excerpt Excerpt.
	 * @param WP_Post|null $post    Post.
	 * @return string
	 */
	public static function excerpt( $excerpt, $post = null ) {
		if ( ! $post || $post->ID !== self::$item->ID ) {
			return $excerpt;
		}

		return '' === trim( self::$item->post_excerpt ) ? wp_trim_excerpt( '', self::$item ) : self::$item->post_excerpt;
	}

	/**
	 * Render the preview banner with its links.
	 */
	public static function banner() {
		$item  = Changes::item( self::$change->ID );
		$links = array();

		if ( 'pending' === self::$change->post_status && Access::can_review( get_current_user_id(), $item->post_type ) ) {
			$links[ Screen::url( self::$change->ID ) ] = __( 'Review these changes', 'galerio-review' );
		}

		$links[ Editor::url( self::$change->ID ) ] = __( 'Open in the editor', 'galerio-review' );

		if ( 'publish' === $item->post_status ) {
			$links[ get_permalink( $item ) ] = __( 'View what’s published', 'galerio-review' );
		}

		echo '<div role="region" aria-label="' . esc_attr__( 'Preview', 'galerio-review' ) . '" style="background:#1d2327;color:#fff;font:14px/1.5 sans-serif;padding:10px 16px;text-align:center">';
		echo esc_html__( 'This is a preview. Visitors don’t see these changes until they’re approved.', 'galerio-review' );

		foreach ( $links as $url => $text ) {
			printf( ' <a href="%1$s" style="color:#fff;text-decoration:underline;margin-left:12px;display:inline-block">%2$s</a>', esc_url( $url ), esc_html( $text ) );
		}

		echo '</div>';
	}
}
