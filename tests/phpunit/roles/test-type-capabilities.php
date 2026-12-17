<?php
/**
 * Content type permission tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Aliases\Aliases;
use Galerio\Core\Roles\Access_Page;
use Galerio\Core\Roles\Type_Capabilities;

/**
 * Galerio's content types have their own permissions.
 *
 * @covers \Galerio\Core\Roles\Type_Capabilities
 * @covers \Galerio\Core\Roles\Access_Page
 */
class Test_Type_Capabilities extends Galerio_TestCase {

	/**
	 * Each type's permissions are named after it, as PublishPress Capabilities names them.
	 */
	public function test_types_have_their_own_permissions() {
		$cap = get_post_type_object( 'galerio_profile' )->cap;

		$this->assertSame( 'edit_galerio_profiles', $cap->edit_posts );
		$this->assertSame( 'edit_published_galerio_profiles', $cap->edit_published_posts );
		$this->assertSame( 'publish_galerio_profiles', $cap->publish_posts );
		$this->assertSame( 'edit_galerio_profiles', $cap->create_posts );
		$this->assertSame( 'edit_galerio_collections', get_post_type_object( 'galerio_collection' )->cap->edit_posts );
	}

	/**
	 * Administrators and editors keep full access.
	 */
	public function test_administrators_and_editors_have_every_permission() {
		foreach ( array( 'administrator', 'editor' ) as $role ) {
			$user = self::factory()->user->create( array( 'role' => $role ) );

			foreach ( Type_Capabilities::capabilities( 'galerio_work' ) as $cap ) {
				$this->assertTrue( user_can( $user, $cap ), "$role: $cap" );
			}
		}
	}

