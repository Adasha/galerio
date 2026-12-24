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
 * Shows a published item's own page as it will be once a change is approved,
 * to people who can work on the change.
 *
 * The change is laid over the item as the page reads it, for that request
 * only. Nothing is saved, and nothing laid over goes through WordPress's
 * caches, which can outlive the request and are shared with visitors.
 */
final class Preview {

	/**
	 * Query argument holding the change.
	 */
	const ARG = 'galerio_preview';

	/**
	 * Change being previewed.
	 *
	 * @var WP_Post|null
	 */
	private static $change = null;

	/**
	 * The item as the page shows it.
	 *
	 * @var WP_Post|null
	 */
	private static $item = null;

	/**
	 * Post meta laid over the item's: rows by key.
	 *
	 * @var array<string, array>
	 */
	private static $meta = array();

	/**
	 * Terms laid over the item's: IDs by taxonomy.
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
	 * The address of a change's preview.
	 *
	 * @param int $change_id Change.
	 * @return string
	 */
	public static function url( $change_id ) {
		$item = Changes::item( $change_id );

		return $item ? add_query_arg( self::ARG, $change_id, get_permalink( $item ) ) : '';
	}

	/**
	 * Before the page's query: check who's asking, and keep the page out of
	 * caches.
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

		// A scheduled item opens only for people who can edit it, and here that's through its change.
		Access::pause( true );
		add_filter( 'redirect_canonical', '__return_false' );
	}

	/**
	 * Once the page's query has run, lay the change over the item.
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
		// Linked items that aren't published show as they do in WordPress's own previews.
		add_filter( 'galerio_is_preview', '__return_true' );
		add_action( 'wp_body_open', array( __CLASS__, 'banner' ) );
	}

	/**
	 * Draw a block in the editor of a change from the item, with the change
	 * laid over it, as blocks drawn by the server (Galerio's Gallery and
	 * Carousel) read the item's fields, which a change holds elsewhere.
	 *
	 * WordPress has already checked that the person may edit the change.
	 * What they draw is what the change has saved, as with any such block.
	 *
	 * @param mixed            $result  Null, unless something else has answered.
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
	 * Make the item read as it will be once a change is approved.
	 *
	 * @param int $change_id Change.
	 */
	public static function lay_over( $change_id ) {
		// A copy, as WordPress may have the original in its cache.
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

		// An excerpt nobody wrote follows the fields, so it's made again from those just laid over.
		if ( method_exists( Excerpt::class, 'made' ) && '' === Excerpt::written( self::$item ) ) {
			self::$item->post_excerpt = Excerpt::made( self::$item );
		}
	}

	/**
	 * The item's post meta, fields included.
	 *
	 * @param mixed  $value  Null, unless something else has answered.
	 * @param int    $id     Post.
	 * @param string $key    Meta key.
	 * @param bool   $single Whether only the first row is wanted.
	 * @return mixed
	 */
	public static function meta( $value, $id, $key, $single ) {
		if ( (int) $id !== self::$item->ID || ! isset( self::$meta[ $key ] ) ) {
			return $value;
		}

		// WordPress takes the first row itself, and expects there to be one.
		return $single && ! self::$meta[ $key ] ? array( '' ) : self::$meta[ $key ];
	}

	/**
	 * The item's terms.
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
	 * The item's title, where it's asked for by ID.
	 *
	 * @param string $title Title.
	 * @param int    $id    Post.
	 * @return string
	 */
	public static function title( $title, $id = 0 ) {
		return (int) $id === self::$item->ID ? self::$item->post_title : $title;
	}

	/**
	 * The item's excerpt, where it's asked for by ID: its own, or one made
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
	 * Say at the top of the page that it's a preview, with the ways on.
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
