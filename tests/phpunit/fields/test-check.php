<?php
/**
 * Stored field check tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Check;

/**
 * The check finds two-way relationships whose sides disagree.
 *
 * @covers \Galerio\Core\Fields\Check
 */
class Test_Check extends Galerio_TestCase {

	/**
	 * Make an item.
	 *
	 * @param string $object_name Object name.
	 * @return int
	 */
	private function item( $object_name ) {
		return self::factory()->post->create(
			array(
				'post_type'   => 'galerio_' . $object_name,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Links saved through the field API agree on both sides.
	 */
	public function test_saved_values_pass() {
		galerio_fields()->save( galerio_fields()->get( 'work.creator' ), $this->item( 'work' ), $this->item( 'profile' ) );
		galerio_fields()->save( galerio_fields()->get( 'collection.profiles' ), $this->item( 'collection' ), array( $this->item( 'profile' ), $this->item( 'profile' ) ) );

		$this->assertSame( array(), Check::run() );
	}

	/**
	 * A list the other side doesn't return is a problem.
	 */
	public function test_one_way_link() {
		$work = $this->item( 'work' );
		add_post_meta( $work, 'creator', $this->item( 'profile' ) );

		$results = Check::run();

		$this->assertCount( 1, $results );
		$this->assertSame( Check::PROBLEM, $results[0]['level'] );
		$this->assertSame( "work.creator #$work", $results[0]['item'] );
	}

	/**
	 * Links to items that no longer exist are counted, as a note.
	 */
	public function test_missing_links_are_a_note() {
		$profile = $this->item( 'profile' );
		add_post_meta( $profile, 'collections', 999998 );
		add_post_meta( $profile, 'collections', 999999 );

		$results = Check::run();

		$this->assertCount( 1, $results );
		$this->assertSame( Check::NOTE, $results[0]['level'] );
		$this->assertSame( 'profile.collections', $results[0]['item'] );
		$this->assertStringStartsWith( '2 link(s)', $results[0]['detail'] );
	}
}
