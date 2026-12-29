<?php
/**
 * REST field write tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Rest;
use Galerio\Core\Roles\Type_Capabilities;
use Galerio\Core\Settings\Features;

/**
 * Tests saving fields through the galerio_fields REST property.
 *
 * @covers \Galerio\Core\Fields\Rest
 */
class Test_Rest extends Galerio_TestCase {

	/**
	 * Send a create request for a work.
	 *
	 * @param array $fields Field values.
	 * @return WP_REST_Response
	 */
	private function create_work( array $fields ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/galerio_work' );
		$request->set_body_params(
			array(
				'title'          => 'REST work',
				'status'         => 'publish',
				'galerio_fields' => $fields,
			)
		);

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Fields in the request are saved and readable.
	 */
	public function test_fields_are_saved() {
		$response = $this->create_work(
			array(
				'year'   => 1650,
				'medium' => 'Oil on canvas',
			)
		);
		$fields   = (array) $response->get_data()['galerio_fields'];

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 1650, $fields['year'] );
		$this->assertSame( 'Oil on canvas', $fields['medium'] );
	}

	/**
	 * Unknown and computed fields are rejected.
	 */
	public function test_unsaveable_fields_are_refused() {
		$this->assertSame( 400, $this->create_work( array( 'price_label' => 'x' ) )->get_status() );
		$this->assertSame( 400, $this->create_work( array( 'nonsense' => 'x' ) )->get_status() );
	}

	/**
	 * A profile's fields from a REST request.
	 *
	 * @param int $profile Profile.
	 * @return array
	 */
	private function profile_fields( $profile ) {
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', "/wp/v2/galerio_profile/$profile" ) );

		return array_intersect_key(
			(array) $response->get_data()['galerio_fields'],
			array_flip( array( 'portrait', 'nationality', 'year_of_birth', 'year_of_death', 'links' ) )
		);
	}

