<?php
/**
 * Archive link tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Archives\Archive_Links;

/**
 * Tests the archives in the editor's link search.
 *
 * @covers \Galerio\Core\Archives\Archive_Links
 */
class Test_Archive_Links extends Galerio_TestCase {

	/**
	 * Send a link search request as the editor does.
	 *
	 * @param array  $params Query parameters.
	 * @param string $role   Role to search as, or '' for a visitor.
	 * @return array[] Results.
	 */
	private function search( array $params, $role = 'editor' ) {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );

		$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}

	/**
	 * Archive types in the results.
	 *
	 * @param array[] $results Results.
	 * @return string[]
	 */
	private static function archives( array $results ) {
		return array_values(
			wp_list_pluck(
				array_filter(
					$results,
					function ( $result ) {
						return 0 === strpos( (string) $result['id'], 'archive-' );
					}
				),
				'subtype'
			)
		);
	}

	/**
	 * An archive is found by name, with its full address, before items.
	 */
	public function test_finds_a_list_by_name() {
		self::factory()->post->create( array( 'post_title' => 'Collections of note' ) );

		$results = $this->search( array( 'search' => 'collect' ) );

		$this->assertCount( 2, $results );
		$this->assertSame(
			array(
				'id'      => 'archive-galerio_collection',
				'title'   => 'Collections',
				'url'     => get_post_type_archive_link( 'galerio_collection' ),
				'type'    => 'post',
				'subtype' => 'galerio_collection',
			),
			$results[0]
		);
	}

	/**
	 * The site's own name is searched and displayed.
	 */
	public function test_uses_the_sites_names() {
		$labels = get_post_type_object( 'galerio_collection' )->labels;
		$before = array( $labels->name, $labels->singular_name );

		$labels->name          = 'Stories & Shows';
		$labels->singular_name = 'Story';

		$renamed = $this->search( array( 'search' => 'story' ) );
		$old     = $this->search( array( 'search' => 'collection' ) );

		list( $labels->name, $labels->singular_name ) = $before;

		$this->assertSame( 'Stories &amp; Shows', $renamed[0]['title'] );
		$this->assertSame( array(), self::archives( $old ) );
	}

	/**
	 * All archives are suggested initially, when the menu editor requests pages.
	 */
	public function test_suggests_all_before_typing() {
		$all = array( 'galerio_work', 'galerio_profile', 'galerio_collection', 'galerio_article' );

		$this->assertSame( $all, self::archives( $this->search( array( 'subtype' => 'page' ) ) ) );
		$this->assertSame( $all, self::archives( $this->search( array() ) ) );
	}

	/**
	 * Unrelated searches do not include archives.
	 */
	public function test_leaves_other_searches_alone() {
		self::factory()->post->create_many( 2, array( 'post_title' => 'Works' ) );

		$this->assertSame( array(), self::archives( $this->search( array( 'search' => 'works' ), '' ) ), 'A visitor.' );
		$this->assertSame( array(), self::archives( $this->search( array( 'search' => 'works' ), 'subscriber' ) ), 'Someone who cannot edit.' );
		$this->assertSame( array(), self::archives( $this->search( array( 'search' => 'unrelated' ) ) ), 'Another name.' );
		$this->assertSame(
			array(),
			self::archives(
				$this->search(
					array(
						'search'  => 'works',
						'subtype' => 'page',
					)
				)
			),
			'Pages by name.'
		);
		$this->assertSame( array(), self::archives( $this->search( array( 'type' => 'term' ) ) ), 'Terms.' );
		$this->assertSame(
			array(),
			self::archives(
				$this->search(
					array(
						'search'   => 'works',
						'page'     => 2,
						'per_page' => 1,
					)
				)
			),
			'The second page.'
		);
	}

	/**
	 * The saved link is marked as current on the archive's page.
	 */
	public function test_saved_link_is_marked_as_current() {
		$url  = get_post_type_archive_link( 'galerio_collection' );
		$link = do_blocks( '<!-- wp:navigation-link {"label":"Collections","type":"galerio_collection","url":"' . $url . '","kind":"post-type"} /-->' );

		$this->assertStringContainsString( 'href="' . esc_url( $url ) . '"', $link );
		$this->assertStringNotContainsString( 'aria-current', $link );

		$this->go_to( $url );

		$this->assertStringContainsString( 'aria-current="page"', do_blocks( '<!-- wp:navigation-link {"label":"Collections","type":"galerio_collection","url":"' . $url . '","kind":"post-type"} /-->' ) );
	}
}
