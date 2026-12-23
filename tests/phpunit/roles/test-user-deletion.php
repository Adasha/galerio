<?php
/**
 * User deletion tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Fields\Relations;
use Galerio\Core\Roles\User_Deletion;

/**
 * Deleting a user's content deletes only what is theirs alone. Runs on native
 * data, with Pods' meta handling out of the way.
 *
 * @covers \Galerio\Core\Roles\User_Deletion
 */
class Test_User_Deletion extends Galerio_TestCase {

	/**
	 * The registry's own adapter, to put back.
	 *
	 * @var Galerio\Core\Fields\Adapter
	 */
	private $adapter;

	/**
	 * Person deleting.
	 *
	 * @var int
	 */
	private $admin;

	/**
	 * Person being deleted.
	 *
	 * @var int
	 */
	private $leaver;

	/**
	 * Their profile.
	 *
	 * @var int
	 */
	private $profile;

	/**
	 * Somebody else's profile.
	 *
	 * @var int
	 */
	private $other;

	/**
	 * Make two people with a profile each.
	 */
	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/user.php';
		pods_no_conflict_on( 'post' );
		$this->adapter = $this->swap_adapter( new Meta_Adapter() );

		// As on native sites, where Content_Types adds it.
		add_action( 'before_delete_post', array( Relations::class, 'forget' ) );

		$this->admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->leaver  = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->profile = $this->item( 'galerio_profile', $this->leaver );
		$this->other   = $this->item( 'galerio_profile', $this->admin );
		wp_set_current_user( $this->admin );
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
	 * @param array  $fields Field values by key.
	 * @param string $text   Main text.
	 * @return int
	 */
	private function item( $type, $author, array $fields = array(), $text = '' ) {
		$id = self::factory()->post->create(
			array(
				'post_type'    => $type,
				'post_author'  => $author,
				'post_content' => $text,
			)
		);

		foreach ( $fields as $key => $value ) {
			galerio_fields()->save( galerio_fields()->get( $key ), $id, $value );
		}

		return $id;
	}

	/**
	 * Create an upload of the leaver's.
	 *
	 * @return int
	 */
	private function image() {
		return self::factory()->attachment->create(
			array(
				'post_author'    => $this->leaver,
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	/**
	 * Check that items stay and belong to someone.
	 *
	 * @param int   $owner User.
	 * @param int[] $ids   Items.
	 */
	private function assert_kept( $owner, array $ids ) {
		foreach ( $ids as $name => $id ) {
			$post = get_post( $id );
			$this->assertInstanceOf( WP_Post::class, $post, "$name stays." );
			$this->assertSame( $owner, (int) $post->post_author, "$name has an owner." );
		}
	}

	/**
	 * What is theirs alone goes, and what is shared is handed over.
	 */
	public function test_only_sole_content_is_deleted() {
		$gone = array(
			'own work'            => $this->item( 'galerio_work', $this->leaver, array( 'work.creator' => $this->profile ) ),
			'uncredited work'     => $this->item( 'galerio_work', $this->leaver ),
			'own article'         => $this->item( 'galerio_article', $this->leaver, array( 'article.authors' => array( $this->profile ) ) ),
			'own collection'      => $this->item( 'galerio_collection', $this->leaver, array( 'collection.curators' => array( $this->profile ) ) ),
			'collection for them' => $this->item( 'galerio_collection', $this->admin, array( 'collection.curators' => array( $this->profile ) ) ),
			'profile'             => $this->profile,
		);
		$kept = array(
			'other creator'         => $this->item( 'galerio_work', $this->leaver, array( 'work.creator' => $this->other ) ),
			'work added for them'   => $this->item( 'galerio_work', $this->admin, array( 'work.creator' => $this->profile ) ),
			'shared article'        => $this->item( 'galerio_article', $this->leaver, array( 'article.authors' => array( $this->profile, $this->other ) ) ),
			'shared collection'     => $this->item( 'galerio_collection', $this->leaver, array( 'collection.curators' => array( $this->profile, $this->other ) ) ),
			'uncurated collection'  => $this->item( 'galerio_collection', $this->leaver ),
			'collective of several' => $this->item( 'galerio_profile', $this->leaver, array( 'profile.members' => array( $this->profile, $this->other ) ) ),
		);

		$this->assertTrue( wp_delete_user( $this->leaver ) );

		foreach ( $gone as $name => $id ) {
			$this->assertNull( get_post( $id ), "$name goes." );
		}
		$this->assert_kept( $this->admin, $kept );
		$this->assertSame( array( $this->other ), galerio_get_field( 'collection.curators', $kept['shared collection'] ) );
	}

	/**
	 * Uploads still in use stay, and the rest go.
	 */
	public function test_uploads_in_use_are_kept() {
		$featured = $this->image();
		$in_text  = $this->image();
		$gallery  = $this->image();
		$portrait = $this->image();
		$own      = $this->image();
		$unused   = $this->image();

		update_post_meta( $this->item( 'galerio_collection', $this->admin ), '_thumbnail_id', $featured );
		$this->item( 'page', $this->admin, array(), '<!-- wp:image {"id":' . $in_text . '} --><img class="wp-image-' . $in_text . '"/><!-- /wp:image -->' );
		$this->item( 'page', $this->admin, array(), '<!-- wp:galerio/gallery {"ids":[' . $gallery . ',999999]} /-->' );
		galerio_fields()->save( galerio_fields()->get( 'profile.portrait' ), $this->other, $portrait );
		update_post_meta( $this->item( 'galerio_work', $this->leaver ), '_thumbnail_id', $own );

		wp_delete_user( $this->leaver );

		$this->assert_kept( $this->admin, compact( 'featured', 'in_text', 'gallery', 'portrait' ) );
		$this->assertNull( get_post( $own ) );
		$this->assertNull( get_post( $unused ) );
	}

	/**
	 * Attributing content to someone else moves everything, as in WordPress.
	 */
	public function test_reassigning_deletes_nothing() {
		$work = $this->item( 'galerio_work', $this->leaver, array( 'work.creator' => $this->profile ) );
		$to   = self::factory()->user->create();

		wp_delete_user( $this->leaver, $to );

		$this->assert_kept( $to, array( $work, $this->profile ) );
	}

	/**
	 * With nobody signed in, such as from the command line, an administrator
	 * gets what's kept.
	 */
	public function test_an_administrator_inherits_from_the_command_line() {
		$work = $this->item( 'galerio_work', $this->leaver, array( 'work.creator' => $this->other ) );
		wp_set_current_user( 0 );

		wp_delete_user( $this->leaver );

		$this->assertTrue( user_can( (int) get_post( $work )->post_author, 'manage_options' ) );
	}

	/**
	 * The Delete Users screen lists what goes and what stays.
	 */
	public function test_the_screen_says_what_happens() {
		wp_update_post(
			array(
				'ID'         => $this->item( 'galerio_work', $this->leaver ),
				'post_title' => 'Low Water',
			)
		);
		wp_update_post(
			array(
				'ID'         => $this->item( 'galerio_work', $this->leaver, array( 'work.creator' => $this->other ) ),
				'post_title' => 'Slack Tide',
			)
		);

		ob_start();
		User_Deletion::explain( wp_get_current_user(), array( $this->leaver ) );
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/Deleted permanently.*Low Water.*Kept, and given to you.*Slack Tide/s', $html );
	}
}
