<?php
/**
 * Link store tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Fields\Pods_Adapter;
use Galerio\Core\Fields\Relations;
use Galerio\Core\Pods\Link_Store;

/**
 * Pods' copies of the lists, brought up to date before a site returns to Pods.
 *
 * @covers \Galerio\Core\Pods\Link_Store
 */
class Test_Link_Store extends Galerio_TestCase {

	/**
	 * Create an item.
	 *
	 * @param string $type Post type.
	 * @return int
	 */
	private function item( $type ) {
		return self::factory()->post->create( array( 'post_type' => $type ) );
	}

	/**
	 * Run something as it would be on native data, with Pods out of post meta.
	 *
	 * @param callable $callback What to run.
	 * @return mixed
	 */
	private function without_pods( callable $callback ) {
		pods_no_conflict_on( 'post' );

		try {
			return $callback();
		} finally {
			pods_no_conflict_off( 'post' );
		}
	}

	/**
	 * Save a field.
	 *
	 * @param string $adapter Adapter class.
	 * @param string $key     Field key.
	 * @param int    $id      Item.
	 * @param mixed  $value   Value.
	 */
	private function save( $adapter, $key, $id, $value ) {
		( new $adapter() )->set( galerio_fields()->get( $key ), $id, $value );
	}

	/**
	 * Read a field through Pods, from its own copies.
	 *
	 * @param string $key Field key.
	 * @param int    $id  Item.
	 * @return mixed
	 */
	private function read_with_pods( $key, $id ) {
		pods_api()->cache_flush_pods();
		wp_cache_flush();

		return ( new Pods_Adapter() )->get( galerio_fields()->get( $key ), $id );
	}

	/**
	 * A field's rows in Pods' table.
	 *
	 * @param int $id Item.
	 * @return array[]
	 */
	private function table_rows( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pods' own table.
		return $wpdb->get_results( $wpdb->prepare( "SELECT pod_id, field_id, item_id, related_pod_id, related_field_id, related_item_id, weight FROM {$wpdb->prefix}podsrel WHERE item_id = %d ORDER BY field_id, weight", $id ), ARRAY_A );
	}

	/**
	 * What Pods has just saved needs no changes, so the copies are written the
	 * way Pods writes them.
	 */
	public function test_agrees_with_what_pods_saves() {
		$work     = $this->item( 'galerio_work' );
		$profiles = array( $this->item( 'galerio_profile' ), $this->item( 'galerio_profile' ) );
		$show     = $this->item( 'galerio_collection' );

		$this->save( Pods_Adapter::class, 'work.creator', $work, $profiles[0] );
		$this->save( Pods_Adapter::class, 'collection.profiles', $show, array( $profiles[1], $profiles[0] ) );

		$counts = Link_Store::rebuild( true );

		$this->assertGreaterThan( 0, $counts['checked'] );
		$this->assertSame( 0, $counts['changed'] );
	}

	/**
	 * Copies made from nothing are the same rows Pods had written.
	 */
	public function test_restores_the_rows_pods_wrote() {
		global $wpdb;

		$show     = $this->item( 'galerio_collection' );
		$profiles = array( $this->item( 'galerio_profile' ), $this->item( 'galerio_profile' ) );

		$this->save( Pods_Adapter::class, 'collection.profiles', $show, $profiles );
		$before = $this->table_rows( $show );
		$this->assertCount( 2, $before );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pods' own table.
		$wpdb->query( "DELETE FROM {$wpdb->prefix}podsrel" );
		Link_Store::rebuild();

		$this->assertSame( $before, $this->table_rows( $show ) );
	}

	/**
	 * Links added, reordered and removed on native data are what Pods reads
	 * afterwards, from both sides.
	 */
	public function test_keeps_changes_made_on_native_data() {
		$show                           = $this->item( 'galerio_collection' );
		list( $first, $second, $third ) = array( $this->item( 'galerio_profile' ), $this->item( 'galerio_profile' ), $this->item( 'galerio_profile' ) );

		$this->save( Pods_Adapter::class, 'collection.profiles', $show, array( $first, $second ) );

		$this->without_pods(
			function () use ( $show, $second, $third ) {
				$this->save( Meta_Adapter::class, 'collection.profiles', $show, array( $third, $second ) );
			}
		);

		$dry = Link_Store::rebuild( true );
		$this->assertSame( $dry, Link_Store::rebuild( true ), 'A dry run changes nothing.' );
		$this->assertSame( 3, $dry['changed'] );

		$this->assertSame( $dry, Link_Store::rebuild() );
		$this->assertSame( 0, Link_Store::rebuild( true )['changed'] );

		$this->assertSame( array( $third, $second ), $this->read_with_pods( 'collection.profiles', $show ) );
		$this->assertSame( array( $show ), $this->read_with_pods( 'profile.collections', $third ) );
		$this->assertSame( array(), $this->read_with_pods( 'profile.collections', $first ) );
	}

	/**
	 * Nothing is left behind for an item deleted on native data.
	 */
	public function test_clears_deleted_items() {
		$show    = $this->item( 'galerio_collection' );
		$profile = $this->item( 'galerio_profile' );

		$this->save( Pods_Adapter::class, 'collection.profiles', $show, array( $profile ) );

		// Delete it as WordPress would with Pods off.
		$this->without_pods(
			function () use ( $show ) {
				global $wpdb;

				Relations::forget( $show );
				$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $show ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Keeps Pods' delete hooks out of it.
				$wpdb->delete( $wpdb->posts, array( 'ID' => $show ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Keeps Pods' delete hooks out of it.
			}
		);

		$this->assertCount( 1, $this->table_rows( $show ) );
		Link_Store::rebuild();

		$this->assertSame( array(), $this->table_rows( $show ) );
		$this->assertSame( array(), $this->table_rows( $profile ) );
	}

	/**
	 * A site can only return to Pods while Pods' definitions are there.
	 */
	public function test_has_definitions() {
		global $wpdb;

		$this->assertTrue( Link_Store::has_definitions() );

		$wpdb->update( $wpdb->posts, array( 'post_type' => 'gone' ), array( 'post_type' => '_pods_field' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rolled back after the test.
		$this->assertFalse( Link_Store::has_definitions() );
	}
}
