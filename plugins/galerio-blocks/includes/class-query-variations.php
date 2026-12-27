<?php
/**
 * The Galerio List, a Query Loop variation.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Galerio List: a core Query Loop with a starting layout, for any
 * content type.
 *
 * The `galerioStatus` (collections' dates) and `galerioAvailability` (works,
 * while the catalogue is on) query keys are applied server-side. Each applies to
 * its own content type only, as the editor keeps it when the type changes.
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
	 * the Galerio List's script.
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
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			GALERIO_BLOCKS_VERSION,
			true
		);
		wp_set_script_translations( 'galerio-query-variations', 'galerio-blocks', GALERIO_BLOCKS_DIR . 'languages' );

		wp_add_inline_script(
			'galerio-query-variations',
			'window.galerioQueryVariations = ' . wp_json_encode(
				array(
					// The site's names for its types, to find the list by.
					'keywords'     => array(
						galerio_expand_names( '{Works}' ),
						galerio_expand_names( '{Profiles}' ),
						galerio_expand_names( '{Collections}' ),
						galerio_expand_names( '{Articles}' ),
					),
					'cards'        => self::cards(),
					// Availability filter, while the catalogue is on.
					'availability' => (object) self::availability(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The theme's card template parts for Galerio's types, e.g. card-work.
	 *
	 * @return array Post type => part slug, for types that have one, and `default`
	 *               for other types.
	 */
	public static function cards() {
		$cards = array();
		$parts = array(
			'galerio_work'       => 'card-work',
			'galerio_profile'    => 'card-profile',
			'galerio_collection' => 'card-collection',
			'galerio_article'    => 'card-article',
			'default'            => 'card',
		);

		foreach ( $parts as $post_type => $slug ) {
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

		$settings     = isset( $block->context['query'] ) ? $block->context['query'] : array();
		$post_type    = isset( $settings['postType'] ) ? $settings['postType'] : '';
		$status       = 'galerio_collection' === $post_type && isset( $settings['galerioStatus'] ) ? $settings['galerioStatus'] : '';
		$availability = 'galerio_work' === $post_type && isset( $settings['galerioAvailability'] ) ? $settings['galerioAvailability'] : '';

		if ( in_array( $status, self::STATUSES, true ) ) {
			$query = array_merge( $query, self::status_args( $status ) );
		}

		if ( $availability ) {
			$args = self::availability_args( $availability );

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
	 * Availability filters for works. Requires Galerio Core's catalogue.
	 *
	 * @return array<string, string> Value => label. Empty while the catalogue is off.
	 */
	public static function availability() {
		return self::has_catalogue() ? \Galerio\Core\Catalogue\Catalogue::filters() : array();
	}

	/**
	 * Query for works with an availability.
	 *
	 * @param string $availability Key from availability().
	 * @return array A meta_query, or empty for another value.
	 */
	public static function availability_args( $availability ) {
		return self::has_catalogue() ? \Galerio\Core\Catalogue\Catalogue::query_args( $availability ) : array();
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
