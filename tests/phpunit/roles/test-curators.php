<?php
/**
 * Curator permission tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Roles\Curators;
use Galerio\Core\Roles\Type_Capabilities;

/**
 * Curators can edit the collections they curate. Runs on native data, with
 * Pods' meta handling out of the way.
 *
 * @covers \Galerio\Core\Roles\Curators
 * @covers \Galerio\Core\Fields\Rest
 */
class Test_Curators extends Galerio_TestCase {

	/**
	 * The registry's own adapter, to put back.
	 *
	 * @var Galerio\Core\Fields\Adapter
	 */
	private $adapter;

	/**
	 * Someone who curates.
	 *
	 * @var int
	 */
	private $curator;

	/**
	 * Their profile.
	 *
	 * @var int
	 */
	private $profile;

	/**
	 * A published collection added by someone else.
	 *
	 * @var int
	 */
	private $collection;

	/**
	 * Make a curator and a collection, not yet linked.
	 */
	public function set_up() {
		parent::set_up();
		pods_no_conflict_on( 'post' );
		$this->adapter = $this->swap_adapter( new Meta_Adapter() );

		foreach ( array( 'galerio_collection', 'galerio_profile' ) as $type ) {
			Type_Capabilities::set_level( get_role( 'author' ), $type, 'publish' );
		}

		$this->curator    = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->profile    = $this->item( 'galerio_profile', $this->curator );
		$this->collection = $this->item( 'galerio_collection', 1 );
	}

	/**
	 * Put the adapter back.
	 */
	public function tear_down() {
		$this->swap_adapter( $this->adapter );
		pods_no_conflict_off( 'post' );
		parent::tear_down();
	}

	/**
	 * Change what the shared registry reads and writes through.
	 *
	 * @param Galerio\Core\Fields\Adapter $adapter Adapter.
	 * @return Galerio\Core\Fields\Adapter The one before.
	 */
	private function swap_adapter( $adapter ) {
		$property = new ReflectionProperty( galerio_fields(), 'adapter' );
		$property->setAccessible( true );
		$before = $property->getValue( galerio_fields() );
		$property->setValue( galerio_fields(), $adapter );

		return $before;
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
	 * Credit profiles as curators.
	 *
	 * @param int   $collection Collection.
	 * @param int[] $profiles   Profiles.
	 */
	private function credit( $collection, array $profiles ) {
		galerio_fields()->save( galerio_fields()->get( Curators::FIELD ), $collection, $profiles );
	}

	/**
	 * Being credited opens the collection for editing, and nothing else.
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
	 * Featured profiles have no say in it.
	 */
	public function test_featured_people_are_not_curators() {
		galerio_fields()->save( galerio_fields()->get( 'collection.profiles' ), $this->collection, array( $this->profile ) );

		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
	}

	/**
	 * A curator can do only what their role lets them do with their own.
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
	 * It's the profile's author who curates, and a site can turn it off.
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
	 * People can't make themselves curators, nor drop out of a collection they
	 * can't edit, from their profile.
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

		// Stored on their profile only, the link gives nothing.
		add_post_meta( $this->profile, 'curated_collections', $this->collection );
		$this->assertFalse( user_can( $this->curator, 'edit_post', $this->collection ) );
		$this->assertNotContains( $this->collection, Curators::curated( $this->curator ) );
		delete_post_meta( $this->profile, 'curated_collections', $this->collection );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, $this->save_curated( $this->profile, array( $own, $this->collection ) )->get_status() );
		$this->assertTrue( user_can( $this->curator, 'edit_post', $this->collection ) );
	}

	/**
	 * The profile's box offers only what the person could choose, and lists
	 * include the drafts they curate.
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
	 * Saving doesn't make the collection the curator's: neither quick edit,
	 * which sends no author, nor other plugins' boxes, which send the author.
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
