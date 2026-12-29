<?php
/**
 * Ability tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Abilities\Items_Query;

/**
 * Tests finding and getting items through the Abilities API.
 *
 * @covers \Galerio\Core\Abilities\Abilities
 * @covers \Galerio\Core\Abilities\Items_Query
 * @covers \Galerio\Core\Abilities\Item_Get
 */
class Test_Abilities extends Galerio_TestCase {

	/**
	 * Sign in as a subscriber, who has no access beyond a visitor's.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Needs WordPress 6.9.' );
		}

		$this->sign_in( 'subscriber' );
	}

	/**
	 * Restore the settings.
	 */
	public function tear_down() {
		delete_option( 'galerio_settings_catalogue' );
		parent::tear_down();
	}

	/**
	 * Sign in as a new user.
	 *
	 * @param string $role Role.
	 */
	private function sign_in( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Create an item.
	 *
	 * @param string $name   Object, such as work.
	 * @param string $title  Title.
	 * @param array  $values Field values by name.
	 * @param array  $post   Other post properties.
	 * @return int
	 */
	private function item( $name, $title, array $values = array(), array $post = array() ) {
		$id = self::factory()->post->create(
			$post + array(
				'post_type'    => "galerio_$name",
				'post_title'   => $title,
				'post_excerpt' => '',
				'post_content' => '',
			)
		);

		foreach ( $values as $field => $value ) {
			galerio_fields()->save( galerio_fields()->get( "$name.$field" ), $id, $value );
		}

		return $id;
	}

	/**
	 * Titles found.
	 *
	 * @param array  $where Filters.
	 * @param string $sort  Order.
	 * @return string[]
	 */
	private function find( array $where, $sort = 'title' ) {
		$result = wp_get_ability( 'galerio/items-query' )->execute(
			array(
				'where' => $where,
				'sort'  => $sort,
			)
		);

		$this->assertNotWPError( $result );

		return wp_list_pluck( $result['items'], 'title' );
	}

	/**
	 * Get an item.
	 *
	 * @param int $id Item.
	 * @return array|WP_Error
	 */
	private function get( $id ) {
		return wp_get_ability( 'galerio/item-get' )->execute( array( 'id' => $id ) );
	}

	/**
	 * Works are found by creator, years, terms and search.
	 */
	public function test_find_works() {
		$ann = $this->item( 'profile', 'Ann Bell' );

		$this->item(
			'work',
			'Cat',
			array(
				'year'    => -664,
				'year_to' => -525,
			)
		);
		$this->item(
			'work',
			'Harbour',
			array(
				'year'    => 1850,
				'year_to' => 1860,
				'creator' => $ann,
			)
		);
		$this->item( 'work', 'Moor', array( 'date_text' => '18th century' ) );
		$tide = $this->item(
			'work',
			'Tide',
			array(
				'year'    => 1900,
				'creator' => $ann,
				'medium'  => 'Oil on canvas',
			)
		);
		$this->item( 'work', 'Undated' );

		$parent = self::factory()->term->create(
			array(
				'taxonomy' => 'galerio_medium',
				'name'     => 'Painting',
			)
		);
		$child  = self::factory()->term->create(
			array(
				'taxonomy' => 'galerio_medium',
				'name'     => 'Oil',
				'parent'   => $parent,
			)
		);
		wp_set_object_terms( $tide, $child, 'galerio_medium' );

		$works = array( 'type' => 'galerio_work' );

		$this->assertSame( array( 'Harbour', 'Tide' ), $this->find( $works + array( 'creator' => $ann ) ) );
		$this->assertSame(
			array( 'Harbour' ),
			$this->find(
				$works + array(
					'year_from' => 1855,
					'year_to'   => 1870,
				)
			)
		);
		$this->assertSame( array( 'Cat' ), $this->find( $works + array( 'year_to' => -1 ) ) );
		$this->assertSame(
			array( 'Cat', 'Moor' ),
			$this->find(
				$works + array(
					'year_from' => -600,
					'year_to'   => 1800,
				)
			)
		);
		$this->assertSame(
			array( 'Tide' ),
			$this->find(
				$works + array(
					'creator'   => $ann,
					'year_from' => 1861,
				)
			)
		);
		$this->assertSame( array( 'Tide' ), $this->find( $works + array( 'terms' => array( 'galerio_medium' => 'painting' ) ) ) );
		$this->assertSame( array( 'Tide' ), $this->find( $works + array( 'terms' => array( 'galerio_medium' => 'Oil' ) ) ) );
		$this->assertSame( array( 'Tide' ), $this->find( $works + array( 'search' => 'canvas' ) ) );
		$this->assertSame( array( 'Harbour', 'Tide' ), $this->find( $works + array( 'search' => 'bell' ) ) );
		$this->assertSame( array( 'Tide', 'Harbour', 'Moor', 'Cat', 'Undated' ), $this->find( $works, 'year' ) );
	}

	/**
	 * Collections are found by status, and other types by search.
	 */
	public function test_find_other_types() {
		$this->item(
			'collection',
			'Then',
			array(
				'start_date' => '2001-01-01',
				'end_date'   => '2001-02-01',
			)
		);
		$this->item( 'collection', 'Now', array( 'start_date' => '2001-01-01' ) );
		$this->item( 'profile', 'Ann Bell' );
		$this->item( 'profile', 'Cy Dean' );
		$this->item( 'article', 'Opening night' );

		$this->assertSame(
			array( 'Then' ),
			$this->find(
				array(
					'type' => 'galerio_collection',
					'when' => 'past',
				)
			)
		);
		$this->assertSame(
			array( 'Now' ),
			$this->find(
				array(
					'type' => 'galerio_collection',
					'when' => 'current',
				)
			)
		);
		$this->assertSame(
			array( 'Ann Bell' ),
			$this->find(
				array(
					'type'   => 'galerio_profile',
					'search' => 'bell',
				)
			)
		);
		$this->assertSame( array( 'Opening night' ), $this->find( array( 'type' => 'galerio_article' ) ) );
	}

	/**
	 * An edition with none left counts as sold.
	 */
	public function test_find_by_availability() {
		update_option( 'galerio_settings_catalogue', '1' );

		$this->item(
			'work',
			'Free',
			array(
				'availability' => 'available',
				'price'        => 50,
			)
		);
		$this->item(
			'work',
			'Gone',
			array(
				'availability'       => 'available',
				'edition_size'       => 5,
				'editions_available' => 0,
			)
		);

		// Run directly, as the catalogue was off when the schema was registered.
		$found = Items_Query::execute(
			array(
				'where' => array(
					'type'         => 'galerio_work',
					'availability' => 'available',
				),
			)
		);

		$this->assertSame( array( 'Free' ), wp_list_pluck( $found['items'], 'title' ) );
		$this->assertSame( 'available', $found['items'][0]['fields']['availability'] );
		$this->assertStringContainsString( '50', $found['items'][0]['fields']['price_label'] );
	}

	/**
	 * Drafts and items with a password aren't found, even by administrators.
	 */
	public function test_only_published_items_are_found() {
		$this->item( 'work', 'Shown' );
		$this->item( 'work', 'Draft', array(), array( 'post_status' => 'draft' ) );
		$this->item( 'work', 'Private', array(), array( 'post_status' => 'private' ) );
		$this->item( 'work', 'Locked', array(), array( 'post_password' => 'x' ) );
		$this->sign_in( 'administrator' );

		$this->assertSame( array( 'Shown' ), $this->find( array( 'type' => 'galerio_work' ) ) );
	}

	/**
	 * Results are paged, with totals.
	 */
	public function test_pages() {
		foreach ( array( 'A', 'B', 'C' ) as $title ) {
			$this->item( 'work', $title );
		}

		$ability = wp_get_ability( 'galerio/items-query' );
		$input   = array(
			'where'      => array( 'type' => 'galerio_work' ),
			'sort'       => 'title',
			'pagination' => array(
				'page'     => 2,
				'per_page' => 2,
			),
		);
		$result  = $ability->execute( $input );

		$this->assertSame( array( 'C' ), wp_list_pluck( $result['items'], 'title' ) );
		$this->assertSame(
			array(
				'total'       => 3,
				'total_pages' => 2,
			),
			$result['pagination']
		);

		$input['pagination']['page'] = 3;
		$this->assertWPError( $ability->execute( $input ) );
	}

	/**
	 * Input that can't be honoured is refused rather than ignored.
	 *
	 * @dataProvider refused
	 * @param array  $where Filters.
	 * @param string $sort  Order.
	 */
	public function test_refused_input( array $where, $sort = 'newest' ) {
		$this->assertWPError(
			wp_get_ability( 'galerio/items-query' )->execute(
				array(
					'where' => $where,
					'sort'  => $sort,
				)
			)
		);
	}

	/**
	 * Refused input.
	 *
	 * @return array[]
	 */
	public function refused() {
		return array(
			'other type'       => array( array( 'type' => 'post' ) ),
			'other filter'     => array(
				array(
					'type'     => 'galerio_work',
					'nonsense' => 1,
				),
			),
			'filter of works'  => array(
				array(
					'type'      => 'galerio_profile',
					'year_from' => 1900,
				),
			),
			'order of works'   => array( array( 'type' => 'galerio_profile' ), 'year' ),
			'unknown term'     => array(
				array(
					'type'  => 'galerio_work',
					'terms' => array( 'galerio_medium' => 'nonsense' ),
				),
			),
			'taxonomy of type' => array(
				array(
					'type'  => 'galerio_work',
					'terms' => array( 'galerio_role' => 'staff' ),
				),
			),
			'unknown creator'  => array(
				array(
					'type'    => 'galerio_work',
					'creator' => 999999,
				),
			),
			'reversed years'   => array(
				array(
					'type'      => 'galerio_work',
					'year_from' => 1900,
					'year_to'   => 1800,
				),
			),
		);
	}

	/**
	 * An item comes with its terms and related items. Unpublished ones are left
	 * out.
	 */
	public function test_get_item() {
		$ann   = $this->item( 'profile', 'Ann &amp; Bell' );
		$show  = $this->item( 'collection', 'Show' );
		$draft = $this->item( 'collection', 'Secret show', array(), array( 'post_status' => 'draft' ) );
		$work  = $this->item(
			'work',
			'Tide',
			array(
				'creator'     => $ann,
				'year'        => 1900,
				'collections' => array( $show, $draft ),
				'description' => 'Rough sea',
			)
		);
		wp_set_object_terms( $work, 'Oil', 'galerio_medium' );

		$item = $this->get( $work );

		$this->assertSame( 'Tide', $item['title'] );
		$this->assertSame( 'Oil', $item['terms']['galerio_medium'][0]['name'] );
		$this->assertSame( 1900, $item['fields']['year'] );
		$this->assertSame( "<p>Rough sea</p>\n", $item['fields']['description'] );
		$this->assertSame( array( $ann, 'Ann & Bell' ), array( $item['fields']['creator']['id'], $item['fields']['creator']['title'] ) );
		$this->assertSame( array( $show ), wp_list_pluck( $item['fields']['collections'], 'id' ) );
		$this->assertArrayNotHasKey( 'dimensions', $item['fields'] );
		$this->assertArrayNotHasKey( 'price', $item['fields'] );

		// The other side lists the work.
		$this->assertSame( array( $work ), wp_list_pluck( $this->get( $ann )['fields']['works'], 'id' ) );
	}

	/**
	 * Private and hidden details are left out for administrators too.
	 */
	public function test_private_details_are_never_returned() {
		update_option( 'galerio_settings_catalogue', '1' );
		$this->sign_in( 'administrator' );

		$work    = $this->item(
			'work',
			'Tide',
			array(
				'owner'                => 'A. Collector',
				'valuation'            => 9000,
				'valuation_notes'      => 'For insurance',
				'location'             => 'Vault 7',
				'location_private'     => true,
				'availability'         => 'available',
				'price'                => 1234,
				'price_on_application' => true,
			)
		);
		$profile = $this->item(
			'profile',
			'Ann Bell',
			array(
				'nationality'      => 'Welsh',
				'show_nationality' => false,
			)
		);
		$json    = wp_json_encode( array( $this->get( $work ), $this->get( $profile ) ) );

		foreach ( array( 'Collector', '9000', 'insurance', 'Vault', '1234', 'Welsh' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $json );
		}

		$this->assertStringContainsString( 'Price on application', $json );
	}

	/**
	 * Items are only returned to users who can read them.
	 */
	public function test_get_needs_access() {
		$own    = $this->item( 'work', 'Own draft', array(), array( 'post_status' => 'draft' ) );
		$other  = self::factory()->user->create();
		$draft  = $this->item(
			'work',
			'Draft',
			array(),
			array(
				'post_status' => 'draft',
				'post_author' => $other,
			)
		);
		$trash  = $this->item( 'work', 'Trash', array(), array( 'post_status' => 'trash' ) );
		$post   = self::factory()->post->create();
		$locked = $this->item(
			'work',
			'Locked',
			array( 'medium' => 'Oil' ),
			array(
				'post_password' => 'x',
				'post_author'   => $other,
			)
		);

		foreach ( array( $draft, $trash, $post, 999999 ) as $id ) {
			$this->assertWPError( $this->get( $id ) );
		}

		$this->assertSame( 'Own draft', $this->get( $own )['title'] );
		$this->assertTrue( $this->get( $locked )['protected'] );
		$this->assertArrayNotHasKey( 'fields', $this->get( $locked ) );

		$this->sign_in( 'administrator' );
		$this->assertSame( 'draft', $this->get( $draft )['status'] );
		$this->assertSame( 'Oil', $this->get( $locked )['fields']['medium'] );
		$this->assertWPError( $this->get( $trash ) );
	}

	/**
	 * Abilities are available over REST, to signed-in users only.
	 */
	public function test_rest() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebuilt with its hooks.

		$this->item( 'work', 'Tide', array( 'year' => 1900 ) );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/galerio/items-query/run' );
		// Query strings hold text only.
		$request->set_query_params(
			array(
				'input' => array(
					'where' => array(
						'type'      => 'galerio_work',
						'year_from' => '1899',
					),
				),
			)
		);

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Tide', $response->get_data()['items'][0]['title'] );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
	}
}