	/**
	 * A role can edit its own published profile without being able to publish,
	 * and without any access to pages.
	 */
	public function test_editing_without_publishing() {
		$role = add_role(
			'galerio_test_student',
			'Student',
			array(
				'read'                            => true,
				'edit_galerio_profiles'           => true,
				'edit_published_galerio_profiles' => true,
			)
		);

		try {
			$student = self::factory()->user->create( array( 'role' => 'galerio_test_student' ) );
			$profile = self::factory()->post->create(
				array(
					'post_type'   => 'galerio_profile',
					'post_author' => $student,
				)
			);
			$other   = self::factory()->post->create( array( 'post_type' => 'galerio_profile' ) );

			$this->assertTrue( user_can( $student, 'edit_post', $profile ) );
			$this->assertFalse( user_can( $student, 'edit_post', $other ) );
			$this->assertFalse( user_can( $student, 'publish_galerio_profiles' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Galerio's own permission.
			$this->assertFalse( user_can( $student, 'edit_pages' ) );
		} finally {
			remove_role( $role->name );
		}
	}

	/**
	 * The grant runs once per version, so roles changed afterwards stay changed.
	 */
	public function test_grant_runs_once() {
		$editor = get_role( 'editor' );
		$editor->remove_cap( 'delete_others_galerio_works' );

		Type_Capabilities::grant();
		$this->assertFalse( get_role( 'editor' )->has_cap( 'delete_others_galerio_works' ) );

		delete_option( Type_Capabilities::VERSION_OPTION );
		Type_Capabilities::grant();
		$this->assertTrue( get_role( 'editor' )->has_cap( 'delete_others_galerio_works' ) );
	}

	/**
	 * Clear a role's Galerio permissions, as on a site new to Galerio.
	 *
	 * @param string $name Role.
	 * @return WP_Role
	 */
	private function clear( $name ) {
		$role = get_role( $name );

		foreach ( Aliases::TYPES as $type ) {
			Type_Capabilities::set_level( $role, $type, 'none' );
		}

		return $role;
	}

	/**
	 * On a new site contributors draft and authors publish, as with posts.
	 */
	public function test_new_site_defaults() {
		$this->clear( 'contributor' )->remove_cap( 'upload_files' );
		$this->clear( 'author' );
		delete_option( Type_Capabilities::VERSION_OPTION );
		Type_Capabilities::grant();

		foreach ( Aliases::TYPES as $type ) {
			$this->assertSame( 'draft', Type_Capabilities::level( get_role( 'contributor' ), $type ) );
			$this->assertSame( 'publish', Type_Capabilities::level( get_role( 'author' ), $type ) );
		}

		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$this->assertTrue( user_can( $contributor, get_post_type_object( 'galerio_article' )->cap->create_posts ) );
		$this->assertTrue( user_can( $contributor, 'upload_files' ) );
		$this->assertFalse( user_can( $contributor, 'publish_galerio_articles' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Galerio's own permission.
	}

	/**
	 * A site already running Galerio keeps its roles as they are.
	 */
	public function test_existing_site_is_left_alone() {
		$this->clear( 'contributor' )->remove_cap( 'upload_files' );
		update_option( Type_Capabilities::VERSION_OPTION, 1 );
		Type_Capabilities::grant();

		$this->assertFalse( get_role( 'contributor' )->has_cap( 'upload_files' ) );

		$this->assertSame( 'none', Type_Capabilities::level( get_role( 'contributor' ), 'galerio_work' ) );
	}

	/**
	 * A role another plugin has given access isn't widened to every type.
	 */
	public function test_defaults_respect_access_already_given() {
		$role = $this->clear( 'contributor' );
		$role->add_cap( 'edit_galerio_works' );
		delete_option( Type_Capabilities::VERSION_OPTION );
		Type_Capabilities::grant();

		$this->assertSame( 'custom', Type_Capabilities::level( $role, 'galerio_work' ) );
		$this->assertSame( 'none', Type_Capabilities::level( $role, 'galerio_article' ) );
	}

	/**
	 * Every level reads back as itself, whichever it replaces.
	 */
	public function test_levels_round_trip() {
		$role = $this->clear( 'contributor' );

		foreach ( array( 'all', 'draft', 'publish', 'revise', 'none' ) as $level ) {
			Type_Capabilities::set_level( $role, 'galerio_work', $level );
			$this->assertSame( $level, Type_Capabilities::level( $role, 'galerio_work' ) );
			$this->assertSame( 'none', Type_Capabilities::level( $role, 'galerio_profile' ), 'Other types are untouched.' );
		}
	}

	/**
	 * Saving the page changes what was chosen, keeps custom permissions and
	 * ignores administrators, unknown levels and roles left out.
	 */
	public function test_saving_access() {
		$contributor = $this->clear( 'contributor' );
		$contributor->add_cap( 'edit_galerio_profiles' );
		$contributor->add_cap( 'edit_published_galerio_profiles' );
		$author = $this->clear( 'author' );

		Access_Page::save(
			array(
				'administrator' => array( 'galerio_work' => 'none' ),
				'nobody'        => array( 'galerio_work' => 'all' ),
				'contributor'   => array(
					'galerio_work'    => 'revise',
					'galerio_profile' => 'custom',
					'galerio_article' => 'everything',
					'upload_files'    => '1',
				),
			)
		);

		$this->assertSame( 'revise', Type_Capabilities::level( $contributor, 'galerio_work' ) );
		$this->assertSame( 'custom', Type_Capabilities::level( $contributor, 'galerio_profile' ) );
		$this->assertTrue( $contributor->has_cap( 'edit_published_galerio_profiles' ) );
		$this->assertSame( 'none', Type_Capabilities::level( $contributor, 'galerio_article' ) );
		$this->assertTrue( $contributor->has_cap( 'upload_files' ) );
		$this->assertSame( 'none', Type_Capabilities::level( $author, 'galerio_work' ) );
		$this->assertTrue( $author->has_cap( 'upload_files' ) );
		$this->assertSame( 'all', Type_Capabilities::level( get_role( 'administrator' ), 'galerio_work' ) );

		Access_Page::save( array( 'contributor' => array( 'upload_files' => '0' ) ) );
		$this->assertFalse( $contributor->has_cap( 'upload_files' ) );
	}
}
