<?php
/**
 * Related items in Query Loops.
 *
 * @package Galerio\Tests
 */

use Galerio\Blocks\Related_Query;

/**
 * Tests a Query Loop's Related items setting.
 *
 * @covers \Galerio\Blocks\Related_Query
 */
class Test_Related_Query extends Galerio_TestCase {

	/**
	 * Profile with works saved as Tide, Bay, then Cliff (a draft).
	 *
	 * @var int
	 */
	private $profile;

	/**
	 * Profile without works.
	 *
	 * @var int
	 */
	private $loner;

	/**
	 * Create the profiles, their works and an unrelated work.
	 */
	public function set_up() {
		parent::set_up();

		$fields = galerio_fields();
		$make   = function ( $type, $title, $status = 'publish' ) {
			return self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_title'  => $title,
					'post_status' => $status,
				)
			);
		};

		$this->profile = $make( 'galerio_profile', 'Ana Morgan' );
		$this->loner   = $make( 'galerio_profile', 'Tomos Price' );
		$works         = array( $make( 'galerio_work', 'Tide' ), $make( 'galerio_work', 'Bay' ), $make( 'galerio_work', 'Cliff', 'draft' ) );
		$make( 'galerio_work', 'Unrelated' );

		$fields->save( $fields->get( 'profile.works' ), $this->profile, $works );
	}

	/**
	 * Render a Query Loop of works on a profile's page.
	 *
	 * @param int    $profile Current profile.
	 * @param array  $query   Additional query settings.
	 * @param string $after   Blocks after the Post Template, e.g. No results.
	 * @return string
	 */
	private function render( $profile, $query = array(), $after = '' ) {
		$this->go_to( get_permalink( $profile ) );
		the_post();

		$attrs = array(
			'queryId' => 1,
			'query'   => array_merge(
				array(
					'perPage'  => 10,
					'postType' => 'galerio_work',
					'order'    => 'desc',
					'orderBy'  => 'date',
					'inherit'  => false,
				),
				$query
			),
		);

		return do_blocks(
			'<!-- wp:query ' . wp_json_encode( $attrs ) . ' --><div class="wp-block-query"><!-- wp:heading --><h2 class="wp-block-heading">Works</h2><!-- /wp:heading -->'
			. '<!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template -->' . $after . '</div><!-- /wp:query -->'
		);
	}

	/**
	 * Titles in display order.
	 *
	 * @param string $html Rendered loop.
	 * @return string[]
	 */
	private function titles( $html ) {
		preg_match_all( '/wp-block-post-title">([^<]+)</', $html, $matches );
		return $matches[1];
	}

	/**
	 * Related items are shown in saved order, excluding drafts and unrelated
	 * items.
	 */
	public function test_shows_related_items_in_saved_order() {
		$html = $this->render( $this->profile, array( 'galerioRelated' => 'profile.works' ) );

		$this->assertSame( array( 'Tide', 'Bay' ), $this->titles( $html ) );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Works</h2>', $html );
	}

	/**
	 * Previews include drafts for editors, in saved order.
	 */
	public function test_preview_shows_drafts_to_editors() {
		add_filter( 'galerio_is_preview', '__return_true' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$html = $this->render( $this->profile, array( 'galerioRelated' => 'profile.works' ) );
		$this->assertSame( array( 'Tide', 'Bay', 'Cliff' ), $this->titles( $html ) );
		$this->assertStringContainsString( 'status-draft', $html );

		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'contributor' ) ) ) as $user ) {
			wp_set_current_user( $user );
			$html = $this->render( $this->profile, array( 'galerioRelated' => 'profile.works' ) );
			$this->assertSame( array( 'Tide', 'Bay' ), $this->titles( $html ) );
		}
	}

	/**
	 * "query" keeps the Query Loop's order.
	 */
	public function test_can_use_the_query_order() {
		$html = $this->render(
			$this->profile,
			array(
				'galerioRelated'      => 'profile.works',
				'galerioRelatedOrder' => 'query',
				'orderBy'             => 'title',
				'order'               => 'asc',
			)
		);

		$this->assertSame( array( 'Bay', 'Tide' ), $this->titles( $html ) );
	}

	/**
	 * "random" sets a random order.
	 */
	public function test_random_order() {
		$this->go_to( get_permalink( $this->profile ) );
		the_post();

		$block = new WP_Block(
			array(
				'blockName' => 'core/post-template',
				'attrs'     => array(),
			),
			array(
				'query' => array(
					'galerioRelated'      => 'profile.works',
					'galerioRelatedOrder' => 'random',
				),
			)
		);

		$this->assertSame( 'rand', Related_Query::query_vars( array(), $block )['orderby'] );
	}

	/**
	 * Without related items, the whole loop is omitted, including its heading.
	 */
	public function test_hidden_when_nothing_is_related() {
		$this->assertSame( '', $this->render( $this->loner, array( 'galerioRelated' => 'profile.works' ) ) );
	}

	/**
	 * The loop is still omitted when another filter at the default priority
	 * returns null for every block, as the Gutenberg plugin's does.
	 */
	public function test_hidden_despite_a_filter_returning_null() {
		$null = function () {
			return null;
		};
		add_filter( 'pre_render_block', $null, 10, 2 );

		$html = $this->render( $this->loner, array( 'galerioRelated' => 'profile.works' ) );

		remove_filter( 'pre_render_block', $null, 10 );
		$this->assertSame( '', $html );
	}

	/**
	 * A non-empty No results block is shown instead.
	 */
	public function test_no_results_message_shows() {
		$html = $this->render(
			$this->loner,
			array( 'galerioRelated' => 'profile.works' ),
			'<!-- wp:query-no-results --><!-- wp:paragraph --><p>No works yet.</p><!-- /wp:paragraph --><!-- /wp:query-no-results -->'
		);

		$this->assertStringContainsString( 'No works yet.', $html );
		$this->assertSame( array(), $this->titles( $html ) );
	}

	/**
	 * Loops without the setting are unchanged.
	 */
	public function test_normal_loops_are_untouched() {
		$titles = $this->titles( $this->render( $this->profile ) );

		$this->assertContains( 'Unrelated', $titles );
	}
}
