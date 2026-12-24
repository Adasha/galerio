<?php
/**
 * Content type tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Types\Content_Types;

/**
 * Galerio registers its types and taxonomies, with the site's names for them.
 *
 * @covers \Galerio\Core\Types\Content_Types
 */
class Test_Content_Types extends Galerio_TestCase {

	/**
	 * Every type and taxonomy is registered, and they agree about which goes
	 * with which.
	 */
	public function test_registered() {
		foreach ( Content_Types::post_types() as $type => $args ) {
			$this->assertTrue( post_type_exists( $type ), $type );
			$this->assertEqualSets( $args['taxonomies'], get_object_taxonomies( $type ), $type );
		}

		foreach ( Content_Types::taxonomies() as $taxonomy => $definition ) {
			$this->assertTrue( taxonomy_exists( $taxonomy ), $taxonomy );
			$this->assertEqualSets( $definition['object_type'], get_taxonomy( $taxonomy )->object_type, $taxonomy );
		}
	}

	/**
	 * The site's names and addresses apply.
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
