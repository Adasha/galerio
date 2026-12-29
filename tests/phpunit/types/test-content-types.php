<?php
/**
 * Content type tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Types\Content_Types;

/**
 * Tests registration of types and taxonomies.
 *
 * @covers \Galerio\Core\Types\Content_Types
 */
class Test_Content_Types extends Galerio_TestCase {

	/**
	 * All types and taxonomies are registered and consistently associated.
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
	 * Aliases are applied.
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
	 * Galerio's capabilities are applied to types and taxonomies.
	 */
	public function test_type_capabilities_apply() {
		$type = new WP_Post_Type( 'galerio_profile', Content_Types::post_types()['galerio_profile'] );

		$this->assertSame( 'edit_galerio_profiles', $type->cap->edit_posts );
	}

	/**
	 * Core's content ability returns published items, and drafts only to users
	 * who can read them.
	 */
	public function test_content_ability() {
		if ( ! class_exists( 'WP_Abilities_Content' ) ) {
			$this->markTestSkipped( 'Needs WordPress 7.2.' );
		}

		// The test library leaves out core's abilities, which can only be registered on their actions.
		if ( ! wp_has_ability( 'core/content-query' ) ) {
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_categories_init';
			wp_has_ability_category( 'content' ) || wp_register_core_ability_categories();
			$GLOBALS['wp_current_filter'][] = 'wp_abilities_api_init';
			( new WP_Abilities_Content() )->register();
			array_splice( $GLOBALS['wp_current_filter'], -2 );
			// phpcs:enable
		}

		$ability = wp_get_ability( 'core/content-query' );

		foreach ( array_keys( Content_Types::post_types() ) as $type ) {
			$item  = self::factory()->post->create( array( 'post_type' => $type ) );
			$draft = self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_status' => 'draft',
				)
			);
			$input = array(
				'where' => array(
					'type' => $type,
					'ids'  => array( $item, $draft ),
				),
			);

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( array( $item ), wp_list_pluck( $ability->execute( $input )['items'], 'id' ), $type );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$this->assertEqualSets( array( $item, $draft ), wp_list_pluck( $ability->execute( $input )['items'], 'id' ), $type );

			wp_set_current_user( 0 );
			$this->assertWPError( $ability->execute( $input ), $type );
		}
	}
}
