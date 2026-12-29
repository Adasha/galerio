<?php
/**
 * Ability: find items.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Abilities;

use Galerio\Core\Archives\Archives;
use Galerio\Core\Catalogue\Catalogue;
use WP_Error;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * `galerio/items-query`: finds published items of a type by their details.
 *
 * Input follows core/content-query. Filters that don't apply to the type are
 * refused, as ignoring them would return more than was asked for.
 */
final class Items_Query {

	/**
	 * Fields returned for each item in the results.
	 */
	const SUMMARY = array(
		'galerio_work'       => array( 'creator', 'date_label', 'medium', 'availability', 'price_label' ),
		'galerio_profile'    => array( 'lifespan_label', 'nationality', 'is_collective' ),
		'galerio_collection' => array( 'start_date', 'end_date', 'location' ),
		'galerio_article'    => array( 'authors' ),
	);

	/**
	 * Filters that apply to one type.
	 */
	const ONLY = array(
		'creator'      => 'galerio_work',
		'year_from'    => 'galerio_work',
		'year_to'      => 'galerio_work',
		'availability' => 'galerio_work',
		'when'         => 'galerio_collection',
	);

	/**
	 * Default and largest page size.
	 */
	const PER_PAGE = array( 10, 100 );

	/**
	 * Registration arguments.
	 *
	 * @return array
	 */
	public static function definition() {
		return array(
			'label'            => __( 'Find Galerio items', 'galerio-core' ),
			'description'      => __( 'Finds published works, profiles, collections or articles by text, terms and details such as creator, year or exhibition status. Returns a page of short results. Use galerio/item-get for all the details of one. To find a creator’s works, first find their profile’s ID.', 'galerio-core' ),
			'input_schema'     => self::input_schema(),
			'output_schema'    => array(
				'type'       => 'object',
				'properties' => array(
					'items'      => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => Abilities::identity_schema() + array(
								'excerpt' => array( 'type' => 'string' ),
								'fields'  => array(
									'type'        => 'object',
									'description' => __( 'The main fields of the type. Empty ones are left out.', 'galerio-core' ),
								),
							),
						),
					),
					'pagination' => array(
						'type'       => 'object',
						'properties' => array(
							'total'       => array( 'type' => 'integer' ),
							'total_pages' => array( 'type' => 'integer' ),
						),
					),
				),
			),
			'execute_callback' => array( __CLASS__, 'execute' ),
		);
	}

	/**
	 * Input schema.
	 *
	 * @return array
	 */
	private static function input_schema() {
		$types      = array_keys( Abilities::types() );
		$taxonomies = array();
		$sorts      = array();

		foreach ( $types as $type ) {
			foreach ( array_filter( Archives::filters( $type ), 'taxonomy_exists' ) as $taxonomy ) {
				$taxonomies[ $taxonomy ] = array(
					'type'        => 'string',
					'minLength'   => 1,
					'description' => get_taxonomy( $taxonomy )->labels->name,
				);
			}
			$sorts += Archives::sorts( $type );
		}

		$where = array(
			'type'      => array(
				'type'        => 'string',
				'enum'        => $types,
				/* translators: %s: list of types with the site's names for them. */
				'description' => sprintf( __( 'Content type. This site’s names: %s.', 'galerio-core' ), Abilities::type_names() ),
			),
			'search'    => array(
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 200,
				'description' => __( 'Words to find in the title, text, fields, terms and names of related profiles. Every word must match. A leading minus excludes a word.', 'galerio-core' ),
			),
			'terms'     => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $taxonomies,
				'description'          => __( 'Terms by taxonomy, each as a slug or name. Includes the items of child terms. An unknown term returns an error that lists the available ones.', 'galerio-core' ),
			),
			'creator'   => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'Works only: ID of the creator’s galerio_profile item.', 'galerio-core' ),
			),
			'year_from' => array(
				'type'        => 'integer',
				'description' => __( 'Works only: made in this year or later. Negative for BCE.', 'galerio-core' ),
			),
			'year_to'   => array(
				'type'        => 'integer',
				'description' => __( 'Works only: made in this year or earlier. Negative for BCE.', 'galerio-core' ),
			),
			'when'      => array(
				'type'        => 'string',
				'enum'        => array_keys( Archives::statuses( 'galerio_collection' ) ),
				'description' => __( 'Collections only: status today, by start and end date.', 'galerio-core' ),
			),
		);

		if ( Catalogue::enabled() ) {
			$where['availability'] = array(
				'type'        => 'string',
				'enum'        => array_keys( Catalogue::filters() ),
				'description' => __( 'Works only: availability.', 'galerio-core' ),
			);
		}

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'where' ),
			'properties'           => array(
				'where'      => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'type' ),
					'properties'           => $where,
					'description'          => __( 'The items to find. They must match every filter given.', 'galerio-core' ),
				),
				'sort'       => array(
					'type'        => 'string',
					'enum'        => array_values(
						array_filter(
							array_keys( $sorts ),
							function ( $sort ) {
								return (bool) Archives::sort_args( $sort );
							}
						)
					),
					'description' => __( 'Order. Defaults to best match when searching, otherwise newest, by date added. The year orders are for works, by year made, and the start orders for collections, by start date.', 'galerio-core' ),
				),
				'pagination' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => self::PER_PAGE[1],
							/* translators: %d: number of items. */
							'description' => sprintf( __( 'Items per page. Defaults to %d.', 'galerio-core' ), self::PER_PAGE[0] ),
						),
					),
				),
			),
		);
	}

	/**
	 * Find items.
	 *
	 * @param mixed $input Input, validated against the schema.
	 * @return array|WP_Error
	 */
	public static function execute( $input ) {
		$input = rest_sanitize_object( $input );
		$where = rest_sanitize_object( isset( $input['where'] ) ? $input['where'] : array() );
		$paged = rest_sanitize_object( isset( $input['pagination'] ) ? $input['pagination'] : array() );
		$type  = isset( $where['type'] ) ? $where['type'] : '';
		$sort  = isset( $input['sort'] ) ? $input['sort'] : '';

		if ( ! isset( Abilities::types()[ $type ] ) ) {
			return self::invalid( __( 'Unknown content type.', 'galerio-core' ) );
		}

		foreach ( self::ONLY as $filter => $only ) {
			if ( isset( $where[ $filter ] ) && $only !== $type ) {
				/* translators: 1: filter name, 2: post type. */
				return self::invalid( sprintf( __( 'The filter %1$s only applies to %2$s.', 'galerio-core' ), $filter, $only ) );
			}
		}

		if ( '' === $sort ) {
			$sort = isset( $where['search'] ) ? 'relevance' : 'newest';
		} elseif ( ! isset( Archives::sorts( $type )[ $sort ] ) ) {
			/* translators: 1: sort order, 2: post type. */
			return self::invalid( sprintf( __( 'The order %1$s does not apply to %2$s.', 'galerio-core' ), $sort, $type ) );
		}

		$page = isset( $paged['page'] ) ? max( 1, (int) $paged['page'] ) : 1;
		$args = array(
			'post_type'           => $type,
			'post_status'         => 'publish',
			// A search would reveal protected text.
			'has_password'        => false,
			'posts_per_page'      => isset( $paged['per_page'] ) ? min( self::PER_PAGE[1], max( 1, (int) $paged['per_page'] ) ) : self::PER_PAGE[0],
			'paged'               => $page,
			'ignore_sticky_posts' => true,
			'galerio_tiebreak'    => true,
		) + Archives::sort_args( $sort );

		if ( isset( $where['search'] ) ) {
			$args['s']              = (string) $where['search'];
			$args['galerio_search'] = $type;
		}

		foreach ( array( 'terms', 'works' ) as $part ) {
			$more = 'terms' === $part ? self::term_args( $where, $type ) : self::work_args( $where );

			if ( is_wp_error( $more ) ) {
				return $more;
			}

			$args += $more;
		}

		if ( isset( $where['when'] ) ) {
			$args['galerio_when'] = $where['when'];
		}

		$query = new WP_Query( $args );

		// WordPress doesn't count the items when a page has none.
		if ( ! $query->posts && 1 < $page ) {
			return self::invalid( __( 'There is no such page of results.', 'galerio-core' ) );
		}

		$items = array();

		foreach ( $query->posts as $post ) {
			$items[] = Abilities::identity( $post ) + array(
				'excerpt' => Abilities::plain( $post->post_excerpt ),
				'fields'  => Abilities::fields( $post, self::SUMMARY[ $type ] ),
			);
		}

		return array(
			'items'      => $items,
			'pagination' => array(
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			),
		);
	}

	/**
	 * Query arguments for the term filters.
	 *
	 * @param array  $where Filters.
	 * @param string $type  Post type.
	 * @return array|WP_Error
	 */
	private static function term_args( array $where, $type ) {
		$tax_query = array();

		foreach ( rest_sanitize_object( isset( $where['terms'] ) ? $where['terms'] : array() ) as $taxonomy => $name ) {
			if ( ! in_array( $taxonomy, Archives::filters( $type ), true ) ) {
				/* translators: 1: taxonomy, 2: post type. */
				return self::invalid( sprintf( __( 'The taxonomy %1$s does not apply to %2$s.', 'galerio-core' ), $taxonomy, $type ) );
			}

			$term = get_term_by( 'slug', $name, $taxonomy );
			$term = $term ? $term : get_term_by( 'name', $name, $taxonomy );

			if ( ! $term ) {
				$names = get_terms(
					array(
						'taxonomy' => $taxonomy,
						'fields'   => 'names',
						'orderby'  => 'count',
						'order'    => 'DESC',
						'number'   => 50,
					)
				);

				return self::invalid(
					sprintf(
						/* translators: 1: term, 2: taxonomy, 3: list of terms. */
						__( 'There is no term “%1$s” in %2$s. Most used: %3$s.', 'galerio-core' ),
						$name,
						$taxonomy,
						Abilities::plain( implode( ', ', $names ) )
					)
				);
			}

			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'terms'    => array( $term->term_id ),
			);
		}

		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering by term is the point.
		return $tax_query ? array( 'tax_query' => $tax_query ) : array();
	}

	/**
	 * Query arguments for the filters on works.
	 *
	 * @param array $where Filters.
	 * @return array|WP_Error
	 */
	private static function work_args( array $where ) {
		$args = array();
		$meta = array();

		if ( isset( $where['creator'] ) ) {
			$creator = (int) $where['creator'];

			if ( 'galerio_profile' !== get_post_type( $creator ) || 'publish' !== get_post_status( $creator ) ) {
				/* translators: %d: ID. */
				return self::invalid( sprintf( __( 'There is no published galerio_profile with the ID %d.', 'galerio-core' ), $creator ) );
			}

			$meta[] = array(
				'key'   => galerio_fields()->get( 'work.creator' )->source,
				'value' => (string) $creator,
			);
		}

		if ( isset( $where['availability'] ) ) {
			$available = Catalogue::query_args( $where['availability'] );

			if ( ! $available ) {
				return self::invalid( __( 'Unknown availability.', 'galerio-core' ) );
			}

			$meta = array_merge( $meta, $available['meta_query'] );
		}

		if ( $meta ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by field is the point.
			$args['meta_query'] = $meta;
		}

		if ( isset( $where['year_from'] ) || isset( $where['year_to'] ) ) {
			$from = isset( $where['year_from'] ) ? (int) $where['year_from'] : null;
			$to   = isset( $where['year_to'] ) ? (int) $where['year_to'] : null;

			if ( null !== $from && null !== $to && $from > $to ) {
				return self::invalid( __( 'The filter year_from is later than year_to.', 'galerio-core' ) );
			}

			$args['galerio_years'] = array( $from, $to );
		}

		return $args;
	}

	/**
	 * Error for input that can't be used.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function invalid( $message ) {
		return new WP_Error( 'galerio_invalid_query', $message, array( 'status' => 400 ) );
	}
}
