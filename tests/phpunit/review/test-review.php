<?php
/**
 * Galerio Review tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Fields\Relations;
use Galerio\Core\Roles\Type_Capabilities;
use Galerio\Review\Access;
use Galerio\Review\Auto_Flag;
use Galerio\Review\Changes;
use Galerio\Review\Checked;
use Galerio\Review\Emails;
use Galerio\Review\Flags;
use Galerio\Review\Lists;
use Galerio\Review\Plugin;
use Galerio\Review\Preview;
use Galerio\Review\Queue;
use Galerio\Review\Rest;
use Galerio\Review\Submissions;
use Galerio\Review\View;

/**
 * Changes to published items are held until approved, and published items can
 * be flagged. Runs on native data, with Pods' meta handling out of the way.
 *
 * @covers \Galerio\Review\Access
 * @covers \Galerio\Review\Auto_Flag
 * @covers \Galerio\Review\Changes
 * @covers \Galerio\Review\Checked
 * @covers \Galerio\Review\Emails
 * @covers \Galerio\Review\Flags
 * @covers \Galerio\Review\Lists
 * @covers \Galerio\Review\Parts
 * @covers \Galerio\Review\Preview
 * @covers \Galerio\Review\Queue
 * @covers \Galerio\Review\Rest
 * @covers \Galerio\Review\Submissions
 * @covers \Galerio\Review\View
 */
class Test_Review extends Galerio_TestCase {

	/**
	 * The registry's own adapter, to put back.
	 *
	 * @var Galerio\Core\Fields\Adapter
	 */
	private $adapter;

	/**
	 * Someone who can edit published profiles, works and collections but not publish.
	 *
	 * @var int
	 */
	private $student;

	/**
	 * Someone who can do everything with the types.
	 *
	 * @var int
	 */
	private $editor;

	/**
	 * The student's published profile.
	 *
	 * @var int
	 */
	private $profile;

	/**
	 * Switch the plugin on and make the people and the profile.
	 */
	public function set_up() {
		parent::set_up();
		pods_no_conflict_on( 'post' );
		$this->adapter = $this->swap_adapter( new Meta_Adapter() );

		Plugin::init();
		Changes::register();
		Rest::register_meta();

		foreach ( array( 'galerio_profile', 'galerio_work', 'galerio_collection' ) as $type ) {
			Type_Capabilities::set_level( get_role( 'contributor' ), $type, 'revise' );
		}

		$this->student = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$this->editor  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->profile = $this->item( 'galerio_profile', array( 'post_title' => 'Ana' ) );
	}

	/**
	 * Put everything back.
	 */
	public function tear_down() {
		$this->swap_adapter( $this->adapter );
		pods_no_conflict_off( 'post' );
		unregister_post_type( Changes::TYPE );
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
	 * Make an item, by the student and published unless told otherwise.
	 *
	 * @param string $type Post type.
	 * @param array  $args Post arguments.
	 * @return int
	 */
	private function item( $type, array $args = array() ) {
		return self::factory()->post->create(
			$args + array(
				'post_type'    => $type,
				'post_author'  => $this->student,
				'post_status'  => 'publish',
				'post_content' => 'As published.',
				'post_excerpt' => '',
			)
		);
	}

	/**
	 * Start a change as the student.
	 *
	 * @param int $id Item.
	 * @return int Change.
	 */
	private function start( $id ) {
		wp_set_current_user( $this->student );
		$change = Changes::start( $id );
		$this->assertIsInt( $change );

		return $change;
	}

	/**
	 * Submit a change as the student, and approve it as the editor.
	 *
	 * @param int   $change  Change.
	 * @param array $options Options.
	 * @return true|WP_Error
	 */
	private function submit_and_approve( $change, array $options = array() ) {
		wp_set_current_user( $this->student );
		$this->assertTrue( Changes::submit( $change ) );
		wp_set_current_user( $this->editor );

		return Changes::approve( $change, $options );
	}

	/**
	 * Save a field, as the site itself.
	 *
	 * @param string $key   Field.
	 * @param int    $id    Item.
	 * @param mixed  $value Value.
	 */
	private function save( $key, $id, $value ) {
		$this->assertTrue( galerio_fields()->save( galerio_fields()->get( $key ), $id, $value ) );
	}

	/**
	 * A field as stored.
	 *
	 * @param string $key Field.
	 * @param int    $id  Item.
	 * @return mixed
	 */
	private function stored( $key, $id ) {
		return galerio_fields()->stored( galerio_fields()->get( $key ), $id );
	}

	/**
	 * Send a REST request.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Path.
	 * @param array  $body   Body.
	 * @return int Response status.
	 */
	private function rest( $method, $path, array $body = array() ) {
		$request = new WP_REST_Request( $method, $path );
		$request->set_body_params( $body );

		return rest_do_request( $request )->get_status();
	}

	/**
	 * The error code of a result.
	 *
	 * @param mixed $result Result.
	 * @return string
	 */
	private function code( $result ) {
		return is_wp_error( $result ) ? $result->get_error_code() : '';
	}

	/**
	 * A student can't change, unpublish or delete their published profile, by
	 * any route that asks WordPress, but still works on unpublished ones.
	 */
	public function test_published_items_are_locked() {
		$draft    = $this->item( 'galerio_profile', array( 'post_status' => 'draft' ) );
		$revision = wp_save_post_revision( $this->profile );
		$path     = "/wp/v2/galerio_profile/{$this->profile}";
		wp_set_current_user( $this->student );

		foreach ( array( 'edit_post', 'delete_post' ) as $cap ) {
			$this->assertFalse( current_user_can( $cap, $this->profile ), $cap );
			$this->assertTrue( current_user_can( $cap, $draft ), $cap );
		}

		$this->assertTrue( current_user_can( 'read_post', $this->profile ) );
		$this->assertNotEmpty( $revision );
		$this->assertFalse( current_user_can( 'edit_post', $revision ) );

		$this->assertSame( 403, $this->rest( 'POST', $path, array( 'content' => 'Changed.' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', $path, array( 'status' => 'draft' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', "$path/autosaves", array( 'content' => 'Changed.' ) ) );
		$this->assertSame( 403, $this->rest( 'DELETE', $path ) );
		$this->assertSame( 'publish', get_post_status( $this->profile ) );
		$this->assertSame( 'As published.', get_post( $this->profile )->post_content );
	}

	/**
	 * Scheduled items are locked too, as they publish themselves.
	 */
	public function test_scheduled_items_are_locked() {
		$future = $this->item(
			'galerio_work',
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
			)
		);

		$this->assertFalse( user_can( $this->student, 'edit_post', $future ) );
	}

	/**
	 * People who publish aren't held, and other content isn't touched.
	 */
	public function test_others_are_not_held() {
		$post = $this->item( 'post' );
		get_role( 'contributor' )->add_cap( 'edit_published_posts' );
		$can = user_can( $this->student, 'edit_post', $post );
		get_role( 'contributor' )->remove_cap( 'edit_published_posts' );

		$this->assertTrue( $can );
		$this->assertTrue( user_can( $this->editor, 'edit_post', $this->profile ) );
	}

	/**
	 * Each item has one change, shared by those who could edit the item and
	 * closed to everyone else.
	 */
	public function test_one_change_per_item() {
		$change = $this->start( $this->profile );
		$this->assertSame( $change, Changes::start( $this->profile ) );
		$this->assertTrue( current_user_can( 'edit_post', $change ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( $change, Changes::start( $this->profile ) );

		$stranger = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $stranger );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Changes::start( $this->profile ) ) );
		$this->assertFalse( current_user_can( 'edit_post', $change ) );
		$this->assertFalse( current_user_can( 'read_post', $change ) );
	}

	/**
	 * Only published items have changes.
	 */
	public function test_drafts_have_no_changes() {
		wp_set_current_user( $this->student );
		$draft = $this->item( 'galerio_profile', array( 'post_status' => 'draft' ) );

		$this->assertSame( 'galerio_review_not_published', $this->code( Changes::start( $draft ) ) );
	}

