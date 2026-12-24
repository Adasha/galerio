<?php
/**
 * Curator permission tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Roles\Curators;
use Galerio\Core\Roles\Type_Capabilities;

/**
 * Tests curators' access to collections.
 *
 * @covers \Galerio\Core\Roles\Curators
 * @covers \Galerio\Core\Fields\Rest
 */
class Test_Curators extends Galerio_TestCase {

	/**
	 * Curator.
	 *
	 * @var int
	 */
	private $curator;

	/**
	 * The curator's profile.
	 *
	 * @var int
	 */
	private $profile;

	/**
	 * Published collection by another author.
	 *
	 * @var int
	 */
	private $collection;

	/**
	 * Create a curator and an unrelated collection.
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'galerio_collection', 'galerio_profile' ) as $type ) {
			Type_Capabilities::set_level( get_role( 'author' ), $type, 'publish' );
		}

		$this->curator    = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->profile    = $this->item( 'galerio_profile', $this->curator );
		$this->collection = $this->item( 'galerio_collection', 1 );
	}

	/**
	 * Create an item.
	 *
	 * @param string $type   Post type.
	 * @param int    $author User.
	 * @param string $status Status.
	 * @return int
	 */
	private function item( $type, $author, $status = 'publish' ) {
		return self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_author' => $author,
				'post_status' => $status,
			)
		);
	}

	/**
	 * Set a collection's curators.
	 *
	 * @param int   $collection Collection.
	 * @param int[] $profiles   Profiles.
	 */
	private function credit( $collection, array $profiles ) {
		galerio_fields()->save( galerio_fields()->get( Curators::FIELD ), $collection, $profiles );
	}

	/**
	 * Curators can edit the collection but not delete it.
	 */
	public function test_curators_edit_but_do_not_delete() {
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );

		$this->credit( $this->collection, array( $this->profile ) );

		$this->assertTrue( user_can( $this->curator, 'edit_post', $this->collection ) );
		$this->assertFalse( user_can( $this->curator, 'delete_post', $this->collection ) );
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->item( 'galerio_collection', 1 ) ) );

		$this->credit( $this->collection, array() );
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
	}

	/**
	 * Featured profiles do not grant access.
	 */
	public function test_featured_people_are_not_curators() {
		galerio_fields()->save( galerio_fields()->get( 'collection.profiles' ), $this->collection, array( $this->profile ) );

		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
	}

	/**
	 * Curators' access is limited by their role.
	 */
	public function test_the_role_sets_the_limit() {
		$draft   = $this->item( 'galerio_collection', 1, 'draft' );
		$private = $this->item( 'galerio_collection', 1, 'private' );
		$trash   = $this->item( 'galerio_collection', 1, 'trash' );
		foreach ( array( $this->collection, $draft, $private, $trash ) as $id ) {
			$this->credit( $id, array( $this->profile ) );
		}

		$expected = array(
			'none'    => array( false, false, false ),
			'draft'   => array( false, true, false ),
			'revise'  => array( true, true, true ),
			'publish' => array( true, true, true ),
		);
		foreach ( $expected as $level => $allowed ) {
			Type_Capabilities::set_level( get_role( 'author' ), 'galerio_collection', $level );
			$user = $this->curator;
			clean_user_cache( $user );

			$this->assertSame(
				$allowed,
				array( user_can( $user, 'edit_post', $this->collection ), user_can( $user, 'edit_post', $draft ), user_can( $user, 'edit_post', $private ) ),
				$level
			);
			$this->assertSame( $allowed[1], user_can( $user, 'read_post', $draft ), $level );
			$this->assertSame( $allowed[2], user_can( $user, 'read_post', $private ), $level );
			$this->assertTrue( user_can( $user, 'read_post', $this->collection ), $level );
			$this->assertFalse( user_can( $user, 'edit_post', $trash ), $level );
		}
	}

	/**
	 * Access belongs to the profile's author and can be filtered.
	 */
	public function test_follows_the_profile_and_the_filter() {
		$this->credit( $this->collection, array( $this->profile ) );

		add_filter( 'galerio_curator_can_edit', '__return_false' );
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
		remove_filter( 'galerio_curator_can_edit', '__return_false' );
		$this->assertTrue( user_can( $this->curator, 'edit_post', $this->collection ) );

		wp_update_post(
			array(
				'ID'          => $this->profile,
				'post_author' => 1,
			)
		);
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
	}

	/**
	 * Save a profile's curated collections as the current user.
	 *
	 * @param int   $profile     Profile, or 0 for a new one.
	 * @param int[] $collections Collections.
	 * @return WP_REST_Response
	 */
	private function save_curated( $profile, array $collections ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/galerio_profile' . ( $profile ? "/$profile" : '' ) );
		$request->set_body_params(
			array(
				'title'          => 'Me',
				'galerio_fields' => array( 'curated_collections' => $collections ),
			)
		);

		return rest_do_request( $request );
	}

	/**
	 * Users cannot add or remove themselves as curators of a collection they
	 * cannot edit.
	 */
	public function test_nobody_makes_themselves_a_curator() {
		$own = $this->item( 'galerio_collection', $this->curator );
		wp_set_current_user( $this->curator );

		foreach ( array( $this->profile, 0 ) as $profile ) {
			$response = $this->save_curated( $profile, array( $this->collection ) );
			$this->assertSame( 403, $response->get_status() );
			$this->assertSame( 'galerio_not_curator', $response->as_error()->get_error_code() );
		}
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );

		$this->assertSame( 200, $this->save_curated( $this->profile, array( $own ) )->get_status() );

		// A link stored only on the profile grants no access.
		add_post_meta( $this->profile, 'curated_collections', $this->collection );
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
		$this->assertNotContains( $this->collection, Curators::curated( $this->curator ) );
		delete_post_meta( $this->profile, 'curated_collections', $this->collection );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, $this->save_curated( $this->profile, array( $own, $this->collection ) )->get_status() );
		$this->assertTrue( user_can( $this->curator, 'edit_post', $this->collection ) );
	}

	/**
	 * The profile field only offers collections the user can edit, and lists
	 * include drafts they curate.
	 */
	public function test_lists_match_what_curators_can_edit() {
		$own   = $this->item( 'galerio_collection', $this->curator );
		$draft = $this->item( 'galerio_collection', 1, 'draft' );
		$other = $this->item( 'galerio_collection', 1, 'draft' );
		$this->credit( $draft, array( $this->profile ) );
		wp_set_current_user( $this->curator );

		$list = function ( array $params ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/galerio_collection' );
			$request->set_query_params(
				$params + array(
					'status'   => 'publish,draft',
					'per_page' => 100,
				)
			);
			$response = rest_do_request( $request );
			$this->assertSame( count( $response->get_data() ), $response->get_headers()['X-WP-Total'] );

			return wp_list_pluck( $response->get_data(), 'id' );
		};

		$offered = $list( array( 'galerio_offers_for' => Curators::INVERSE ) );
		$this->assertEqualSets( array( $own, $draft ), $offered );

		$all = $list( array() );
		$this->assertContains( $draft, $all );
		$this->assertContains( $this->collection, $all );
		$this->assertNotContains( $other, $all );
	}

	/**
	 * Saving preserves the collection's author, whether the request omits it
	 * (Quick Edit) or includes it (meta boxes).
	 */
	public function test_saving_keeps_who_added_it() {
		$this->credit( $this->collection, array( $this->profile ) );
		wp_set_current_user( $this->curator );
		require_once ABSPATH . 'wp-admin/includes/post.php';

		foreach ( array( null, 1 ) as $sent ) {
			$_POST = array_filter(
				array(
					'post_ID'     => $this->collection,
					'post_type'   => 'galerio_collection',
					'post_title'  => 'Saved ' . (int) $sent,
					'post_author' => $sent,
				)
			);
			Curators::drop_sent_author();
			edit_post();

			$this->assertSame( 'Saved ' . (int) $sent, get_the_title( $this->collection ) );
			$this->assertSame( 1, (int) get_post( $this->collection )->post_author );
		}

		$_POST = array();
	}
}
