<?php
/**
 * Post meta adapter tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Field;
use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Fields\Relations;

/**
 * Runs the adapter contract against plain post meta.
 *
 * @covers \Galerio\Core\Fields\Meta_Adapter
 */
class Test_Meta_Adapter extends Galerio_Adapter_Contract_TestCase {

	/**
	 * Create the adapter under test.
	 *
	 * @return Meta_Adapter
	 */
	protected function make_adapter() {
		return new Meta_Adapter();
	}

	/**
	 * Years BCE are stored with four digits, and come back negative.
	 */
	public function test_years_bce() {
		$work  = self::factory()->post->create( array( 'post_type' => 'galerio_work' ) );
		$field = $this->field( 'work.year' );

		$this->assertTrue( $this->adapter->set( $field, $work, -664 ) );
		$this->assertSame( array( '-0664-01-01' ), $this->rows( $work, $field->source ) );
		$this->assertSame( -664, $this->adapter->get( $field, $work ) );
	}

	/**
	 * The stored rows of a field, straight from the table.
	 *
	 * @param int    $id  Post.
	 * @param string $key Meta key.
	 * @return string[]
	 */
	private function rows( $id, $key ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking exactly what's stored.
		return $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id", $id, $key ) );
	}

	/**
	 * What each kind of value is stored as. Live sites hold their data in this
	 * form, so changing it needs a migration.
	 *
	 * @dataProvider stored_rows
	 *
	 * @param string   $key   Field key.
	 * @param mixed    $value Value to save.
	 * @param string[] $rows  Rows stored.
	 */
	public function test_stored_rows( $key, $value, $rows ) {
		$field = $this->field( $key );
		$id    = $this->make_object( $field->object );

		$this->adapter->set( $field, $id, $value );

		$this->assertSame( $rows, $this->rows( $id, $field->source ) );
	}

	/**
	 * Values and their stored rows.
	 *
	 * @return array[]
	 */
	public function stored_rows() {
		$link = array(
			'url'     => 'https://example.org/me',
			'label'   => 'My site',
			'offline' => false,
		);
		$json = '{"url":"https:\/\/example.org\/me","label":"My site","offline":false}';

		return array(
			'text'          => array( 'work.definitive_title', 'Copperworks II', array( 'Copperworks II' ) ),
			'several texts' => array( 'collection.other_contributors', array( 'Sian Rees', 'Huw Davies' ), array( 'Sian Rees', 'Huw Davies' ) ),
			'date'          => array( 'collection.start_date', '2024-03-15', array( '2024-03-15' ) ),
			'year'          => array( 'work.year', 2018, array( '2018-01-01' ) ),
			'on'            => array( 'collection.shuffle_images', true, array( '1' ) ),
			'off'           => array( 'collection.shuffle_images', false, array( '0' ) ),
			'link'          => array( 'work.website', $link, array( $json ) ),
			'several links' => array( 'profile.links', array( $link ), array( "[$json]" ) ),
			'empty'         => array( 'work.definitive_title', '', array() ),
		);
	}

	/**
	 * Lists of IDs are stored as one row each, in order.
	 */
	public function test_stored_ids() {
		$work   = $this->make_object( 'work' );
		$images = array_reverse( array( $this->make_object( 'attachment' ), $this->make_object( 'attachment' ) ) );

		$this->adapter->set( $this->field( 'work.images' ), $work, $images );

		$this->assertSame( array_map( 'strval', $images ), $this->rows( $work, 'images' ) );
	}

	/**
	 * Quotes and backslashes in values survive being saved.
	 */
	public function test_slashes_survive() {
		$text = $this->field( 'work.definitive_title' );
		$link = $this->field( 'work.website' );
		$id   = $this->make_object( 'work' );

		$this->adapter->set( $text, $id, 'A "quoted" back\\slash' );
		$this->adapter->set(
			$link,
			$id,
			array(
				'url'     => 'https://example.org/a',
				'label'   => 'The "best" one',
				'offline' => false,
			)
		);

		$this->assertSame( 'A "quoted" back\\slash', $this->adapter->get( $text, $id ) );
		$this->assertSame( 'The "best" one', $this->adapter->get( $link, $id )['label'] );
	}