	/**
	 * A change reaches the site on approval, and not before.
	 */
	public function test_approval_publishes_the_change() {
		$change = $this->start( $this->profile );
		wp_update_post(
			array(
				'ID'           => $change,
				'post_content' => 'A new "paragraph" \\\\ here.',
			)
		);
		$this->assertTrue( Changes::save_fields( $change, array( 'bio' => '<p>New bio</p>' ) ) );

		$this->assertSame( 'As published.', get_post( $this->profile )->post_content );
		$this->assertSame( '', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertSame( array( 'content', 'field:bio' ), array_keys( Changes::differences( $change ) ) );

		$this->assertTrue( $this->submit_and_approve( $change ) );

		$live = get_post( $this->profile );
		$this->assertSame( 'A new "paragraph" \\ here.', $live->post_content );
		$this->assertSame( 'Ana', $live->post_title );
		$this->assertSame( 'publish', $live->post_status );
		$this->assertSame( $this->student, (int) $live->post_author );
		$this->assertSame( '<p>New bio</p>', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertNull( get_post( $change ) );
	}

	/**
	 * Students can't approve their own changes, and a change must be submitted.
	 */
	public function test_who_approves_and_when() {
		$change = $this->start( $this->profile );
		$this->assertSame( 'galerio_review_nothing_changed', $this->code( Changes::submit( $change ) ) );

		Changes::save_fields( $change, array( 'bio' => 'New' ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( 'galerio_review_not_submitted', $this->code( Changes::approve( $change ) ) );

		wp_set_current_user( $this->student );
		Changes::submit( $change );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Changes::approve( $change ) ) );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Changes::send_back( $change ) ) );
	}

	/**
	 * Editing others' items without publishing doesn't make a reviewer: their
	 * own changes are held.
	 */
	public function test_editing_others_is_not_reviewing() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		Type_Capabilities::set_level( get_role( 'author' ), 'galerio_collection', 'revise' );
		get_role( 'author' )->add_cap( 'edit_others_galerio_collections' );
		$show = $this->item( 'galerio_collection', array( 'post_author' => $this->editor ) );

