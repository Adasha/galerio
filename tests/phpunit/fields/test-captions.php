<?php
/**
 * Captioned images in formatted text fields.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Display;
use Galerio\Core\Fields\Field;

/**
 * Tests the shortcodes processed in formatted text.
 *
 * @covers \Galerio\Core\Fields\Display
 */
class Test_Captions extends Galerio_TestCase {

	/**
	 * Render a formatted text value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function render( $value ) {
		return Display::render( new Field( 'collection.test', array( 'type' => 'html' ) ), $value, 0 );
	}

	/**
	 * A caption is rendered outside any paragraph: as a figure in block themes,
	 * and a div in themes without HTML5 captions.
	 */
	public function test_caption() {
		$html = $this->render( "Before\n\n[caption id=\"attachment_5\" align=\"aligncenter\" width=\"930\"]<a href=\"/group/\"><img class=\"wp-image-5\" src=\"/group.jpg\" alt=\"Group\" width=\"930\" height=\"620\" /></a> The <em>whole</em> group[/caption]\n\nAfter" );

		$this->assertStringNotContainsString( '[', $html );
		$this->assertStringContainsString( '<p>Before</p>', $html );
		$this->assertStringContainsString( '<p>After</p>', $html );
		$this->assertDoesNotMatchRegularExpression( '#<p>\s*<(?:div|figure)#', $html );
		$this->assertMatchesRegularExpression( '#<(div|figure)[^>]* class="wp-caption aligncenter"[^>]*><a href="/group/"><img[^>]+></a><(p|figcaption)[^>]*>The <em>whole</em> group</\2></\1>#', $html );
	}

	/**
	 * Several captions are each processed, and scripts are removed.
	 */
	public function test_several_captions() {
		$html = $this->render( '[caption width="10"]<img src="/a.jpg" onerror="x()" /> A[/caption] [caption width="10"]<img src="/b.jpg" /> B<script>x()</script>[/caption]' );

		$this->assertSame( 2, substr_count( $html, 'class="wp-caption ' ) );
		$this->assertStringNotContainsString( 'onerror', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	/**
	 * Other shortcodes and brackets are text.
	 */
	public function test_other_shortcodes() {
		add_shortcode( 'galerio_test', '__return_empty_string' );
		$html = $this->render( 'Title [sic] [galerio_test] [caption width="10"]<img src="/a.jpg" /> A[/caption]' );
		remove_shortcode( 'galerio_test' );

		$this->assertStringContainsString( 'Title [sic] [galerio_test]', $html );
	}
}
