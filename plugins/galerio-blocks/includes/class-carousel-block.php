<?php
/**
 * The Carousel block.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the `galerio/carousel` block.
 *
 * Slides come from the block's own query (latest items of one or more types, each
 * with an optional filter, a manual selection, or related items) or from a wrapped
 * core Query Loop, which keeps its own template. Both share the wrapper and controls that view.js initialises with
 * Embla. Without JavaScript the slides scroll horizontally.
 */
final class Carousel_Block {

	/**
	 * Orders accepted by the block's own query.
	 */
	const ORDER_BY = array( 'date', 'title', 'modified', 'menu_order', 'rand', 'post__in' );

	/**
	 * Orders for collections alone: their opening and closing dates.
	 */
	const DATE_FIELDS = array( 'start_date', 'end_date' );

	/**
	 * Maximum slides from the block's own query.
	 */
	const MAX_ITEMS = 20;

	/**
	 * Card design of new carousels, if the theme has it.
	 */
	const DEFAULT_CARD = 'card-overlay';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
		add_filter( 'render_block_core/group', array( __CLASS__, 'hide_empty_group' ), 10, 2 );
	}

	/**
	 * Omit a Group of headings and carousels when none of its carousels has
	 * anything to show, so that no heading is left on its own.
	 *
	 * @param string $html  Rendered group.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public static function hide_empty_group( $html, $block ) {
		$names = array_column( $block['innerBlocks'], 'blockName' );

		if ( ! in_array( 'galerio/carousel', $names, true ) || array_diff( $names, array( 'galerio/carousel', 'core/heading' ) ) ) {
			return $html;
		}

		return false === strpos( $html, 'data-galerio-carousel=' ) ? '' : $html;
	}

	/**
	 * Register the block from its compiled metadata.
	 */
	public static function register() {
		$dir = GALERIO_BLOCKS_DIR . 'build/carousel';

		if ( ! file_exists( $dir . '/block.json' ) ) {
			return;
		}

		register_block_type( $dir, array( 'render_callback' => array( __CLASS__, 'render' ) ) );
		wp_set_script_translations( 'galerio-carousel-editor-script', 'galerio-blocks', GALERIO_BLOCKS_DIR . 'languages' );
	}

	/**
	 * Transitions offered in the editor.
	 *
	 * The value is output as an `is-transition-{value}` class and passed to
	 * view.js. Custom transitions also need the `galerio.carousel.plugins`
	 * JavaScript filter.
	 *
	 * @return array[] Items with `label` and `value`.
	 */
	public static function transitions() {
		/**
		 * Filters the carousel's transitions.
		 *
		 * @param array[] $transitions Items with `label` and `value`.
		 */
		return apply_filters(
			'galerio_carousel_transitions',
			array(
				array(
					'label' => __( 'Slide', 'galerio-blocks' ),
					'value' => 'slide',
				),
				array(
					'label' => __( 'Fade', 'galerio-blocks' ),
					'value' => 'fade',
				),
			)
		);
	}

	/**
	 * Pass the transitions, new carousels' card design and works' availability
	 * filters to the editor script.
	 */
	public static function editor_data() {
		$data = array(
			'transitions'  => self::transitions(),
			'card'         => self::slide_part( array( 'slidePart' => self::DEFAULT_CARD ) ),
			'availability' => (object) Query_Variations::availability(),
		);

		wp_add_inline_script(
			'galerio-carousel-editor-script',
			'window.galerioCarousel = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * Render the block.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner blocks' HTML (the Query Loop, if used).
	 * @return string Empty when there is nothing to show.
	 */
	public static function render( $attributes, $content ) {
		$attributes = self::with_defaults( $attributes );
		$from_loop  = 'loop' === $attributes['source'];
		$part       = $from_loop ? '' : self::slide_part( $attributes );

		if ( $from_loop ) {
			if ( '' === trim( $content ) ) {
				return '';
			}
			$slides = $content;
		} else {
			$content = self::content( $attributes );
			$posts   = $content['postTypes'] || '' !== $attributes['related'] ? get_posts( self::query_args( $attributes ) ) : array();

			if ( ! $posts ) {
				if ( ! self::in_editor() ) {
					return '';
				}
				return '<p>' . ( '' !== $attributes['related']
					? esc_html__( 'The related items show here when the item has some.', 'galerio-blocks' )
					: esc_html__( 'No items to show yet. Choose other content types or change their filters.', 'galerio-blocks' ) ) . '</p>';
			}

			$slides = '';
			foreach ( array_values( $posts ) as $index => $post ) {
				$slides .= $part ? self::part_slide( $post, $part ) : self::slide( $post, $index, $attributes );
			}
			$slides = '<div class="wp-block-galerio-carousel__track">' . $slides . '</div>';
		}

		$arrows = $attributes['showArrows'] ? $attributes['arrowsPosition'] : '';
		if ( 'caption' === $arrows && ( $from_loop || $part ) ) {
			$slides = self::with_caption_arrows( $slides, $count );
			$arrows = $count ? $arrows : 'sides';
		}

		$wrapper = get_block_wrapper_attributes(
			array(
				'class'                 => implode( ' ', self::classes( $attributes, $arrows ) ),
				'style'                 => self::style( $attributes ),
				'role'                  => 'region',
				'aria-roledescription'  => __( 'carousel', 'galerio-blocks' ),
				'aria-label'            => '' !== trim( $attributes['label'] ) ? $attributes['label'] : __( 'Carousel', 'galerio-blocks' ),
				'data-galerio-carousel' => wp_json_encode( self::settings( $attributes ) ),
			)
		);

		$pause    = '';
		$bar      = '';
		$controls = '';
		if ( $attributes['autoplay'] ) {
			$pause = sprintf(
				'<button type="button" class="wp-block-galerio-carousel__pause" aria-label="%s"><span aria-hidden="true"></span></button>',
				esc_attr__( 'Pause the carousel', 'galerio-blocks' )
			);
		}
		if ( 'above' === $arrows ) {
			// Before the slides, so that the focus order matches the visual order.
			$bar = '<div class="wp-block-galerio-carousel__bar">' . $pause . self::arrows() . '</div>';
		} else {
			$controls .= $pause . ( 'sides' === $arrows ? self::arrows() : '' );
		}
		if ( $attributes['showDots'] ) {
			$controls .= sprintf(
				'<div class="wp-block-galerio-carousel__dots" role="group" aria-label="%s"></div>',
				esc_attr__( 'Choose a slide', 'galerio-blocks' )
			);
		}

		return sprintf(
			'<div %1$s>%2$s<div class="wp-block-galerio-carousel__viewport">%3$s</div>%4$s</div>',
			$wrapper,
			$bar,
			$slides,
			$controls ? '<div class="wp-block-galerio-carousel__controls">' . $controls . '</div>' : ''
		);
	}

	/**
	 * Arguments of the block's own query.
	 *
	 * @param array $attributes Block attributes.
	 * @return array WP_Query arguments.
	 */
	public static function query_args( $attributes ) {
		$attributes = self::with_defaults( $attributes );
		$content    = self::content( $attributes );

		$args = array(
			'post_type'           => self::one_or_all( $content['postTypes'] ),
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( self::MAX_ITEMS, (int) $attributes['perPage'] ) ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'suppress_filters'    => false,
		);

		$ids      = array_values( array_unique( array_filter( array_map( 'absint', (array) $attributes['postIds'] ) ) ) );
		$relation = '' !== $attributes['related'] ? Related_Query::relation_for( array( 'galerioRelated' => $attributes['related'] ) ) : null;

		if ( $relation ) {
			// Saved order, unless another is selected.
			$related             = Related_Query::related_ids( $relation, (int) get_the_ID() );
			$args['post_type']   = $relation['target'];
			$args['post_status'] = Related_Query::statuses( $related );
			$args['post__in']    = $related ? $related : array( 0 );
			$args['orderby']     = in_array( $attributes['orderBy'], self::ORDER_BY, true ) ? $attributes['orderBy'] : 'post__in';
			$args['order']       = 'asc' === strtolower( $attributes['order'] ) ? 'ASC' : 'DESC';

			if ( $attributes['fillUp'] ) {
				$args = self::filled_up( $args );
			}
		} elseif ( $ids ) {
			// Manually selected items take precedence, in selection order.
			$args['post__in']       = array_slice( $ids, 0, self::MAX_ITEMS );
			$args['orderby']        = 'post__in';
			$args['posts_per_page'] = count( $args['post__in'] );
		} elseif ( in_array( $attributes['orderBy'], self::DATE_FIELDS, true ) ) {
			$args['orderby'] = 'date';
			$args['order']   = 'DESC';
			$args            = self::with_filters( self::without_current( $args, $attributes ), $content );

			if ( 'galerio_collection' === $args['post_type'] && function_exists( 'galerio_fields' ) ) {
				$order = 'asc' === strtolower( $attributes['order'] ) ? 'ASC' : 'DESC';
				$args  = self::by_collection_date( $args, $attributes['orderBy'], $order );
			}
		} else {
			$args['orderby'] = in_array( $attributes['orderBy'], self::ORDER_BY, true ) && 'post__in' !== $attributes['orderBy'] ? $attributes['orderBy'] : 'date';
			$args['order']   = 'asc' === strtolower( $attributes['order'] ) ? 'ASC' : 'DESC';
			$args            = self::with_filters( self::without_current( $args, $attributes ), $content );
		}

		/**
		 * Filters the Carousel block's own query.
		 *
		 * @param array $args       WP_Query arguments.
		 * @param array $attributes Block attributes.
		 */
		return apply_filters( 'galerio_carousel_query_args', $args, $attributes );
	}

	/**
	 * Add the latest items of the same type after the related ones, up to the
	 * number of items. The current item is left out.
	 *
	 * @param array $args Query arguments for the related items.
	 * @return array Query arguments.
	 */
	private static function filled_up( $args ) {
		$ids  = array( 0 ) === $args['post__in'] ? array() : get_posts( array_merge( $args, array( 'fields' => 'ids' ) ) );
		$room = $args['posts_per_page'] - count( $ids );

		if ( $room > 0 ) {
			$latest = get_posts(
				array(
					'post_type'        => $args['post_type'],
					'post_status'      => 'publish',
					'posts_per_page'   => $room,
					'post__not_in'     => array_merge( $ids, array( (int) get_the_ID() ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A short list.
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			$ids    = array_merge( $ids, $latest );
		}

		$args['post__in'] = $ids ? $ids : array( 0 );
		$args['orderby']  = 'post__in';

		return $args;
	}

	/**
	 * Leave out the item whose page the carousel is on, if set to.
	 *
	 * @param array $args       Query arguments.
	 * @param array $attributes Block attributes.
	 * @return array Query arguments.
	 */
	private static function without_current( $args, $attributes ) {
		// Lists have no current item: there, get_the_ID() is their first one.
		if ( $attributes['excludeCurrent'] && ( is_singular() || self::in_editor() ) && get_the_ID() ) {
			$args['post__not_in'] = array( get_the_ID() ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One item.
		}

		return $args;
	}

	/**
	 * Content types and their filters. Same as getContent() in content.js.
	 *
	 * Carousels saved before several types were possible have one `postType`, with
	 * a `taxonomy` and `terms`.
	 *
	 * @param array $attributes Block attributes, with defaults.
	 * @return array {
	 *     @type string[] $postTypes Public post types.
	 *     @type array    $filters   Query arguments by post type, for types with a filter.
	 * }
	 */
	private static function content( $attributes ) {
		if ( isset( $attributes['postTypes'] ) ) {
			$post_types = array_map( 'strval', (array) $attributes['postTypes'] );
			$settings   = (array) $attributes['filters'];
		} else {
			$type       = (string) $attributes['postType'];
			$post_types = array( post_type_exists( $type ) && is_post_type_viewable( $type ) ? $type : 'post' );
			$settings   = array( $type => $attributes );
		}

		$content = array(
			'postTypes' => array(),
			'filters'   => array(),
		);

		foreach ( array_unique( $post_types ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) || ! is_post_type_viewable( $post_type ) ) {
				continue;
			}

			$content['postTypes'][] = $post_type;

			$filter = isset( $settings[ $post_type ] ) ? self::filter_args( $post_type, (array) $settings[ $post_type ] ) : array();
			if ( $filter ) {
				$content['filters'][ $post_type ] = $filter;
			}
		}

		return $content;
	}

	/**
	 * Query arguments of a content type's filter.
	 *
	 * @param string $post_type Post type.
	 * @param array  $filter    Settings: `taxonomy`, `terms`, `dates` (collections) and
	 *                          `availability` (works).
	 * @return array Empty when nothing is filtered.
	 */
	private static function filter_args( $post_type, $filter ) {
		$args     = array();
		$taxonomy = isset( $filter['taxonomy'] ) ? (string) $filter['taxonomy'] : '';
		$terms    = isset( $filter['terms'] ) ? array_values( array_filter( array_map( 'absint', (array) $filter['terms'] ) ) ) : array();
		$dates    = isset( $filter['dates'] ) ? $filter['dates'] : '';

		if ( $terms && is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- A short list, set by an editor.
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $terms,
				),
			);
		}

		if ( 'galerio_collection' === $post_type && in_array( $dates, Query_Variations::STATUSES, true ) && function_exists( 'galerio_fields' ) ) {
			// Only the dates: the carousel has its own order.
			$args['meta_query'] = Query_Variations::status_args( $dates )['meta_query']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by date is the point.
		}

		if ( 'galerio_work' === $post_type && ! empty( $filter['availability'] ) ) {
			$args = array_merge( $args, Query_Variations::availability_args( (string) $filter['availability'] ) );
		}

		return $args;
	}

	/**
	 * Apply each content type's filter to a query.
	 *
	 * One query can't filter some of its types only. With several types, the first
	 * items of each filtered type, and of the others together, are found
	 * separately. The query then orders and limits those.
	 *
	 * @param array $args    Query arguments, with the order and number of items.
	 * @param array $content From content().
	 * @return array Query arguments.
	 */
	private static function with_filters( $args, $content ) {
		$filters = $content['filters'];

		if ( ! $filters ) {
			return $args;
		}

		if ( 1 === count( $content['postTypes'] ) ) {
			return array_merge( $args, reset( $filters ) );
		}

		$queries    = array();
		$unfiltered = array_values( array_diff( $content['postTypes'], array_keys( $filters ) ) );
		if ( $unfiltered ) {
			$queries[] = array( 'post_type' => $unfiltered );
		}
		foreach ( $filters as $post_type => $filter ) {
			$queries[] = array_merge( $filter, array( 'post_type' => $post_type ) );
		}

		$ids = array();
		foreach ( $queries as $query ) {
			$ids = array_merge( $ids, get_posts( array_merge( $args, $query, array( 'fields' => 'ids' ) ) ) );
		}

		$args['post__in'] = $ids ? $ids : array( 0 );

		return $args;
	}

	/**
	 * Order a query of collections by opening or closing date. Those without one
	 * come last, newest first.
	 *
	 * @param array  $args  Query arguments, ordered newest first.
	 * @param string $field One of DATE_FIELDS.
	 * @param string $order "ASC" or "DESC".
	 * @return array Query arguments.
	 */
	private static function by_collection_date( $args, $field, $order ) {
		$key    = galerio_fields()->get( "collection.$field" )->source;
		$filter = isset( $args['meta_query'] ) ? $args['meta_query'] : array();
		$find   = function ( $clause, $extra ) use ( $args, $filter ) {
			$extra['meta_query'] = array_filter( array( $clause, $filter ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Ordering by date.

			return get_posts( array_merge( $args, array( 'fields' => 'ids' ), $extra ) );
		};

		// Older sites may store an empty date as "0000-00-00".
		$empty = array( '', '0000-00-00' );
		$ids   = $find(
			array(
				'key'     => $key,
				'value'   => $empty,
				'compare' => 'NOT IN',
			),
			array(
				'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordering by date.
				'orderby'  => array(
					'meta_value' => $order, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Ordering by date.
					'date'       => 'DESC',
				),
			)
		);

		if ( count( $ids ) < $args['posts_per_page'] ) {
			$undated = array(
				'relation' => 'OR',
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => $key,
					'value'   => $empty,
					'compare' => 'IN',
				),
			);
			$ids     = array_merge( $ids, $find( $undated, array() ) );
		}

		$args['post__in'] = $ids ? $ids : array( 0 );
		$args['orderby']  = 'post__in';

		return $args;
	}

	/**
	 * A single value on its own, or the whole list.
	 *
	 * @param string[] $values Values.
	 * @return string|string[]
	 */
	private static function one_or_all( $values ) {
		return 1 === count( $values ) ? $values[0] : $values;
	}

	/**
	 * Template part used for slides, if selected and present.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Slug, or empty for the built-in slide.
	 */
	public static function slide_part( $attributes ) {
		$slug = sanitize_title( isset( $attributes['slidePart'] ) ? $attributes['slidePart'] : '' );

		if ( '' === $slug || ! get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' ) ) {
			return '';
		}

		return $slug;
	}

	/**
	 * Render a slide from a template part, with the item as the current post.
	 *
	 * @param WP_Post $item Item.
	 * @param string  $slug Template part.
	 * @return string
	 */
	private static function part_slide( WP_Post $item, $slug ) {
		global $post;

		$previous = $post;
		$post     = $item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The part's blocks read the current post; restored below.
		setup_postdata( $item );

		$html = do_blocks(
			sprintf(
				'<!-- wp:template-part %s /-->',
				wp_json_encode(
					array(
						'slug'    => $slug,
						'theme'   => get_stylesheet(),
						'tagName' => 'div',
					)
				)
			)
		);

		$post = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the current post.
		if ( $previous ) {
			setup_postdata( $previous );
		} else {
			wp_reset_postdata();
		}

		return '<div class="wp-block-galerio-carousel__slide is-part' . self::status_class( $item ) . '">' . $html . '</div>';
	}

	/**
	 * Render a slide of the block's own query.
	 *
	 * @param WP_Post $post       Item.
	 * @param int     $index      Zero-based position.
	 * @param array   $attributes Block attributes.
	 * @return string
	 */
	private static function slide( WP_Post $post, $index, $attributes ) {
		$url   = get_permalink( $post );
		$title = function_exists( 'galerio_get_full_title' ) ? galerio_get_full_title( $post ) : get_the_title( $post );
		$image = '';

		$image_id = get_post_thumbnail_id( $post );
		if ( $image_id ) {
			$per_view = self::per_view( $attributes );
			$attr     = array(
				'class'   => 'wp-block-galerio-carousel__image',
				'sizes'   => 1 === $per_view ? '100vw' : sprintf( '(max-width: 781px) 100vw, %dvw', ceil( 100 / $per_view ) ),
				'loading' => 'lazy',
			);

			// Only the first slide is visible on load.
			if ( 0 === $index ) {
				$attr['loading']       = false;
				$attr['fetchpriority'] = 'high';
			}

			// Rendered as the item's featured image so that Galerio Core applies its focal point.
			$image = get_the_post_thumbnail( $post, $attributes['imageSize'], $attr );
		}

		$caption = '';
		$button  = '' !== trim( $attributes['buttonText'] );

		if ( $image && $attributes['linkImage'] ) {
			// The title or button already links to the item, so the image link is removed from the
			// tab order and accessibility tree.
			$linked = $button || ( $attributes['showTitle'] && '' !== $title );
			$image  = sprintf(
				'<a class="wp-block-galerio-carousel__image-link" href="%1$s"%2$s>%3$s</a>',
				esc_url( $url ),
				$linked ? ' tabindex="-1" aria-hidden="true"' : ' aria-label="' . esc_attr( wp_strip_all_tags( $title ) ) . '"',
				$image
			);
		}

		if ( $attributes['showTitle'] && '' !== $title ) {
			$level    = max( 1, min( 6, (int) $attributes['titleLevel'] ) );
			$text     = $button ? wp_kses_post( $title ) : sprintf( '<a href="%s">%s</a>', esc_url( $url ), wp_kses_post( $title ) );
			$caption .= sprintf( '<h%1$d class="wp-block-galerio-carousel__title">%2$s</h%1$d>', $level, $text );
		}

		if ( $attributes['showExcerpt'] && has_excerpt( $post ) ) {
			$caption .= '<p class="wp-block-galerio-carousel__excerpt">' . esc_html( wp_strip_all_tags( get_the_excerpt( $post ) ) ) . '</p>';
		}

		if ( $button ) {
			$caption .= sprintf(
				'<a class="wp-block-galerio-carousel__button wp-element-button" href="%1$s">%2$s<span class="screen-reader-text">: %3$s</span></a>',
				esc_url( $url ),
				esc_html( $attributes['buttonText'] ),
				esc_html( wp_strip_all_tags( $title ) )
			);
		}

		$nav = $attributes['showArrows'] && 'caption' === $attributes['arrowsPosition'] ? self::arrows() : '';

		if ( '' !== $caption || '' !== $nav ) {
			$caption = '<div class="wp-block-galerio-carousel__caption">' . $nav . $caption . '</div>';
		}

		return sprintf(
			'<div class="wp-block-galerio-carousel__slide%1$s">%2$s%3$s</div>',
			( $image ? ' has-image' : '' ) . self::status_class( $post ),
			$image,
			$caption
		);
	}

	/**
	 * Class marking an unpublished item's slide in previews.
	 *
	 * @param WP_Post $post Item.
	 * @return string Class with a leading space, or empty.
	 */
	private static function status_class( WP_Post $post ) {
		return 'publish' === $post->post_status ? '' : ' status-' . sanitize_html_class( $post->post_status );
	}

	/**
	 * Add arrows to the caption box of each card that has one, marked with the
	 * `galerio-card-caption` class.
	 *
	 * @param string $html  Slides.
	 * @param int    $count Set to the number of caption boxes found.
	 * @return string
	 */
	private static function with_caption_arrows( $html, &$count ) {
		$arrows = self::arrows();

		return preg_replace_callback(
			'/<[a-z]+\s(?:[^>]*\s)?class="(?:[^"]*\s)?galerio-card-caption(?:\s[^"]*)?"[^>]*>/',
			function ( $tag ) use ( $arrows ) {
				return $tag[0] . $arrows;
			},
			$html,
			-1,
			$count
		);
	}

	/**
	 * Previous and next buttons.
	 *
	 * @return string
	 */
	private static function arrows() {
		$icon = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="%s" fill="currentColor"/></svg>';

		return sprintf(
			'<div class="wp-block-galerio-carousel__nav"><button type="button" class="wp-block-galerio-carousel__prev" aria-label="%1$s">%2$s</button><button type="button" class="wp-block-galerio-carousel__next" aria-label="%3$s">%4$s</button></div>',
			esc_attr__( 'Previous slide', 'galerio-blocks' ),
			sprintf( $icon, 'M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z' ),
			esc_attr__( 'Next slide', 'galerio-blocks' ),
			sprintf( $icon, 'M10 6 8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z' )
		);
	}

	/**
	 * Wrapper classes for the block's options.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $arrows     Where the arrows are: "sides", "above", "caption" or empty.
	 * @return string[]
	 */
	private static function classes( $attributes, $arrows ) {
		$from_loop = 'loop' === $attributes['source'];
		$classes   = array(
			'is-source-' . ( $from_loop ? 'loop' : 'query' ),
			'is-transition-' . sanitize_html_class( $attributes['transition'] ),
		);

		if ( ! $from_loop && self::slide_part( $attributes ) ) {
			$classes[] = 'has-slide-part';
		} else {
			$classes[] = 'is-image-' . ( 'contain' === $attributes['imageFit'] ? 'contain' : 'cover' );
			$classes[] = 'is-position-' . str_replace( ' ', '-', self::position( $attributes['contentPosition'] ) );
		}

		if ( self::per_view( $attributes ) > 1 ) {
			$classes[] = 'has-several-in-view';
		}

		if ( $arrows ) {
			$classes[] = 'has-arrows-' . $arrows;
		}

		return $classes;
	}

	/**
	 * Wrapper custom properties.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function style( $attributes ) {
		$style = '--galerio-carousel-per-view:' . self::per_view( $attributes ) . ';';

		if ( preg_match( '/^\d+(\.\d+)?(px|em|rem|vh|svh|lvh|dvh|vw|%)$/', trim( $attributes['height'] ) ) ) {
			$style .= '--galerio-carousel-height:' . trim( $attributes['height'] ) . ';';
		}

		$gap = Gallery_Block::gap( $attributes, 'galerio/carousel' );

		if ( '' !== $gap ) {
			// Borders, the gap of the built-in slides, can't use percentages.
			$style .= '--galerio-carousel-gap:' . preg_replace( '/^([\d.]+)%$/', '$1cqi', $gap ) . ';';
		}

		return $style;
	}

	/**
	 * Motion settings and translated labels for view.js.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	private static function settings( $attributes ) {
		return array(
			'source'     => 'loop' === $attributes['source'] ? 'loop' : 'query',
			'transition' => sanitize_html_class( $attributes['transition'] ),
			'duration'   => max( 10, min( 60, (int) $attributes['duration'] ) ),
			'loop'       => (bool) $attributes['loop'],
			'autoplay'   => (bool) $attributes['autoplay'],
			'interval'   => max( 2000, min( 30000, (int) $attributes['interval'] ) ),
			'hoverPause' => in_array( $attributes['pauseOnHover'], array( 'controls', 'anywhere', 'never' ), true ) ? $attributes['pauseOnHover'] : 'controls',
			'perView'    => self::per_view( $attributes ),
			'labels'     => array(
				'role'  => __( 'slide', 'galerio-blocks' ),
				/* translators: %d: slide number. */
				'goTo'  => __( 'Go to slide %d', 'galerio-blocks' ),
				/* translators: 1: slide number, 2: number of slides. */
				'slide' => __( '%1$d of %2$d', 'galerio-blocks' ),
				'pause' => __( 'Pause the carousel', 'galerio-blocks' ),
				'play'  => __( 'Play the carousel', 'galerio-blocks' ),
			),
		);
	}

	/**
	 * Number of slides in view. Always 1 for fades.
	 *
	 * @param array $attributes Block attributes.
	 * @return int
	 */
	private static function per_view( $attributes ) {
		return 'fade' === $attributes['transition'] ? 1 : max( 1, min( 6, (int) $attributes['slidesPerView'] ) );
	}

	/**
	 * Validate a "vertical horizontal" content position, e.g. "bottom right".
	 *
	 * @param string $position Position from the block.
	 * @return string
	 */
	private static function position( $position ) {
		$parts = explode( ' ', strtolower( trim( (string) $position ) ) );

		if ( 2 === count( $parts ) && in_array( $parts[0], array( 'top', 'center', 'bottom' ), true ) && in_array( $parts[1], array( 'left', 'center', 'right' ), true ) ) {
			return $parts[0] . ' ' . $parts[1];
		}

		return 'bottom right';
	}

	/**
	 * Fill in missing attributes with their defaults.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	private static function with_defaults( $attributes ) {
		$defaults = array();
		$type     = \WP_Block_Type_Registry::get_instance()->get_registered( 'galerio/carousel' );

		if ( $type ) {
			foreach ( $type->attributes as $name => $schema ) {
				if ( array_key_exists( 'default', $schema ) ) {
					$defaults[ $name ] = $schema['default'];
				}
			}
		}

		return wp_parse_args( (array) $attributes, $defaults );
	}

	/**
	 * Whether the block is being rendered for the editor.
	 *
	 * @return bool
	 */
	private static function in_editor() {
		return wp_is_serving_rest_request() && current_user_can( 'edit_posts' );
	}
}
