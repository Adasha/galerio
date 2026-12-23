<?php
/**
 * Title tests.
 *
 * @package Galerio\Tests
 */

/**
 * When a work's title and its definitive title are used.
 *
 * @covers \Galerio\Core\Fields\Title
 */
class Test_Title extends Galerio_TestCase {

	/**
	 * Create a work.
	 *
	 * @param string $title      Title.
	 * @param string $definitive Definitive title.
	 * @return int
	 */
	private function work( $title, $definitive ) {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'galerio_work',
				'post_title'   => $title,
				'post_content' => 'Text.',
			)
		);
		galerio_fields()->save( galerio_fields()->get( 'work.definitive_title' ), $id, $definitive );

		return $id;
	}

	/**
	 * The full title is for where it matters; the title is for passing mentions.
	 */
	public function test_both_titles() {
		$id = $this->work( 'Study', 'Study for “Salt & Tide”, No. 2' );

		$this->assertSame( 'Study', get_the_title( $id ) );
		$this->assertSame( 'Study for “Salt &amp; Tide”, No. 2', galerio_get_full_title( $id ) );
	}

	/**
	 * With only one of them, that one is used everywhere.
	 */
	public function test_only_one_title() {
		$titled = $this->work( 'Study', '' );
		$this->assertSame( 'Study', galerio_get_full_title( $titled ) );

		$definitive = $this->work( '', 'Study for “Salt”' );
		$this->assertSame( 'Study for “Salt”', get_the_title( $definitive ) );
		$this->assertSame( 'Study for “Salt”', galerio_get_full_title( $definitive ) );

		$this->go_to( get_permalink( $definitive ) );
		$this->assertStringStartsWith( 'Study for “Salt”', wp_get_document_title() );
	}

	/**
	 * Other types have one title.
	 */
	public function test_other_types() {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'galerio_collection',
				'post_title' => 'Low Water',
			)
		);

		$this->assertSame( 'Low Water', galerio_get_full_title( $id ) );
	}
}
