<?php
/**
 * Filtering, sorting and page sizes for archive pages.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Archives;

use Galerio\Core\Fields\Date_Words;
use Galerio\Core\Catalogue\Catalogue;
use Galerio\Core\Fields\Registry;
use Galerio\Core\Settings\Features;
use WP_Block;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Filtering, sorting, search and page size for content type archives.
 *
 * State is held in the URL, e.g. /works/?medium=oil&sort=title, and works
 * without JavaScript. Keys are the taxonomy names without "galerio_", "q" for
 * search, "sort", "type" (individual or collective) for profiles while
 * collective fields are shown, and "when" (current, upcoming, past or undated)
 * for collections. They apply to the main query, so Query Loops that inherit it
 * follow. Filtered, searched and sorted pages are noindex. Term pages support
 * sorting only.
 *
 * Search extends WordPress's own through posts_search to public text fields,
 * term names and related profiles' names (see search_fields()). Every word must
 * match; a leading "-" excludes a word. Stored values are queried without an
 * index, which suits up to a few thousand items. WordPress's "s" parameter is
 * not used because it would load the search results template.
 *
 * Extend with galerio_archive_filters (taxonomies), galerio_archive_sorts and
 * the galerio_archive_sort action (orders), and galerio_archive_search_fields
 * (search).
 *
 * The `galerio/archive-filters` block renders the controls.
 */
final class Archives {

	/**
	 * Page size option: post type => items per page, 0 for the WordPress
	 * setting.
	 */
	const PER_PAGE_OPTION = 'galerio_settings_per_page';

	/**
	 * URL key for sorting.
	 */
	const SORT = 'sort';

	/**
	 * URL key for searching.
	 */
	const SEARCH = 'q';

	/**
	 * URL key for individuals or collectives.
	 */
	const TYPE = 'type';

	/**
	 * URL key for collections by date.
	 */
	const WHEN = 'when';

