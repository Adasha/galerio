<?php
/**
 * Native content type tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Types\Content_Types;

/**
 * Galerio's own definitions match what the Pods package registers, so moving
 * to them changes nothing but the wording of a few labels.
 *
 * @covers \Galerio\Core\Types\Content_Types
 */
class Test_Content_Types extends Galerio_TestCase {

	/**
	 * Nothing differs from what the package registers.
	 */
	public function test_matches_the_package() {
		$this->assertSame( array(), Content_Types::differences() );
	}

	/**
	 * A site whose types are defined in Pods stays on Pods.
	 */
	public function test_pods_site_stays_on_pods() {
		$this->forget_choice();

		$this->assertFalse( Content_Types::active() );

		Content_Types::settle();

		$this->assertSame( '0', get_option( Content_Types::OPTION ) );
		$this->assertFalse( Content_Types::active() );
	}

	/**
	 * A site without those definitions uses native data, even if Pods is there
	 * for something else, and importing them later doesn't change that.
	 */
	public function test_new_site_uses_native_data() {
		global $wpdb;

		$this->forget_choice();
		$wpdb->query( "UPDATE {$wpdb->posts} SET post_name = CONCAT( 'other_', post_name ) WHERE post_type = '_pods_pod'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rolled back after the test.
		update_option( 'rewrite_rules', array( 'old' => 'rule' ) );

		$this->assertTrue( Content_Types::active() );

		Content_Types::settle();

		$this->assertSame( '1', get_option( Content_Types::OPTION ) );
		$this->assertFalse( get_option( 'rewrite_rules' ), 'Addresses are rebuilt with the new types.' );

		$wpdb->query( "UPDATE {$wpdb->posts} SET post_name = SUBSTRING( post_name, 7 ) WHERE post_type = '_pods_pod'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rolled back after the test.

		$this->assertTrue( Content_Types::active() );
	}

	/**
	 * A site that has moved stays on native data, though Pods' definitions are
	 * still in its database.
	 */
	public function test_moved_site_stays_on_native_data() {
		$this->forget_choice();
		update_option( Content_Types::OPTION, '1' );

		$this->assertTrue( Content_Types::active() );
	}

	/**
	 * Go back to before Galerio Core first ran, without the development
	 * plugin's filter, which answers for the test site.
	 */
	private function forget_choice() {
		remove_all_filters( 'galerio_native_data' );
		delete_option( Content_Types::OPTION );
	}

	/**
	 * Native definitions take the same aliases as the package's.
	 */
	public function test_aliases_apply() {
		update_option(
			Galerio\Core\Aliases\Aliases::OPTION,
			array(
				'types' => array(
					'work' => array(
						'singular' => 'Artwork',
						'plural'   => 'Artworks',
						'slug'     => 'artwork',
						'archive'  => 'artworks',
					),
				),
			)
		);

		$args = Content_Types::post_types()['galerio_work'];
		$type = new WP_Post_Type( 'galerio_work', $args );

		delete_option( Galerio\Core\Aliases\Aliases::OPTION );

		$this->assertSame( 'Artworks', $type->label );
		$this->assertSame( 'artwork', $type->rewrite['slug'] );
		$this->assertSame( 'artworks', $type->has_archive );
		$this->assertSame( 'Add new artwork', $type->labels->add_new_item );
		$this->assertSame( 'No artworks found', $type->labels->not_found );
		$this->assertSame( 'Artwork updated', $type->labels->item_updated );
	}

	/**
	 * Every type and taxonomy's permissions are as Galerio sets them.
	 */
	public function test_type_capabilities_apply() {
		$type = new WP_Post_Type( 'galerio_profile', Content_Types::post_types()['galerio_profile'] );

		$this->assertSame( 'edit_galerio_profiles', $type->cap->edit_posts );
	}
}
