<?php
/**
 * Address notice tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Archives\Address_Notice;

/**
 * Tests warnings about pages hidden by an archive.
 *
 * @covers \Galerio\Core\Archives\Address_Notice
 */
class Test_Address_Notice extends Galerio_TestCase {

	/**
	 * Reset the script and screen.
	 */
	public function tear_down() {
		wp_dequeue_script( 'galerio-address-notice' );
		wp_deregister_script( 'galerio-address-notice' );
		unset( $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	/**
	 * Archives are listed by the site's name and full address.
	 */
	public function test_lists_the_archives() {
		$this->set_permalink_structure( '/%postname%/' );

		$labels = get_post_type_object( 'galerio_collection' )->labels;
		$before = $labels->name;

		$labels->name = 'Exhibitions';
		$archives     = Address_Notice::archives();
		$labels->name = $before;

		$this->assertCount( 4, $archives );
		$this->assertContains(
			array(
				'name' => 'Exhibitions',
				'url'  => get_post_type_archive_link( 'galerio_collection' ),
			),
			$archives
		);
	}

	/**
	 * Nothing is listed with plain permalinks, where addresses cannot conflict.
	 */
	public function test_nothing_with_plain_permalinks() {
		$this->set_permalink_structure( '' );

		$this->assertSame( array(), Address_Notice::archives() );
	}

	/**
	 * The script loads for pages and posts, but not for Galerio's types.
	 */
	public function test_loads_for_pages_and_posts() {
		$this->set_permalink_structure( '/%postname%/' );

		foreach ( array(
			'galerio_work' => false,
			'page'         => true,
			'post'         => true,
		) as $type => $loads ) {
			set_current_screen( $type );
			Address_Notice::enqueue();
			$this->assertSame( $loads, wp_script_is( 'galerio-address-notice', 'enqueued' ), $type );
			wp_dequeue_script( 'galerio-address-notice' );
		}
	}

	/**
	 * The front page is identified, as its slug is not its address.
	 */
	public function test_names_the_home_page() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', 123 );
		set_current_screen( 'page' );

		Address_Notice::enqueue();

		$this->assertStringContainsString( '"frontPage":123', implode( '', wp_scripts()->get_data( 'galerio-address-notice', 'before' ) ) );
	}

	/**
	 * Only published pages and posts at an archive's exact address are hidden.
	 */
	public function test_finds_hidden_pages() {
		$this->set_permalink_structure( '/%postname%/' );

		$make = function ( $args ) {
			return self::factory()->post->create( $args + array( 'post_type' => 'page' ) );
		};

		$hidden = $make( array( 'post_name' => 'collections' ) );
		$post   = $make(
			array(
				'post_name' => 'articles',
				'post_type' => 'post',
			)
		);
		$home   = $make( array( 'post_name' => 'works' ) );
		$make( array( 'post_name' => 'about' ) );
		$make(
			array(
				'post_name'   => 'profiles',
				'post_status' => 'draft',
			)
		);
		$make(
			array(
				'post_name'   => 'profiles',
				'post_parent' => $hidden,
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home );

		$found = Address_Notice::hidden();

		$this->assertSame( array( $hidden, $post ), wp_list_pluck( wp_list_pluck( $found, 'post' ), 'ID' ) );
		$this->assertSame( 'Collections', $found[0]['archive']['name'] );

		// Posts with a longer permalink do not conflict.
		$this->set_permalink_structure( '/news/%postname%/' );
		$this->assertSame( array( $hidden ), wp_list_pluck( wp_list_pluck( Address_Notice::hidden(), 'post' ), 'ID' ) );
	}

	/**
	 * The notice links to the page, with its title as plain text.
	 */
	public function test_renders_a_notice() {
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( '', get_echo( array( Address_Notice::class, 'render' ) ) );

		$id     = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_name'  => 'collections',
				'post_title' => 'Shows <script>alert(1)</script>& more',
			)
		);
		$notice = get_echo( array( Address_Notice::class, 'render' ) );

		$this->assertStringContainsString( 'notice-warning', $notice );
		$this->assertStringContainsString( 'post.php?post=' . $id, $notice );
		$this->assertStringContainsString( 'the Collections list has the same address', $notice );
		$this->assertStringNotContainsString( '<script', $notice );
		$this->assertStringNotContainsString( '&amp;amp;', $notice );
	}
}