		$this->assertFalse( user_can( $author, 'edit_post', $show ) );
		$this->assertFalse( Access::can_review( $author, 'galerio_collection' ) );
		$this->assertTrue( Access::can_change( $author, $show ) );
	}

	/**
	 * PublishPress Capabilities lends the permission to publish to anyone
	 * editing a published item they may edit. Their changes are still held, and
	 * they don't become a reviewer.
	 */
	public function test_lent_permission_to_publish_does_not_count() {
		get_role( 'contributor' )->add_cap( 'edit_others_galerio_profiles' );
		$lend = function ( $caps, $needed ) {
			foreach ( $needed as $cap ) {
				if ( 0 === strpos( $cap, 'publish_' ) && ! empty( $caps[ str_replace( 'publish_', 'edit_published_', $cap ) ] ) ) {
					$caps[ $cap ] = true;
				}
			}

			return $caps;
		};
		add_filter( 'user_has_cap', $lend, 5, 2 );

		$this->assertTrue( user_can( $this->student, get_post_type_object( 'galerio_profile' )->cap->publish_posts ), 'lent' );
		$this->assertTrue( Access::is_held( $this->student, get_post( $this->profile ) ) );
		$this->assertFalse( user_can( $this->student, 'edit_post', $this->profile ) );
		$this->assertFalse( Access::can_review( $this->student, 'galerio_profile' ) );
		$this->assertFalse( Access::is_held( $this->editor, get_post( $this->profile ) ) );
		$this->assertTrue( Access::can_review( $this->editor, 'galerio_profile' ) );

		remove_filter( 'user_has_cap', $lend, 5 );
	}

	/**
	 * A held link to another item reaches that item's list only on approval,
	 * and doesn't disturb what else is in it.
	 */
	public function test_held_links_stay_out_of_other_items() {
		$show  = $this->item( 'galerio_collection', array( 'post_author' => $this->editor ) );
		$other = $this->item( 'galerio_work' );
		$work  = $this->item( 'galerio_work' );
		$this->save( 'collection.works', $show, array( $other ) );

		$change = $this->start( $work );
		$this->assertTrue( Changes::save_fields( $change, array( 'collections' => array( $show ) ) ) );
		wp_set_current_user( $this->student );
		$this->assertTrue( Changes::submit( $change ) );

		$this->assertSame( array( $other ), $this->stored( 'collection.works', $show ) );
		$this->assertSame( array(), Relations::audit() );

		wp_set_current_user( $this->editor );
		$this->assertTrue( Changes::approve( $change ) );

		$this->assertSame( array( $other, $work ), $this->stored( 'collection.works', $show ) );
		$this->assertSame( array( $show ), $this->stored( 'work.collections', $work ) );
		$this->assertSame( array(), Relations::audit() );
	}

	/**
	 * Starting and dropping a change leaves the lists an item is in alone.
	 * This is what went wrong with PublishPress Revisions and Pods.
	 */
	public function test_starting_and_discarding_leave_lists_alone() {
		$show     = $this->item( 'galerio_collection' );
		$exhibits = array( $this->profile, $this->item( 'galerio_profile' ), $this->item( 'galerio_profile' ) );
		$this->save( 'collection.profiles', $show, $exhibits );

		$change = $this->start( $this->profile );
		$this->assertSame( $exhibits, $this->stored( 'collection.profiles', $show ) );

		$this->assertTrue( Changes::discard( $change ) );
		$this->assertNull( Changes::find( $this->profile ) );
		wp_delete_post( $change, true );
		$this->assertSame( $exhibits, $this->stored( 'collection.profiles', $show ) );
		$this->assertSame( array( $show ), $this->stored( 'profile.collections', $this->profile ) );
	}

	/**
	 * Links that others add or remove while a change waits are kept.
	 */
	public function test_lists_are_merged() {
		$work = $this->item( 'galerio_work' );
		$a    = $this->item( 'galerio_collection' );
		$b    = $this->item( 'galerio_collection' );
		$c    = $this->item( 'galerio_collection' );
		$d    = $this->item( 'galerio_collection' );
		$this->save( 'work.collections', $work, array( $a, $b ) );

		$change = $this->start( $work );
		Changes::save_fields( $change, array( 'collections' => array( $c, $b, $a ) ) );

		// Meanwhile someone takes the work out of one and adds it to another.
		$this->save( 'work.collections', $work, array( $a, $d ) );

		$this->assertFalse( Changes::differences( $change )['field:collections']['conflict'] );
		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( array( $c, $a, $d ), $this->stored( 'work.collections', $work ) );
		$this->assertSame( array(), Relations::audit() );
	}

	/**
	 * What the student didn't change is never written, so edits made to the
	 * item meanwhile survive.
	 */
	public function test_other_edits_survive() {
		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'New' ) );

		wp_update_post(
			array(
				'ID'           => $this->profile,
				'post_content' => 'Edited meanwhile.',
			)
		);
		$this->save( 'profile.year_of_birth', $this->profile, 1970 );

		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( 'Edited meanwhile.', get_post( $this->profile )->post_content );
		$this->assertSame( 1970, $this->stored( 'profile.year_of_birth', $this->profile ) );
	}

	/**
	 * Approval stops when someone has changed the same thing, writing nothing,
	 * until the reviewer says to overwrite it.
	 */
	public function test_conflicts_stop_approval() {
		$change = $this->start( $this->profile );
		Changes::save_fields(
			$change,
			array(
				'bio'   => 'Student',
				'links' => array( array( 'url' => 'https://example.com' ) ),
			)
		);
		$this->save( 'profile.bio', $this->profile, 'Editor' );

		$result = $this->submit_and_approve( $change );
		$this->assertSame( 'galerio_review_conflict', $this->code( $result ) );
		$this->assertSame( array( 'field:bio' ), $result->get_error_data()['parts'] );
		$this->assertSame( 'Editor', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertSame( array(), $this->stored( 'profile.links', $this->profile ) );

		$this->assertTrue( Changes::approve( $change, array( 'overwrite' => true ) ) );
		$this->assertSame( 'Student', $this->stored( 'profile.bio', $this->profile ) );
	}

	/**
	 * A reviewer approves what they saw, not what was saved since.
	 */
	public function test_approval_is_of_what_was_seen() {
		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'Seen' ) );
		Changes::submit( $change );
		$seen = Changes::version( $change );

		Changes::save_fields( $change, array( 'bio' => 'Slipped in' ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( 'galerio_review_changed_since', $this->code( Changes::approve( $change, array( 'version' => $seen ) ) ) );
		$this->assertTrue( Changes::approve( $change, array( 'version' => Changes::version( $change ) ) ) );
	}

	/**
	 * What a student may not write themselves isn't lost from the published
	 * item when they change something else.
	 */
	public function test_markup_a_student_cannot_write_survives() {
		$embed = '<p>Film</p><iframe src="https://example.com/film"></iframe>';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		kses_remove_filters();
		$profile = $this->item(
			'galerio_profile',
			array(
				'post_title'   => 'Smith & Co',
				'post_content' => $embed,
			)
		);

		$change = $this->start( $profile );
		kses_init_filters();
		$this->assertSame( $embed, get_post( $change )->post_content );

		// Saving anything filters all the texts.
		wp_update_post(
			array(
				'ID'           => $change,
				'post_excerpt' => 'New excerpt',
			)
		);
		$this->assertStringNotContainsString( '<iframe', get_post( $change )->post_content );
		$this->assertSame( array( 'excerpt' ), array_keys( Changes::differences( $change ) ) );

		$this->assertTrue( Changes::submit( $change ) );
		kses_remove_filters();
		wp_set_current_user( $this->editor );
		$this->assertTrue( Changes::approve( $change ) );

		$this->assertSame( $embed, get_post( $profile )->post_content );
		$this->assertSame( 'Smith & Co', get_post( $profile )->post_title );
		$this->assertSame( 'New excerpt', get_post( $profile )->post_excerpt );
	}

	/**
	 * The featured image, terms and editor settings are held as well, and a
	 * page's own CSS, which students can't write, isn't lost on the way.
	 */
	public function test_image_terms_and_settings() {
		$show  = $this->item( 'galerio_collection' );
		$image = self::factory()->attachment->create();
		$old   = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$new   = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$added = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$style = array(
			'fonts'  => array(),
			'colors' => array(),
			'css'    => 'body { color: red }',
		);
		wp_set_object_terms( $show, array( $old ), 'galerio_medium' );
		wp_set_current_user( $this->editor );
		// The test suite forgets registered meta between tests.
		Galerio\Core\Styles\Page_Style::register_meta();
		$key = Galerio\Core\Styles\Page_Style::META;
		update_post_meta( $show, $key, $style );
		$before = get_post_meta( $show, $key, true );
		$this->assertNotEmpty( $before['css'] );

		$change = $this->start( $show );
		$this->assertSame( $before, get_post_meta( $change, $key, true ) );
		$this->assertSame( array(), Changes::differences( $change ) );

		update_post_meta( $change, '_thumbnail_id', $image );
		update_post_meta( $change, '_thumbnail_id', $image );
		wp_set_object_terms( $change, array( $new ), 'galerio_medium' );
		wp_set_object_terms( $show, array( $old, $added ), 'galerio_medium' );
		$this->assertSame( array( 'thumbnail', 'terms:galerio_medium' ), array_keys( Changes::differences( $change ) ) );

		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( $image, (int) get_post_thumbnail_id( $show ) );
		$this->assertEqualSets( array( $new, $added ), wp_get_object_terms( $show, 'galerio_medium', array( 'fields' => 'ids' ) ) );
		$this->assertSame( $before, get_post_meta( $show, $key, true ) );
		$this->assertSame( array(), wp_get_object_terms( $change, 'galerio_medium', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * Fields limited to other roles can't be changed, and one bad field saves
	 * nothing. Setting a field back undoes its change.
	 */
	public function test_field_limits() {
		$change = $this->start( $this->profile );

		$this->assertSame(
			'galerio_forbidden_field',
			$this->code(
				Changes::save_fields(
					$change,
					array(
						'bio'           => 'New',
						'year_of_birth' => 1900,
					)
				)
			)
		);
		$this->assertSame( array(), Changes::differences( $change ) );

		$this->assertTrue( Changes::save_fields( $change, array( 'bio' => '<script>x</script>New' ) ) );
		$this->assertStringNotContainsString( '<script', Changes::differences( $change )['field:bio']['proposed'] );

		Changes::save_fields( $change, array( 'bio' => '' ) );
		$this->assertSame( array(), Changes::differences( $change ) );
	}

	/**
	 * Items deleted while a change waits aren't linked to.
	 */
	public function test_deleted_targets_are_dropped() {
		$work   = $this->item( 'galerio_work' );
		$show   = $this->item( 'galerio_collection' );
		$gone   = $this->item( 'galerio_collection' );
		$change = $this->start( $work );
		Changes::save_fields( $change, array( 'collections' => array( $gone, $show ) ) );
		wp_delete_post( $gone, true );

		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( array( $show ), $this->stored( 'work.collections', $work ) );
	}

	/**
	 * A change sent back can be edited and submitted again, which clears the note.
	 */
	public function test_sending_back() {
		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'Short' ) );
		Changes::submit( $change );

		wp_set_current_user( $this->editor );
		$this->assertTrue( Changes::send_back( $change, 'A bit "short"' ) );
		$this->assertSame( 'draft', get_post_status( $change ) );
		$this->assertSame( 'A bit "short"', get_post_meta( $change, Changes::NOTE, true )['note'] );

		wp_set_current_user( $this->student );
		$this->assertSame( $change, Changes::start( $this->profile ) );
		$this->assertTrue( Changes::submit( $change ) );
		$this->assertSame( '', get_post_meta( $change, Changes::NOTE, true ) );
	}

	/**
	 * Deleting an item deletes its change, and nothing public lists changes.
	 */
	public function test_changes_are_hidden_and_go_with_the_item() {
		$change = $this->start( $this->profile );

		$this->assertFalse( is_post_type_viewable( Changes::TYPE ) );
		$this->assertNotContains( $change, get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		wp_delete_post( $this->profile, true );
		$this->assertNull( get_post( $change ) );
	}

	/**
	 * Flagging leaves an item published, and only reviewers do it.
	 */
	public function test_flags() {
		wp_set_current_user( $this->student );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Flags::raise( $this->profile ) ) );

		wp_set_current_user( $this->editor );
		$draft = $this->item( 'galerio_profile', array( 'post_status' => 'draft' ) );
		$this->assertSame( 'galerio_review_not_published', $this->code( Flags::raise( $draft ) ) );

		$this->assertTrue( Flags::raise( $this->profile, 'Check the "dates"' ) );
		$this->assertSame( 'publish', get_post_status( $this->profile ) );
		$this->assertSame( 'Check the "dates"', Flags::get( $this->profile )['note'] );

		wp_set_current_user( $this->student );
		$this->assertNotNull( Flags::get( $this->profile ) );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Flags::clear( $this->profile ) ) );

		wp_set_current_user( 0 );
		$this->assertNull( Flags::get( $this->profile ) );

		wp_set_current_user( $this->editor );
		Flags::raise( $this->profile, 'Between us', false );
		wp_set_current_user( $this->student );
		$this->assertNull( Flags::get( $this->profile ) );

		wp_set_current_user( $this->editor );
		$this->assertTrue( Flags::clear( $this->profile ) );
		$this->assertNull( Flags::get( $this->profile ) );
	}

	/**
	 * Approving the fix can clear the flag.
	 */
	public function test_approving_can_clear_the_flag() {
		wp_set_current_user( $this->editor );
		Flags::raise( $this->profile, 'Bio, please' );

		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'Here' ) );

		$this->assertTrue( $this->submit_and_approve( $change, array( 'clear_flag' => true ) ) );
		$this->assertNull( Flags::get( $this->profile ) );
	}

	/**
	 * Send a change over REST, as the editor does, on a fresh server that knows
	 * of the plugin's routes.
	 *
	 * @param string $method HTTP method.
	 * @param int    $change Change.
	 * @param array  $body   JSON body.
	 * @return WP_REST_Response
	 */
	private function edit( $method, $change, array $body = array() ) {
		$GLOBALS['wp_rest_server'] = null;

		$request = new WP_REST_Request( $method, '/wp/v2/' . Changes::TYPE . "/$change" );
		$request->set_query_params( array( 'context' => 'edit' ) );

		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}

		$response = rest_do_request( $request );

		$GLOBALS['wp_rest_server'] = null;

		return $response;
	}

	/**
	 * The editor reads the item's fields and terms from the change, saves them
	 * into it, and leaves the item alone.
	 */
	public function test_editing_over_rest() {
		$old = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$new = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		wp_set_object_terms( $this->profile, array( $old ), 'galerio_medium' );
		$this->save( 'profile.bio', $this->profile, 'Live' );

		$change = $this->start( $this->profile );
		$data   = $this->edit( 'GET', $change )->get_data();
		$this->assertSame( 'Live', $data['galerio_fields']->bio );
		$this->assertSame( array( $old ), $data['galerio_medium'] );

		$response = $this->edit(
			'POST',
			$change,
			array(
				'content'        => 'New content',
				'galerio_medium' => array( $new ),
				'galerio_fields' => array( 'bio' => 'Held' ),
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Held', $response->get_data()['galerio_fields']->bio );
		$this->assertSame( array( $new ), $response->get_data()['galerio_medium'] );

		$this->assertSame( 'Live', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertSame( array( $old ), wp_get_object_terms( $this->profile, 'galerio_medium', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( 'content', 'terms:galerio_medium', 'field:bio' ), array_keys( Changes::differences( $change ) ) );
	}

	/**
	 * The editor is told which terms can be assigned, and not that the person
	 * can publish.
	 */
	public function test_rest_links() {
		$change = $this->start( $this->profile );
		$links  = $this->edit( 'GET', $change )->get_links();

		$this->assertArrayHasKey( 'https://api.w.org/action-assign-galerio_medium', $links );
		$this->assertArrayNotHasKey( 'https://api.w.org/action-assign-galerio_collection_category', $links );
		$this->assertArrayNotHasKey( 'https://api.w.org/action-publish', $links );

		// The editor reads the type's description, for its labels and sidebar.
		$this->assertTrue( current_user_can( Changes::EDIT_CAP ) );
		$this->assertFalse( user_can( self::factory()->user->create( array( 'role' => 'subscriber' ) ), Changes::EDIT_CAP ) );
	}

	/**
	 * No one makes, publishes or reads changes over REST without the right to.
	 */
	public function test_rest_permissions() {
		$change = $this->start( $this->profile );

		foreach ( array( $this->student, $this->editor ) as $user ) {
			wp_set_current_user( $user );
			$this->assertSame( 403, $this->edit( 'POST', $change, array( 'status' => 'publish' ) )->get_status() );
			$GLOBALS['wp_rest_server'] = null;
			$this->assertSame( 403, $this->rest( 'POST', '/wp/v2/' . Changes::TYPE, array( 'title' => 'Made up' ) ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( 403, $this->edit( 'GET', $change )->get_status() );
		$this->assertSame( 403, $this->edit( 'POST', $change, array( 'content' => 'Mine' ) )->get_status() );
		$this->assertSame( 403, $this->edit( 'DELETE', $change )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->edit( 'GET', $change )->get_status() );
		$this->assertSame( 'draft', get_post_status( $change ) );
	}

	/**
	 * A request with a bad field or another creator's work saves nothing.
	 */
	public function test_rest_refuses_before_saving() {
		$creator = $this->item( 'galerio_profile', array( 'post_author' => $this->editor ) );
		$work    = $this->item( 'galerio_work', array( 'post_author' => $this->editor ) );
		$this->save( 'work.creator', $work, $creator );
		$change = $this->start( $this->profile );

		foreach ( array( array( 'year_of_birth' => 1900 ), array( 'nonsense' => 1 ), array( 'works' => array( $work ) ) ) as $fields ) {
			$response = $this->edit(
				'POST',
				$change,
				array(
					'content'        => 'Changed',
					'galerio_fields' => $fields,
				)
			);
			$this->assertGreaterThanOrEqual( 400, $response->get_status(), (string) key( $fields ) );
			$this->assertSame( 'As published.', get_post( $change )->post_content );
		}
	}

	/**
	 * The editor's button submits a change, unless there's nothing in it, and
	 * submitting deals with a reviewer's note.
	 */
	public function test_submitting_over_rest() {
		$change = $this->start( $this->profile );
		$body   = array(
			'status'  => 'pending',
			'content' => 'As published.',
		);

		$response = $this->edit( 'POST', $change, $body );
		$this->assertSame( 'galerio_review_nothing_changed', $response->get_data()['code'] );
		$this->assertSame( 'draft', get_post_status( $change ) );

		update_post_meta( $change, Changes::NOTE, array( 'note' => 'More' ) );
		$this->assertSame( 200, $this->edit( 'POST', $change, array( 'content' => 'More.' ) + $body )->get_status() );
		$this->assertSame( 'pending', get_post_status( $change ) );
		$this->assertSame( '', get_post_meta( $change, Changes::NOTE, true ) );
	}

	/**
	 * Opening an item again after leaving its change untouched shows it as it
	 * is now, but never drops someone's edits.
	 */
	public function test_untouched_changes_are_refreshed() {
		$change = $this->start( $this->profile );
		wp_update_post(
			array(
				'ID'           => $this->profile,
				'post_content' => 'Edited since.',
			)
		);

		$fresh = $this->start( $this->profile );
		$this->assertNotSame( $change, $fresh );
		$this->assertSame( 'Edited since.', get_post( $fresh )->post_content );

		Changes::save_fields( $fresh, array( 'bio' => 'Mine' ) );
		wp_update_post(
			array(
				'ID'           => $this->profile,
				'post_content' => 'And again.',
			)
		);
		$this->assertSame( $fresh, $this->start( $this->profile ) );
	}

	/**
	 * The list offers Edit to people whose changes are held, and says how a
	 * change stands once there's something in it.
	 */
	public function test_lists() {
		$change = $this->start( $this->profile );
		$post   = get_post( $this->profile );

		$this->assertSame( array( 'edit', 'view' ), array_keys( Lists::row_actions( array( 'view' => '' ), $post ) ) );
		$this->assertSame( array(), Lists::states( array(), $post ) );

		Changes::save_fields( $change, array( 'bio' => 'New' ) );
		$this->assertSame( array( 'galerio_change' => 'Changes not submitted yet' ), Lists::states( array(), $post ) );
		Changes::submit( $change );
		$this->assertSame( array( 'galerio_change' => 'Changes waiting for review' ), Lists::states( array(), $post ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( array( 'galerio_review', 'edit', 'galerio_flag', 'view' ), array_keys( Lists::row_actions( array( 'edit' => '', 'view' => '' ), $post ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		Changes::send_back( $change );
		$this->assertSame( array( 'galerio_flag' ), array_keys( Lists::row_actions( array(), $post ) ) );
		$this->assertSame( array( 'galerio_change' => 'Changes sent back' ), Lists::states( array(), $post ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( array(), Lists::row_actions( array(), $post ) );
		$this->assertSame( array(), Lists::states( array(), $post ) );
	}

	/**
	 * The editor posts its meta boxes after every save. Doing that as someone
	 * else leaves the change the student's.
	 */
	public function test_saving_for_someone_keeps_the_author() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$change = $this->start( $this->profile );
		wp_set_current_user( $this->editor );

		edit_post(
			array(
				'post_ID'              => $change,
				'post_type'            => Changes::TYPE,
				'user_ID'              => $this->editor,
				'action'               => 'editpost',
				'original_post_status' => 'draft',
			)
		);

		$this->assertSame( $this->student, (int) get_post( $change )->post_author );
		$this->assertSame( 'draft', get_post_status( $change ) );
	}

	/**
	 * New items and changes wait in one list, for people who review their type.
	 */
	public function test_queue() {
		$new     = $this->item( 'galerio_work', array( 'post_status' => 'pending' ) );
		$private = $this->item( 'post', array( 'post_status' => 'pending' ) );
		$change  = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'New' ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( array( $new ), wp_list_pluck( Queue::waiting(), 'ID' ) );

		wp_set_current_user( $this->student );
		Changes::submit( $change );
		$this->assertSame( array(), Queue::waiting() );

		wp_set_current_user( $this->editor );
		$waiting = wp_list_pluck( Queue::waiting(), 'ID' );
		$this->assertEqualSets( array( $new, $change ), $waiting );
		$this->assertNotContains( $private, $waiting );

		wp_trash_post( $this->profile );
		$this->assertSame( array( $new ), wp_list_pluck( Queue::waiting(), 'ID' ) );
	}

	/**
	 * A site whose roles all publish what they write has no use for the screen.
	 */
	public function test_queue_is_out_of_the_way() {
		$this->assertTrue( Queue::in_use() );

		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( Galerio\Core\Aliases\Aliases::TYPES as $type ) {
				if ( $role->has_cap( "edit_{$type}s" ) ) {
					Type_Capabilities::set_level( $role, $type, 'all' );
				}
			}
		}

		$this->assertFalse( Queue::in_use() );
	}

	/**
	 * Approving a new item publishes it as it was shown.
	 */
	public function test_approving_a_new_item() {
		$new = $this->item( 'galerio_work', array( 'post_status' => 'pending' ) );

		wp_set_current_user( $this->student );
		$seen = Submissions::version( get_post( $new ) );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Submissions::approve( $new, $seen ) ) );

		$this->save( 'work.year', $new, 1999 );
		wp_set_current_user( $this->editor );
		$this->assertSame( 'galerio_review_changed_since', $this->code( Submissions::approve( $new, $seen ) ) );
		$this->assertSame( 'pending', get_post_status( $new ) );

		$this->assertTrue( Submissions::approve( $new, Submissions::version( get_post( $new ) ) ) );
		$this->assertSame( 'publish', get_post_status( $new ) );
		$this->assertSame( $this->student, (int) get_post( $new )->post_author );
		$this->assertSame( 'galerio_review_not_submitted', $this->code( Submissions::send_back( $new ) ) );
	}

	/**
	 * A new item sent back is a draft with a note, until it's submitted again.
	 */
	public function test_sending_a_new_item_back() {
		$new = $this->item( 'galerio_work', array( 'post_status' => 'pending' ) );

		wp_set_current_user( $this->editor );
		$this->assertTrue( Submissions::send_back( $new, 'Add a "photo"' ) );
		$this->assertSame( 'draft', get_post_status( $new ) );
		$this->assertSame( 'Add a "photo"', get_post_meta( $new, Changes::NOTE, true )['note'] );

		wp_set_current_user( $this->student );
		$this->assertSame( array( 'galerio_change' => 'Sent back' ), Lists::states( array(), get_post( $new ) ) );

		wp_update_post(
			array(
				'ID'          => $new,
				'post_status' => 'pending',
			)
		);
		$this->assertSame( '', get_post_meta( $new, Changes::NOTE, true ) );
	}

	/**
	 * What reviewers are shown is escaped, and covers changes words don't show.
	 */
	public function test_view() {
		$draft = $this->item(
			'galerio_collection',
			array(
				'post_status' => 'draft',
				'post_title'  => 'Soon',
			)
		);
		$type  = 'galerio_work';

		$html = View::difference( 'content', $type, '<p>One two</p>', '<p>One three<script>alert(1)</script></p>' );
		$this->assertStringContainsString( '<ins>three', $html );
		$this->assertStringNotContainsString( '<script', $html );

		$html = View::difference( 'content', $type, '<p>Same</p><img src="a.jpg">', '<p>Same</p><img src="b.jpg" onerror="x">' );
		$this->assertStringContainsString( '<ins>b</ins>.jpg', $html );
		$this->assertStringNotContainsString( '<img', $html );

		$html = View::difference( 'field:collections', $type, array(), array( $draft ) );
		$this->assertStringContainsString( 'Added', $html );
		$this->assertStringContainsString( 'Soon (Draft)', $html );

		$this->assertStringContainsString( '1999', View::value( 'field:year', $type, 1999 ) );
		$this->assertStringContainsString( 'javascript', View::value( 'field:definitive_title', $type, 'javascript' ) );

		foreach ( Submissions::parts( get_post( $this->item( $type ) ) ) as $part => $value ) {
			$this->assertNotSame( '', View::label( $part, $type ) );
			$this->assertNotSame( '', View::value( $part, $type, $value ), $part );
		}
	}

	/**
	 * Flagged items are listed for people who review their type, and the flag
	 * is on the owner's list only when they're to see it.
	 */
	public function test_flagged_items_are_listed() {
		$work = $this->item( 'galerio_work' );
		wp_set_current_user( $this->editor );
		Flags::raise( $this->profile, 'Dates', false );
		Flags::raise( $work, 'Photo' );
		$this->assertEqualSets( array( $this->profile, $work ), wp_list_pluck( Flags::all(), 'ID' ) );
		$this->assertSame( array( 'galerio_flag' => 'Flagged' ), Lists::states( array(), get_post( $this->profile ) ) );

		wp_set_current_user( $this->student );
		$this->assertSame( array(), Flags::all() );
		$this->assertSame( array(), Lists::states( array(), get_post( $this->profile ) ) );
		$this->assertSame( array( 'galerio_flag' => 'Flagged' ), Lists::states( array(), get_post( $work ) ) );

		wp_set_current_user( $this->editor );
		wp_trash_post( $work );
		$this->assertSame( array( $this->profile ), wp_list_pluck( Flags::all(), 'ID' ) );
	}

	/**
	 * Turn automatic flags on, and make an author who publishes their own works
	 * and profiles.
	 *
	 * @return int User.
	 */
	private function publisher() {
		update_option( Auto_Flag::OPTION, '1' );

		foreach ( array( 'galerio_profile', 'galerio_work' ) as $type ) {
			Type_Capabilities::set_level( get_role( 'author' ), $type, 'publish' );
		}

		return self::factory()->user->create( array( 'role' => 'author' ) );
	}

	/**
	 * Save an item over REST, as the editor does, as the current user.
	 *
	 * @param int   $id   Item.
	 * @param array $body JSON body.
	 */
	private function edit_item( $id, array $body ) {
		$GLOBALS['wp_rest_server'] = null;

		$request = new WP_REST_Request( 'POST', rest_get_route_for_post( $id ) );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		$response = rest_do_request( $request );

		$GLOBALS['wp_rest_server'] = null;
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	/**
	 * An image standing in for the featured image isn't copied as one, and
	 * copies that recorded it as one don't show it as a change.
	 */
	public function test_stand_in_images_are_not_featured_images() {
		$image = self::factory()->attachment->create_object( 'own.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		$work  = $this->item( 'galerio_work' );
		galerio_fields()->save( galerio_fields()->get( 'work.definitive_image' ), $work, $image );
		$this->assertSame( $image, get_post_thumbnail_id( $work ) );

		$change = $this->start( $work );
		$this->assertSame( 0, (int) get_metadata_raw( 'post', $change, '_thumbnail_id', true ) );
		$this->assertSame( array(), Changes::differences( $change ) );

		$parts = Submissions::parts( get_post( $work ) );
		Checked::save( $work, array( 'thumbnail' => $image ) + $parts, 0 );
		$this->assertSame( array(), Checked::differences( get_post( $work ) ) );
	}

	/**
	 * A collection's curator works on a held copy if they can't publish, and
	 * is flagged automatically if they can.
	 */
	public function test_curators_are_reviewed_like_authors() {
		$link    = function ( $user ) {
			$profile    = $this->item( 'galerio_profile', array( 'post_author' => $user ) );
			$collection = $this->item( 'galerio_collection', array( 'post_author' => 1 ) );
			galerio_fields()->save( galerio_fields()->get( 'collection.curators' ), $collection, array( $profile ) );

			return $collection;
		};
		$author  = $this->publisher();
		$held    = $link( $this->student );
		$flagged = $link( $author );
		Type_Capabilities::set_level( get_role( 'author' ), 'galerio_collection', 'publish' );
		Type_Capabilities::set_level( get_role( 'contributor' ), 'galerio_collection', 'revise' );

		$this->assertFalse( user_can( $this->student, 'edit_post', $held ) );
		$this->assertTrue( user_can( $this->student, 'edit_post', $this->start( $held ) ) );
		$this->assertFalse( user_can( $this->student, 'edit_post', $flagged ) );

		wp_set_current_user( $author );
		$this->edit_item( $flagged, array( 'title' => 'Changed' ) );
		$this->assertTrue( Flags::exists( $flagged ) );
		$this->assertSame( 1, (int) get_post( $flagged )->post_author );
	}

	/**
	 * Publishing one's own flags it for reviewers only, once, where the setting
	 * is on, and for nobody who reviews or whose work is approved first.
	 */
	public function test_publishing_flags_automatically() {
		$author = $this->publisher();
		wp_set_current_user( $author );
		$work = $this->item( 'galerio_work', array( 'post_author' => $author ) );

		$this->assertTrue( Flags::exists( $work ) );
		$this->assertNull( Flags::get( $work ) );
		$this->assertNull( Checked::get( $work ) );
		$this->assertSame( array(), Lists::states( array(), get_post( $work ) ) );

		wp_set_current_user( $this->editor );
		$flag = Flags::get( $work );
		$this->assertSame( 'published', $flag['event'] );
		$this->assertSame( $author, $flag['event_user'] );

		// A note is added to what raised the flag, which is still all unchecked.
		$this->assertSame( 'galerio_review_no_note', $this->code( Flags::raise( $work, ' ' ) ) );
		$this->assertSame( $flag, Flags::get( $work ) );
		$this->assertTrue( Flags::raise( $work, 'Add a photo' ) );
		$this->assertSame(
			array( 'Add a photo', $this->editor, 'published', $author ),
			array( Flags::get( $work )['note'], Flags::get( $work )['user'], Flags::get( $work )['event'], Flags::get( $work )['event_user'] )
		);
		$this->assertNull( Checked::get( $work ) );
		$this->assertFalse( Flags::exists( $this->item( 'galerio_work', array( 'post_author' => $this->editor ) ) ) );

		wp_set_current_user( $author );
		$draft = $this->item(
			'galerio_work',
			array(
				'post_author' => $author,
				'post_status' => 'draft',
			)
		);
		$this->assertFalse( Flags::exists( $draft ) );
		wp_publish_post( $draft );
		$this->assertTrue( Flags::exists( $draft ) );

		update_option( Auto_Flag::OPTION, '0' );
		$this->assertFalse( Flags::exists( $this->item( 'galerio_work', array( 'post_author' => $author ) ) ) );
	}

	/**
	 * Changing one's own flags it, also when only a field changed, and keeps how
	 * it was. Saving it as it is doesn't, nor does it replace a reviewer's flag.
	 */
	public function test_changing_flags_automatically() {
		$author = $this->publisher();
		$work   = $this->item( 'galerio_work', array( 'post_author' => $author ) );
		$this->save( 'work.year', $work, 1999 );

		wp_set_current_user( $author );
		$this->edit_item( $work, array( 'content' => 'As published.' ) );
		$this->assertFalse( Flags::exists( $work ) );

		$this->edit_item( $work, array( 'galerio_fields' => array( 'year' => 2001 ) ) );
		wp_set_current_user( $this->editor );
		$this->assertSame( 'changed', Flags::get( $work )['event'] );
		$this->assertSame( 0, Checked::get( $work )['user'] );
		$this->assertSame(
			array(
				'field:year' => array(
					'checked' => 1999,
					'live'    => 2001,
				),
			),
			Checked::differences( get_post( $work ) )
		);

		Flags::raise( $work, 'Which year?' );
		wp_set_current_user( $author );
		$this->edit_item( $work, array( 'title' => 'New name' ) );
		$this->assertSame( 'Which year?', Flags::get( $work )['note'] );

		wp_set_current_user( $this->editor );
		$this->assertSame( array( 'title', 'field:year' ), array_keys( Checked::differences( get_post( $work ) ) ) );
	}

	/**
	 * Checking keeps a new copy, and only of what the reviewer was shown.
	 */
	public function test_checking_keeps_a_copy() {
		$this->save( 'profile.bio', $this->profile, 'He said "hi" \\ bye' );
		wp_set_current_user( $this->editor );
		Flags::raise( $this->profile );
		$seen = Submissions::version( get_post( $this->profile ) );

		$this->save( 'profile.bio', $this->profile, 'Changed' );
		$this->assertSame( 'galerio_review_changed_since', $this->code( Flags::clear( $this->profile, $seen ) ) );
		$this->assertTrue( Flags::exists( $this->profile ) );
		$this->assertSame( array( 'field:bio' ), array_keys( Checked::differences( get_post( $this->profile ) ) ) );
		$this->assertSame( 'He said "hi" \\ bye', Checked::get( $this->profile )['parts']['field:bio'] );

		$this->assertTrue( Flags::clear( $this->profile, Submissions::version( get_post( $this->profile ) ) ) );
		$this->assertSame( array(), Checked::differences( get_post( $this->profile ) ) );
		$this->assertSame( $this->editor, Checked::get( $this->profile )['user'] );
	}

	/**
	 * An excerpt Galerio made from a field isn't shown as anyone's change, isn't
	 * copied into one, and follows the field once a change is approved. One
	 * that someone wrote is held as usual.
	 */
	public function test_generated_excerpts_are_not_changes() {
		$this->save( 'profile.bio', $this->profile, 'First' );
		$this->assertSame( 'First', get_post( $this->profile )->post_excerpt );

		$change = $this->start( $this->profile );
		$this->assertSame( '', get_post( $change )->post_excerpt );
		$this->assertSame( array(), Changes::differences( $change ) );

		Changes::save_fields( $change, array( 'bio' => 'Second' ) );
		$this->assertSame( array( 'field:bio' ), array_keys( Changes::differences( $change ) ) );
		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( 'Second', get_post( $this->profile )->post_excerpt );

		$change = $this->start( $this->profile );
		wp_update_post(
			array(
				'ID'           => $change,
				'post_excerpt' => 'Written',
			)
		);
		$this->assertSame( array( 'excerpt' ), array_keys( Changes::differences( $change ) ) );
		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( 'Written', get_post( $this->profile )->post_excerpt );
	}

	/**
	 * A reviewer's own edits, and changes they approve, count as checked. What
	 * someone else did before still shows.
	 */
	public function test_reviewers_edits_are_checked() {
		wp_set_current_user( $this->editor );
		Flags::clear( $this->profile );
		$this->edit_item(
			$this->profile,
			array(
				'title'          => 'Ana B',
				'galerio_fields' => array( 'bio' => 'Edited' ),
			)
		);
		$this->assertSame( array(), Checked::differences( get_post( $this->profile ) ) );

		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'Approved' ) );
		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( array(), Checked::differences( get_post( $this->profile ) ) );

		wp_set_current_user( 0 );
		wp_update_post(
			array(
				'ID'         => $this->profile,
				'post_title' => 'Anna',
			)
		);
		wp_set_current_user( $this->editor );
		$this->edit_item( $this->profile, array( 'title' => 'Anna B' ) );
		$this->assertSame( 'Ana B', Checked::differences( get_post( $this->profile ) )['title']['checked'] );
	}

	/**
	 * Putting back restores the chosen parts only, keeps both sides of links in
	 * step, and leaves the flag.
	 */
	public function test_putting_back() {
		$old  = $this->item( 'galerio_work' );
		$new  = $this->item( 'galerio_work' );
		$term = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$this->save( 'profile.works', $this->profile, array( $old ) );
		$this->save( 'work.year', $old, 1999 );
		wp_set_object_terms( $old, array( $term ), 'galerio_medium' );

		wp_set_current_user( $this->editor );
		Flags::raise( $this->profile );
		Flags::raise( $old );
		$this->save( 'profile.works', $this->profile, array( $new ) );
		$this->save( 'profile.bio', $this->profile, 'Nonsense' );
		$this->save( 'work.year', $old, 1 );
		wp_set_object_terms( $old, array(), 'galerio_medium' );

		$version = Submissions::version( get_post( $this->profile ) );
		$this->assertSame( 'galerio_review_changed_since', $this->code( Checked::put_back( $this->profile, array( 'field:works' ), 'old' ) ) );
		$this->assertSame( 'galerio_review_nothing_chosen', $this->code( Checked::put_back( $this->profile, array( 'title', 'nonsense' ), $version ) ) );

		$this->assertTrue( Checked::put_back( $this->profile, array( 'field:works' ), $version ) );
		$this->assertSame( array( $old ), $this->stored( 'profile.works', $this->profile ) );
		$this->assertSame( $this->profile, $this->stored( 'work.creator', $old ) );
		$this->assertEmpty( $this->stored( 'work.creator', $new ) );
		$this->assertSame( array(), Relations::audit() );
		$this->assertSame( 'Nonsense', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertSame( array( 'field:bio' ), array_keys( Checked::differences( get_post( $this->profile ) ) ) );
		$this->assertTrue( Flags::exists( $this->profile ) );
		$this->assertSame( $this->student, (int) get_post( $this->profile )->post_author );

		$this->assertTrue( Checked::put_back( $old, array( 'terms:galerio_medium', 'field:year' ), Submissions::version( get_post( $old ) ) ) );
		$this->assertSame( 1999, $this->stored( 'work.year', $old ) );
		$this->assertSame( array( $term ), wp_get_object_terms( $old, 'galerio_medium', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * A reviewer puts back only what they could edit, and all of what they
	 * chose or none of it.
	 */
	public function test_putting_back_respects_permissions() {
		galerio_fields()->register(
			'profile.review_secret',
			array(
				'type'   => 'text',
				'label'  => 'Secret',
				'public' => false,
				'roles'  => array( 'administrator' ),
			)
		);
		$this->save( 'profile.review_secret', $this->profile, 'Before' );
		wp_set_current_user( $this->editor );
		Flags::raise( $this->profile );
		$this->save( 'profile.review_secret', $this->profile, 'After' );
		$this->save( 'profile.bio', $this->profile, 'New' );

		$version = Submissions::version( get_post( $this->profile ) );
		$this->assertInstanceOf( WP_Error::class, Checked::put_back( $this->profile, array( 'field:bio', 'field:review_secret' ), $version ) );
		$this->assertSame( 'New', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertSame( 'After', $this->stored( 'profile.review_secret', $this->profile ) );

		wp_set_current_user( $this->student );
		$this->assertSame( 'galerio_review_forbidden', $this->code( Checked::put_back( $this->profile, array( 'field:bio' ), $version ) ) );
		galerio_fields()->unregister( 'profile.review_secret' );
	}

	/**
	 * A preview shows the item with the change in it, to people who can work on
	 * the change, and leaves what's stored and cached alone.
	 */
	public function test_preview() {
		$work  = $this->item( 'galerio_work', array( 'post_title' => 'Old title' ) );
		$term  = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$image = self::factory()->attachment->create();
		$this->save( 'work.definitive_title', $work, 'Kept' );
		$this->save( 'work.collections', $work, array( $this->item( 'galerio_collection' ) ) );

		$change = $this->start( $work );
		Changes::save_fields(
			$change,
			array(
				'year'        => 2001,
				'collections' => array(),
			)
		);
		wp_set_object_terms( $change, array( $term ), 'galerio_medium' );
		update_post_meta( $change, '_thumbnail_id', $image );
		wp_update_post(
			array(
				'ID'           => $change,
				'post_title'   => 'New title',
				'post_content' => 'New content.',
			)
		);

		$this->go_to( Preview::url( $change ) );
		$this->assertTrue( is_singular( 'galerio_work' ) );
		$this->assertSame( 'New title', get_the_title( $work ) );
		$this->assertSame( 'New title', single_post_title( '', false ) );
		$this->assertSame( 'New content.', get_the_excerpt( $work ) );
		the_post();
		$this->assertSame( 'New content.', get_the_content() );
		$this->assertSame( 2001, $this->stored( 'work.year', $work ) );
		$this->assertSame( array(), $this->stored( 'work.collections', $work ) );
		$this->assertSame( 'Kept', $this->stored( 'work.definitive_title', $work ) );
		$this->assertSame( $image, get_post_thumbnail_id( $work ) );
		$this->assertSame( array( $term ), wp_list_pluck( get_the_terms( $work, 'galerio_medium' ), 'term_id' ) );
		$this->assertFalse( current_user_can( 'edit_post', $work ) );

		remove_all_filters( 'get_post_metadata' );
		remove_all_filters( 'get_the_terms' );
		remove_all_filters( 'the_title' );
		$this->assertSame( 'Old title', get_post( $work )->post_title );
		$this->assertSame( 'Old title', get_the_title( $work ) );
		$this->assertNull( $this->stored( 'work.year', $work ) );
		$this->assertFalse( get_the_terms( $work, 'galerio_medium' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->expectException( WPDieException::class );
		$this->go_to( Preview::url( $change ) );
	}

	/**
	 * A preview has the excerpt that approving the change gives.
	 */
	public function test_preview_of_a_generated_excerpt() {
		$this->save( 'profile.bio', $this->profile, 'First' );
		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'Second' ) );

		$this->go_to( Preview::url( $change ) );
		$this->assertSame( 'Second', get_the_excerpt( $this->profile ) );
		$this->assertSame( 'Second', get_queried_object()->post_excerpt );
		remove_all_filters( 'get_post_metadata' );
		$this->assertSame( 'First', get_post( $this->profile )->post_excerpt );

		// Clearing one that someone wrote brings the field's back.
		Changes::discard( $change );
		wp_set_current_user( $this->editor );
		wp_update_post(
			array(
				'ID'           => $this->profile,
				'post_excerpt' => 'Written',
			)
		);
		$change = $this->start( $this->profile );
		$this->go_to( Preview::url( $change ) );
		$this->assertSame( 'Written', get_the_excerpt( $this->profile ) );
		remove_all_filters( 'get_post_metadata' );
		wp_update_post(
			array(
				'ID'           => $change,
				'post_excerpt' => '',
			)
		);
		$this->go_to( Preview::url( $change ) );
		$this->assertSame( 'First', get_the_excerpt( $this->profile ) );
	}

	/**
	 * In the editor of a change, blocks drawn by the server read the item with
	 * the change in it, for people who can work on the change.
	 */
	public function test_blocks_in_a_change() {
		register_block_type(
			'galerio-test/held',
			array(
				'render_callback' => function () {
					return implode( '|', array( get_the_ID(), $this->stored( 'work.year', get_the_ID() ), get_the_title() ) );
				},
			)
		);

		$work = $this->item( 'galerio_work', array( 'post_title' => 'Old title' ) );
		$this->save( 'work.year', $work, 1999 );
		$change = $this->start( $work );
		Changes::save_fields( $change, array( 'year' => 2001 ) );
		wp_update_post(
			array(
				'ID'         => $change,
				'post_title' => 'New title',
			)
		);

		$draw = function ( $post_id ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/galerio-test/held' );
			$request->set_query_params(
				array(
					'post_id' => $post_id,
					'context' => 'edit',
				)
			);
			$response = rest_do_request( $request );

			return 200 === $response->get_status() ? $response->get_data()['rendered'] : $response->get_status();
		};

		$this->assertSame( $work . '|2001|New title', $draw( $change ) );

		// Others, and the item itself, are as before. Each request lays over
		// only its own change, but here they share one process.
		remove_all_filters( 'get_post_metadata' );
		remove_all_filters( 'the_title' );
		wp_set_current_user( $this->editor );
		$this->assertSame( $work . '|1999|Old title', $draw( $work ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( 403, $draw( $change ) );

		unregister_block_type( 'galerio-test/held' );
	}

	/**
	 * The author of a change to a scheduled item can preview it, though they
	 * can't open the item itself.
	 */
	public function test_preview_of_a_scheduled_item() {
		$work = $this->item(
			'galerio_work',
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
			)
		);

		$change = $this->start( $work );
		$this->go_to( get_permalink( $work ) );
		$this->assertFalse( have_posts() );
		$this->go_to( Preview::url( $change ) );
		$this->assertTrue( have_posts() );
		$this->assertFalse( current_user_can( 'edit_post', $work ) );
	}

	/**
	 * The emails sent since the last call.
	 *
	 * @return array[] Address, subject and message of each.
	 */
	private function emails() {
		$sent = array();

		foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $email ) {
			$sent[] = array( $email['to'][0][0], $email['subject'], str_replace( "\r\n", "\n", $email['body'] ) );
		}

		reset_phpmailer_instance();

		return $sent;
	}

	/**
	 * People hear what became of their changes, and an address hears of what's
	 * submitted only when one is set.
	 */
	public function test_emails_about_changes() {
		$student = get_userdata( $this->student )->user_email;
		wp_update_post(
			array(
				'ID'         => $this->profile,
				'post_title' => 'Ana & Co',
			)
		);
		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'New' ) );
		reset_phpmailer_instance();

		Changes::submit( $change );
		$this->assertSame( array(), $this->emails() );

		wp_set_current_user( $this->editor );
		Changes::send_back( $change, "Add \"dates\"\nplease" );
		list( $email ) = $this->emails();
		$this->assertSame( $student, $email[0] );
		$this->assertStringContainsString( 'Sent back: Ana & Co', $email[1] );
		$this->assertStringContainsString( "Their note:\nAdd \"dates\"\nplease\n", $email[2] );
		$this->assertStringContainsString( "post={$this->profile}&action=edit", $email[2] );

		update_option( Emails::OPTION, 'reviews@example.org' );
		$this->assertTrue( $this->submit_and_approve( $change ) );
		list( $submitted, $approved ) = $this->emails();
		$this->assertSame( 'reviews@example.org', $submitted[0] );
		$this->assertStringContainsString( "review=$change", $submitted[2] );
		$this->assertSame( $student, $approved[0] );
		$this->assertStringContainsString( get_permalink( $this->profile ), $approved[2] );
	}

	/**
	 * The same goes for new items, also when published from the editor, but
	 * nobody is emailed about what they did themselves.
	 */
	public function test_emails_about_new_items() {
		update_option( Emails::OPTION, 'reviews@example.org' );
		wp_set_current_user( $this->student );
		reset_phpmailer_instance();
		$new = $this->item( 'galerio_work', array( 'post_status' => 'pending' ) );
		$this->assertSame( array( 'reviews@example.org' ), array_column( $this->emails(), 0 ) );

		wp_set_current_user( $this->editor );
		wp_publish_post( $new );
		$emails = $this->emails();
		$this->assertCount( 1, $emails );
		$this->assertStringContainsString( 'Approved', $emails[0][1] );

		$own = $this->item(
			'galerio_work',
			array(
				'post_status' => 'pending',
				'post_author' => $this->editor,
			)
		);
		wp_publish_post( $own );
		$this->assertSame( array(), $this->emails() );

		$other = $this->item( 'post', array( 'post_status' => 'pending' ) );
		wp_publish_post( $other );
		$this->assertSame( array(), $this->emails() );

		add_filter( 'galerio_review_email', '__return_false' );
		wp_publish_post( $this->item( 'galerio_work', array( 'post_status' => 'pending' ) ) );
		$this->assertSame( array(), $this->emails() );
	}

	/**
	 * An author hears of a flag once for each note, and only when they're to
	 * be told.
	 */
	public function test_emails_about_flags() {
		wp_set_current_user( $this->editor );
		reset_phpmailer_instance();

		Flags::raise( $this->profile, 'Between us', false );
		$this->assertSame( array(), $this->emails() );

		Flags::raise( $this->profile, 'Is "1990" right?' );
		list( $email ) = $this->emails();
		$this->assertSame( get_userdata( $this->student )->user_email, $email[0] );
		$this->assertStringContainsString( 'Is "1990" right?', $email[2] );
		$this->assertStringContainsString( "post={$this->profile}&action=edit", $email[2] );

		Flags::raise( $this->profile, 'Is "1990" right?' );
		$this->assertSame( array(), $this->emails() );
		Flags::raise( $this->profile, 'Or 1991?' );
		$this->assertCount( 1, $this->emails() );
		Flags::clear( $this->profile );

		// Someone who can't edit what's published gets a link to look at it.
		Type_Capabilities::set_level( get_role( 'contributor' ), 'galerio_profile', 'draft' );
		Flags::raise( $this->profile );
		list( $email ) = $this->emails();
		$this->assertStringContainsString( get_permalink( $this->profile ), $email[2] );
		$this->assertStringNotContainsString( 'action=edit', $email[2] );
		Flags::clear( $this->profile );

		// Nobody hears of an automatic flag until a reviewer adds a note.
		$author = $this->publisher();
		wp_set_current_user( $author );
		$work = $this->item( 'galerio_work', array( 'post_author' => $author ) );
		$this->assertSame( array(), $this->emails() );
		wp_set_current_user( $this->editor );
		Flags::raise( $work, 'Add a photo' );
		$this->assertSame( array( get_userdata( $author )->user_email ), array_column( $this->emails(), 0 ) );
	}

	/**
	 * Approving some parts puts those on the site, and leaves the rest in the
	 * change for its author, who can finish and submit it again.
	 */
	public function test_approving_some_parts() {
		$work  = $this->item( 'galerio_work', array( 'post_title' => 'Old' ) );
		$mine  = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );
		$other = self::factory()->term->create( array( 'taxonomy' => 'galerio_medium' ) );

		$change = $this->start( $work );
		wp_update_post(
			array(
				'ID'           => $change,
				'post_title'   => 'New',
				'post_content' => 'Nonsense.',
			)
		);
		wp_set_object_terms( $change, array( $mine ), 'galerio_medium' );
		Changes::save_fields(
			$change,
			array(
				'year'             => 1999,
				'definitive_title' => 'Silly',
			)
		);
		// Someone adds to the same list meanwhile.
		wp_set_object_terms( $work, array( $other ), 'galerio_medium' );
		Changes::submit( $change );
		wp_set_current_user( $this->editor );
		reset_phpmailer_instance();

		$this->assertSame( 'galerio_review_nothing_left', $this->code( Changes::approve( $change, array( 'send_back' => array_keys( Changes::differences( $change ) ) ) ) ) );
		$this->assertSame( 'pending', get_post_status( $change ) );

		$this->assertTrue(
			Changes::approve(
				$change,
				array(
					'send_back' => array( 'content', 'field:definitive_title', 'nonsense' ),
					'note'      => 'Not these',
				)
			)
		);

		$this->assertSame( array( 'New', 'As published.' ), array( get_post( $work )->post_title, get_post( $work )->post_content ) );
		$this->assertSame( 1999, $this->stored( 'work.year', $work ) );
		$this->assertSame( '', $this->stored( 'work.definitive_title', $work ) );
		$this->assertEqualSets( array( $mine, $other ), wp_get_object_terms( $work, 'galerio_medium', array( 'fields' => 'ids' ) ) );

		$this->assertSame( 'draft', get_post_status( $change ) );
		$this->assertSame( 'Not these', get_post_meta( $change, Changes::NOTE, true )['note'] );
		$this->assertSame( array( 'content', 'field:definitive_title' ), array_keys( Changes::differences( $change ) ) );
		$this->assertSame( array( false, false ), array_column( Changes::differences( $change ), 'conflict' ) );

		$emails = $this->emails();
		$this->assertCount( 1, $emails );
		$this->assertStringContainsString( 'Partly approved: New', $emails[0][1] );
		$this->assertMatchesRegularExpression( "/Approved:\n- Title\n.*Sent back:\n- Content\n- Definitive title\n\nTheir note:\nNot these/s", $emails[0][2] );

		wp_set_current_user( $this->student );
		Changes::save_fields( $change, array( 'definitive_title' => 'Sensible' ) );
		$this->assertTrue( $this->submit_and_approve( $change ) );
		$this->assertSame( 'Sensible', $this->stored( 'work.definitive_title', $work ) );
		$this->assertSame( 1999, $this->stored( 'work.year', $work ) );
		$this->assertNull( Changes::find( $work ) );
	}

	/**
	 * A part someone else has changed too needn't be replaced when it's sent
	 * back.
	 */
	public function test_sending_back_a_conflict() {
		$change = $this->start( $this->profile );
		Changes::save_fields( $change, array( 'bio' => 'Theirs' ) );
		wp_update_post(
			array(
				'ID'         => $change,
				'post_title' => 'New',
			)
		);
		$this->save( 'profile.bio', $this->profile, 'Meanwhile' );

		$this->assertTrue( $this->submit_and_approve( $change, array( 'send_back' => array( 'field:bio' ) ) ) );
		$this->assertSame( 'Meanwhile', $this->stored( 'profile.bio', $this->profile ) );
		$this->assertTrue( Changes::differences( $change )['field:bio']['conflict'] );
	}
}