	/**
	 * Saving a relation updates the other side, and unlinking removes it.
	 */
	public function test_relation_updates_other_side() {
		$collection = $this->make_object( 'collection' );
		$one        = $this->make_object( 'profile' );
		$two        = $this->make_object( 'profile' );

		$this->adapter->set( $this->field( 'collection.profiles' ), $collection, array( $one, $two ) );
		$this->assertSame( array( $collection ), $this->adapter->get( $this->field( 'profile.collections' ), $one ) );
		$this->assertSame( array( $collection ), $this->adapter->get( $this->field( 'profile.collections' ), $two ) );

		$this->adapter->set( $this->field( 'collection.profiles' ), $collection, array( $two ) );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.collections' ), $one ) );
		$this->assertSame( array( $collection ), $this->adapter->get( $this->field( 'profile.collections' ), $two ) );
	}

	/**
	 * Adding to a list keeps the other item's own order.
	 */
	public function test_relation_keeps_other_sides_order() {
		$profile = $this->make_object( 'profile' );
		$first   = $this->make_object( 'collection' );
		$second  = $this->make_object( 'collection' );
		$third   = $this->make_object( 'collection' );

		$this->adapter->set( $this->field( 'profile.collections' ), $profile, array( $second, $first ) );
		$this->adapter->set( $this->field( 'collection.profiles' ), $third, array( $profile ) );

		$this->assertSame( array( $second, $first, $third ), $this->adapter->get( $this->field( 'profile.collections' ), $profile ) );
	}

	/**
	 * A work has one creator, so giving it to another profile takes it from the first.
	 */
	public function test_single_side_moves() {
		$work  = $this->make_object( 'work' );
		$first = $this->make_object( 'profile' );
		$other = $this->make_object( 'profile' );

		$this->adapter->set( $this->field( 'work.creator' ), $work, $first );
		$this->assertSame( array( $work ), $this->adapter->get( $this->field( 'profile.works' ), $first ) );

		$this->adapter->set( $this->field( 'profile.works' ), $other, array( $work ) );

		$this->assertSame( $other, $this->adapter->get( $this->field( 'work.creator' ), $work ) );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.works' ), $first ) );
	}

	/**
	 * A related-items list links both ways within one field, and not to itself.
	 */
	public function test_symmetric_relation() {
		$one = $this->make_object( 'work' );
		$two = $this->make_object( 'work' );

		$this->adapter->set( $this->field( 'work.related_works' ), $one, array( $two, $one ) );

		$this->assertSame( array( $one ), $this->adapter->get( $this->field( 'work.related_works' ), $two ) );
	}

