<?php
/**
 * Block stylesheet version tests.
 *
 * @package Galerio\Tests
 */

/**
 * Tests that block stylesheets are addressed by the plugin's version.
 */
class Test_Style_Version extends Galerio_TestCase {

	/**
	 * Each block of the plugin takes the plugin's version.
	 *
	 * @dataProvider blocks
	 *
	 * @param string $block Folder of the block.
	 */
	public function test_blocks_take_the_plugin_version( $block ) {
		$metadata = apply_filters(
			'block_type_metadata',
			array(
				'name' => 'galerio/' . $block,
				'file' => wp_normalize_path( realpath( GALERIO_BLOCKS_DIR . 'build/' . $block . '/block.json' ) ),
			)
		);

		$this->assertSame( GALERIO_BLOCKS_VERSION, $metadata['version'] );

		// With SCRIPT_DEBUG on, WordPress uses the time of the file instead.
		if ( ! SCRIPT_DEBUG ) {
			$this->assertSame( GALERIO_BLOCKS_VERSION, wp_styles()->registered[ 'galerio-' . $block . '-style' ]->ver );
		}
	}

	/**
	 * Blocks with a stylesheet.
	 *
	 * @return array[]
	 */
	public function blocks() {
		return array(
			'carousel'         => array( 'carousel' ),
			'gallery'          => array( 'gallery' ),
			'exhibition dates' => array( 'exhibition-dates' ),
		);
	}

	/**
	 * Blocks of other plugins keep their own version.
	 */
	public function test_other_blocks_keep_their_version() {
		$metadata = array(
			'name'    => 'other/block',
			'version' => '2.0.0',
			'file'    => '/var/www/html/wp-content/plugins/other/block.json',
		);

		$this->assertSame( $metadata, apply_filters( 'block_type_metadata', $metadata ) );
	}
}
