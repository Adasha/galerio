<?php
/**
 * Tests for a work's main image in the lightbox.
 *
 * @package Galerio\Tests
 */

use Galerio\Blocks\Work_Image;

/**
 * Tests which images share a lightbox on a work's page.
 *
 * @covers \Galerio\Blocks\Work_Image
 */
class Test_Work_Image extends Galerio_TestCase {

	/**
	 * Work with a main image and one other.
	 *
	 * @var int
	 */
	private $work;

	/**
	 * Main image.
	 *
	 * @var int
	 */
	private $image;

	/**
	 * Create the work.
	 */
	public function set_up() {
		parent::set_up();

		$this->image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$other       = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		wp_update_post(
			array(
				'ID'           => $this->image,
				'post_excerpt' => 'Sold for $1 & "$0"',
			)
		);

		$this->work = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_work',
				'post_status' => 'publish',
			)
		);
		galerio_fields()->save( galerio_fields()->get( 'work.definitive_image' ), $this->work, $this->image );
		galerio_fields()->save( galerio_fields()->get( 'work.images' ), $this->work, array( $other ) );
	}

	/**
	 * Render an Image block showing the main image, as in the theme's templates.
	 *
	 * @param array $attributes Other block attributes.
	 * @return string
	 */
	private function render_main( $attributes = array( 'lightbox' => array( 'enabled' => true ) ) ) {
		$attributes['metadata']['bindings']['url'] = array(
			'source' => 'galerio/field',
			'args'   => array(
				'key'      => 'work.definitive_image',
				'fallback' => 'featured_image',
			),
		);

		return do_blocks( '<!-- wp:image ' . wp_json_encode( $attributes ) . ' --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->' );
	}

	/**
	 * Go to an item's page.
	 *
	 * @param int $id Post ID.
	 */
	private function visit( $id ) {
		$this->go_to( get_permalink( $id ) );
		the_post();
	}

	/**
	 * The main image links to its file, in the set of the work's galleries.
	 */
	public function test_main_image_joins_galleries() {
		$this->visit( $this->work );

		$set  = esc_attr( '"set":"work-' . $this->work . '"' );
		$html = $this->render_main();

		$this->assertStringContainsString( $set, $html );
		$this->assertStringContainsString( '<a class="galerio-lightbox-link" href="' . wp_get_attachment_image_url( $this->image, 'full' ) . '" data-width="640"', $html );
		$this->assertStringContainsString( 'data-caption="' . esc_attr( wp_kses_post( 'Sold for $1 & "$0"' ) ) . '"', $html );
		$this->assertStringNotContainsString( 'wp-lightbox-container', $html );
		$this->assertTrue( wp_script_is( 'galerio-gallery-view-script' ) );
		$this->assertTrue( wp_style_is( 'galerio-gallery-style' ) );

		$this->assertStringContainsString( $set, do_blocks( '<!-- wp:galerio/gallery /-->' ) );
		$this->assertStringContainsString( $set, do_blocks( '<!-- wp:galerio/gallery {"source":"media","ids":[' . $this->image . ']} /-->' ) );
	}

	/**
	 * The featured image is used if there is no definitive image.
	 */
	public function test_featured_image() {
		$work = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_work',
				'post_status' => 'publish',
			)
		);
		set_post_thumbnail( $work, $this->image );
		$this->visit( $work );

		$this->assertStringContainsString( 'galerio-lightbox-link', $this->render_main() );
	}

	/**
	 * Images with a link, or without a lightbox, are unchanged.
	 */
	public function test_unchanged() {
		$this->visit( $this->work );

		$this->assertStringNotContainsString( 'galerio-lightbox', $this->render_main( array( 'lightbox' => array( 'enabled' => false ) ) ) );
		$this->assertStringNotContainsString(
			'galerio-lightbox',
			$this->render_main(
				array(
					'lightbox'        => array( 'enabled' => true ),
					'linkDestination' => 'custom',
				)
			)
		);
		$this->assertStringNotContainsString( 'galerio-lightbox', do_blocks( '<!-- wp:image {"lightbox":{"enabled":true}} --><figure class="wp-block-image"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->' ) );
	}

	/**
	 * Works listed on another work's page have no shared lightbox, nor do other
	 * content types.
	 */
	public function test_only_on_own_page() {
		$other = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_work',
				'post_status' => 'publish',
			)
		);
		$this->visit( $other );
		$this->assertSame( '', Work_Image::set_name( $this->work ) );

		// As in a Query Loop.
		$GLOBALS['post'] = get_post( $this->work ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored by go_to() in the next test.
		setup_postdata( $GLOBALS['post'] );
		$this->assertStringNotContainsString( 'galerio-lightbox', $this->render_main() );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->visit( $page );
		$this->assertSame( '', Work_Image::set_name( $page ) );
	}
}