	/**
	 * Unpublished items stay linked, on both sides.
	 */
	public function test_unpublished_items_stay_linked() {
		$profile = $this->make_object( 'profile' );
		$draft   = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_collection',
				'post_status' => 'draft',
			)
		);

		$this->adapter->set( $this->field( 'profile.collections' ), $profile, array( $draft ) );

		$this->assertSame( array( $draft ), $this->adapter->get( $this->field( 'profile.collections' ), $profile ) );
		$this->assertSame( array( $profile ), $this->adapter->get( $this->field( 'collection.profiles' ), $draft ) );
	}

	/**
	 * A one-way relation leaves the other item alone.
	 */
	public function test_one_way_relation() {
		$field = new Field(
			'work.test_framer',
			array(
				'type'   => 'relation',
				'target' => 'profile',
			)
		);

		$work   = $this->make_object( 'work' );
		$framer = $this->make_object( 'profile' );

		$this->adapter->set( $field, $work, $framer );

		$this->assertSame( $framer, $this->adapter->get( $field, $work ) );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.works' ), $framer ) );
	}

	/**
	 * A collection's curators have it among those they curated, and not among
	 * those they're featured in.
	 */
	public function test_curators() {
		$collection = $this->make_object( 'collection' );
		$profile    = $this->make_object( 'profile' );

		$this->adapter->set( $this->field( 'collection.curators' ), $collection, array( $profile ) );
		$this->assertSame( array( $collection ), $this->adapter->get( $this->field( 'profile.curated_collections' ), $profile ) );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.collections' ), $profile ) );

		$this->adapter->set( $this->field( 'collection.curators' ), $collection, array() );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.curated_collections' ), $profile ) );
	}

	/**
	 * Curators chosen before profiles listed them are added by a repair.
	 */
	public function test_repair_adds_earlier_curators() {
		$collection = $this->make_object( 'collection' );
		$profile    = $this->make_object( 'profile' );
		add_post_meta( $collection, 'curators', $profile );

		Relations::repair( Relations::audit() );

		$this->assertSame( array( $collection ), $this->adapter->get( $this->field( 'profile.curated_collections' ), $profile ) );
	}

	/**
	 * A deleted item leaves the lists of what it was linked to.
	 */
	public function test_forget() {
		$profile = $this->make_object( 'profile' );
		$gone    = $this->make_object( 'collection' );
		$kept    = $this->make_object( 'collection' );

		$this->adapter->set( $this->field( 'profile.collections' ), $profile, array( $gone, $kept ) );

		Galerio\Core\Fields\Relations::forget( $gone );

		$this->assertSame( array( $kept ), $this->adapter->get( $this->field( 'profile.collections' ), $profile ) );
	}

	/**
	 * Add a stored row directly, as a plugin writing post meta would.
	 *
	 * @param int    $id    Post.
	 * @param string $key   Meta key.
	 * @param int    $value Value.
	 */
	private function add_row( $id, $key, $value ) {
		add_post_meta( $id, $key, $value );
	}

	/**
	 * A link only one side has is added to the other.
	 */
	public function test_repair_adds_missing_side() {
		$profile    = $this->make_object( 'profile' );
		$collection = $this->make_object( 'collection' );

		$this->add_row( $profile, 'collections', $collection );

		$issues = Relations::audit();
		$this->assertSame( Relations::ONE_WAY, $issues[0]['issue'] );

		Relations::repair( $issues );

		$this->assertSame( array( $profile ), $this->adapter->get( $this->field( 'collection.profiles' ), $collection ) );
		$this->assertSame( array(), Relations::audit() );
	}

	/**
	 * A link to something that no longer exists is removed.
	 */
	public function test_repair_removes_missing_links() {
		$profile = $this->make_object( 'profile' );

		$this->add_row( $profile, 'collections', 999999 );

		$issues = Relations::audit();
		$this->assertSame( Relations::MISSING, $issues[0]['issue'] );

		Relations::repair( $issues );

		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.collections' ), $profile ) );
		$this->assertSame( array(), Relations::audit() );
	}

	/**
	 * A work's creator wins over another profile's list that claims the work.
	 */
	public function test_repair_keeps_single_item_field() {
		$work     = $this->make_object( 'work' );
		$creator  = $this->make_object( 'profile' );
		$claimant = $this->make_object( 'profile' );

		$this->adapter->set( $this->field( 'work.creator' ), $work, $creator );
		$this->add_row( $claimant, 'works', $work );

		$issues = Relations::audit();
		$this->assertSame( Relations::CONFLICT, $issues[0]['issue'] );

		Relations::repair( $issues );

		$this->assertSame( $creator, $this->adapter->get( $this->field( 'work.creator' ), $work ) );
		$this->assertSame( array( $work ), $this->adapter->get( $this->field( 'profile.works' ), $creator ) );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.works' ), $claimant ) );
		$this->assertSame( array(), Relations::audit() );
	}

	/**
	 * Two profiles claiming a creatorless work: the first gets it, the other lets go.
	 */
	public function test_repair_with_two_claims() {
		$work   = $this->make_object( 'work' );
		$first  = $this->make_object( 'profile' );
		$second = $this->make_object( 'profile' );

		$this->add_row( $first, 'works', $work );
		$this->add_row( $second, 'works', $work );

		Relations::repair( Relations::audit() );

		$this->assertSame( $first, $this->adapter->get( $this->field( 'work.creator' ), $work ) );
		$this->assertSame( array( $work ), $this->adapter->get( $this->field( 'profile.works' ), $first ) );
		$this->assertSame( array(), $this->adapter->get( $this->field( 'profile.works' ), $second ) );
		$this->assertSame( array(), Relations::audit() );
	}

	/**
	 * Agreed relationships aren't touched, and their order stays.
	 */
	public function test_repair_leaves_agreed_links_alone() {
		$collection = $this->make_object( 'collection' );
		$profiles   = array( $this->make_object( 'profile' ), $this->make_object( 'profile' ) );
		$profiles   = array_reverse( $profiles );

		$this->adapter->set( $this->field( 'collection.profiles' ), $collection, $profiles );

		$this->assertSame( array(), Relations::audit() );
		$this->assertSame( $profiles, $this->adapter->get( $this->field( 'collection.profiles' ), $collection ) );
	}
}
