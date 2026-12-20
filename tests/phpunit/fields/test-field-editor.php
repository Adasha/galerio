<?php
/**
 * Native field editor tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Featured_Image;
use Galerio\Core\Fields\Field_Editor;

/**
 * What the editor is given to draw.
 *
 * @covers \Galerio\Core\Fields\Field_Editor
 */
class Test_Field_Editor extends Galerio_TestCase {

	/**
	 * The names of the fields a user sees on an object.
	 *
	 * @param string $object_name Object name.
	 * @param string $role        User's role.
	 * @return string[]
	 */
	private function visible( $object_name, $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$names = array();

		foreach ( Field_Editor::groups( $object_name ) as $group ) {
			$names = array_merge( $names, wp_list_pluck( $group['fields'], 'name' ) );
		}

		return $names;
	}

	/**
	 * Fields are in the groups' order, and worked-out fields aren't editable.
	 */
	public function test_groups() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$groups = Field_Editor::groups( 'work' );

		$this->assertSame( array( 'details', 'images', 'description', 'relationships', 'cataloging' ), wp_list_pluck( $groups, 'name' ) );
		$this->assertSame( 'definitive_title', $groups[0]['fields'][0]['name'] );
		$this->assertNotContains( 'date_label', $this->visible( 'work', 'administrator' ) );
	}

	/**
	 * A student doesn't see what's limited to other roles, and an editor does.
	 */
	public function test_roles() {
		$student = $this->visible( 'profile', 'contributor' );

		$this->assertContains( 'bio', $student );
		$this->assertContains( 'nationality', $student );
		$this->assertContains( 'show_nationality', $student );
		$this->assertNotContains( 'year_of_birth', $student );
		$this->assertNotContains( 'collections', $student );

		$this->assertContains( 'year_of_birth', $this->visible( 'profile', 'editor' ) );
		$this->assertNotContains( 'valuation', $this->visible( 'work', 'author' ) );
		$this->assertContains( 'valuation', $this->visible( 'work', 'editor' ) );
	}

	/**
	 * The switch for using the portrait as the profile's image follows Show
	 * portrait, and is saved as post meta.
	 */
	public function test_portrait_switch() {
		$names = $this->visible( 'profile', 'contributor' );
		$at    = array_search( 'show_portrait', $names, true );

		$this->assertSame( Featured_Image::USE, $names[ $at + 1 ] );

		$fields = Field_Editor::groups( 'profile' )[0]['fields'];
		$switch = $fields[ array_search( Featured_Image::USE, wp_list_pluck( $fields, 'name' ), true ) ];

		$this->assertSame( Featured_Image::USE, $switch['meta'] );
		$this->assertStringNotContainsString( '{profile}', $switch['description'] );
		$this->assertNotContains( Featured_Image::USE, $this->visible( 'work', 'editor' ) );
	}

	/**
	 * Unpublished items can be picked only by people who can edit that type.
	 */
	public function test_relationship_statuses() {
		$statuses = function ( $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			foreach ( Field_Editor::groups( 'work' )[0]['fields'] as $field ) {
				if ( 'creator' === $field['name'] ) {
					return $field['statuses'];
				}
			}
		};

		$this->assertContains( 'draft', $statuses( 'editor' ) );
		$this->assertSame( array( 'publish' ), $statuses( 'subscriber' ) );
	}

	/**
	 * Fields of a unit are next to each other in one group, so they stay together.
	 */
	public function test_units_stay_together() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'galerio_settings_catalogue', '1' );

		foreach ( array( 'work', 'profile', 'collection', 'article' ) as $object_name ) {
			$seen = array();

			foreach ( Field_Editor::groups( $object_name ) as $group ) {
				$previous = '';

				foreach ( $group['fields'] as $field ) {
					if ( $field['unit'] && $field['unit'] !== $previous ) {
						$this->assertNotContains( $field['unit'], $seen, "$object_name: {$field['name']}" );
						$seen[] = $field['unit'];
					}

					$previous = $field['unit'];
				}
			}
		}

		delete_option( 'galerio_settings_catalogue' );

		$names = wp_list_pluck( Field_Editor::groups( 'profile' )[0]['fields'], 'name' );

		$this->assertSame( array_search( 'nationality', $names, true ) + 1, array_search( 'show_nationality', $names, true ) );
	}

	/**
	 * Private fields say so, but not the switches that make others private.
	 */
	public function test_private_fields() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$fields = array();

		foreach ( Field_Editor::groups( 'work' ) as $group ) {
			$fields += array_column( $group['fields'], null, 'name' );
		}

		$this->assertTrue( $fields['owner']['private'] );
		$this->assertFalse( $fields['year']['private'] );
		$this->assertFalse( $fields['location_private']['private'] );
		$this->assertSame( 'location_private', $fields['location']['privateIf'] );
	}

	/**
	 * Fields wait only for fields of their own group that the user has too.
	 */
	public function test_conditions() {
		update_option( 'galerio_settings_catalogue', '1' );

		foreach ( array( 'administrator', 'contributor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			foreach ( array( 'work', 'profile', 'collection', 'article' ) as $object_name ) {
				foreach ( Field_Editor::groups( $object_name ) as $group ) {
					$names = wp_list_pluck( $group['fields'], 'name' );

					foreach ( $group['fields'] as $field ) {
						$this->assertSame( array(), array_diff( array_keys( (array) $field['showIf'] ), $names ), "$object_name: {$field['name']}" );
					}
				}
			}
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$fields = array();

		foreach ( Field_Editor::groups( 'work' ) as $group ) {
			$fields += array_column( $group['fields'], null, 'name' );
		}

		delete_option( 'galerio_settings_catalogue' );

		$this->assertSame( array( 'availability' => array( 'available', 'reserved' ) ), (array) $fields['price']['showIf'] );
		$this->assertSame( array( 'edition_size' => true ), (array) $fields['editions_available']['showIf'] );
		$this->assertNotEmpty( $fields['year_to']['reveal'] );
		$this->assertSame( '', $fields['year']['reveal'] );
	}

	/**
	 * A condition on a field the user can't edit is left out, as the editor
	 * couldn't tell whether it's met.
	 */
	public function test_condition_on_a_field_out_of_reach() {
		galerio_fields()->register(
			'article.test_waiting',
			array(
				'group'   => 'details',
				'show_if' => array( 'test_limited' => true ),
			)
		);
		galerio_fields()->register(
			'article.test_limited',
			array(
				'group' => 'details',
				'roles' => array( 'editor' ),
			)
		);

		$conditions = function ( $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$fields = array_column( Field_Editor::groups( 'article' )[0]['fields'], null, 'name' );

			return (array) $fields['test_waiting']['showIf'];
		};

		$editor      = $conditions( 'editor' );
		$contributor = $conditions( 'contributor' );

		galerio_fields()->unregister( 'article.test_waiting' );
		galerio_fields()->unregister( 'article.test_limited' );

		$this->assertSame( array( 'test_limited' => true ), $editor );
		$this->assertSame( array(), $contributor );
	}

	/**
	 * Every unit with a heading has fields in the editor.
	 */
	public function test_unit_headings() {
		foreach ( array( 'work', 'profile', 'collection', 'article' ) as $object_name ) {
			$used = wp_list_pluck( galerio_fields()->all( $object_name ), 'unit' );

			foreach ( array_keys( galerio_fields()->units( $object_name ) ) as $unit ) {
				$this->assertContains( $unit, $used, $object_name );
			}
		}
	}
}