	/**
	 * Hidden profile details are only returned to users who can edit it.
	 */
	public function test_hidden_details_are_for_editors() {
		$owner    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$profile  = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_profile',
				'post_author' => $owner,
			)
		);
		$portrait = self::factory()->attachment->create();
		$values   = array(
			'portrait'      => $portrait,
			'nationality'   => 'Welsh',
			'year_of_birth' => 1984,
			'year_of_death' => 2020,
			'links'         => array(
				array(
					'url'   => 'https://example.com/',
					'label' => 'Website',
				),
			),
		);
		$fields   = galerio_fields();

		foreach ( $values as $name => $value ) {
			$fields->save( $fields->get( "profile.$name" ), $profile, $value );
		}

		$set = function ( $on ) use ( $fields, $profile ) {
			foreach ( array( 'show_portrait', 'show_nationality', 'show_lifespan', 'show_links' ) as $name ) {
				$fields->save( $fields->get( "profile.$name" ), $profile, $on );
			}
		};

		$set( true );
		wp_set_current_user( $owner );
		$all = $this->profile_fields( $profile );
		$this->assertCount( 5, array_filter( $all ) );

		wp_set_current_user( 0 );
		$this->assertSame( $all, $this->profile_fields( $profile ), 'Visitors get what the profile shows.' );

		update_option( Features::PREFIX . 'show_birth_death_fields', '0' );
		$shown = $this->profile_fields( $profile );
		$this->assertEmpty( $shown['year_of_birth'], 'The site’s own switch hides it too.' );
		$this->assertSame( 'Welsh', $shown['nationality'] );
		delete_option( Features::PREFIX . 'show_birth_death_fields' );

		$set( false );
		$this->assertEmpty( array_filter( $this->profile_fields( $profile ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertEmpty( array_filter( $this->profile_fields( $profile ) ), 'A login isn’t enough.' );

		wp_set_current_user( $owner );
		$this->assertSame( $all, $this->profile_fields( $profile ) );
	}

	/**
	 * Links to unpublished items are only returned to users who can edit the
	 * item.
	 */
	public function test_unpublished_links_are_for_editors() {
		$profile   = self::factory()->post->create( array( 'post_type' => 'galerio_profile' ) );
		$published = self::factory()->post->create( array( 'post_type' => 'galerio_collection' ) );
		$draft     = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_collection',
				'post_status' => 'draft',
			)
		);
		$many      = galerio_fields()->get( 'profile.collections' );
		$one       = galerio_fields()->get( 'work.creator' );

		wp_set_current_user( 0 );
		$this->assertSame( array( $published ), Rest::visible_value( $many, array( $draft, $published ), $profile ) );
		$this->assertSame( $one->empty_value(), Rest::visible_value( $one, $draft, $profile ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( $draft, $published ), Rest::visible_value( $many, array( $draft, $published ), $profile ) );
	}

	/**
	 * Read a work's fields through the REST API.
	 *
	 * @param int    $id      Work.
	 * @param string $context Request context.
	 * @return array
	 */
	private function read_work( $id, $context ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/galerio_work/' . $id );
		$request->set_param( 'context', $context );

		return (array) rest_get_server()->dispatch( $request )->get_data()['galerio_fields'];
	}

	/**
	 * Private fields can only be read and saved by users who can edit the item.
	 */
	public function test_private_fields_are_for_the_editor() {
		$response = $this->create_work( array( 'owner' => 'A collector' ) );
		$this->assertSame( 201, $response->get_status() );
		$id = $response->get_data()['id'];

		$this->assertSame( 'A collector', $this->read_work( $id, 'edit' )['owner'] );
		$this->assertArrayNotHasKey( 'owner', $this->read_work( $id, 'view' ) );

		wp_set_current_user( 0 );
		$this->assertArrayNotHasKey( 'owner', $this->read_work( $id, 'view' ) );
	}

	/**
	 * A private location is hidden everywhere except when editing the work.
	 */
	public function test_private_location() {
		$fields = array(
			'location'         => 'A private house',
			'location_private' => true,
		);
		$id     = $this->create_work( $fields )->get_data()['id'];

		$this->assertSame( '', galerio_get_field( 'work.location', $id ) );
		$this->assertSame( '', galerio_get_field( 'work.location', $id, 'display' ) );
		$this->assertSame( '', $this->read_work( $id, 'view' )['location'] );

		$editing = $this->read_work( $id, 'edit' );
		$this->assertSame( 'A private house', $editing['location'] );
		$this->assertTrue( $editing['location_private'] );

		wp_set_current_user( 0 );
		$public = $this->read_work( $id, 'view' );
		$this->assertSame( '', $public['location'] );
		$this->assertArrayNotHasKey( 'location_private', $public );

		galerio_fields()->save( galerio_fields()->get( 'work.location_private' ), $id, false );
		$this->assertSame( 'A private house', galerio_get_field( 'work.location', $id ) );
	}

	/**
	 * Role-restricted fields cannot be read or saved by other roles.
	 */
	public function test_roles_limit_fields() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$author = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$field  = galerio_fields()->get( 'profile.year_of_birth' );

		$this->assertTrue( $field->can_edit() );
		$this->assertFalse( $field->can_edit( $author ) );
		$this->assertTrue( $field->can_edit( self::factory()->user->create( array( 'role' => 'administrator' ) ) ) );
		$this->assertTrue( galerio_fields()->get( 'profile.nationality' )->can_edit( $author ) );

		wp_set_current_user( $author );

		$request = new WP_REST_Request( 'POST', '/wp/v2/galerio_profile' );
		$request->set_body_params(
			array(
				'title'          => 'A student',
				'status'         => 'draft',
				'galerio_fields' => array( 'year_of_birth' => 1990 ),
			)
		);

		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * A user cannot reassign a work they cannot edit by listing it on a profile.
	 * They can still save, remove and add other works.
	 */
	public function test_works_are_not_taken_from_their_creator() {
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$make    = function ( $type, $user ) {
			return self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_author' => $user,
				)
			);
		};
		$save    = function ( $profile, $works ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/galerio_profile' . ( $profile ? "/$profile" : '' ) );
			$request->set_body_params(
				array(
					'title'          => 'Changed',
					'galerio_fields' => array( 'works' => $works ),
				)
			);

			return rest_do_request( $request );
		};
		$creator = galerio_fields()->get( 'work.creator' );
		$owner   = $make( 'galerio_profile', 1 );
		$mine    = $make( 'galerio_profile', $author );
		$theirs  = $make( 'galerio_work', 1 );
		$listed  = $make( 'galerio_work', 1 );
		$own     = $make( 'galerio_work', $author );
		galerio_fields()->save( $creator, $theirs, $owner );
		galerio_fields()->save( $creator, $listed, $mine );
		galerio_fields()->save( $creator, $own, $owner );

		wp_set_current_user( $author );
		$this->assertFalse( current_user_can( 'edit_post', $theirs ) );

		foreach ( array( $mine, 0 ) as $profile ) {
			$response = $save( $profile, array( $theirs ) );
			$this->assertSame( 403, $response->get_status() );
			$this->assertSame( 'galerio_taken_item', $response->as_error()->get_error_code() );
		}

		$this->assertSame( $owner, galerio_fields()->stored( $creator, $theirs ) );
		$this->assertNotSame( 'Changed', get_the_title( $mine ) );

		$this->assertSame( 200, $save( $mine, array( $listed, $own ) )->get_status() );
		$this->assertSame( $mine, galerio_fields()->stored( $creator, $own ) );
		$this->assertSame( 200, $save( $mine, array( $own ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 200, $save( $mine, array( $own, $theirs ) )->get_status() );
		$this->assertSame( $mine, galerio_fields()->stored( $creator, $theirs ) );
	}

	/**
	 * Result counts only include readable items. The editor shows nothing when
	 * the counts differ.
	 */
	public function test_lists_count_readable_items() {
		Type_Capabilities::set_level( get_role( 'contributor' ), 'galerio_profile', 'draft' );

		$student = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$editor  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$make    = function ( $status, $author ) {
			return self::factory()->post->create(
				array(
					'post_type'   => 'galerio_profile',
					'post_title'  => 'Countable',
					'post_status' => $status,
					'post_author' => $author,
				)
			);
		};
		$theirs  = $make( 'publish', $editor );
		$draft   = $make( 'draft', $editor );
		$private = $make( 'private', $editor );
		$own     = $make( 'draft', $student );

		$list = function ( $user ) {
			wp_set_current_user( $user );
			$request = new WP_REST_Request( 'GET', '/wp/v2/galerio_profile' );
			$request->set_query_params(
				array(
					'status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'search' => 'Countable',
				)
			);
			$response = rest_get_server()->dispatch( $request );
			$ids      = wp_list_pluck( $response->get_data(), 'id' );

			$this->assertSame( count( $ids ), $response->get_headers()['X-WP-Total'] );
			return $ids;
		};

		$this->assertEqualSets( array( $theirs, $own ), $list( $student ) );
		$this->assertEqualSets( array( $theirs, $draft, $private, $own ), $list( $editor ) );
	}

	/**
	 * Member of only offers collectives. Other lists are unaffected.
	 */
	public function test_member_of_offers_collectives() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$flag = galerio_fields()->get( 'profile.is_collective' );
		$make = function () {
			return self::factory()->post->create( array( 'post_type' => 'galerio_profile' ) );
		};
		$list = function ( $params ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/galerio_profile' );
			$request->set_query_params( $params );
			return wp_list_pluck( rest_get_server()->dispatch( $request )->get_data(), 'id' );
		};

		$collective = $make();
		$person     = $make();
		$unset      = $make();
		galerio_fields()->save( $flag, $collective, true );
		galerio_fields()->save( $flag, $person, false );

		$this->assertSame( array( $collective ), $list( array( 'galerio_offers_for' => 'profile.member_of' ) ) );

		$all = array( $collective, $person, $unset );
		$this->assertEqualSets( $all, $list( array() ) );
		$this->assertEqualSets( $all, $list( array( 'galerio_offers_for' => 'profile.members' ) ) );
	}

	/**
	 * The schema describes a field's purpose, value format and relationships.
	 */
	public function test_schema_descriptions() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebuilt with its hooks.

		$response = rest_do_request( new WP_REST_Request( 'OPTIONS', '/wp/v2/galerio_work' ) );
		$schema   = $response->get_data()['schema']['properties']['galerio_fields']['properties'];

		$this->assertStringStartsWith( 'Creator. Who made it.', $schema['creator']['description'] );
		$this->assertStringContainsString( 'Post ID of type galerio_profile, or 0 for none.', $schema['creator']['description'] );
		$this->assertStringContainsString( 'saving also updates profile.works.', $schema['creator']['description'] );
		$this->assertStringContainsString( 'Post IDs of type galerio_collection.', $schema['collections']['description'] );
		$this->assertStringContainsString( 'Attachment IDs.', $schema['images']['description'] );
		$this->assertStringContainsString( 'negative for BCE.', $schema['year']['description'] );
		$this->assertStringContainsString( 'Format: YYYY-MM-DD.', $schema['valuation_date']['description'] );
		$this->assertSame( 'Price as shown.', $schema['price_label']['description'] );
	}
}
