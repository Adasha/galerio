<?php
/**
 * Carousel block tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Blocks\Carousel_Block;

/**
 * Tests the Carousel block's query and markup.
 *
 * @covers \Galerio\Blocks\Carousel_Block
 */
class Test_Carousel_Block extends Galerio_TestCase {

	/**
	 * Collection IDs, oldest first.
	 *
	 * @var int[]
	 */
	private $collections = array();

	/**
	 * Create three collections a day apart, each with a featured image.
	 */
	public function set_up() {
		parent::set_up();

		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		foreach ( array( 'Shore', 'Harbour', 'Lighthouse' ) as $day => $title ) {
			$id = self::factory()->post->create(
				array(
					'post_type'  => 'galerio_collection',
					'post_title' => $title,
					'post_date'  => sprintf( '2026-05-0%d 10:00:00', $day + 1 ),
				)
			);
			set_post_thumbnail( $id, $image );
			$this->collections[] = $id;
		}
	}

	/**
	 * Render the block.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $inner      Inner blocks' markup, for a Query Loop.
	 * @return string
	 */
	private function render( $attributes, $inner = '' ) {
		$json = wp_json_encode( $attributes );

		return do_blocks( $inner ? "<!-- wp:galerio/carousel $json -->$inner<!-- /wp:galerio/carousel -->" : "<!-- wp:galerio/carousel $json /-->" );
	}

