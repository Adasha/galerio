<?php
/**
 * Tests of linked drafts in previews.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Draft_Preview;
use Galerio\Core\Roles\Type_Capabilities;

/**
 * Tests visibility of linked unpublished items.
 *
 * @covers \Galerio\Core\Fields\Draft_Preview
 */
class Test_Draft_Preview extends Galerio_TestCase {

	/**
	 * Draft exhibition.
	 *
	 * @var int
	 */
	private $show;

	/**
	 * Its works by status, authored by an editor.
	 *
	 * @var array<string, int>
	 */
	private $works = array();

	/**
	 * Link an exhibition to a work of each status.
	 */
	public function set_up() {
		parent::set_up();

		// Matches the defaults of a new site.
		Type_Capabilities::set_level( get_role( 'contributor' ), 'galerio_work', 'draft' );
		Type_Capabilities::set_level( get_role( 'author' ), 'galerio_work', 'publish' );

		$author     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->show = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_collection',
				'post_title'  => 'Low Tide',
				'post_status' => 'draft',
			)
		);

		foreach ( array( 'publish', 'draft', 'pending', 'future', 'private', 'trash', 'auto-draft' ) as $status ) {
			$this->works[ $status ] = self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_title'  => "Work $status",
					'post_status' => $status,
					'post_author' => $author,
					'post_date'   => 'future' === $status ? gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) : '',
				)
			);
		}

		galerio_fields()->save( galerio_fields()->get( 'collection.works' ), $this->show, array_values( $this->works ) );
	}

	/**
	 * Log in as a new user, or log out.
	 *
	 * @param string $role Role, or empty for a visitor.
	 */
	private function be( $role ) {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
	}

	/**
	 * Publish the exhibition with a slug.
	 */
	private function publish() {
		wp_update_post(
			array(
				'ID'          => $this->show,
				'post_name'   => 'low-tide',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Statuses of the works visible on the exhibition's page.
	 *
	 * @return string[]
	 */
	private function shown() {
		$this->assertTrue( is_singular( 'galerio_collection' ), 'The exhibition is open.' );

		return array_map( 'get_post_status', wp_list_pluck( galerio_get_related( 'collection.works', $this->show ), 'ID' ) );
	}

	/**
	 * An editor's preview shows all but trashed and auto-draft items, in order
	 * and marked.
	 */
	public function test_editor_previews_drafts() {
		$this->be( 'editor' );
		$this->go_to( get_preview_post_link( $this->show ) );

		$this->assertTrue( Draft_Preview::active() );
		$this->assertSame( array( 'publish', 'draft', 'pending', 'future', 'private' ), $this->shown() );

		$html = galerio_get_field( 'collection.works', $this->show, 'display' );
		$this->assertStringContainsString( 'Work draft (draft)', $html );
		$this->assertStringContainsString( 'Work future (scheduled)', $html );
		$this->assertStringContainsString( 'Work publish<', $html );
		$this->assertStringNotContainsString( 'Work trash', $html );
	}

	/**
	 * Visitors, and users who cannot edit the works, only see published items,
	 * even with the preview parameter.
	 */
	public function test_others_see_published_only() {
		$this->publish();

		foreach ( array( '', 'subscriber', 'contributor', 'author' ) as $role ) {
			$this->be( $role );
			$this->go_to( add_query_arg( 'preview', 'true', get_permalink( $this->show ) ) );

			$this->assertSame( array( 'publish' ), $this->shown(), "As '$role'." );
			$this->assertStringNotContainsString( 'Work draft', galerio_get_field( 'collection.works', $this->show, 'display' ) );
		}
	}

	/**
	 * Users see their own drafts, but not those of others.
	 */
	public function test_contributor_sees_own_drafts() {
		$this->publish();
		$this->be( 'contributor' );
		wp_update_post(
			array(
				'ID'          => $this->works['draft'],
				'post_author' => get_current_user_id(),
			)
		);
		$this->go_to( add_query_arg( 'preview', 'true', get_permalink( $this->show ) ) );

		$this->assertSame( array( 'publish', 'draft' ), $this->shown() );
	}

	/**
	 * Outside previews, editors see the same as visitors.
	 */
	public function test_published_page_unchanged() {
		$this->publish();
		$this->be( 'editor' );
		$this->go_to( get_permalink( $this->show ) );

		$this->assertFalse( Draft_Preview::active() );
		$this->assertSame( array( 'publish' ), $this->shown() );

		$this->go_to( add_query_arg( 'preview', 'true', home_url( '/' ) ) );
		$this->assertFalse( Draft_Preview::active(), 'Only single items have previews.' );
	}

	/**
	 * Status markers are only output in previews.
	 */
	public function test_styles() {
		$this->be( 'editor' );
		$this->go_to( get_permalink( $this->works['publish'] ) );
		Draft_Preview::styles();
		$this->assertFalse( wp_style_is( 'galerio-draft-preview' ) );

		$this->go_to( get_preview_post_link( $this->show ) );
		Draft_Preview::styles();
		$this->assertTrue( wp_style_is( 'galerio-draft-preview' ) );
		wp_dequeue_style( 'galerio-draft-preview' );
		wp_deregister_style( 'galerio-draft-preview' );
	}
}
