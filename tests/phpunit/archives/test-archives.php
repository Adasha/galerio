<?php
/**
 * Archive filtering, sorting and page size tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Archives\Archives;

/**
 * Visitors narrow and sort Galerio's archives through the address, and sites
 * set each archive's page size.
 *
 * @covers \Galerio\Core\Archives\Archives
 */
class Test_Archives extends Galerio_TestCase {

	/**
	 * Works by title: Clay (ceramics, 2019), Brass (sculpture, 2023),
	 * Ash (ceramics, no year).
	 *
	 * @var int[]
	 */
	private $works = array();

	/**
	 * Make the works, with Ash the newest and Clay the oldest.
	 */
	public function set_up() {
		parent::set_up();

		$make = function ( $title, $medium, $year, $date ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_date'   => $date,
				)
			);
			wp_set_object_terms( $id, $medium, 'galerio_medium' );
			if ( $year ) {
				galerio_fields()->save( galerio_fields()->get( 'work.year' ), $id, $year );
			}
			return $id;
		};

		$this->works = array(
			'clay'  => $make( 'Clay', 'ceramics', 2019, '2026-01-01 10:00:00' ),
			'brass' => $make( 'Brass', 'sculpture', 2023, '2026-02-01 10:00:00' ),
			'ash'   => $make( 'Ash', 'ceramics', null, '2026-03-01 10:00:00' ),
		);
	}

	/**
	 * Leave the settings as they were.
	 */
	public function tear_down() {
		delete_option( Archives::PER_PAGE_OPTION );
		wp_dequeue_script( 'galerio-archive-filters' );
		wp_dequeue_style( 'galerio-archive-filters' );
		parent::tear_down();
	}

	/**
	 * Visit the works archive with arguments in the address.
	 *
	 * @param array $args Query arguments.
	 * @return string[] Titles shown, in order.
	 */
	private function visit( array $args = array() ) {
		$this->go_to( add_query_arg( $args, get_post_type_archive_link( 'galerio_work' ) ) );

		return wp_list_pluck( $GLOBALS['wp_query']->posts, 'post_title' );
	}

	/**
	 * A work archive is filtered by its taxonomies, medium first.
	 */
	public function test_filters() {
		$filters = Archives::filters( 'galerio_work' );

		$this->assertSame( 'galerio_medium', reset( $filters ) );
		$this->assertSame( 'medium', key( $filters ) );
		$this->assertArrayHasKey( 'label', $filters );
		$this->assertArrayNotHasKey( 'role', $filters );
	}

	/**
	 * A filter in the address narrows the archive; unknown terms and keys
	 * are ignored.
	 */
	public function test_filtering() {
		$this->assertSame( array( 'Ash', 'Clay' ), $this->visit( array( 'medium' => 'ceramics' ) ) );
		$this->assertTrue( is_post_type_archive( 'galerio_work' ) );
		$this->assertCount( 3, $this->visit( array( 'medium' => 'no-such-medium' ) ) );
		$this->assertCount( 3, $this->visit( array( 'colour' => 'blue' ) ) );
	}

	/**
	 * The archive sorts by date either way, by title, and works by year,
	 * those without a year last.
	 */
	public function test_sorting() {
		$this->assertSame( array( 'Ash', 'Brass', 'Clay' ), $this->visit() );
		$this->assertSame( array( 'Clay', 'Brass', 'Ash' ), $this->visit( array( 'sort' => 'oldest' ) ) );
		$this->assertSame( array( 'Ash', 'Brass', 'Clay' ), $this->visit( array( 'sort' => 'title' ) ) );
		$this->assertSame( array( 'Brass', 'Clay', 'Ash' ), $this->visit( array( 'sort' => 'year' ) ) );
		$this->assertSame( array( 'Clay', 'Brass', 'Ash' ), $this->visit( array( 'sort' => 'year_oldest' ) ) );
		$this->assertSame(
			array( 'Clay', 'Ash' ),
			$this->visit(
				array(
					'medium' => 'ceramics',
					'sort'   => 'year',
				)
			)
		);
	}

	/**
	 * Works without a year are last either way, however that's stored and
	 * whatever else they have stored, and early years sort as numbers.
	 */
	public function test_sorting_by_year() {
		$key = galerio_fields()->get( 'work.year' )->source;

		foreach ( array(
			'Older' => '-0664-01-01',
			'Old'   => '-0525-01-01',
			'Early' => '0900-01-01',
			'Zeros' => '0000-00-00',
			'Empty' => '',
		) as $title => $year ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_date'   => '2025-01-01 10:00:00',
				)
			);
			add_post_meta( $id, 'aaa_unrelated', '9999' );
			add_post_meta( $id, $key, $year );
		}

		$oldest = $this->visit( array( 'sort' => 'year_oldest' ) );
		$this->assertSame( array( 'Older', 'Old', 'Early', 'Clay', 'Brass' ), array_slice( $oldest, 0, 5 ) );
		$this->assertSame( array( 'Ash', 'Empty', 'Zeros' ), array_slice( $oldest, 5 ) );

		$newest = $this->visit( array( 'sort' => 'year' ) );
		$this->assertSame( array( 'Brass', 'Clay', 'Early', 'Old', 'Older', 'Ash', 'Empty', 'Zeros' ), $newest );

		update_option( Archives::PER_PAGE_OPTION, array( 'galerio_work' => 2 ) );
		$this->assertSame( array( 'Older', 'Old' ), $this->visit( array( 'sort' => 'year_oldest' ) ) );
		$this->assertSame( 4, $GLOBALS['wp_query']->max_num_pages );
	}

	/**
	 * Works dated only in words are placed by the period they cover, and a
	 * year comes before the words.
	 */
	public function test_sorting_by_words() {
		$save = function ( $title, $values ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_status' => 'publish',
					'post_title'  => $title,
				)
			);

			foreach ( $values as $name => $value ) {
				galerio_fields()->save( galerio_fields()->get( "work.$name" ), $id, $value );
			}

			return $id;
		};

		$save( 'Nineteenth', array( 'date_text' => 'mid-19th century' ) );
		$save( 'Eighteenth', array( 'date_text' => '18th century' ) );
		$save(
			'Both',
			array(
				'year'      => 1750,
				'date_text' => '17th century',
			)
		);

		$this->assertSame( array( 'Eighteenth', 'Both', 'Nineteenth', 'Clay', 'Brass', 'Ash' ), $this->visit( array( 'sort' => 'year_oldest' ) ) );
		$this->assertSame( array( 'Brass', 'Clay', 'Nineteenth', 'Both', 'Eighteenth', 'Ash' ), $this->visit( array( 'sort' => 'year' ) ) );
	}

	/**
	 * Sort labels say what they go by: when an item was added, except for
	 * articles, whose date is their own.
	 */
	public function test_sort_labels() {
		$this->assertSame(
			array(
				'newest'      => 'Recently added',
				'oldest'      => 'First added',
				'title'       => 'Title, A to Z',
				'year_oldest' => 'Year made, oldest to newest',
				'year'        => 'Year made, newest to oldest',
			),
			Archives::sorts( 'galerio_work' )
		);
		$this->assertSame( 'Name, A to Z', Archives::sorts( 'galerio_profile' )['title'] );
		$this->assertSame( 'Newest first', Archives::sorts( 'galerio_article' )['newest'] );
		$this->assertArrayNotHasKey( 'year', Archives::sorts( 'galerio_collection' ) );

		// A term page goes by what its taxonomy is for.
		$this->go_to( get_term_link( 'ceramics', 'galerio_medium' ) );
		$this->assertSame( 'Recently added', Archives::sorts( '' )['newest'] );

		$news = self::factory()->term->create( array( 'taxonomy' => 'galerio_article_category' ) );
		$this->go_to( get_term_link( $news, 'galerio_article_category' ) );
		$this->assertSame( 'Newest first', Archives::sorts( '' )['newest'] );
	}

	/**
	 * Works that sort equally keep a fixed order, so pages of an archive don't
	 * repeat or skip any.
	 */
	public function test_sort_ties() {
		foreach ( array( 'Dust', 'Echo' ) as $title ) {
			self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_date'   => '2026-03-01 10:00:00',
				)
			);
		}

		$this->visit();
		$this->assertMatchesRegularExpression( '/ORDER BY .*post_date DESC, \S+\.ID DESC/', $GLOBALS['wp_query']->request );

		$this->visit( array( 'sort' => 'oldest' ) );
		$this->assertMatchesRegularExpression( '/post_date ASC, \S+\.ID ASC/', $GLOBALS['wp_query']->request );

		$this->visit( array( 'sort' => 'title' ) );
		$this->assertMatchesRegularExpression( '/post_title ASC, \S+\.ID ASC/', $GLOBALS['wp_query']->request );
	}

	/**
	 * Each archive can have its own page size.
	 */
	public function test_per_page() {
		update_option( Archives::PER_PAGE_OPTION, array( 'galerio_work' => 2 ) );

		$this->assertCount( 2, $this->visit() );
		$this->assertSame( 2, $GLOBALS['wp_query']->max_num_pages );

		$this->assertSame(
			array( 'galerio_work' => 12 ),
			Archives::sanitize_per_page(
				array(
					'galerio_work'    => '12',
					'post'            => '5',
					'galerio_profile' => '',
				)
			)
		);
		$this->assertSame( array( 'galerio_work' => 100 ), Archives::sanitize_per_page( array( 'galerio_work' => 500 ) ) );
	}

	/**
	 * Filtered and sorted archives aren't indexed.
	 */
	public function test_robots() {
		$this->visit();
		$this->assertArrayNotHasKey( 'noindex', Archives::robots( array() ) );

		$this->visit( array( 'sort' => 'title' ) );
		$this->assertTrue( Archives::robots( array() )['noindex'] );
	}

	/**
	 * The block shows a dropdown for each taxonomy with two or more terms
	 * this type uses, and the sort, with the current choices selected.
	 */
	public function test_block() {
		// A label only a profile has isn't offered on the works archive.
		$profile = self::factory()->post->create( array( 'post_type' => 'galerio_profile' ) );
		wp_set_object_terms( $profile, array( 'portraits', 'landscape' ), 'galerio_label' );

		$this->visit( array( 'medium' => 'ceramics' ) );
		$html = do_blocks( '<!-- wp:galerio/archive-filters /-->' );

		$this->assertStringContainsString( 'name="medium"', $html );
		$this->assertStringContainsString( '<option value="ceramics" selected=\'selected\'>', $html );
		$this->assertStringNotContainsString( 'name="label"', $html );
		$this->assertStringContainsString( 'name="sort"', $html );
		$this->assertStringContainsString( 'value="year"', $html );
		$this->assertStringContainsString( 'wp-block-galerio-archive-filters__clear', $html );
		$this->assertStringContainsString( '<details class="wp-block-galerio-archive-filters__toggle" open>', $html, 'Open while a filter is in use.' );
		$this->assertStringContainsString( '(1 in use)', $html );

		$this->visit();
		$html = do_blocks( '<!-- wp:galerio/archive-filters /-->' );
		$this->assertStringContainsString( '<details class="wp-block-galerio-archive-filters__toggle">', $html, 'Closed with nothing in use.' );

		// Back at the defaults, it stays open for another choice.
		$this->visit( array( 'sort' => '' ) );
		$html = do_blocks( '<!-- wp:galerio/archive-filters /-->' );
		$this->assertStringContainsString( '<details class="wp-block-galerio-archive-filters__toggle" open>', $html );
		$this->assertStringNotContainsString( 'in use)', $html );
		$this->assertTrue( Archives::robots( array() )['noindex'] );
		$this->assertStringContainsString( '>Filters</summary>', $html );
		$this->assertStringNotContainsString( '<details', do_blocks( '<!-- wp:galerio/archive-filters {"collapsible":false} /-->' ) );
		$this->assertStringContainsString( '>Narrow</summary>', do_blocks( '<!-- wp:galerio/archive-filters {"label":"Narrow"} /-->' ) );
		$this->assertTrue( wp_script_is( 'galerio-archive-filters' ) );

		$this->go_to( get_permalink( $this->works['clay'] ) );
		$this->assertSame( '', do_blocks( '<!-- wp:galerio/archive-filters /-->' ), 'Hidden away from archives.' );
	}

	/**
	 * Profiles narrow to individuals or collectives, with a dropdown when
	 * there are both, and not while the site hides its collective fields.
	 */
	public function test_profile_types() {
		$make  = function ( $title, $collective ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'galerio_profile',
					'post_status' => 'publish',
					'post_title'  => $title,
				)
			);
			if ( null !== $collective ) {
				galerio_fields()->save( galerio_fields()->get( 'profile.is_collective' ), $id, $collective );
			}
		};
		$visit = function ( $args = array() ) {
			$this->go_to( add_query_arg( $args, get_post_type_archive_link( 'galerio_profile' ) ) );
			return wp_list_pluck( $GLOBALS['wp_query']->posts, 'post_title' );
		};
		$block = '<!-- wp:galerio/archive-filters /-->';

		$make( 'Ana', false );
		$make( 'Ben', null );
		$visit();
		$this->assertStringNotContainsString( 'name="type"', do_blocks( $block ), 'Nothing to narrow without a collective.' );

		// Narrowed to nothing, it says so, with the choice still there.
		$this->assertSame( array(), $visit( array( 'type' => 'collective' ) ) );
		$this->assertStringContainsString( 'name="type"', do_blocks( $block ) );
		$none = new WP_Block( array( 'blockName' => 'core/query-no-results' ), array( 'query' => array( 'inherit' => true ) ) );
		$this->assertStringContainsString( 'Nothing matches these filters.', Archives::no_results( '<p>Nothing yet.</p>', array(), $none ) );

		$make( 'Kiln', true );
		$this->assertSame( array( 'Kiln' ), $visit( array( 'type' => 'collective' ) ) );
		$html = do_blocks( $block );
		$this->assertStringContainsString( '<option value="collective" selected=\'selected\'>Collectives', $html );
		$this->assertStringContainsString( '(1 in use)', $html );
		$this->assertTrue( Archives::robots( array() )['noindex'] );

		$this->assertEqualSets( array( 'Ana', 'Ben' ), $visit( array( 'type' => 'individual' ) ) );
		$this->assertSame(
			array( 'Ana' ),
			$visit(
				array(
					'type' => 'individual',
					'q'    => 'Ana',
				)
			)
		);
		$this->assertCount( 3, $visit( array( 'type' => 'nonsense' ) ) );
		$this->assertCount( 3, $this->visit( array( 'type' => 'collective' ) ), 'Works have no types.' );

		update_option( 'galerio_settings_show_collective_fields', '0' );
		$this->assertCount( 3, $visit( array( 'type' => 'collective' ) ) );
		$this->assertStringNotContainsString( 'name="type"', do_blocks( $block ) );
		delete_option( 'galerio_settings_show_collective_fields' );
	}

	/**
	 * A search finds words in titles, public text fields, term names and
	 * creators' names, never in private fields, and keeps the archive an
	 * archive.
	 */
	public function test_search() {
		$creator = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_profile',
				'post_status' => 'publish',
				'post_title'  => 'Mei Chen',
			)
		);
		galerio_fields()->save( galerio_fields()->get( 'work.creator' ), $this->works['brass'], $creator );
		galerio_fields()->save( galerio_fields()->get( 'work.medium' ), $this->works['clay'], 'Stoneware with ash glaze' );
		galerio_fields()->save( galerio_fields()->get( 'work.owner' ), $this->works['ash'], 'Private Collector' );

		$this->assertSame( array( 'Clay' ), $this->visit( array( 'q' => 'clay' ) ), 'Title' );
		$this->assertTrue( is_post_type_archive( 'galerio_work' ) );
		$this->assertFalse( is_search(), 'Still the archive, not the search results page.' );

		$this->assertSame( array( 'Clay' ), $this->visit( array( 'q' => 'stoneware' ) ), 'Text field' );
		$this->assertSame( array( 'Brass' ), $this->visit( array( 'q' => 'sculpture' ) ), 'Term name' );
		$this->assertSame( array( 'Brass' ), $this->visit( array( 'q' => 'Mei Chen' ) ), 'Creator name' );
		$this->assertSame( array(), $this->visit( array( 'q' => 'collector' ) ), 'Private fields are not searched.' );
		$this->assertSame( array( 'Ash' ), $this->visit( array( 'q' => 'ceramics -stoneware' ) ), 'A word with "-" must not match.' );
		$this->assertSame(
			array( 'Ash', 'Clay' ),
			$this->visit(
				array(
					'q'    => 'ceramics',
					'sort' => 'title',
				)
			),
			'Sorts as asked.'
		);
		$this->assertSame(
			array( 'Clay' ),
			$this->visit(
				array(
					'q'      => 'stoneware',
					'medium' => 'ceramics',
				)
			),
			'Combines with filters.'
		);

		$this->visit( array( 'q' => 'clay' ) );
		$this->assertTrue( Archives::robots( array() )['noindex'] );
		$this->assertArrayHasKey( 'relevance', Archives::sorts( 'galerio_work', true ) );
		$this->assertArrayNotHasKey( 'relevance', Archives::sorts( 'galerio_work' ) );

		$html = do_blocks( '<!-- wp:galerio/archive-filters /-->' );
		$this->assertStringContainsString( 'name="q" value="clay"', $html );
		$this->assertStringContainsString( '>Best match</option>', $html );
	}

	/**
	 * Catalogue fields are searched only while the catalogue is on.
	 */
	public function test_search_catalogue() {
		galerio_fields()->save( galerio_fields()->get( 'work.inventory_number' ), $this->works['clay'], 'GD-0042' );

		$this->assertSame( array(), $this->visit( array( 'q' => 'GD-0042' ) ) );

		update_option( 'galerio_settings_catalogue', '1' );
		$this->assertSame( array( 'Clay' ), $this->visit( array( 'q' => 'GD-0042' ) ) );
		delete_option( 'galerio_settings_catalogue' );
	}

	/**
	 * A theme can add a sort of its own and apply it.
	 */
	public function test_sort_hooks() {
		$add   = function ( $sorts ) {
			$sorts['title_desc'] = 'Title, Z to A';
			return $sorts;
		};
		$apply = function ( $query, $sort ) {
			if ( 'title_desc' === $sort ) {
				$query->set( 'orderby', 'title' );
				$query->set( 'order', 'DESC' );
			}
		};
		add_filter( 'galerio_archive_sorts', $add );
		add_action( 'galerio_archive_sort', $apply, 10, 2 );

		$this->assertSame( array( 'Clay', 'Brass', 'Ash' ), $this->visit( array( 'sort' => 'title_desc' ) ) );
		$this->assertStringContainsString( '>Title, Z to A</option>', do_blocks( '<!-- wp:galerio/archive-filters /-->' ) );

		remove_filter( 'galerio_archive_sorts', $add );
		remove_action( 'galerio_archive_sort', $apply );
		$this->assertSame( array( 'Ash', 'Brass', 'Clay' ), $this->visit( array( 'sort' => 'title_desc' ) ), 'Unknown sorts are ignored.' );
	}

	/**
	 * A theme can choose the fields the search looks in, but never private
	 * ones.
	 */
	public function test_search_fields_hook() {
		$creator = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_profile',
				'post_status' => 'publish',
				'post_title'  => 'Mei Chen',
			)
		);
		galerio_fields()->save( galerio_fields()->get( 'work.creator' ), $this->works['brass'], $creator );
		galerio_fields()->save( galerio_fields()->get( 'work.owner' ), $this->works['ash'], 'Private Collector' );

		$this->assertContains( 'work.creator', Archives::search_fields( 'galerio_work' ) );
		$this->assertNotContains( 'work.owner', Archives::search_fields( 'galerio_work' ) );

		$hook = function ( $keys ) {
			return array_merge( array_diff( $keys, array( 'work.creator' ) ), array( 'work.owner', 'profile.bio', 'no.such' ) );
		};
		add_filter( 'galerio_archive_search_fields', $hook );

		$this->assertSame( array(), $this->visit( array( 'q' => 'Mei Chen' ) ), 'Creator left out.' );
		$this->assertSame( array(), $this->visit( array( 'q' => 'collector' ) ), 'Private fields stay out.' );
		$this->assertNotContains( 'profile.bio', Archives::search_fields( 'galerio_work' ), "Another type's fields stay out." );

		remove_filter( 'galerio_archive_search_fields', $hook );
	}

	/**
	 * When filters leave nothing, the No results block says so.
	 */
	public function test_no_results() {
		wp_set_object_terms( $this->works['brass'], 'abstract', 'galerio_label' );
		wp_set_object_terms( $this->works['clay'], 'figurative', 'galerio_label' );
		$this->visit(
			array(
				'medium' => 'sculpture',
				'label'  => 'figurative',
			)
		);

		$html = do_blocks(
			'<!-- wp:query {"queryId":1,"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template -->'
			. '<!-- wp:query-no-results --><!-- wp:paragraph --><p>No works yet.</p><!-- /wp:paragraph --><!-- /wp:query-no-results --></div><!-- /wp:query -->'
		);

		$this->assertStringContainsString( 'Nothing matches these filters.', $html );
		$this->assertStringNotContainsString( 'No works yet.', $html );
	}
}