	/**
	 * The block is registered from its compiled metadata.
	 */
	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'galerio/carousel' ), 'Run `npm run build` before the tests.' );
	}

	/**
	 * The default is the latest items, newest first.
	 */
	public function test_latest_items_newest_first() {
		$html = $this->render( array( 'perPage' => 2 ) );

		$this->assertSame( 2, substr_count( $html, 'wp-block-galerio-carousel__slide' ) );
		$this->assertLessThan( strpos( $html, 'Harbour' ), strpos( $html, 'Lighthouse' ) );
		$this->assertStringNotContainsString( 'Shore', $html );
		$this->assertStringContainsString( 'wp-block-galerio-carousel__image', $html );
	}

	/**
	 * Selected items keep their order, regardless of other settings.
	 */
	public function test_chosen_items_keep_their_order() {
		list( $shore, $harbour, $lighthouse ) = $this->collections;

		$args = Carousel_Block::query_args(
			array(
				'postIds' => array( $harbour, $shore ),
				'perPage' => 1,
				'orderBy' => 'title',
			)
		);

		$this->assertSame( array( $harbour, $shore ), $args['post__in'] );
		$this->assertSame( 'post__in', $args['orderby'] );
		$this->assertSame( 2, $args['posts_per_page'] );

		$html = $this->render( array( 'postIds' => array( $harbour, $shore ) ) );
		$this->assertLessThan( strpos( $html, 'Shore' ), strpos( $html, 'Harbour' ) );
		$this->assertStringNotContainsString( 'Lighthouse', $html );
	}

	/**
	 * Block settings are validated before the query.
	 */
	public function test_query_settings_are_checked() {
		$args = Carousel_Block::query_args(
			array(
				'postType' => 'no_such_type',
				'perPage'  => 500,
				'orderBy'  => 'meta_value',
				'order'    => 'sideways',
			)
		);

		$this->assertSame( 'post', $args['post_type'] );
		$this->assertSame( Carousel_Block::MAX_ITEMS, $args['posts_per_page'] );
		$this->assertSame( 'date', $args['orderby'] );
		$this->assertSame( 'DESC', $args['order'] );
	}

	/**
	 * Terms only apply when their taxonomy belongs to the content type.
	 */
	public function test_terms_filter_by_the_types_taxonomy() {
		$taxonomy = get_object_taxonomies( 'galerio_collection' )[0];

		$args = Carousel_Block::query_args(
			array(
				'taxonomy' => $taxonomy,
				'terms'    => array( 7, '8' ),
			)
		);
		$this->assertSame( $taxonomy, $args['tax_query'][0]['taxonomy'] );
		$this->assertSame( array( 7, 8 ), $args['tax_query'][0]['terms'] );

		$args = Carousel_Block::query_args(
			array(
				'taxonomy' => 'post_tag',
				'terms'    => array( 7 ),
			)
		);
		$this->assertArrayNotHasKey( 'tax_query', $args );
	}

	/**
	 * Titles of the items a carousel shows, in order.
	 *
	 * @param array $attributes Block attributes.
	 * @return string[]
	 */
	private function titles( $attributes ) {
		return wp_list_pluck( get_posts( Carousel_Block::query_args( $attributes ) ), 'post_title' );
	}

	/**
	 * Create an article a number of days into May 2026.
	 *
	 * @param string $title Title.
	 * @param int    $day   Day.
	 * @return int
	 */
	private function article( $title, $day ) {
		return self::factory()->post->create(
			array(
				'post_type'  => 'galerio_article',
				'post_title' => $title,
				'post_date'  => sprintf( '2026-05-%02d 12:00:00', $day ),
			)
		);
	}

	/**
	 * Several content types share one order and one number of items.
	 */
	public function test_several_types_are_mixed() {
		$this->article( 'Interview', 2 );
		$this->article( 'Old news', 1 );

		$attributes = array(
			'postTypes' => array( 'galerio_article', 'galerio_collection' ),
			'perPage'   => 4,
		);

		$this->assertSame( array( 'Lighthouse', 'Interview', 'Harbour', 'Old news' ), $this->titles( $attributes ) );
		$this->assertSame(
			array( 'Harbour', 'Interview', 'Lighthouse', 'Old news' ),
			$this->titles(
				array_merge(
					$attributes,
					array(
						'orderBy' => 'title',
						'order'   => 'asc',
					)
				)
			)
		);
	}

	/**
	 * A type's filter leaves the other types alone, before the items are counted.
	 */
	public function test_a_filter_applies_to_its_own_type() {
		$this->article( 'Interview', 2 );
		$term = self::factory()->term->create( array( 'taxonomy' => 'galerio_collection_category' ) );
		wp_set_object_terms( $this->collections[0], $term, 'galerio_collection_category' );

		$attributes = array(
			'postTypes' => array( 'galerio_article', 'galerio_collection' ),
			'filters'   => array(
				'galerio_collection' => array(
					'taxonomy' => 'galerio_collection_category',
					'terms'    => array( $term ),
				),
			),
			'perPage'   => 2,
		);

		$this->assertSame( array( 'Interview', 'Shore' ), $this->titles( $attributes ) );

		// Alone, in one query.
		$attributes['postTypes'] = array( 'galerio_collection' );
		$this->assertSame( array( 'Shore' ), $this->titles( $attributes ) );
		$this->assertArrayNotHasKey( 'post__in', Carousel_Block::query_args( $attributes ) );

		// A filter without terms, or for an unticked type, does nothing.
		$attributes['postTypes'] = array( 'galerio_article' );
		$this->assertSame( array( 'Interview' ), $this->titles( $attributes ) );
		$attributes['postTypes']                              = array( 'galerio_article', 'galerio_collection' );
		$attributes['filters']['galerio_collection']['terms'] = array();
		$this->assertSame( array( 'Lighthouse', 'Interview' ), $this->titles( $attributes ) );
	}

	/**
	 * When nothing passes the filters, nothing is shown.
	 */
	public function test_filters_with_no_matches() {
		$term = self::factory()->term->create( array( 'taxonomy' => 'galerio_collection_category' ) );

		$this->assertSame(
			array(),
			$this->titles(
				array(
					'postTypes' => array( 'galerio_article', 'galerio_collection' ),
					'filters'   => array(
						'galerio_collection' => array(
							'taxonomy' => 'galerio_collection_category',
							'terms'    => array( $term ),
						),
					),
				)
			)
		);
	}

	/**
	 * Collections can be limited by date. The order stays the carousel's.
	 */
	public function test_collections_filter_by_dates() {
		$this->article( 'Interview', 2 );
		$dates = array(
			array( '-20 days', '-10 days' ),
			array( '-5 days', '+5 days' ),
			array( '+10 days', '+20 days' ),
		);
		foreach ( $dates as $index => $pair ) {
			galerio_fields()->save( galerio_fields()->get( 'collection.start_date' ), $this->collections[ $index ], wp_date( 'Y-m-d', strtotime( $pair[0] ) ) );
			galerio_fields()->save( galerio_fields()->get( 'collection.end_date' ), $this->collections[ $index ], wp_date( 'Y-m-d', strtotime( $pair[1] ) ) );
		}

		$expected = array(
			'past'             => array( 'Interview', 'Shore' ),
			'current'          => array( 'Interview', 'Harbour' ),
			'upcoming'         => array( 'Lighthouse', 'Interview' ),
			'current-upcoming' => array( 'Lighthouse', 'Interview', 'Harbour' ),
			'nonsense'         => array( 'Lighthouse', 'Interview', 'Harbour', 'Shore' ),
		);
		foreach ( $expected as $status => $titles ) {
			$this->assertSame(
				$titles,
				$this->titles(
					array(
						'postTypes' => array( 'galerio_collection', 'galerio_article' ),
						'filters'   => array( 'galerio_collection' => array( 'dates' => $status ) ),
					)
				),
				$status
			);
		}
	}

	/**
	 * Collections alone can be ordered by opening date, with undated ones last.
	 */
	public function test_order_by_opening_date() {
		list( $shore, $harbour ) = $this->collections;

		$field = galerio_fields()->get( 'collection.start_date' );
		galerio_fields()->save( $field, $shore, '2026-09-01' );
		galerio_fields()->save( $field, $harbour, '2026-07-01' );
		$undated = self::factory()->post->create(
			array(
				'post_type'  => 'galerio_collection',
				'post_title' => 'Undated',
				'post_date'  => '2026-04-01 10:00:00',
			)
		);
		update_post_meta( $undated, $field->source, '0000-00-00' );

		$attributes = array(
			'postTypes' => array( 'galerio_collection' ),
			'orderBy'   => 'start_date',
			'order'     => 'asc',
		);
		$this->assertSame( array( 'Harbour', 'Shore', 'Lighthouse', 'Undated' ), $this->titles( $attributes ) );
		$this->assertSame( array( 'Shore', 'Harbour', 'Lighthouse', 'Undated' ), $this->titles( array_merge( $attributes, array( 'order' => 'desc' ) ) ) );
		$this->assertSame( array( 'Harbour', 'Shore', 'Lighthouse' ), $this->titles( array_merge( $attributes, array( 'perPage' => 3 ) ) ) );

		// With filters by term and by date.
		$term = self::factory()->term->create( array( 'taxonomy' => 'galerio_collection_category' ) );
		wp_set_object_terms( $shore, $term, 'galerio_collection_category' );
		wp_set_object_terms( $undated, $term, 'galerio_collection_category' );
		$attributes['filters'] = array(
			'galerio_collection' => array(
				'taxonomy' => 'galerio_collection_category',
				'terms'    => array( $term ),
			),
		);
		$this->assertSame( array( 'Shore', 'Undated' ), $this->titles( $attributes ) );

		galerio_fields()->save( $field, $shore, wp_date( 'Y-m-d', strtotime( '+9 days' ) ) );
		galerio_fields()->save( $field, $harbour, wp_date( 'Y-m-d', strtotime( '+2 days' ) ) );
		$attributes['filters'] = array( 'galerio_collection' => array( 'dates' => 'upcoming' ) );
		$this->assertSame( array( 'Harbour', 'Shore' ), $this->titles( $attributes ) );

		// Other types have no opening date: newest first.
		$this->article( 'Interview', 2 );
		$attributes['filters']   = array();
		$attributes['postTypes'] = array( 'galerio_collection', 'galerio_article' );
		$this->assertSame( array( 'Lighthouse', 'Interview', 'Harbour', 'Shore', 'Undated' ), $this->titles( $attributes ) );
	}

	/**
	 * Collections alone can be ordered by closing date, with those without one
	 * last.
	 */
	public function test_order_by_closing_date() {
		list( $shore, $harbour ) = $this->collections;

		$start = galerio_fields()->get( 'collection.start_date' );
		$end   = galerio_fields()->get( 'collection.end_date' );
		// The first to open is the last to close.
		galerio_fields()->save( $start, $shore, '2025-01-01' );
		galerio_fields()->save( $end, $shore, '2025-12-01' );
		galerio_fields()->save( $start, $harbour, '2025-03-01' );
		galerio_fields()->save( $end, $harbour, '2025-04-01' );

		$attributes = array(
			'postTypes' => array( 'galerio_collection' ),
			'orderBy'   => 'end_date',
			'order'     => 'desc',
		);
		$this->assertSame( array( 'Shore', 'Harbour', 'Lighthouse' ), $this->titles( $attributes ) );
		$this->assertSame( array( 'Harbour', 'Shore', 'Lighthouse' ), $this->titles( array_merge( $attributes, array( 'order' => 'asc' ) ) ) );

		// Past collections, in the same order as a Galerio List.
		$attributes['filters'] = array( 'galerio_collection' => array( 'dates' => 'past' ) );
		$this->assertSame( array( 'Shore', 'Harbour' ), $this->titles( $attributes ) );
		$list = new WP_Query( Galerio\Blocks\Query_Variations::status_args( 'past' ) );
		$this->assertSame( array( 'Shore', 'Harbour' ), wp_list_pluck( $list->posts, 'post_title' ) );
	}

	/**
	 * The item whose page the carousel is on can be left out, in every order and
	 * before the items are counted.
	 */
	public function test_current_item_can_be_left_out() {
		$this->article( 'Interview', 2 );
		$attributes = array(
			'postTypes'      => array( 'galerio_collection' ),
			'perPage'        => 2,
			'excludeCurrent' => true,
		);

		$this->go_to( get_permalink( $this->collections[2] ) );
		the_post();

		$this->assertSame( array( 'Harbour', 'Shore' ), $this->titles( $attributes ) );
		$this->assertSame( array( 'Harbour', 'Shore' ), $this->titles( array_merge( $attributes, array( 'orderBy' => 'start_date' ) ) ) );
		$this->assertSame( array( 'Lighthouse', 'Harbour' ), $this->titles( array_merge( $attributes, array( 'excludeCurrent' => false ) ) ) );

		// With a filter on one of several types.
		$term = self::factory()->term->create( array( 'taxonomy' => 'galerio_collection_category' ) );
		wp_set_object_terms( $this->collections[2], $term, 'galerio_collection_category' );
		wp_set_object_terms( $this->collections[0], $term, 'galerio_collection_category' );
		$mixed = array_merge(
			$attributes,
			array(
				'postTypes' => array( 'galerio_collection', 'galerio_article' ),
				'filters'   => array(
					'galerio_collection' => array(
						'taxonomy' => 'galerio_collection_category',
						'terms'    => array( $term ),
					),
				),
			)
		);
		$this->assertSame( array( 'Interview', 'Shore' ), $this->titles( $mixed ) );

		// Chosen items are all shown.
		$this->assertSame( array( 'Lighthouse' ), $this->titles( array_merge( $attributes, array( 'postIds' => array( $this->collections[2] ) ) ) ) );

		// A list page has no current item, though its first one is set up.
		$this->go_to( get_post_type_archive_link( 'galerio_collection' ) );
		the_post();
		$this->assertSame( array( 'Lighthouse', 'Harbour' ), $this->titles( $attributes ) );
	}

	/**
	 * Works can be limited by availability while the catalogue is on.
	 */
	public function test_works_filter_by_availability() {
		foreach ( array( 'Sold', 'For sale' ) as $title ) {
			$id = self::factory()->post->create(
				array(
					'post_type'  => 'galerio_work',
					'post_title' => $title,
					'post_date'  => '2026-05-02 12:00:00',
				)
			);
			galerio_fields()->save( galerio_fields()->get( 'work.availability' ), $id, 'Sold' === $title ? 'sold' : 'available' );
		}
		$attributes = array(
			'postTypes' => array( 'galerio_work' ),
			'filters'   => array( 'galerio_work' => array( 'availability' => 'available' ) ),
		);

		update_option( 'galerio_settings_catalogue', '1' );
		$this->assertSame( array( 'For sale' ), $this->titles( $attributes ) );

		// Other types are left alone.
		$attributes['postTypes'][] = 'galerio_collection';
		$this->assertSame( array( 'Lighthouse', 'For sale', 'Harbour', 'Shore' ), $this->titles( $attributes ) );

		update_option( 'galerio_settings_catalogue', '0' );
		$this->assertCount( 2, $this->titles( array_merge( $attributes, array( 'postTypes' => array( 'galerio_work' ) ) ) ) );
	}

	/**
	 * Chosen items can be of any ticked type.
	 */
	public function test_chosen_items_of_several_types() {
		$article = $this->article( 'Interview', 2 );

		$this->assertSame(
			array( 'Shore', 'Interview' ),
			$this->titles(
				array(
					'postTypes' => array( 'galerio_article', 'galerio_collection' ),
					'postIds'   => array( $this->collections[0], $article ),
				)
			)
		);
	}

	/**
	 * Unknown and private types are left out, and no types show nothing.
	 */
	public function test_types_are_checked() {
		$args = Carousel_Block::query_args( array( 'postTypes' => array( 'galerio_collection', 'nav_menu_item', 'no_such_type' ) ) );
		$this->assertSame( 'galerio_collection', $args['post_type'] );

		$this->assertSame( '', trim( $this->render( array( 'postTypes' => array() ) ) ) );
		$this->assertSame( '', trim( $this->render( array( 'postTypes' => array( 'nav_menu_item' ) ) ) ) );
	}

	/**
	 * With a button, the title is plain text and included in the button's
	 * accessible name. Without one, the title is the link.
	 */
	public function test_button_or_linked_title() {
		$link = get_permalink( $this->collections[2] );

		$html = $this->render(
			array(
				'perPage'    => 1,
				'buttonText' => 'View Collection',
			)
		);
		$this->assertStringContainsString( 'View Collection<span class="screen-reader-text">: Lighthouse</span>', $html );
		$this->assertStringNotContainsString( '<a href="' . $link . '">Lighthouse</a>', $html );

		$html = $this->render( array( 'perPage' => 1 ) );
		$this->assertStringContainsString( '<a href="' . $link . '">Lighthouse</a>', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-carousel__button', $html );
	}

	/**
	 * Slides use a work's definitive title.
	 */
	public function test_work_slides_use_the_definitive_title() {
		$work = self::factory()->post->create(
			array(
				'post_type'  => 'galerio_work',
				'post_title' => 'Study',
			)
		);
		galerio_fields()->save( galerio_fields()->get( 'work.definitive_title' ), $work, 'Study for Low Water' );

		$html = $this->render(
			array(
				'postType' => 'galerio_work',
				'postIds'  => array( $work ),
			)
		);

		$this->assertStringContainsString( '>Study for Low Water</a>', $html );
	}

	/**
	 * The wrapper has the attributes required by assistive technology and
	 * view.js.
	 */
	public function test_wrapper_and_controls() {
		$html = $this->render(
			array(
				'autoplay'       => true,
				'interval'       => 6000,
				'transition'     => 'fade',
				'slidesPerView'  => 3,
				'arrowsPosition' => 'caption',
				'label'          => 'Latest exhibitions',
				'height'         => '60vh',
			)
		);

		$this->assertStringContainsString( 'role="region"', $html );
		$this->assertStringContainsString( 'aria-label="Latest exhibitions"', $html );
		$this->assertStringContainsString( 'wp-block-galerio-carousel__pause', $html );
		$this->assertStringContainsString( '--galerio-carousel-height:60vh', $html );
		// Fades show one slide at a time.
		$this->assertStringContainsString( '--galerio-carousel-per-view:1', $html );
		// Arrows are placed in each slide's caption.
		$this->assertSame( 3, substr_count( $html, 'wp-block-galerio-carousel__caption"><div class="wp-block-galerio-carousel__nav"' ) );
		$this->assertStringContainsString( 'has-arrows-caption', $html );

		preg_match( '/data-galerio-carousel="([^"]+)"/', $html, $match );
		$settings = json_decode( html_entity_decode( $match[1] ), true );
		$this->assertSame( 'fade', $settings['transition'] );
		$this->assertTrue( $settings['autoplay'] );
		$this->assertSame( 6000, $settings['interval'] );
	}

	/**
	 * Heights that are not a plain CSS length are ignored.
	 */
	public function test_unsafe_height_is_ignored() {
		$html = $this->render( array( 'height' => '1px;background:url(x)' ) );

		$this->assertStringNotContainsString( '--galerio-carousel-height', $html );
		$this->assertStringNotContainsString( 'url(x)', $html );
	}

	/**
	 * Nothing is rendered without items or an inner Query Loop.
	 */
	public function test_nothing_to_show() {
		$this->assertSame( '', trim( $this->render( array( 'postType' => 'page' ) ) ) );
		$this->assertSame( '', trim( $this->render( array( 'source' => 'loop' ) ) ) );
	}

	/**
	 * A Query Loop's output is placed inside the viewport.
	 */
	public function test_query_loop_source() {
		$html = $this->render( array( 'source' => 'loop' ), '<div class="wp-block-query"><ul class="wp-block-post-template"><li>One</li></ul></div>' );

		$this->assertStringContainsString( 'is-source-loop', $html );
		$this->assertStringContainsString( '__viewport"><div class="wp-block-query"><ul class="wp-block-post-template"><li>One</li>', $html );
		$this->assertStringNotContainsString( 'wp-block-galerio-carousel__track', $html );
	}

	/**
	 * A template part renders each slide for its item. A missing part falls back
	 * to the built-in caption.
	 */
	public function test_slide_part() {
		$this->create_part( 'card', '<!-- wp:post-title {"className":"test-card"} /-->' );

		$html = $this->render( array( 'slidePart' => 'card' ) );

		$this->assertStringContainsString( 'has-slide-part', $html );
		// Settings of the built-in slide's caption.
		$this->assertStringNotContainsString( 'is-position-', $html );
		$this->assertSame( 3, substr_count( $html, 'wp-block-galerio-carousel__slide is-part' ) );
		foreach ( array( 'Shore', 'Harbour', 'Lighthouse' ) as $title ) {
			$this->assertMatchesRegularExpression( "/test-card[^>]*>$title</", $html );
		}
		$this->assertStringNotContainsString( 'wp-block-galerio-carousel__caption', $html );

		$html = $this->render( array( 'slidePart' => 'no-such-part' ) );
		$this->assertStringNotContainsString( 'has-slide-part', $html );
		$this->assertStringContainsString( 'wp-block-galerio-carousel__caption', $html );
	}

	/**
	 * Without a height, cards set their own.
	 */
	public function test_card_height() {
		$this->create_part( 'card', '<!-- wp:post-title /-->' );

		$html = $this->render(
			array(
				'slidePart' => 'card',
				'height'    => '',
			)
		);
		$this->assertStringNotContainsString( '--galerio-carousel-height', $html );

		// Carousels saved with a card before the height could be empty.
		$html = $this->render( array( 'slidePart' => 'card' ) );
		$this->assertStringContainsString( '--galerio-carousel-height:70vh', $html );
	}

	/**
	 * Arrows are placed on the caption box of each card, or at the sides when the
	 * card has none.
	 */
	public function test_arrows_on_a_cards_caption() {
		$this->create_part( 'plain', '<!-- wp:post-title /-->' );
		$this->create_part( 'captioned', '<!-- wp:group {"className":"box galerio-card-caption"} --><div class="wp-block-group box galerio-card-caption"><!-- wp:post-title /--></div><!-- /wp:group -->' );

		$nav        = '<div class="wp-block-galerio-carousel__nav">';
		$attributes = array( 'arrowsPosition' => 'caption' );

		$html = $this->render( array_merge( $attributes, array( 'slidePart' => 'captioned' ) ) );
		$this->assertStringContainsString( 'has-arrows-caption', $html );
		$this->assertSame( 3, substr_count( $html, $nav ) );
		$this->assertSame( 3, preg_match_all( '/class="[^"]*galerio-card-caption[^"]*">' . preg_quote( $nav, '/' ) . '/', $html ) );

		$html = $this->render( array_merge( $attributes, array( 'slidePart' => 'plain' ) ) );
		$this->assertStringContainsString( 'has-arrows-sides', $html );
		$this->assertSame( 1, substr_count( $html, $nav ) );

		$html = $this->render(
			array_merge(
				$attributes,
				array(
					'slidePart'  => 'captioned',
					'showArrows' => false,
				)
			)
		);
		$this->assertStringNotContainsString( $nav, $html );

		// A Query Loop's cards.
		$loop = '<ul class="wp-block-post-template"><li><div class="galerio-card-caption">One</div></li><li><div class="galerio-card-caption-text">Two</div></li></ul>';
		$html = $this->render( array_merge( $attributes, array( 'source' => 'loop' ) ), $loop );
		$this->assertStringContainsString( 'has-arrows-caption', $html );
		$this->assertSame( 1, substr_count( $html, $nav ) );
	}

	/**
	 * Arrows above the slides come before them, with the pause button.
	 */
	public function test_arrows_above() {
		$html = $this->render(
			array(
				'arrowsPosition' => 'above',
				'autoplay'       => true,
			)
		);

		$this->assertStringContainsString( 'has-arrows-above', $html );
		$this->assertMatchesRegularExpression( '/__bar"><button[^>]*__pause".*__prev".*__next".*<div class="wp-block-galerio-carousel__viewport">/', $html );
		$this->assertSame( 1, substr_count( $html, '__pause"' ) );
		$this->assertSame( 1, substr_count( $html, '__nav"' ) );
	}

	/**
	 * Create a template part, as saved in the Site Editor.
	 *
	 * @param string $slug    Slug.
	 * @param string $content Content.
	 */
	private function create_part( $slug, $content ) {
		$part = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => $slug,
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		wp_set_object_terms( $part, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( $part, 'uncategorized', 'wp_template_part_area' );
	}

	/**
	 * Related items are shown in saved or another order, and nothing is rendered
	 * without any.
	 */
	public function test_related_items() {
		$fields  = galerio_fields();
		$make    = function ( $type, $title ) {
			return self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_title'  => $title,
					'post_status' => 'publish',
				)
			);
		};
		$profile = $make( 'galerio_profile', 'Ana Morgan' );
		$loner   = $make( 'galerio_profile', 'Tomos Price' );
		$tide    = $make( 'galerio_work', 'Tide' );
		$bay     = $make( 'galerio_work', 'Bay' );
		$fields->save( $fields->get( 'profile.works' ), $profile, array( $tide, $bay ) );

		$this->go_to( get_permalink( $profile ) );
		the_post();

		$args = Carousel_Block::query_args(
			array(
				'related' => 'profile.works',
				'orderBy' => 'post__in',
				'order'   => 'asc',
				'postIds' => array( $bay ),
			)
		);
		$this->assertSame( 'galerio_work', $args['post_type'] );
		$this->assertSame( array( $tide, $bay ), $args['post__in'] );
		$this->assertSame( 'post__in', $args['orderby'] );

		$html = $this->render(
			array(
				'related' => 'profile.works',
				'orderBy' => 'title',
				'order'   => 'asc',
			)
		);
		$this->assertLessThan( strpos( $html, 'Tide' ), strpos( $html, 'Bay' ) );

		$this->go_to( get_permalink( $loner ) );
		the_post();
		$this->assertSame( '', trim( $this->render( array( 'related' => 'profile.works' ) ) ) );
	}

	/**
	 * The latest items of the type follow the related ones, up to the number of
	 * items, without the current one or repeats.
	 */
	public function test_related_items_filled_up() {
		list( $shore, $harbour, $lighthouse ) = $this->collections;

		$fields = galerio_fields();
		$fields->save( $fields->get( 'collection.related_collections' ), $lighthouse, array( $shore ) );
		self::factory()->post->create(
			array(
				'post_type'   => 'galerio_collection',
				'post_status' => 'draft',
			)
		);

		$ids = function ( $page, $attributes = array() ) {
			$this->go_to( get_permalink( $page ) );
			the_post();

			$args = Carousel_Block::query_args(
				$attributes + array(
					'related' => 'collection.related_collections',
					'fillUp'  => true,
					'orderBy' => 'post__in',
				)
			);

			return wp_list_pluck( get_posts( $args ), 'ID' );
		};

		$this->assertSame( array( $shore, $harbour ), $ids( $lighthouse ) );
		$this->assertSame( array( $shore ), $ids( $lighthouse, array( 'perPage' => 1 ) ) );
		$this->assertSame( array( $shore ), $ids( $lighthouse, array( 'fillUp' => false ) ) );

		// Nothing related.
		$this->assertSame( array( $lighthouse, $shore ), $ids( $harbour ) );

		// Nothing else at all.
		wp_delete_post( $shore, true );
		wp_delete_post( $harbour, true );
		$this->assertSame( array(), $ids( $lighthouse ) );
	}

	/**
	 * A group of headings and carousels is hidden when its carousels are empty.
	 */
	public function test_group_hidden_with_its_carousels() {
		$group = function ( $type, $more = '' ) {
			return trim(
				do_blocks(
					'<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">More</h2><!-- /wp:heading -->' . $more
					. '<!-- wp:galerio/carousel ' . wp_json_encode( array( 'postTypes' => array( $type ) ) ) . ' /--></div><!-- /wp:group -->'
				)
			);
		};

		$this->assertStringContainsString( 'More</h2>', $group( 'galerio_collection' ) );
		$this->assertSame( '', $group( 'galerio_article' ) );
		$this->assertStringContainsString( 'More</h2>', $group( 'galerio_article', '<!-- wp:paragraph --><p>Words</p><!-- /wp:paragraph -->' ) );
	}

	/**
	 * Block spacing is the space between slides.
	 */
	public function test_gap() {
		$gap = function ( $value ) {
			$html = $this->render( array( 'style' => array( 'spacing' => array( 'blockGap' => $value ) ) ) );
			return preg_match( '/--galerio-carousel-gap:([^;"]*)/', $html, $match ) ? $match[1] : null;
		};

		$this->assertNull( $gap( null ) );
		$this->assertSame( '2rem', $gap( '2rem' ) );
		$this->assertSame( '0px', $gap( '0' ) );
		$this->assertSame( 'var(--wp--preset--spacing--50)', $gap( 'var:preset|spacing|50' ) );
		$this->assertSame( '2.5cqi', $gap( '2.5%' ) );
		$this->assertNull( $gap( '1px;color:red' ) );
	}

	/**
	 * Saved order is ignored without a relationship.
	 */
	public function test_saved_order_needs_a_relationship() {
		$args = Carousel_Block::query_args( array( 'orderBy' => 'post__in' ) );

		$this->assertSame( 'date', $args['orderby'] );
	}
}
