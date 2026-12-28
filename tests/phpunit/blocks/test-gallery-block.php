<?php
/**
 * Gallery block tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Blocks\Gallery_Block;

/**
 * Tests the Gallery block's images, order and markup.
 *
 * @covers \Galerio\Blocks\Gallery_Block
 */
class Test_Gallery_Block extends Galerio_TestCase {

	/**
	 * Image IDs, in saved order.
	 *
	 * @var int[]
	 */
	private $images = array();

	/**
	 * Collection that holds the images.
	 *
	 * @var int
	 */
	private $collection;

	/**
	 * Create a collection with three images.
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'Shore', 'Harbour', 'Lighthouse' ) as $title ) {
			$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
			wp_update_post(
				array(
					'ID'           => $id,
					'post_title'   => $title,
					'post_excerpt' => "$title at dawn",
				)
			);
			$this->images[] = $id;
		}

		$this->collection = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_collection',
				'post_status' => 'publish',
			)
		);
		galerio_fields()->save( galerio_fields()->get( 'collection.images' ), $this->collection, $this->images );
	}

	/**
	 * Render the block in the collection's context.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private function render( $attributes = array() ) {
		$this->go_to( get_permalink( $this->collection ) );
		the_post();

		return do_blocks( '<!-- wp:galerio/gallery ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	/**
	 * The block is registered from its compiled metadata.
	 */
	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'galerio/gallery' ), 'Run `npm run build` before the tests.' );
	}

	/**
	 * The default is the current item's images, in saved order.
	 */
	public function test_current_items_images() {
		$html = $this->render();

		$this->assertSame( 3, substr_count( $html, 'class="wp-block-galerio-gallery__item"' ) );
		$this->assertLessThan( strpos( $html, 'Lighthouse at dawn' ), strpos( $html, 'Shore at dawn' ) );
		$this->assertStringContainsString( 'is-layout-grid', $html );
		$this->assertStringContainsString( '--galerio-gallery-columns:3', $html );
		$this->assertStringContainsString( 'href="' . wp_get_attachment_image_url( $this->images[0], 'full' ) . '"', $html );
	}

	/**
	 * The field follows the item's type, and a selected field takes precedence.
	 */
	public function test_field_for() {
		$this->assertSame( 'collection.images', Gallery_Block::field_for( '', 'galerio_collection' ) );
		$this->assertSame( 'work.images', Gallery_Block::field_for( '', 'galerio_work' ) );
		$this->assertSame( 'work.images', Gallery_Block::field_for( 'work.images', 'galerio_collection' ) );
		$this->assertSame( '', Gallery_Block::field_for( 'no.such_field', 'page' ) );
	}

	/**
	 * A collection's gallery adds the definitive image of each published work, or
	 * its featured image, once each. The Images field alone leaves works out.
	 */
	public function test_collection_works() {
		$image = function () {
			return self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		};
		$work  = function ( $status = 'publish' ) {
			return self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_status' => $status,
				)
			);
		};

		$definitive = $image();
		$featured   = $image();
		$both       = $work();
		$only       = $work();
		$repeated   = $work();
		$draft      = $work( 'draft' );
		$field      = galerio_fields()->get( 'work.definitive_image' );

		galerio_fields()->save( $field, $both, $definitive );
		set_post_thumbnail( $both, $image() );
		set_post_thumbnail( $only, $featured );
		set_post_thumbnail( $repeated, $this->images[0] );
		set_post_thumbnail( $draft, $image() );
		galerio_fields()->save( galerio_fields()->get( 'collection.works' ), $this->collection, array( $only, $both, $repeated, $work(), $draft ) );

		$attributes = array(
			'source' => 'field',
			'field'  => '',
			'order'  => 'saved',
		);
		$this->assertSame( array_merge( $this->images, array( $featured, $definitive ) ), Gallery_Block::image_ids( $attributes, $this->collection ) );

		$attributes['field'] = 'collection.images';
		$this->assertSame( $this->images, Gallery_Block::image_ids( $attributes, $this->collection ) );
	}

	/**
	 * A profile's gallery shows its works. Works have no works of their own.
	 */
	public function test_profile_works() {
		$create  = function ( $type ) {
			return self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_status' => 'publish',
				)
			);
		};
		$profile = $create( 'galerio_profile' );
		$work    = $create( 'galerio_work' );
		$other   = $create( 'galerio_work' );

		$attributes = array(
			'source' => 'field',
			'field'  => '',
			'order'  => 'saved',
		);
		$this->assertSame( array(), Gallery_Block::image_ids( $attributes, $profile ) );

		galerio_fields()->save( galerio_fields()->get( 'work.definitive_image' ), $work, $this->images[1] );
		set_post_thumbnail( $other, $this->images[0] );
		galerio_fields()->save( galerio_fields()->get( 'profile.works' ), $profile, array( $work, $other ) );

		$this->assertSame( array( $this->images[1], $this->images[0] ), Gallery_Block::image_ids( $attributes, $profile ) );
		$this->assertSame( array(), Gallery_Block::image_ids( $attributes, $other ) );
	}

	/**
	 * Selected images keep their order. Non-images are dropped.
	 */
	public function test_chosen_images() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$ids  = Gallery_Block::image_ids(
			array(
				'source' => 'media',
				'ids'    => array( $this->images[2], $page, $this->images[0] ),
				'order'  => 'saved',
			),
			0
		);

		$this->assertSame( array( $this->images[2], $this->images[0] ), $ids );
	}

	/**
	 * Automatic order follows the collection's Shuffle images switch.
	 */
	public function test_shuffle() {
		$attributes = array(
			'source' => 'field',
			'field'  => '',
			'order'  => 'auto',
		);

		$this->assertSame( $this->images, Gallery_Block::image_ids( $attributes, $this->collection ) );

		galerio_fields()->save( galerio_fields()->get( 'collection.shuffle_images' ), $this->collection, true );
		$orders = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$orders[ implode( ',', Gallery_Block::image_ids( $attributes, $this->collection ) ) ] = true;
		}
		$this->assertGreaterThan( 1, count( $orders ), 'Shuffled galleries vary.' );

		$attributes['order'] = 'saved';
		$this->assertSame( $this->images, Gallery_Block::image_ids( $attributes, $this->collection ) );
	}

	/**
	 * Caption options: none, caption, or title and caption.
	 */
	public function test_captions() {
		$this->assertStringNotContainsString( '__caption', $this->render( array( 'caption' => 'none' ) ) );
		$this->assertStringContainsString( '<figcaption class="wp-block-galerio-gallery__caption">Shore at dawn</figcaption>', $this->render() );
		$this->assertStringContainsString( '<strong class="wp-block-galerio-gallery__title">Shore</strong> Shore at dawn', $this->render( array( 'caption' => 'title' ) ) );
	}

	/**
	 * Layout settings are validated, and linear galleries have one column.
	 */
	public function test_layouts() {
		$html = $this->render(
			array(
				'layout'  => 'linear',
				'columns' => 4,
			)
		);
		$this->assertStringContainsString( 'is-layout-linear', $html );
		$this->assertStringContainsString( '--galerio-gallery-columns:1', $html );

		$html = $this->render( array( 'aspectRatio' => '1;background:red' ) );
		$this->assertMatchesRegularExpression( '/--galerio-gallery-ratio:1[;"]/', $html );
		$this->assertStringNotContainsString( 'background:red', $html );
	}

	/**
	 * Grids are square by default. Linear galleries only crop to a selected shape,
	 * and masonry never does.
	 */
	public function test_shape() {
		$this->assertStringContainsString( '--galerio-gallery-ratio:1"', $this->render() );
		$this->assertStringNotContainsString( 'is-cropped', $this->render( array( 'aspectRatio' => 'auto' ) ) );
		$this->assertStringNotContainsString( 'is-cropped', $this->render( array( 'layout' => 'linear' ) ) );

		$html = $this->render(
			array(
				'layout'      => 'linear',
				'aspectRatio' => '16/9',
			)
		);
		$this->assertStringContainsString( 'is-cropped', $html );
		$this->assertStringContainsString( '--galerio-gallery-ratio:16/9"', $html );

		$html = $this->render(
			array(
				'layout'      => 'masonry',
				'aspectRatio' => '3/2',
			)
		);
		$this->assertStringNotContainsString( 'is-cropped', $html );
	}

	/**
	 * Tiles keep each image's shape and get a share of their row.
	 */
	public function test_tiles() {
		$html = $this->render(
			array(
				'layout'      => 'tiles',
				'aspectRatio' => '16/9',
			)
		);

		$this->assertStringContainsString( 'is-layout-tiles', $html );
		$this->assertStringNotContainsString( 'is-cropped', $html );
		$this->assertSame( 3, substr_count( $html, 'style="--galerio-tile-ratio:1.33333;--galerio-tile-share:0.33333;--galerio-tile-count:3;' ) );
		$this->assertStringContainsString( '(max-width: 781px) 50vw, 34vw', $html );
	}

	/**
	 * Mosaics span columns and rows, and always crop.
	 */
	public function test_mosaic() {
		$html = $this->render(
			array(
				'layout'      => 'mosaic',
				'aspectRatio' => 'auto',
				'columns'     => 1,
			)
		);

		$this->assertStringContainsString( 'is-layout-mosaic is-cropped', $html );
		$this->assertStringContainsString( '--galerio-gallery-columns:2;--galerio-gallery-ratio:1"', $html );
		$this->assertSame( 1, substr_count( $html, '--galerio-tile-columns:2;--galerio-tile-rows:2;' ) );
		$this->assertSame( 2, substr_count( $html, '--galerio-tile-columns:1;--galerio-tile-rows:1;' ) );
	}

	/**
	 * Settings passed to slides.js.
	 *
	 * @param string $html Rendered block.
	 * @return array|null Null without any.
	 */
	private function slides_settings( $html ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		$tags->next_tag( array( 'class_name' => 'wp-block-galerio-gallery' ) );

		$settings = $tags->get_attribute( 'data-galerio-slides' );

		return $settings ? json_decode( $settings, true ) : null;
	}

	/**
	 * Slideshows show whole images, one at a time, with arrows and dots.
	 */
	public function test_slideshow() {
		$html = $this->render( array( 'layout' => 'slideshow' ) );

		$this->assertStringContainsString( 'is-layout-slideshow', $html );
		$this->assertStringNotContainsString( 'is-cropped', $html );
		$this->assertStringNotContainsString( 'has-several-in-view', $html );
		$this->assertStringNotContainsString( '<ul', $html );
		$this->assertSame( 3, substr_count( $html, '<div class="wp-block-galerio-gallery__item" style="--galerio-tile-ratio:1.33333">' ) );
		$this->assertStringContainsString( '--galerio-gallery-ratio:1.33333"', $html );
		$this->assertStringContainsString( 'min(100vw, calc(80vh * 1.33333))', $html );
		$this->assertStringContainsString( 'role="region"', $html );
		$this->assertStringContainsString( 'aria-label="Images"', $html );
		$this->assertStringContainsString( 'wp-block-galerio-gallery__next', $html );
		$this->assertStringContainsString( 'wp-block-galerio-gallery__dots', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-gallery__pause', $html );
		$this->assertStringContainsString( 'data-galerio-lightbox=', $html );

		// Images that aren't in view wait for the first one.
		$this->assertSame( 2, substr_count( $html, 'fetchpriority="low"' ) );

		$settings = $this->slides_settings( $html );
		$this->assertSame( 'slide', $settings['transition'] );
		$this->assertTrue( $settings['loop'] );
		$this->assertFalse( $settings['autoplay'] );
	}

	/**
	 * Slideshow options: shape, height, images in view, autoplay and thumbnails.
	 */
	public function test_slideshow_options() {
		$html = $this->render(
			array(
				'layout'      => 'slideshow',
				'aspectRatio' => '16/9',
				'height'      => '500px',
				'autoplay'    => true,
				'interval'    => 100,
				'showArrows'  => false,
				'navigation'  => 'thumbnails',
				'label'       => 'Installation views',
			)
		);

		$this->assertStringContainsString( 'is-cropped', $html );
		$this->assertStringContainsString( '--galerio-gallery-ratio:16/9;', $html );
		$this->assertStringContainsString( '--galerio-gallery-height:500px;', $html );
		$this->assertStringContainsString( 'aria-label="Installation views"', $html );
		$this->assertStringContainsString( 'aria-label="Pause the slideshow"', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-gallery__next', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-gallery__dots', $html );
		$this->assertSame( 3, substr_count( $html, 'class="wp-block-galerio-gallery__thumb"' ) );
		$this->assertStringContainsString( 'aria-label="Go to image 3"', $html );
		$this->assertSame( 2000, $this->slides_settings( $html )['interval'] );

		// Thumbnails need one image at a time.
		$html = $this->render(
			array(
				'layout'     => 'slideshow',
				'perView'    => 3,
				'navigation' => 'thumbnails',
			)
		);
		$this->assertStringContainsString( 'has-several-in-view', $html );
		$this->assertStringContainsString( '--galerio-gallery-per-view:3;', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-gallery__thumb', $html );
		$this->assertStringContainsString( 'wp-block-galerio-gallery__dots', $html );

		// Fades show one image at a time.
		$html = $this->render(
			array(
				'layout'     => 'slideshow',
				'perView'    => 3,
				'transition' => 'fade',
			)
		);
		$this->assertStringContainsString( '--galerio-gallery-per-view:1;', $html );
		$this->assertSame( 'fade', $this->slides_settings( $html )['transition'] );

		$html = $this->render(
			array(
				'layout' => 'slideshow',
				'height' => '10px;background:red',
			)
		);
		$this->assertStringNotContainsString( '--galerio-gallery-height', $html );
	}

	/**
	 * Filmstrips never crop or fade, and gaps in percent follow the block's width.
	 */
	public function test_filmstrip() {
		$html = $this->render(
			array(
				'layout'      => 'filmstrip',
				'aspectRatio' => '16/9',
				'transition'  => 'fade',
				'perView'     => 3,
				'navigation'  => 'none',
				'style'       => array( 'spacing' => array( 'blockGap' => '5%' ) ),
			)
		);

		$this->assertStringContainsString( 'is-layout-filmstrip', $html );
		$this->assertStringNotContainsString( 'is-cropped', $html );
		$this->assertStringNotContainsString( 'has-several-in-view', $html );
		$this->assertStringContainsString( 'min(100vw, calc(20rem * 1.33333))', $html );
		$this->assertStringContainsString( '--galerio-gallery-gap:5cqi"', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-gallery__dots', $html );
		$this->assertSame( 'slide', $this->slides_settings( $html )['transition'] );
	}

	/**
	 * A single image has no controls.
	 */
	public function test_single_slide() {
		galerio_fields()->save( galerio_fields()->get( 'collection.images' ), $this->collection, array( $this->images[0] ) );

		$html = $this->render(
			array(
				'layout'   => 'slideshow',
				'autoplay' => true,
			)
		);

		$this->assertStringContainsString( 'wp-block-galerio-gallery__image', $html );
		$this->assertStringNotContainsString( '<button', $html );
		$this->assertStringNotContainsString( 'role="region"', $html );
		$this->assertNull( $this->slides_settings( $html ) );
	}

	/**
	 * Only layouts with slides load slides.js.
	 */
	public function test_slides_script() {
		$handle = Gallery_Block::SLIDES_SCRIPT;
		$this->assertTrue( wp_script_is( $handle, 'registered' ), 'Run `npm run build` before the tests.' );

		wp_dequeue_script( $handle );
		$html = $this->render();
		$this->assertNull( $this->slides_settings( $html ) );
		$this->assertFalse( wp_script_is( $handle ) );

		$this->render( array( 'layout' => 'filmstrip' ) );
		$this->assertTrue( wp_script_is( $handle ) );
	}

	/**
	 * Render with block spacing and a corner radius.
	 *
	 * @param mixed $gap    Block spacing.
	 * @param mixed $radius Corner radius.
	 * @return string
	 */
	private function render_style( $gap, $radius = null ) {
		return $this->render(
			array(
				'style' => array(
					'spacing' => array( 'blockGap' => $gap ),
					'border'  => array( 'radius' => $radius ),
				),
			)
		);
	}

	/**
	 * Block spacing sets the space between images.
	 */
	public function test_gap() {
		$this->assertStringNotContainsString( '--galerio-gallery-gap', $this->render() );
		$this->assertStringContainsString( '--galerio-gallery-gap:2rem"', $this->render_style( '2rem' ) );
		$this->assertStringContainsString( '--galerio-gallery-gap:var(--wp--preset--spacing--50)"', $this->render_style( 'var:preset|spacing|50' ) );
		$this->assertStringContainsString( '--galerio-gallery-gap:0px"', $this->render_style( '0' ) );
		$this->assertStringNotContainsString( 'background', $this->render_style( '1px;background:red' ) );
	}

	/**
	 * The gap set in Styles applies to galleries without their own.
	 */
	public function test_gap_from_styles() {
		$filter = function ( $data ) {
			return $data->update_with(
				array(
					'version' => 3,
					'styles'  => array( 'blocks' => array( 'galerio/gallery' => array( 'spacing' => array( 'blockGap' => '3px' ) ) ) ),
				)
			);
		};
		add_filter( 'wp_theme_json_data_user', $filter );
		wp_clean_theme_json_cache();

		$default = $this->render();
		$own     = $this->render_style( '2rem' );

		remove_filter( 'wp_theme_json_data_user', $filter );
		wp_clean_theme_json_cache();

		$this->assertStringContainsString( '--galerio-gallery-gap:3px"', $default );
		$this->assertStringContainsString( '--galerio-gallery-gap:2rem"', $own );
	}

	/**
	 * The corner radius applies to the images, not the block's wrapper.
	 */
	public function test_radius() {
		$this->assertStringNotContainsString( 'has-radius', $this->render() );

		$html = $this->render_style( null, '8px' );
		$this->assertStringContainsString( '--galerio-gallery-radius:8px"', $html );
		$this->assertStringNotContainsString( 'border-radius:', $html );

		$corners = array(
			'topLeft'     => '4px',
			'bottomRight' => '1rem',
		);
		$this->assertStringContainsString( '--galerio-gallery-radius:4px 0 1rem 0"', $this->render_style( null, $corners ) );
	}

	/**
	 * The lightbox is optional and includes translated labels.
	 */
	public function test_lightbox() {
		$this->assertStringContainsString( 'data-galerio-lightbox=', $this->render() );
		$this->assertStringContainsString( esc_attr( '"zoom":"Zoom"' ), $this->render() );
		$this->assertStringContainsString( esc_attr( '"strip":true' ), $this->render() );
		$this->assertStringContainsString( esc_attr( '"strip":false' ), $this->render( array( 'lightboxThumbnails' => false ) ) );
		$this->assertStringNotContainsString( 'data-galerio-lightbox=', $this->render( array( 'lightbox' => false ) ) );
	}

	/**
	 * Clicking an image opens a lightbox or the file, or does nothing. Galleries
	 * saved with the older `lightbox` switch are unchanged.
	 */
	public function test_click() {
		$link = '<a class="wp-block-galerio-gallery__link" href="' . wp_get_attachment_image_url( $this->images[0], 'full' ) . '"';

		foreach ( array( array(), array( 'click' => 'lightbox' ) ) as $attributes ) {
			$html = $this->render( $attributes );
			$this->assertStringContainsString( $link, $html );
			$this->assertStringContainsString( 'has-lightbox', $html );
		}

		foreach ( array( array( 'lightbox' => false ), array( 'click' => 'file' ) ) as $attributes ) {
			$html = $this->render( $attributes );
			$this->assertStringContainsString( $link, $html );
			$this->assertStringNotContainsString( 'lightbox', $html );
		}

		$html = $this->render( array( 'click' => 'none' ) );
		$this->assertStringNotContainsString( '<a ', $html );
		$this->assertStringNotContainsString( 'lightbox', $html );
		$this->assertSame( 3, substr_count( $html, '<span class="wp-block-galerio-gallery__link"><img ' ) );
	}

	/**
	 * Images open the work whose definitive or featured image they are. The
	 * collection's own works come first, and other images aren't links.
	 */
	public function test_click_opens_work() {
		$work  = function ( $title, $status = 'publish' ) {
			return self::factory()->post->create(
				array(
					'post_type'   => 'galerio_work',
					'post_status' => $status,
					'post_title'  => $title,
				)
			);
		};
		$other = $work( 'Other' );
		$own   = $work( 'Own & only' );
		$draft = $work( 'Draft', 'draft' );
		$field = galerio_fields()->get( 'work.definitive_image' );

		set_post_thumbnail( $other, $this->images[0] );
		galerio_fields()->save( $field, $other, $this->images[1] );
		set_post_thumbnail( $own, $this->images[0] );
		set_post_thumbnail( $draft, $this->images[2] );
		galerio_fields()->save( galerio_fields()->get( 'collection.works' ), $this->collection, array( $own ) );

		$this->assertEquals(
			array(
				$this->images[0] => $own,
				$this->images[1] => $other,
			),
			Gallery_Block::works_shown( $this->images, $this->collection )
		);

		// A work's own gallery doesn't link to the work.
		$this->assertArrayNotHasKey( $this->images[1], Gallery_Block::works_shown( $this->images, $other ) );

		$html = $this->render( array( 'click' => 'work' ) );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $own ) ) . '" aria-label="Own &amp; only"', $html );
		$this->assertSame( 2, substr_count( $html, '<a ' ) );
		$this->assertSame( 1, substr_count( $html, '<span class="wp-block-galerio-gallery__link">' ) );
		$this->assertStringNotContainsString( 'lightbox', $html );
	}

	/**
	 * Links to images without alt text are named by the caption or number.
	 */
	public function test_link_names() {
		update_post_meta( $this->images[0], '_wp_attachment_image_alt', 'Boats on a beach' );
		wp_update_post(
			array(
				'ID'           => $this->images[2],
				'post_excerpt' => '',
			)
		);

		$html = $this->render( array( 'caption' => 'none' ) );

		$this->assertStringNotContainsString( 'aria-label="Shore', $html );
		$this->assertStringContainsString( 'aria-label="Harbour at dawn"', $html );
		$this->assertStringContainsString( 'aria-label="Image 3"', $html );
	}

	/**
	 * Slides have an inner caption element, which shortens long captions.
	 */
	public function test_slide_captions() {
		foreach ( array( 'slideshow', 'filmstrip' ) as $layout ) {
			$this->assertStringContainsString( '<figcaption class="wp-block-galerio-gallery__caption"><div class="wp-block-galerio-gallery__caption-text">Shore at dawn</div></figcaption>', $this->render( array( 'layout' => $layout ) ) );
		}

		$this->assertStringNotContainsString( 'caption-text', $this->render() );
		$this->assertStringNotContainsString(
			'caption',
			$this->render(
				array(
					'layout'  => 'slideshow',
					'caption' => 'none',
				)
			)
		);
	}

	/**
	 * Phones show two columns, or one if chosen.
	 */
	public function test_single_column_on_phones() {
		$this->assertStringNotContainsString( 'columns-small', $this->render() );

		$html = $this->render( array( 'singleOnPhones' => true ) );
		$this->assertStringContainsString( '--galerio-gallery-columns-small:1"', str_replace( ';--galerio-gallery-ratio:1"', '"', $html ) );
		$this->assertStringContainsString( '(max-width: 781px) 100vw, 34vw', $html );

		foreach ( array( 'linear', 'slideshow', 'filmstrip' ) as $layout ) {
			$html = $this->render(
				array(
					'layout'         => $layout,
					'singleOnPhones' => true,
				)
			);
			$this->assertStringNotContainsString( 'columns-small', $html );
		}

		$html = $this->render(
			array(
				'layout'         => 'tiles',
				'singleOnPhones' => true,
			)
		);
		$this->assertSame( 3, substr_count( $html, '--galerio-tile-share-small:1.00000;--galerio-tile-count-small:1' ) );

		$html = $this->render(
			array(
				'layout'         => 'mosaic',
				'singleOnPhones' => true,
			)
		);
		$this->assertSame( 3, substr_count( $html, '--galerio-tile-columns-small:1;--galerio-tile-rows-small:1"' ) );
	}

	/**
	 * Nothing is rendered without images.
	 */
	public function test_empty() {
		galerio_fields()->save( galerio_fields()->get( 'collection.images' ), $this->collection, array() );

		$this->assertSame( '', trim( $this->render() ) );
	}

	/**
	 * Captions end with the image's credit, unless already included or disabled.
	 */
	public function test_credits() {
		$credit = galerio_fields()->get( 'attachment.credit' );
		galerio_fields()->save( $credit, $this->images[0], 'Rhys & Co' );
		galerio_fields()->save( $credit, $this->images[1], 'Nia Morgan' );
		wp_update_post(
			array(
				'ID'           => $this->images[1],
				'post_excerpt' => 'Photo: Nia Morgan',
			)
		);

		$html = $this->render();
		$this->assertStringContainsString( 'Shore at dawn <span class="wp-block-galerio-gallery__credit">Image: Rhys &amp; Co</span></figcaption>', $html );
		$this->assertSame( 1, substr_count( $html, 'wp-block-galerio-gallery__credit' ) );

		$this->assertStringNotContainsString( 'Rhys', $this->render( array( 'caption' => 'none' ) ) );

		// A credit alone produces a caption.
		wp_update_post(
			array(
				'ID'           => $this->images[0],
				'post_excerpt' => '',
			)
		);
		$this->assertStringContainsString( '<figcaption class="wp-block-galerio-gallery__caption"><span class="wp-block-galerio-gallery__credit">', $this->render() );
	}
}
