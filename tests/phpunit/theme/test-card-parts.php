<?php
/**
 * Card template part tests.
 *
 * @package Galerio\Tests
 */

/**
 * Tests that every card design and set of card details is a registered part.
 *
 * @coversNothing
 */
class Test_Card_Parts extends Galerio_TestCase {

	/**
	 * Path of the theme.
	 *
	 * @return string
	 */
	private function theme() {
		return dirname( __DIR__, 3 ) . '/themes/galerio';
	}

	/**
	 * Read a theme file.
	 *
	 * @param string $path Path relative to the theme.
	 * @return string
	 */
	private function read( $path ) {
		return file_get_contents( $this->theme() . '/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * Card designs.
	 *
	 * @return array<string, string[]>
	 */
	public function designs() {
		return array(
			'overlay'       => array( 'card-overlay' ),
			'stacked'       => array( 'card-stacked' ),
			'stacked whole' => array( 'card-stacked-whole' ),
			'side by side'  => array( 'card-side-by-side' ),
		);
	}

	/**
	 * Every card part has a pattern of the same name and an entry in theme.json.
	 */
	public function test_parts_are_registered() {
		$areas = wp_list_pluck( json_decode( $this->read( 'theme.json' ), true )['templateParts'], 'area', 'name' );
		$files = glob( $this->theme() . '/parts/card*.html' );

		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$slug = basename( $file, '.html' );
			$area = 0 === strpos( $slug, 'card-details' ) ? 'galerio-card-details' : 'galerio-card';

			$this->assertArrayHasKey( $slug, $areas );
			$this->assertSame( $area, $areas[ $slug ], $slug );
			$this->assertStringContainsString( '"slug":"galerio/' . $slug . '"', $this->read( "parts/$slug.html" ) );
			$this->assertStringContainsString( "Slug: galerio/$slug\n", $this->read( "patterns/$slug.php" ) );
		}
	}

	/**
	 * Designs take their words from the generic details part, so they work for
	 * every content type.
	 *
	 * @dataProvider designs
	 *
	 * @param string $slug Part slug.
	 */
	public function test_designs_use_the_generic_details( $slug ) {
		$html = $this->read( "patterns/$slug.php" );

		$this->assertSame( 1, substr_count( $html, '"slug":"card-details"' ) );
		$this->assertStringNotContainsString( 'galerio/field', $html );
		$this->assertStringNotContainsString( 'wp:post-terms', $html );
	}

	/**
	 * Each design has a pattern offered to every Galerio list, marked to keep the
	 * list's settings.
	 *
	 * @dataProvider designs
	 *
	 * @param string $slug Part slug.
	 */
	public function test_designs_have_a_list_pattern( $slug ) {
		$file   = 'patterns/' . str_replace( 'card-', 'query-', $slug ) . '.php';
		$html   = $this->read( $file );
		$header = get_file_data( $this->theme() . '/' . $file, array( 'types' => 'Block Types' ) );
		$types  = array_map( 'trim', explode( ',', $header['types'] ) );

		$this->assertSame(
			array( 'core/query', 'core/query/galerio/works', 'core/query/galerio/profiles', 'core/query/galerio/collections', 'core/query/galerio/exhibitions' ),
			$types
		);
		$this->assertStringContainsString( '"slug":"' . $slug . '"', $html );
		$this->assertStringContainsString( '"metadata":{"galerioCards":true}', $html );
	}
}
