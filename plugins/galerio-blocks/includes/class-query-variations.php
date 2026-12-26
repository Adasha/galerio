<?php
/**
 * Query Loop variations for Galerio's content types.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Query Loop variations for works, creators, collections and exhibitions.
 *
 * The variations are core Query Loops with a starting layout. The
 * `galerioStatus` (exhibition dates) and `galerioAvailability` (works, while the
 * catalogue is on) query keys are applied server-side.
 */
final class Query_Variations {

	/**
	 * Exhibition date filters.
	 */
	const STATUSES = array( 'current-upcoming', 'current', 'upcoming', 'past' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'query_vars' ), 10, 2 );
	}

	/**
	 * Enqueue the script that keeps a list's settings when its design changes, and
	 * the variations script with the site's type names.
	 */
	public static function editor_assets() {
		wp_enqueue_script(
			'galerio-query-card-patterns',
			plugins_url( 'assets/js/query-card-patterns.js', GALERIO_BLOCKS_FILE ),
			array( 'wp-block-editor', 'wp-blocks', 'wp-data' ),
			GALERIO_BLOCKS_VERSION,
			true
		);

		if ( ! function_exists( 'galerio_expand_names' ) ) {
			return;
		}

		wp_enqueue_script(
			'galerio-query-variations',
			plugins_url( 'assets/js/query-variations.js', GALERIO_BLOCKS_FILE ),
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			GALERIO_BLOCKS_VERSION,
			true
		);
		wp_set_script_translations( 'galerio-query-variations', 'galerio-blocks', GALERIO_BLOCKS_DIR . 'languages' );

		wp_add_inline_script(
			'galerio-query-variations',
			'window.galerioQueryVariations = ' . wp_json_encode(
				array(
					'names'        => array(
						/* translators: %s: the site's name for a content type, such as "Works". */
						'works'       => sprintf( __( 'Galerio %s', 'galerio-blocks' ), galerio_expand_names( '{Works}' ) ),
						/* translators: %s: the site's name for a content type, such as "Works". */
						'profiles'    => sprintf( __( 'Galerio %s', 'galerio-blocks' ), galerio_expand_names( '{Profiles}' ) ),
						/* translators: %s: the site's name for a content type, such as "Works". */
						'collections' => sprintf( __( 'Galerio %s', 'galerio-blocks' ), galerio_expand_names( '{Collections}' ) ),
						/* translators: %s: the site's name for collections, in lower case, e.g. "exhibitions". */
						'exhibitions' => sprintf( __( 'Galerio current and upcoming %s', 'galerio-blocks' ), galerio_expand_names( '{collections}' ) ),
					),
					'cards'        => self::cards(),
					// Availability filter, while the catalogue is on.
					'availability' => self::has_catalogue() ? \Galerio\Core\Catalogue\Catalogue::filters() : (object) array(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The theme's card template parts for Galerio's types, e.g. card-work.
	 *
	 * @return array Post type => part slug, for types that have one.
	 */
	public static function cards() {
		$cards = array();

		foreach ( array( 'galerio_work', 'galerio_profile', 'galerio_collection', 'galerio_article' ) as $post_type ) {
			$slug = 'card-' . substr( $post_type, strlen( 'galerio_' ) );

			if ( get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' ) ) {
				$cards[ $post_type ] = $slug;
			}
		}

		return $cards;
	}

	/**
	 * Apply the date and availability filters to a Query Loop.
	 *
	 * @param array    $query Query arguments.
	 * @param WP_Block $block Post Template block inside the Query Loop.
	 * @return array
	 */
	public static function query_vars( $query, $block ) {
		if ( ! function_exists( 'galerio_fields' ) ) {
			return $query;
		}

		$status       = isset( $block->context['query']['galerioStatus'] ) ? $block->context['query']['galerioStatus'] : '';
		$availability = isset( $block->context['query']['galerioAvailability'] ) ? $block->context['query']['galerioAvailability'] : '';

		if ( in_array( $status, self::STATUSES, true ) ) {
			$query = array_merge( $query, self::status_args( $status ) );
		}

		if ( $availability && self::has_catalogue() ) {
			$args = \Galerio\Core\Catalogue\Catalogue::query_args( $availability );

			if ( $args ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by availability is the point.
				$query['meta_query'] = empty( $query['meta_query'] )
					? $args['meta_query']
					: array(
						'relation' => 'AND',
						$query['meta_query'],
						$args['meta_query'],
					);
			}
		}

		return $query;
	}

	/**
	 * Whether Galerio Core's catalogue is available and on.
	 *
	 * @return bool
	 */
	private static function has_catalogue() {
		return class_exists( '\\Galerio\\Core\\Catalogue\\Catalogue' ) && \Galerio\Core\Catalogue\Catalogue::enabled();
	}

	/**
	 * Query arguments for collections with a status.
	 *
	 * Current and upcoming collections are ordered by opening date, ascending;
	 * past ones by closing date, descending.
	 *
	 * @param string $status One of STATUSES.
	 * @return array
	 */
	public static function status_args( $status ) {
		$start = galerio_fields()->get( 'collection.start_date' )->source;
		$end   = galerio_fields()->get( 'collection.end_date' )->source;
		$today = Exhibitions::today();

		// Older sites may store an empty date as "0000-00-00".
		$empty     = array( '', '0000-00-00' );
		$has_start = array(
			'key'     => $start,
			'value'   => $empty,
			'compare' => 'NOT IN',
		);
		$not_ended = array(
			'relation' => 'OR',
			array(
				'key'     => $end,
				'value'   => $today,
				'compare' => '>=',
				'type'    => 'DATE',
			),
			array(
				'key'     => $end,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => $end,
				'value'   => $empty,
				'compare' => 'IN',
			),
		);
		$started   = array(
			'key'     => $start,
			'value'   => $today,
			'compare' => '<=',
			'type'    => 'DATE',
		);
		$upcoming  = array(
			'key'     => $start,
			'value'   => $today,
			'compare' => '>',
			'type'    => 'DATE',
		);

		switch ( $status ) {
			case 'current':
				$meta = array( $has_start, $started, $not_ended );
				break;
			case 'upcoming':
				$meta = array( $upcoming );
				break;
			case 'past':
				$meta = array(
					array(
						'key'     => $end,
						'value'   => $today,
						'compare' => '<',
						'type'    => 'DATE',
					),
					array(
						'key'     => $end,
						'value'   => $empty,
						'compare' => 'NOT IN',
					),
				);
				break;
			default:
				$meta = array( $has_start, $not_ended );
		}

		return array(
			'post_type'  => 'galerio_collection',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by date is the point.
			'meta_query' => array_merge( array( 'relation' => 'AND' ), $meta ),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordering by date.
			'meta_key'   => 'past' === $status ? $end : $start,
			'orderby'    => 'meta_value',
			'order'      => 'past' === $status ? 'DESC' : 'ASC',
		);
	}
}
