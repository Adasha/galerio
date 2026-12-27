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
			array( 'core/query', 'core/query/galerio/list', 'core/query/galerio/list-by-date' ),
			$types
		);
		$this->assertStringContainsString( '"slug":"' . $slug . '"', $html );
		$this->assertStringContainsString( '"metadata":{"galerioCards":true}', $html );
	}

	/**
	 * Lists are also offered the content type's own card, through the generic part.
	 */
	public function test_own_card_has_a_list_pattern() {
		$file   = 'patterns/query-card.php';
		$html   = $this->read( $file );
		$header = get_file_data( $this->theme() . '/' . $file, array( 'types' => 'Block Types' ) );

		$this->assertStringContainsString( 'core/query/galerio/list,', $header['types'] );
		$this->assertStringContainsString( '"slug":"card"', $html );
		$this->assertStringContainsString( '"metadata":{"galerioCards":true}', $html );
	}

	/**
	 * Load the theme's functions, which tests don't, and add its filter. Hooks are
	 * reset after each test.
	 */
	private function load_theme_filter() {
		require_once $this->theme() . '/functions.php';
		add_filter( 'wp_theme_json_data_theme', 'galerio_child_theme_lists' );
	}

	/**
	 * A child theme's template parts and custom templates are added to Galerio's,
	 * instead of replacing the first ones.
	 */
	public function test_child_theme_lists_are_added() {
		$this->load_theme_filter();
		$parent = json_decode( $this->read( 'theme.json' ), true );

		switch_theme( 'swansea-art' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$parts = wp_get_theme_data_template_parts();

		$this->assertSame(
			array_merge( array_column( $parent['templateParts'], 'name' ), array( 'card-overlay-right' ) ),
			array_keys( $parts )
		);
		$this->assertSame( 'galerio-card', $parts['card-overlay-right']['area'] );
		$this->assertSame( 'Site header', $parts['site-header']['title'] );

		switch_theme( 'galerio-net' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertSame(
			array_merge( array_column( $parent['customTemplates'], 'name' ), array( 'wp-custom-template-documentation' ) ),
			array_keys( wp_get_theme_data_custom_templates() )
		);

		switch_theme( 'galerio' );
		WP_Theme_JSON_Resolver::clean_cached_data();
	}

	/**
	 * An entry with the name of one of Galerio's takes its place.
	 */
	public function test_child_theme_entry_replaces_its_namesake() {
		$this->load_theme_filter();
		$position = array_search( 'footer', array_column( json_decode( $this->read( 'theme.json' ), true )['templateParts'], 'name' ), true );

		switch_theme( 'swansea-art' );
		$data = galerio_child_theme_lists(
			new WP_Theme_JSON_Data(
				array(
					'version'       => 3,
					'templateParts' => array(
						array(
							'name'  => 'footer',
							'title' => 'Our footer',
							'area'  => 'footer',
						),
					),
				),
				'theme'
			)
		)->get_data();
		switch_theme( 'galerio' );

		$this->assertSame( array( $position ), array_keys( $data['templateParts'] ) );
	}

	/**
	 * The swansea.art card works for every type, and its list keeps a Query Loop's
	 * settings.
	 */
	public function test_swansea_art_card() {
		$dir  = '../swansea-art/';
		$card = $this->read( $dir . 'patterns/card-overlay-right.php' );
		$list = $this->read( $dir . 'patterns/query-overlay-right.php' );

		$this->assertStringContainsString( '"slug":"swansea-art/card-overlay-right"', $this->read( $dir . 'parts/card-overlay-right.html' ) );
		$this->assertStringContainsString( "Slug: swansea-art/card-overlay-right\n", $card );
		$this->assertSame( 1, substr_count( $card, '"slug":"card-details"' ) );
		$this->assertStringContainsString( 'galerio-card-caption', $card );
		$this->assertStringContainsString( '"metadata":{"galerioCards":true}', $list );
		$this->assertStringContainsString( '"slug":"card-overlay-right"', $list );
	}
}
