<?php
/**
 * Old slug tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Aliases\Aliases;
use Galerio\Core\Aliases\Old_Slugs;

/**
 * Redirects from an item's old slug.
 *
 * @covers \Galerio\Core\Aliases\Old_Slugs
 */
class Test_Old_Slugs extends Galerio_TestCase {

	/**
	 * Publish an item, then change its slug.
	 *
	 * @param string $type   Post type.
	 * @param string $status Status it has throughout.
	 * @return array{0: int, 1: string} ID and old address, in its query form.
	 */
	private function renamed( $type, $status = 'publish' ) {
		$id  = self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_name'   => 'slack-water',
				'post_status' => $status,
			)
		);
		$old = home_url( '/?' . $type . '=slack-water' );

		wp_update_post(
			array(
				'ID'        => $id,
				'post_name' => 'harbour-study',
			)
		);

		return array( $id, $old );
	}

	/**
	 * The types WordPress doesn't cover.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function data_types() {
		return array(
			'work'       => array( 'galerio_work' ),
			'collection' => array( 'galerio_collection' ),
			'article'    => array( 'galerio_article' ),
		);
	}

	/**
	 * An old address leads to the item's new one.
	 *
	 * @dataProvider data_types
	 *
	 * @param string $type Post type.
	 */
	public function test_old_address_leads_to_the_new_one( $type ) {
		list( $id, $old ) = $this->renamed( $type );

		$this->go_to( $old );

		$this->assertTrue( is_404() );
		$this->assertSame( get_permalink( $id ), Old_Slugs::target() );
	}

	/**
	 * WordPress looks after profiles, so their slug is recorded once.
	 */
	public function test_profiles_are_left_to_wordpress() {
		list( $id, $old ) = $this->renamed( 'galerio_profile' );

		$this->assertSame( array( 'slack-water' ), get_post_meta( $id, '_wp_old_slug', false ) );
		$this->go_to( $old );
		$this->assertSame( '', Old_Slugs::target() );
	}

	/**
	 * A slug changed twice, then put back, keeps only the others.
	 */
	public function test_a_slug_put_back_is_not_an_old_one() {
		list( $id ) = $this->renamed( 'galerio_work' );

		wp_update_post(
			array(
				'ID'        => $id,
				'post_name' => 'slack-water',
			)
		);

		$this->assertSame( array( 'harbour-study' ), get_post_meta( $id, '_wp_old_slug', false ) );
	}

	/**
	 * A draft's slug was never public.
	 */
	public function test_drafts_are_not_recorded() {
		list( $id ) = $this->renamed( 'galerio_work', 'draft' );

		$this->assertSame( array(), get_post_meta( $id, '_wp_old_slug', false ) );
	}

	/**
	 * An item that is no longer public doesn't give its address away.
	 */
	public function test_unpublished_items_are_not_found() {
		list( $id, $old ) = $this->renamed( 'galerio_work' );

		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'private',
			)
		);
		$this->go_to( $old );

		$this->assertSame( '', Old_Slugs::target() );
	}

	/**
	 * A new item at the old address wins.
	 */
	public function test_an_item_now_at_the_address_wins() {
		list( , $old ) = $this->renamed( 'galerio_work' );

		self::factory()->post->create(
			array(
				'post_type' => 'galerio_work',
				'post_name' => 'slack-water',
			)
		);
		$this->go_to( $old );

		$this->assertFalse( is_404() );
		$this->assertSame( '', Old_Slugs::target() );
	}

	/**
	 * A nested item is found by its own part of the address.
	 */
	public function test_nested_item() {
		$parent = self::factory()->post->create(
			array(
				'post_type' => 'galerio_collection',
				'post_name' => 'summer',
			)
		);
		$child  = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_collection',
				'post_name'   => 'opening',
				'post_parent' => $parent,
			)
		);
		$old    = get_permalink( $child );

		wp_update_post(
			array(
				'ID'        => $child,
				'post_name' => 'private-view',
			)
		);
		$this->go_to( $old );

		$this->assertSame( get_permalink( $child ), Old_Slugs::target() );
	}

	/**
	 * Another plugin may manage redirects.
	 */
	public function test_follows_the_redirect_setting() {
		list( , $old ) = $this->renamed( 'galerio_work' );

		update_option( Aliases::OPTION, array( 'redirect' => false ) );
		$this->go_to( $old );

		$this->assertSame( '', Old_Slugs::target() );
	}
}