	/**
	 * Maximum search length, in characters.
	 */
	const MAX_SEARCH = 100;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'query' ) );
		add_filter( 'posts_search', array( __CLASS__, 'search_sql' ), 10, 2 );
		add_filter( 'posts_orderby', array( __CLASS__, 'tiebreak' ), 10, 2 );
		add_filter( 'posts_orderby', array( __CLASS__, 'year_order' ), 11, 2 );
		add_filter( 'posts_orderby', array( __CLASS__, 'start_order' ), 11, 2 );
		add_filter( 'posts_where', array( __CLASS__, 'when_sql' ), 10, 2 );
		add_filter( 'posts_where', array( __CLASS__, 'years_sql' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'render_block_core/query-no-results', array( __CLASS__, 'no_results' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Register the block from its metadata.
	 */
	public static function register() {
		register_block_type(
			GALERIO_CORE_DIR . 'blocks/archive-filters',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Galerio post type of an archive query.
	 *
	 * @param WP_Query $query Query.
	 * @return string Post type, or empty.
	 */
	private static function archive_type( WP_Query $query ) {
		foreach ( Registry::OBJECTS as $object => $post_type ) {
			if ( 'attachment' !== $object && $query->is_post_type_archive( $post_type ) ) {
				return $post_type;
			}
		}

		return '';
	}

	/**
	 * Whether a query is a Galerio taxonomy's term page.
	 *
	 * @param WP_Query $query Query.
	 * @return bool
	 */
	private static function is_term_page( WP_Query $query ) {
		if ( ! $query->is_tax() ) {
			return false;
		}

		$term = $query->get_queried_object();

		return $term && isset( $term->taxonomy ) && in_array( $term->taxonomy, self::taxonomies(), true );
	}

	/**
	 * Galerio's public taxonomies.
	 *
	 * @return string[]
	 */
	private static function taxonomies() {
		return array_values(
			array_filter(
				get_taxonomies( array( 'public' => true ) ),
				function ( $taxonomy ) {
					return 0 === strpos( $taxonomy, 'galerio_' );
				}
			)
		);
	}

	/**
	 * Taxonomies available as filters on a type's archive.
	 *
	 * @param string $post_type Post type.
	 * @return array<string, string> URL key => taxonomy.
	 */
	public static function filters( $post_type ) {
		$filters = array();

		foreach ( self::taxonomies() as $taxonomy ) {
			if ( is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				$filters[ substr( $taxonomy, strlen( 'galerio_' ) ) ] = $taxonomy;
			}
		}

		// Most specific first.
		$order = array_flip( array( 'medium', 'role', 'collection_category', 'article_category', 'label', 'group' ) );
		uksort(
			$filters,
			function ( $a, $b ) use ( $order ) {
				return ( isset( $order[ $a ] ) ? $order[ $a ] : 99 ) - ( isset( $order[ $b ] ) ? $order[ $b ] : 99 );
			}
		);

		/**
		 * Filters the taxonomies available on a Galerio archive.
		 *
		 * @param array<string, string> $filters   URL key => taxonomy.
		 * @param string                $post_type Post type.
		 */
		return (array) apply_filters( 'galerio_archive_filters', $filters, $post_type );
	}

	/**
	 * Kinds of profile available as a filter.
	 *
	 * @param string $post_type Post type, or empty for a term page.
	 * @return array<string, string> URL value => label. Empty for other types, and while
	 *                               collective fields are hidden.
	 */
	public static function kinds( $post_type ) {
		if ( 'galerio_profile' !== $post_type || ! Features::enabled( 'show_collective_fields' ) ) {
			return array();
		}

		return array(
			'individual' => __( 'Individuals', 'galerio-core' ),
			'collective' => __( 'Collectives', 'galerio-core' ),
		);
	}

	/**
	 * Meta query for a kind of profile. Unmarked profiles are individuals.
	 *
	 * @param string $type Key from kinds().
	 * @return array
	 */
	private static function kind_query( $type ) {
		$key = galerio_fields()->get( 'profile.is_collective' )->source;

		if ( 'collective' === $type ) {
			return array(
				'key'   => $key,
				'value' => '1',
			);
		}

		return array(
			'relation' => 'OR',
			array(
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => $key,
				'value'   => '1',
				'compare' => '!=',
			),
		);
	}

	/**
	 * Whether a type has published items of every kind.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function has_kinds( $post_type ) {
		$types = self::kinds( $post_type );

		foreach ( array_keys( $types ) as $type ) {
			$found = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => 1,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Stops at the first item.
					'meta_query'     => array( self::kind_query( $type ) ),
				)
			);

			if ( ! $found ) {
				return false;
			}
		}

		return (bool) $types;
	}

	/**
	 * Date statuses available as a filter.
	 *
	 * @param string $post_type Post type, or empty for a term page.
	 * @return array<string, string> URL value => label. Empty for other types.
	 */
	public static function statuses( $post_type ) {
		if ( 'galerio_collection' !== $post_type ) {
			return array();
		}

		return array(
			'current'  => _x( 'On now', 'exhibition status', 'galerio-core' ),
			'upcoming' => _x( 'Upcoming', 'exhibition status', 'galerio-core' ),
			'past'     => _x( 'Past', 'exhibition status', 'galerio-core' ),
			'undated'  => _x( 'Undated', 'exhibition status', 'galerio-core' ),
		);
	}

	/**
	 * Date statuses with published items.
	 *
	 * @param string $post_type Post type, or empty for a term page.
	 * @return array<string, string> Value of statuses(), without unused ones.
	 */
	private static function statuses_in_use( $post_type ) {
		return array_filter(
			self::statuses( $post_type ),
			function ( $status ) use ( $post_type ) {
				return (bool) get_posts(
					array(
						'post_type'        => $post_type,
						'post_status'      => 'publish',
						'fields'           => 'ids',
						'posts_per_page'   => 1,
						'galerio_when'     => $status,
						// Needed for when_sql().
						'suppress_filters' => false,
					)
				);
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * SQL for a collection's date, as "Y-m-d", or NULL without one.
	 *
	 * @param string $key Field key, such as "collection.start_date".
	 * @return string
	 */
	private static function date_sql( $key ) {
		global $wpdb;

		// Older sites may store an empty date as "0000-00-00".
		return $wpdb->prepare(
			"(SELECT MAX(LEFT(galerio_d.meta_value, 10)) FROM {$wpdb->postmeta} galerio_d WHERE galerio_d.post_id = {$wpdb->posts}.ID AND galerio_d.meta_key = %s AND galerio_d.meta_value <> '' AND galerio_d.meta_value NOT LIKE %s)",
			galerio_fields()->get( $key )->source,
			$wpdb->esc_like( '0000-00-00' ) . '%'
		);
	}

	/**
	 * Limit a query to collections with a date status.
	 *
	 * Each collection has exactly one status. Without an end date it stays
	 * current; with only an end date it is current until then.
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function when_sql( $where, $query ) {
		global $wpdb;

		$status = $query->get( 'galerio_when' );

		if ( ! is_string( $status ) || ! isset( self::statuses( 'galerio_collection' )[ $status ] ) ) {
			return $where;
		}

		$start = self::date_sql( 'collection.start_date' );
		$end   = self::date_sql( 'collection.end_date' );

		/** This filter is documented in plugins/galerio-blocks/includes/class-exhibitions.php */
		$today = (string) apply_filters( 'galerio_exhibition_today', wp_date( 'Y-m-d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in date_sql().
		return $where . $wpdb->prepare(
			" AND (CASE
				WHEN $start > %s THEN 'upcoming'
				WHEN $end < %s THEN 'past'
				WHEN COALESCE($start, $end) IS NULL THEN 'undated'
				ELSE 'current'
			END) = %s",
			$today,
			$today,
			$status
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Post type of a term page, when its taxonomy has only one.
	 *
	 * @return string Post type, or empty.
	 */
	private static function term_page_type() {
		$term     = get_queried_object();
		$taxonomy = $term instanceof \WP_Term ? get_taxonomy( $term->taxonomy ) : false;

		return $taxonomy && 1 === count( $taxonomy->object_type ) ? (string) reset( $taxonomy->object_type ) : '';
	}

	/**
	 * Available archive sort orders. The first is the default: relevance while
	 * searching, otherwise date added.
	 *
	 * Labels for types other than articles state that the date is when the item
	 * was added to the site.
	 *
	 * @param string $post_type Post type, or empty for a term page.
	 * @param bool   $searching Whether the archive is being searched.
	 * @return array<string, string> Key => label.
	 */
	public static function sorts( $post_type, $searching = false ) {
		$sorts = $searching ? array( 'relevance' => __( 'Best match', 'galerio-core' ) ) : array();

		$only = $post_type ? $post_type : self::term_page_type();

		$sorts += 'galerio_article' === $only
			? array(
				'newest' => __( 'Newest first', 'galerio-core' ),
				'oldest' => __( 'Oldest first', 'galerio-core' ),
			)
			: array(
				'newest' => __( 'Recently added', 'galerio-core' ),
				'oldest' => __( 'First added', 'galerio-core' ),
			);

		$sorts['title'] = 'galerio_profile' === $only
			? __( 'Name, A to Z', 'galerio-core' )
			: __( 'Title, A to Z', 'galerio-core' );

		if ( 'galerio_work' === $post_type ) {
			$sorts['year_oldest'] = __( 'Year made, oldest to newest', 'galerio-core' );
			$sorts['year']        = __( 'Year made, newest to oldest', 'galerio-core' );
		}

		if ( 'galerio_collection' === $post_type ) {
			$sorts['start_oldest'] = __( 'Start date, oldest to newest', 'galerio-core' );
			$sorts['start']        = __( 'Start date, newest to oldest', 'galerio-core' );
		}

		/**
		 * Filters the sort orders of a Galerio archive.
		 *
		 * The first is the default and uses WordPress's own order. Apply custom
		 * orders with the galerio_archive_sort action.
		 *
		 * @param array<string, string> $sorts     URL key => label.
		 * @param string                $post_type Post type, or empty for a term page.
		 * @param bool                  $searching Whether the archive is being searched.
		 */
		return (array) apply_filters( 'galerio_archive_sorts', $sorts, $post_type, $searching );
	}

	/**
	 * Validated filters, search and sort from the URL.
	 *
	 * @param string $post_type Post type, or empty for a term page.
	 * @return array{terms: array<string, \WP_Term>, type: string, when: string, search: string, sort: string}
	 */
	public static function current( $post_type ) {
		$terms = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters in the address.
		foreach ( $post_type ? self::filters( $post_type ) : array() as $key => $taxonomy ) {
			$slug = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_title( wp_unslash( $_GET[ $key ] ) ) : '';
			$term = '' !== $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;

			if ( $term ) {
				$terms[ $key ] = $term;
			}
		}

		$search = $post_type && isset( $_GET[ self::SEARCH ] ) && is_string( $_GET[ self::SEARCH ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ self::SEARCH ] ) ) ) : '';
		$search = mb_substr( $search, 0, self::MAX_SEARCH );
		$type   = isset( $_GET[ self::TYPE ] ) && is_string( $_GET[ self::TYPE ] ) ? sanitize_key( wp_unslash( $_GET[ self::TYPE ] ) ) : '';
		$when   = isset( $_GET[ self::WHEN ] ) && is_string( $_GET[ self::WHEN ] ) ? sanitize_key( wp_unslash( $_GET[ self::WHEN ] ) ) : '';
		$sort   = isset( $_GET[ self::SORT ] ) && is_string( $_GET[ self::SORT ] ) ? sanitize_key( wp_unslash( $_GET[ self::SORT ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return array(
			'terms'  => $terms,
			'type'   => isset( self::kinds( $post_type )[ $type ] ) ? $type : '',
			'when'   => isset( self::statuses( $post_type )[ $when ] ) ? $when : '',
			'search' => $search,
			'sort'   => isset( self::sorts( $post_type, '' !== $search )[ $sort ] ) ? $sort : '',
		);
	}

	/**
	 * Number of filters, searches and sorts in use.
	 *
	 * @param array $current Value from current().
	 * @return int
	 */
	private static function active( array $current ) {
		return count( $current['terms'] ) + ( '' !== $current['type'] ? 1 : 0 ) + ( '' !== $current['when'] ? 1 : 0 ) + ( '' !== $current['search'] ? 1 : 0 ) + ( '' !== $current['sort'] ? 1 : 0 );
	}

	/**
	 * Whether any filter key is in the URL, including empty ones such as
	 * "?sort=".
	 *
	 * @param string $post_type Post type, or empty for a term page.
	 * @return bool
	 */
	private static function used( $post_type ) {
		$keys = $post_type ? array_keys( self::filters( $post_type ) ) : array();

		if ( self::kinds( $post_type ) ) {
			$keys[] = self::TYPE;
		}

		if ( self::statuses( $post_type ) ) {
			$keys[] = self::WHEN;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters in the address.
		return (bool) array_intersect( array_merge( $keys, array( self::SEARCH, self::SORT ) ), array_keys( $_GET ) );
	}

	/**
	 * Items per page for a type's archive.
	 *
	 * @param string $post_type Post type.
	 * @return int 0 for the WordPress setting.
	 */
	public static function per_page( $post_type ) {
		$sizes = (array) get_option( self::PER_PAGE_OPTION, array() );

		return isset( $sizes[ $post_type ] ) ? absint( $sizes[ $post_type ] ) : 0;
	}

	/**
	 * Apply page size, filters and sort to an archive's main query.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function query( WP_Query $query ) {
		if ( is_admin() || ! $query->is_main_query() || $query->is_feed() ) {
			return;
		}

		$post_type = self::archive_type( $query );

		if ( ! $post_type && ! self::is_term_page( $query ) ) {
			return;
		}

		if ( $post_type && self::per_page( $post_type ) ) {
			$query->set( 'posts_per_page', self::per_page( $post_type ) );
		}

		$query->set( 'galerio_tiebreak', true );

		$current = self::current( $post_type );

		if ( $current['terms'] ) {
			$tax_query = array_filter( (array) $query->get( 'tax_query' ) );

			foreach ( $current['terms'] as $term ) {
				$tax_query[] = array(
					'taxonomy' => $term->taxonomy,
					'terms'    => array( $term->term_id ),
				);
			}

			$query->set( 'tax_query', array_merge( array( 'relation' => 'AND' ), $tax_query ) );
		}

		if ( '' !== $current['type'] ) {
			$meta_query   = array_filter( (array) $query->get( 'meta_query' ) );
			$meta_query[] = self::kind_query( $current['type'] );

			$query->set( 'meta_query', array_merge( array( 'relation' => 'AND' ), $meta_query ) );
		}

		if ( '' !== $current['when'] ) {
			$query->set( 'galerio_when', $current['when'] );
		}

		if ( '' !== $current['search'] ) {
			// Set at this stage, "s" does not switch the query to the search results template.
			// search_sql() extends the search.
			$query->set( 's', $current['search'] );
			$query->set( 'galerio_search', $post_type );
		}

		$sort = self::sort_args( $current['sort'] );

		foreach ( $sort as $key => $value ) {
			$query->set( $key, $value );
		}

		if ( ! $sort && '' !== $current['sort'] ) {
			/**
			 * Applies a custom sort registered with the
			 * galerio_archive_sorts filter.
			 *
			 * @param WP_Query $query     The archive's main query.
			 * @param string   $sort      Sort key.
			 * @param string   $post_type Post type, or empty for a term page.
			 */
			do_action( 'galerio_archive_sort', $query, $current['sort'], $post_type );
		}
	}

	/**
	 * Query variables of a built-in sort order.
	 *
	 * @param string $sort Key from sorts().
	 * @return array<string, string> Empty for relevance and custom orders.
	 */
	public static function sort_args( $sort ) {
		$orders = array(
			'newest'       => array( 'date', 'DESC' ),
			'oldest'       => array( 'date', 'ASC' ),
			'title'        => array( 'title', 'ASC' ),
			// The date is the secondary order for items with the same year or start date, or none.
			'year'         => array( 'date', 'DESC', 'galerio_year_order', 'DESC' ),
			'year_oldest'  => array( 'date', 'DESC', 'galerio_year_order', 'ASC' ),
			'start'        => array( 'date', 'DESC', 'galerio_start_order', 'DESC' ),
			'start_oldest' => array( 'date', 'DESC', 'galerio_start_order', 'ASC' ),
		);

		if ( ! isset( $orders[ $sort ] ) ) {
			return array();
		}

		$order = $orders[ $sort ];
		$args  = array(
			'orderby' => $order[0],
			'order'   => $order[1],
		);

		if ( isset( $order[2] ) ) {
			$args[ $order[2] ] = $order[3];
		}

		return $args;
	}

	/**
	 * Add the ID as a final sort key.
	 *
	 * Without it, MySQL may order items with equal values (such as imports
	 * sharing a date) differently on each page, causing repeats and omissions.
	 *
	 * @param string   $orderby ORDER BY clause.
	 * @param WP_Query $query   Query.
	 * @return string
	 */
	public static function tiebreak( $orderby, $query ) {
		global $wpdb;

		if ( ! $query->get( 'galerio_tiebreak' ) || false !== strpos( $orderby, "$wpdb->posts.ID" ) ) {
			return $orderby;
		}

		$direction = false !== stripos( $orderby, ' ASC' ) && false === stripos( $orderby, ' DESC' ) ? 'ASC' : 'DESC';

		return ( '' === trim( $orderby ) ? '' : $orderby . ', ' ) . "$wpdb->posts.ID $direction";
	}

	/**
	 * SQL for a work's year: the first of several meta keys with one, or NULL.
	 *
	 * @param string[] $keys Meta keys, in order of precedence.
	 * @return string
	 */
	private static function year_sql( array $keys ) {
		global $wpdb;

		$years = array();

		foreach ( $keys as $key ) {
			// The year is the first number in the stored value.
			$years[] = $wpdb->prepare(
				"(SELECT MAX(NULLIF(CAST(galerio_y.meta_value AS SIGNED), 0)) FROM {$wpdb->postmeta} galerio_y WHERE galerio_y.post_id = {$wpdb->posts}.ID AND galerio_y.meta_key = %s)",
				$key
			);
		}

		return 'COALESCE(' . implode( ', ', $years ) . ')';
	}

	/**
	 * Limit a query to works made within a period, set as `galerio_years`: first
	 * and last year, negative for BCE, either of them null for no limit.
	 *
	 * Works with a range match when any of it falls in the period. Works dated
	 * only in words count from the start of that period (see Date_Words).
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function years_sql( $where, $query ) {
		global $wpdb;

		$years = $query->get( 'galerio_years' );

		if ( ! is_array( $years ) || 2 !== count( $years ) ) {
			return $where;
		}

		list( $from, $to ) = array_values( $years );

		$year  = galerio_fields()->get( 'work.year' )->source;
		$first = self::year_sql( array( $year, Date_Words::META ) );
		$last  = self::year_sql( array( galerio_fields()->get( 'work.year_to' )->source, $year, Date_Words::META ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in year_sql().
		if ( null !== $from ) {
			$where .= $wpdb->prepare( " AND $last >= %d", $from );
		}

		if ( null !== $to ) {
			$where .= $wpdb->prepare( " AND $first <= %d", $to );
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $where;
	}

	/**
	 * Order works by year, with undated works last in either direction.
	 *
	 * Years are stored as "1887-01-01", or "-0664-01-01" for 664 BCE, and zeros
	 * for none. Works dated only in words use the start of that period (see
	 * Date_Words).
	 *
	 * @param string   $orderby ORDER BY clause.
	 * @param WP_Query $query   Query.
	 * @return string
	 */
	public static function year_order( $orderby, $query ) {
		global $wpdb;

		$order = $query->get( 'galerio_year_order' );

		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			return $orderby;
		}

		$year = self::year_sql( array( galerio_fields()->get( 'work.year' )->source, Date_Words::META ) );

		return "$year IS NULL, $year $order" . ( '' === trim( $orderby ) ? '' : ", $orderby" );
	}

	/**
	 * Order collections by start date, or end date without one, with undated
	 * collections last in either direction.
	 *
	 * @param string   $orderby ORDER BY clause.
	 * @param WP_Query $query   Query.
	 * @return string
	 */
	public static function start_order( $orderby, $query ) {
		$order = $query->get( 'galerio_start_order' );

		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			return $orderby;
		}

		$date = 'COALESCE(' . self::date_sql( 'collection.start_date' ) . ', ' . self::date_sql( 'collection.end_date' ) . ')';

		return "$date IS NULL, $date $order" . ( '' === trim( $orderby ) ? '' : ", $orderby" );
	}

	/**
	 * Fields searched in addition to the title, excerpt and content.
	 *
	 * Defaults to the type's public text fields and its relationships to
	 * profiles, matched by name. Catalogue fields are included only while the
	 * catalogue is on.
	 *
	 * @param string $post_type Post type.
	 * @return string[] Field keys, such as "work.description".
	 */
	public static function search_fields( $post_type ) {
		$object = array_search( $post_type, Registry::OBJECTS, true );
		$keys   = array();

		foreach ( $object ? galerio_fields()->all( $object ) : array() as $field ) {
			if ( in_array( $field->type, array( 'text', 'textarea', 'html' ), true ) || ( 'relation' === $field->type && 'profile' === $field->target ) ) {
				$keys[] = $field->key;
			}
		}

		/**
		 * Filters the fields searched on a Galerio archive.
		 *
		 * Text fields match on content, relationships on the titles of their
		 * items. Private and computed fields, and catalogue fields while the
		 * catalogue is off, are always excluded.
		 *
		 * @param string[] $keys      Field keys, such as "work.description".
		 * @param string   $post_type Post type.
		 */
		$keys = (array) apply_filters( 'galerio_archive_search_fields', $keys, $post_type );

		return array_values(
			array_filter(
				$keys,
				function ( $key ) use ( $object ) {
					$field = galerio_fields()->get( (string) $key );

					return $field
						&& $field->object === $object
						&& $field->public
						&& ! $field->value_callback
						&& in_array( $field->type, array( 'text', 'textarea', 'html', 'relation' ), true )
						&& ( Catalogue::enabled() || ! in_array( $field->key, Catalogue::FIELDS, true ) );
				}
			)
		);
	}

	/**
	 * Extend an archive's search to search_fields() and term names.
	 *
	 * @param string   $search Search SQL from WordPress.
	 * @param WP_Query $query  Query.
	 * @return string
	 */
	public static function search_sql( $search, $query ) {
		global $wpdb;

		$post_type = (string) $query->get( 'galerio_search' );
		$words     = array_filter( (array) $query->get( 'search_terms' ), 'strlen' );

		if ( '' === $post_type || '' === $search || ! $words ) {
			return $search;
		}

		$keys       = array();
		$relations  = array();
		$taxonomies = array_values( self::filters( $post_type ) );

		foreach ( self::search_fields( $post_type ) as $key ) {
			$field = galerio_fields()->get( $key );

			if ( 'relation' === $field->type ) {
				$relations[] = $field->source;
			} else {
				$keys[] = $field->source;
			}
		}

		$clauses = array();

		foreach ( $words as $word ) {
			$exclude = 1 < strlen( $word ) && '-' === $word[0];
			$like    = '%' . $wpdb->esc_like( $exclude ? substr( $word, 1 ) : $word ) . '%';
			$sql     = array( "{$wpdb->posts}.post_title LIKE %s", "{$wpdb->posts}.post_excerpt LIKE %s", "{$wpdb->posts}.post_content LIKE %s" );
			$values  = array( $like, $like, $like );

			if ( $keys ) {
				$sql[]  = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} galerio_m WHERE galerio_m.post_id = {$wpdb->posts}.ID AND galerio_m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') AND galerio_m.meta_value LIKE %s)';
				$values = array_merge( $values, $keys, array( $like ) );
			}

			if ( $taxonomies ) {
				$sql[]  = "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} galerio_tr INNER JOIN {$wpdb->term_taxonomy} galerio_tt ON galerio_tt.term_taxonomy_id = galerio_tr.term_taxonomy_id INNER JOIN {$wpdb->terms} galerio_t ON galerio_t.term_id = galerio_tt.term_id WHERE galerio_tr.object_id = {$wpdb->posts}.ID AND galerio_tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ') AND galerio_t.name LIKE %s)';
				$values = array_merge( $values, $taxonomies, array( $like ) );
			}

			if ( $relations ) {
				$sql[]  = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} galerio_r INNER JOIN {$wpdb->posts} galerio_p ON galerio_p.ID = galerio_r.meta_value WHERE galerio_r.post_id = {$wpdb->posts}.ID AND galerio_r.meta_key IN (" . implode( ',', array_fill( 0, count( $relations ), '%s' ) ) . ") AND galerio_p.post_status = 'publish' AND galerio_p.post_title LIKE %s)";
				$values = array_merge( $values, $relations, array( $like ) );
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Built above from table names and placeholders.
			$clause    = $wpdb->prepare( '(' . implode( ' OR ', $sql ) . ')', $values );
			$clauses[] = $exclude ? "NOT {$clause}" : $clause;
		}

		$sql = ' AND (' . implode( ' AND ', $clauses ) . ')';

		if ( ! is_user_logged_in() ) {
			$sql .= " AND ({$wpdb->posts}.post_password = '')";
		}

		return $sql;
	}

	/**
	 * Set noindex on filtered, searched and sorted archives, which duplicate the
	 * archive's items.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		global $wp_query;

		if ( ! $wp_query instanceof WP_Query || ( ! self::archive_type( $wp_query ) && ! self::is_term_page( $wp_query ) ) ) {
			return $robots;
		}

		if ( self::used( self::archive_type( $wp_query ) ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}

		return $robots;
	}

	/**
	 * Replace the No results message when filters leave an archive empty, with a
	 * link to clear them.
	 *
	 * @param string   $content  Rendered block.
	 * @param array    $block    Parsed block.
	 * @param WP_Block $instance Block instance.
	 * @return string
	 */
	public static function no_results( $content, $block, $instance ) {
		global $wp_query;

		if ( '' === trim( $content ) || empty( $instance->context['query']['inherit'] ) || ! $wp_query instanceof WP_Query ) {
			return $content;
		}

		$post_type = self::archive_type( $wp_query );

		$current  = $post_type ? self::current( $post_type ) : null;
		$filtered = $current && ( $current['terms'] || '' !== $current['type'] || '' !== $current['when'] );

		if ( ! $current || ( ! $filtered && '' === $current['search'] ) ) {
			return $content;
		}

		return sprintf(
			'<div class="wp-block-query-no-results"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			! $filtered
				? esc_html__( 'Nothing matches your search.', 'galerio-core' )
				: esc_html__( 'Nothing matches these filters.', 'galerio-core' ),
			esc_url( get_post_type_archive_link( $post_type ) ),
			esc_html__( 'Show everything', 'galerio-core' )
		);
	}

	/**
	 * Render the filters and sort for the current archive.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Empty when the page is not a Galerio archive.
	 */
	public static function render( $attributes ) {
		global $wp_query;

		if ( ! $wp_query instanceof WP_Query ) {
			return '';
		}

		$post_type = self::archive_type( $wp_query );

		if ( $post_type ) {
			$action = get_post_type_archive_link( $post_type );
		} elseif ( self::is_term_page( $wp_query ) ) {
			$action = get_term_link( $wp_query->get_queried_object() );
		} else {
			return '';
		}

		$current  = self::current( $post_type );
		$controls = array();

		if ( $post_type && ! empty( $attributes['showSearch'] ) ) {
			$controls[] = sprintf(
				'<p class="wp-block-galerio-archive-filters__field wp-block-galerio-archive-filters__field--search"><label for="galerio-archive-q">%1$s</label><span class="wp-block-galerio-archive-filters__search"><input type="search" id="galerio-archive-q" name="%2$s" value="%3$s" maxlength="%4$d" placeholder="%5$s"><button type="submit" class="wp-element-button">%1$s</button></span></p>',
				esc_html__( 'Search', 'galerio-core' ),
				esc_attr( self::SEARCH ),
				esc_attr( $current['search'] ),
				self::MAX_SEARCH,
				esc_attr( get_post_type_object( $post_type )->labels->search_items )
			);
		}

		if ( ! empty( $attributes['showFilters'] ) ) {
			if ( '' !== $current['type'] || self::has_kinds( $post_type ) ) {
				$options    = array( '' => __( 'All types', 'galerio-core' ) ) + self::kinds( $post_type );
				$controls[] = self::select( self::TYPE, __( 'Type', 'galerio-core' ), $options, $current['type'] );
			}

			$statuses = self::statuses_in_use( $post_type );

			// A single status cannot narrow the results.
			if ( '' !== $current['when'] || 1 < count( $statuses ) ) {
				// Keep the selected status when nothing has it.
				$statuses   = array_intersect_key( self::statuses( $post_type ), $statuses + array( $current['when'] => true ) );
				$options    = array( '' => __( 'All dates', 'galerio-core' ) ) + $statuses;
				$controls[] = self::select( self::WHEN, __( 'Dates', 'galerio-core' ), $options, $current['when'] );
			}

			foreach ( ( $post_type ? self::filters( $post_type ) : array() ) as $key => $taxonomy ) {
				$terms = self::terms_in_use( $taxonomy, $post_type );

				// A single term cannot narrow the results.
				if ( count( $terms ) < 2 ) {
					continue;
				}

				$options = array( '' => get_taxonomy( $taxonomy )->labels->all_items );
				foreach ( $terms as $term ) {
					$options[ $term->slug ] = $term->name;
				}

				$selected   = isset( $current['terms'][ $key ] ) ? $current['terms'][ $key ]->slug : '';
				$controls[] = self::select( $key, get_taxonomy( $taxonomy )->labels->singular_name, $options, $selected );
			}
		}

		if ( ! empty( $attributes['showSort'] ) ) {
			$sorts      = self::sorts( $post_type, '' !== $current['search'] );
			$default    = array_key_first( $sorts );
			$options    = array( '' => $sorts[ $default ] ) + array_diff_key( $sorts, array( $default => true ) );
			$controls[] = self::select( self::SORT, __( 'Sort', 'galerio-core' ), $options, $current['sort'] );
		}

		if ( ! $controls ) {
			return '';
		}

		$clear = self::active( $current )
			? sprintf( '<a class="wp-block-galerio-archive-filters__clear" href="%1$s">%2$s</a>', esc_url( $action ), esc_html__( 'Clear', 'galerio-core' ) )
			: '';

		self::assets();

		$form = sprintf(
			'<form class="wp-block-galerio-archive-filters__form" method="get" action="%1$s" role="search" aria-label="%2$s">%3$s<button type="submit" class="wp-block-galerio-archive-filters__apply wp-element-button">%4$s</button>%5$s</form>',
			esc_url( $action ),
			esc_attr__( 'Filter and sort', 'galerio-core' ),
			implode( '', $controls ),
			esc_html__( 'Apply', 'galerio-core' ),
			$clear
		);

		if ( ! empty( $attributes['collapsible'] ) ) {
			$active = self::active( $current );
			$label  = '' !== trim( (string) $attributes['label'] ) ? $attributes['label'] : __( 'Filters', 'galerio-core' );
			$count  = $active
				? sprintf(
					' <span class="wp-block-galerio-archive-filters__count">%s</span>',
					/* translators: %s: how many filters, searches and sorts are in use. */
					esc_html( sprintf( _n( '(%s in use)', '(%s in use)', $active, 'galerio-core' ), number_format_i18n( $active ) ) )
				)
				: '';

			// Open while filters are in use, so the selection stays visible.
			$form = sprintf(
				'<details class="wp-block-galerio-archive-filters__toggle"%1$s><summary class="wp-block-galerio-archive-filters__summary">%2$s%3$s</summary>%4$s</details>',
				self::used( $post_type ) ? ' open' : '',
				esc_html( $label ),
				$count,
				$form
			);
		}

		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $form );
	}

	/**
	 * Terms of a taxonomy used by published items of a type, by name.
	 *
	 * @param string $taxonomy  Taxonomy.
	 * @param string $post_type Post type.
	 * @return \WP_Term[]
	 */
	public static function terms_in_use( $taxonomy, $post_type ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'name',
			)
		);

		if ( is_wp_error( $terms ) || ! $terms ) {
			return array();
		}

		// hide_empty counts items of every type sharing the taxonomy, so limit to this type's
		// terms.
		$used = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Only items with a term of this taxonomy.
				'tax_query'      => array(
					array(
						'taxonomy' => $taxonomy,
						'operator' => 'EXISTS',
					),
				),
			)
		);
		$ids  = $used ? wp_get_object_terms( $used, $taxonomy, array( 'fields' => 'ids' ) ) : array();
		$ids  = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );

		return array_values(
			array_filter(
				$terms,
				function ( $term ) use ( $ids ) {
					return in_array( (int) $term->term_id, $ids, true );
				}
			)
		);
	}

	/**
	 * Render a dropdown.
	 *
	 * @param string $name     URL key.
	 * @param string $label    Label.
	 * @param array  $options  Value => text; the empty value is the default.
	 * @param string $selected Selected value.
	 * @return string
	 */
	private static function select( $name, $label, array $options, $selected ) {
		$id   = 'galerio-archive-' . $name;
		$html = '';

		foreach ( $options as $value => $text ) {
			$html .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $value ), selected( (string) $value, $selected, false ), esc_html( $text ) );
		}

		return sprintf(
			'<p class="wp-block-galerio-archive-filters__field"><label for="%1$s">%2$s</label><select id="%1$s" name="%3$s">%4$s</select></p>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $name ),
			$html
		);
	}

	/**
	 * Register the block's script and styles.
	 *
	 * The script applies dropdown changes immediately and omits default values
	 * from the URL, except for one when no others remain, which keeps the panel
	 * open. Search is submitted with its button or Enter.
	 */
	private static function assets() {
		if ( wp_script_is( 'galerio-archive-filters' ) ) {
			return;
		}

		wp_register_script( 'galerio-archive-filters', false, array(), GALERIO_CORE_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'galerio-archive-filters' );
		wp_add_inline_script(
			'galerio-archive-filters',
			'document.querySelectorAll( ".wp-block-galerio-archive-filters__form" ).forEach( function ( form ) {
				form.classList.add( "is-live" );
				var send = function () {
					var fields = Array.from( form.querySelectorAll( "select, input[type=search]" ) );
					fields.forEach( function ( field ) {
						field.disabled = "" === field.value.trim();
					} );
					if ( fields.every( function ( field ) { return field.disabled; } ) ) {
						fields[ fields.length - 1 ].disabled = false;
					}
				};
				form.addEventListener( "submit", send );
				form.addEventListener( "change", function ( event ) {
					if ( "SELECT" === event.target.tagName ) {
						send();
						form.submit();
					}
				} );
			} );'
		);

		wp_register_style( 'galerio-archive-filters', false, array(), GALERIO_CORE_VERSION );
		wp_enqueue_style( 'galerio-archive-filters' );
		wp_add_inline_style(
			'galerio-archive-filters',
			// Layout only, with zero specificity so that theme styles take precedence.
			':where(.wp-block-galerio-archive-filters__form){display:flex;flex-wrap:wrap;align-items:flex-end;gap:0.75em 1.5em;}
			:where(.wp-block-galerio-archive-filters__toggle) > :where(.wp-block-galerio-archive-filters__form){margin-top:0.75em;}
			:where(.wp-block-galerio-archive-filters__field){margin:0;}
			:where(.wp-block-galerio-archive-filters__field label){display:block;margin-bottom:0.25em;}
			:where(.wp-block-galerio-archive-filters__field select){font:inherit;max-width:100%;}
			.wp-block-galerio-archive-filters__form.is-live .wp-block-galerio-archive-filters__apply{display:none;}
			:where(.wp-block-galerio-archive-filters__clear){align-self:center;}
			:where(.wp-block-galerio-archive-filters__search){display:flex;gap:0.5em;}
			:where(.wp-block-galerio-archive-filters__search input){font:inherit;min-width:0;flex:1 1 12em;}
			:where(.wp-block-galerio-archive-filters__summary){display:inline-flex;align-items:center;gap:0.5em;cursor:pointer;list-style:none;}
			.wp-block-galerio-archive-filters__summary::-webkit-details-marker{display:none;}
			:where(.wp-block-galerio-archive-filters__summary)::before{content:"";flex:none;width:0.4em;height:0.4em;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(-45deg);transition:transform 0.15s ease;}
			:where(.wp-block-galerio-archive-filters__toggle[open]) > :where(.wp-block-galerio-archive-filters__summary)::before{transform:rotate(45deg);}
			@media (prefers-reduced-motion: reduce){:where(.wp-block-galerio-archive-filters__summary)::before{transition:none;}}'
		);
	}

	/**
	 * Register the page size settings on Settings → Reading.
	 */
	public static function register_settings() {
		register_setting(
			'reading',
			self::PER_PAGE_OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_per_page' ),
			)
		);

		add_settings_field(
			'galerio_per_page',
			__( 'Galerio archives show at most', 'galerio-core' ),
			array( __CLASS__, 'per_page_field' ),
			'reading',
			'default'
		);
	}

	/**
	 * Keep integers for Galerio's types only.
	 *
	 * @param mixed $value Submitted value.
	 * @return array<string, int>
	 */
	public static function sanitize_per_page( $value ) {
		$sizes = array();

		foreach ( self::types() as $post_type ) {
			$size = isset( $value[ $post_type ] ) ? absint( $value[ $post_type ] ) : 0;

			if ( $size ) {
				$sizes[ $post_type ] = min( $size, 100 );
			}
		}

		return $sizes;
	}

	/**
	 * Render the page size fields.
	 */
	public static function per_page_field() {
		echo '<fieldset>';

		foreach ( self::types() as $post_type ) {
			$object = get_post_type_object( $post_type );

			if ( ! $object ) {
				continue;
			}

			$id = 'galerio-per-page-' . $post_type;
			printf(
				'<label for="%1$s"><input type="number" min="0" max="100" step="1" class="small-text" id="%1$s" name="%2$s[%3$s]" value="%4$s" placeholder="%5$s"> %6$s</label><br>',
				esc_attr( $id ),
				esc_attr( self::PER_PAGE_OPTION ),
				esc_attr( $post_type ),
				esc_attr( self::per_page( $post_type ) ? (string) self::per_page( $post_type ) : '' ),
				esc_attr( (string) get_option( 'posts_per_page' ) ),
				esc_html( $object->labels->name )
			);
		}

		printf( '<p class="description">%s</p></fieldset>', esc_html__( 'Items per page on each archive. Defaults to “Blog pages show at most”. Multiples of the column count fill grid rows.', 'galerio-core' ) );
	}

	/**
	 * Galerio post types with archives.
	 *
	 * @return string[]
	 */
	private static function types() {
		return array_values( array_diff( Registry::OBJECTS, array( 'attachment' ) ) );
	}
}
