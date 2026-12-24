<?php
/**
 * Starter pattern tests.
 *
 * @package Galerio\Tests
 */

/**
 * Tests that no pattern is offered as a starter for all post types.
 *
 * Patterns with the `core/post-content` block type and no post types appear in
 * "Choose a pattern" for every new page and post.
 *
 * @coversNothing
 */
class Test_Starter_Patterns extends Galerio_TestCase {

	/**
	 * Starter patterns are limited to post types.
	 */
	public function test_no_starter_for_everything() {
		$starters = array();
		foreach ( glob( dirname( __DIR__, 3 ) . '/themes/*/patterns/*.php' ) as $file ) {
			$header = get_file_data(
				$file,
				array(
					'blockTypes' => 'Block Types',
					'postTypes'  => 'Post Types',
				)
			);
			if ( false !== strpos( $header['blockTypes'], 'core/post-content' ) && '' === trim( $header['postTypes'] ) ) {
				$starters[] = basename( dirname( $file, 2 ) ) . '/' . basename( $file );
			}
		}

		$this->assertSame( array(), $starters );
	}
}
