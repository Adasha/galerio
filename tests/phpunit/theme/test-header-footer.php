<?php
/**
 * Header and footer tests.
 *
 * @package Galerio\Tests
 */

/**
 * The header shows the site's logo, and the home page has a footer.
 *
 * @coversNothing
 */
class Test_Header_Footer extends Galerio_TestCase {

	/**
	 * A theme file's content.
	 *
	 * @param string $path Path in themes/.
	 * @return string
	 */
	private function theme_file( $path ) {
		return file_get_contents( dirname( __DIR__, 3 ) . '/themes/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * Galerio's header parts.
	 *
	 * @return array<string, string[]>
	 */
	public function header_parts() {
		return array(
			'side menu'  => array( 'galerio/parts/site-header.html' ),
			'top header' => array( 'galerio/parts/header-bar.html' ),
		);
	}

	/**
	 * A logo chosen under Identity shows, linked to the home page. Without one
	 * the header has no trace of it.
	 *
	 * @dataProvider header_parts
	 *
	 * @param string $part Header part.
	 */
	public function test_header_shows_the_logo( $part ) {
		$part = $this->theme_file( $part );

		$this->assertStringNotContainsString( 'site-logo', do_blocks( $part ) );

		$logo = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_option( 'site_logo', $logo );
		$html = do_blocks( $part );

		$this->assertStringContainsString( 'wp-block-site-logo', $html );
		$this->assertStringContainsString( 'width="120"', $html );
		$this->assertStringContainsString( 'wp-block-site-title', $html );
	}

	/**
	 * The home page's template has the footer, as the other pages do.
	 *
	 * @testWith ["galerio"]
	 *           ["galerio-child-starter"]
	 *
	 * @param string $theme Theme folder.
	 */
	public function test_home_page_has_the_footer( $theme ) {
		$this->assertStringContainsString(
			'<!-- wp:template-part {"slug":"footer"} /-->',
			$this->theme_file( "$theme/templates/front-page.html" )
		);
	}
}
