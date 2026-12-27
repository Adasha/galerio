<?php
/**
 * Template file tests.
 *
 * @package Galerio\Tests
 */

/**
 * Tests that templates, Further reading parts and patterns match each other.
 *
 * @coversNothing
 */
class Test_Templates extends Galerio_TestCase {

	/**
	 * Read a file from the themes folder.
	 *
	 * @param string $path Path relative to themes/.
	 * @return string
	 */
	private function read( $path ) {
		return file_get_contents( dirname( __DIR__, 3 ) . '/themes/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * Names of a theme's template files.
	 *
	 * @param string $theme Theme folder.
	 * @return string[]
	 */
	private function files( $theme ) {
		return array_map( 'basename', glob( dirname( __DIR__, 3 ) . "/themes/$theme/templates/*.html" ) );
	}

	/**
	 * Custom templates in a theme's theme.json.
	 *
	 * @param string $theme Theme folder.
	 * @return array<string, string[]> Post types by template.
	 */
	private function custom( $theme ) {
		return wp_list_pluck( json_decode( $this->read( "$theme/theme.json" ), true )['customTemplates'], 'postTypes', 'name' );
	}

	/**
	 * Every content type has a Blank template and one other layout.
	 */
	public function test_choice_for_each_type() {
		$templates = $this->custom( 'galerio' );

		foreach ( array( 'work', 'profile', 'collection', 'article' ) as $type ) {
			$offered = array_keys(
				array_filter(
					$templates,
					function ( $post_types ) use ( $type ) {
						return in_array( "galerio_$type", $post_types, true );
					}
				)
			);

			$this->assertCount( 2, $offered, $type );
			$this->assertContains( 'wp-custom-template-blank', $offered, $type );
		}
	}

	/**
	 * Every custom template has a file, whose pattern exists.
	 */
	public function test_custom_templates_have_files() {
		foreach ( array( 'galerio', 'swansea-art' ) as $theme ) {
			foreach ( array_keys( $this->custom( $theme ) ) as $name ) {
				$this->assertContains( "$name.html", $this->files( $theme ) );

				if ( preg_match( "~\"slug\":\"$theme/([a-z-]+)\"~", $this->read( "$theme/templates/$name.html" ), $pattern ) ) {
					$this->assertStringContainsString( "Slug: $theme/{$pattern[1]}\n", $this->read( "$theme/patterns/{$pattern[1]}.php" ) );
				}
			}
		}
	}

	/**
	 * The starter has its own layout, so it needs a copy of every template.
	 */
	public function test_starter_has_every_template() {
		$this->assertSame( $this->files( 'galerio' ), $this->files( 'galerio-child-starter' ) );
	}

	/**
	 * Item templates end with Further reading for their type. Blank uses the
	 * generic part, which becomes the item's own type's.
	 */
	public function test_templates_end_with_further_reading() {
		$patterns = array(
			'template-blank'                 => 'further-reading',
			'template-single-work'           => 'further-reading-work',
			'template-single-profile'        => 'further-reading-profile',
			'template-single-collection'     => 'further-reading-collection',
			'template-single-article'        => 'further-reading-article',
			'template-work-wall-label'       => 'further-reading-work',
			'template-profile-portfolio'     => 'further-reading-profile',
			'template-collection-works-list' => 'further-reading-collection',
			'template-article-feature'       => 'further-reading-article',
		);
		$parts    = wp_list_pluck( json_decode( $this->read( 'galerio/theme.json' ), true )['templateParts'], 'title', 'name' );

		foreach ( $patterns as $pattern => $part ) {
			$this->assertStringContainsString( '<!-- wp:template-part {"slug":"' . $part . '","tagName":"div"} /--></main>', $this->read( "galerio/patterns/$pattern.php" ), $pattern );
			$this->assertArrayHasKey( $part, $parts );
			$this->assertStringContainsString( '"slug":"galerio/' . $part . '"', $this->read( "galerio/parts/$part.html" ) );
			$this->assertStringContainsString( "Slug: galerio/$part\n", $this->read( "galerio/patterns/$part.php" ) );
		}
	}

	/**
	 * The project template belongs to swansea.art, whose collections use it by
	 * this name.
	 */
	public function test_project_template_is_swansea_arts() {
		$name = 'wp-custom-template-single-item-collection-project';

		$this->assertArrayHasKey( $name, $this->custom( 'swansea-art' ) );
		$this->assertArrayNotHasKey( $name, $this->custom( 'galerio' ) );
		$this->assertStringContainsString( '"slug":"further-reading-collection"', $this->read( 'swansea-art/patterns/template-project.php' ) );
	}
}
