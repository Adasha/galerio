<?php
/**
 * Image credit tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Settings\Features;

/**
 * Visitors see who made an image and who holds its copyright.
 *
 * @covers \Galerio\Core\Media\Image_Credit
 */
class Test_Image_Credit extends Galerio_TestCase {

	/**
	 * An image with a credit and copyright.
	 *
	 * @param string $credit    Credit.
	 * @param string $copyright Copyright.
	 * @return int
	 */
	private function image( $credit = '', $copyright = '' ) {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		galerio_fields()->save( galerio_fields()->get( 'attachment.credit' ), $id, $credit );
		galerio_fields()->save( galerio_fields()->get( 'attachment.copyright' ), $id, $copyright );

		return $id;
	}

	/**
	 * A field block in a post's page.
	 *
	 * @param string $key  Field.
	 * @param int    $post Post.
	 * @return string
	 */
	private function block( $key, $post ) {
		$this->go_to( get_permalink( $post ) );
		the_post();

		return do_blocks( '<!-- wp:galerio/field-display {"key":"' . $key . '"} /-->' );
	}

	/**
	 * Credits, copyrights, captions and the lines they make.
	 *
	 * @return array[]
	 */
	public function lines() {
		return array(
			'neither'                    => array( '', '', '', '' ),
			'credit'                     => array( 'Rhys Parry', '', '', 'Image: Rhys Parry' ),
			'copyright'                  => array( '', 'Nia Morgan', '', '© Nia Morgan' ),
			'both'                       => array( 'Rhys Parry', 'Nia Morgan', '', 'Image: Rhys Parry. © Nia Morgan' ),
			'same name in both'          => array( 'Nia Morgan', 'Nia Morgan', '', '© Nia Morgan' ),
			'same name with a year'      => array( 'Nia Morgan', '© 2021 Nia Morgan', '', '© 2021 Nia Morgan' ),
			'own label'                  => array( 'Photo: Rhys Parry', '', '', 'Photo: Rhys Parry' ),
			'own sign'                   => array( '', '(c) Nia Morgan', '', '(c) Nia Morgan' ),
			'a notice, not a holder'     => array( '', 'Public domain', '', 'Public domain' ),
			'a licence'                  => array( 'Rhys Parry', 'CC BY 4.0', '', 'Image: Rhys Parry. CC BY 4.0' ),
			'markup'                     => array( 'Rhys <em>Parry</em>', '', '', 'Image: Rhys Parry' ),
			'initials'                   => array( 'Parry, R.', 'Nia Morgan', '', 'Image: Parry, R. © Nia Morgan' ),
			'credit in the caption'      => array( 'Rhys Parry', 'Nia Morgan', 'Shore. Photo: Rhys Parry', '© Nia Morgan' ),
			'both in the caption'        => array( 'Rhys Parry', 'Nia Morgan', 'Photo: Rhys Parry, © Nia Morgan', '' ),
			'only a name in the caption' => array( '', 'Nia Morgan', 'Nia Morgan, Shore, 2021', '© Nia Morgan' ),
			'entities in the caption'    => array( 'Parry & Price', '', 'Photo: Parry &amp; Price', '' ),
		);
	}

	/**
	 * The line says each thing once, in words that suit what was entered.
	 *
	 * @dataProvider lines
	 *
	 * @param string $credit    Credit.
	 * @param string $copyright Copyright.
	 * @param string $caption   Caption.
	 * @param string $expected  Line.
	 */
	public function test_line( $credit, $copyright, $caption, $expected ) {
		$this->assertSame( $expected, galerio_image_credit( $this->image( $credit, $copyright ), $caption ) );
	}

	/**
	 * The site-wide switch hides it, and anything but a file has none.
	 */
	public function test_switch_and_missing_image() {
		$image = $this->image( 'Rhys Parry' );
		$this->assertSame( '', galerio_image_credit( 0 ) );
		$this->assertSame( '', galerio_image_credit( self::factory()->post->create() ) );

		update_option( Features::PREFIX . 'show_image_credits', '0' );
		$this->assertSame( '', galerio_image_credit( $image ) );
		$this->assertSame( 'Rhys Parry', galerio_get_field( 'attachment.credit', $image ) );
	}

	/**
	 * A work's line follows its main image: the definitive one, or else the featured one.
	 */
	public function test_work() {
		$work = self::factory()->post->create( array( 'post_type' => 'galerio_work' ) );
		$this->assertSame( '', $this->block( 'work.image_credit', $work ) );

		set_post_thumbnail( $work, $this->image( 'Rhys <b>& Co' ) );
		$this->assertStringContainsString( 'Image: Rhys &amp; Co<', $this->block( 'work.image_credit', $work ) );

		// A definitive image without a credit doesn't borrow the featured image's.
		galerio_fields()->save( galerio_fields()->get( 'work.definitive_image' ), $work, $this->image() );
		$this->assertSame( '', $this->block( 'work.image_credit', $work ) );

		galerio_fields()->save( galerio_fields()->get( 'work.definitive_image' ), $work, $this->image( '', 'Nia Morgan' ) );
		$this->assertStringContainsString( '© Nia Morgan', $this->block( 'work.image_credit', $work ) );
	}

	/**
	 * Field blocks show the credits of their images below them, each once.
	 */
	public function test_field_block() {
		$profile = self::factory()->post->create( array( 'post_type' => 'galerio_profile' ) );
		galerio_fields()->save( galerio_fields()->get( 'profile.portrait' ), $profile, $this->image( 'Rhys Parry' ) );
		$this->assertMatchesRegularExpression( '#<img [^>]+><p class="galerio-image-credit[^"]*">Image: Rhys Parry</p>#', $this->block( 'profile.portrait', $profile ) );

		$work = self::factory()->post->create( array( 'post_type' => 'galerio_work' ) );
		galerio_fields()->save( galerio_fields()->get( 'work.images' ), $work, array( $this->image( 'Rhys Parry' ), $this->image( 'Rhys Parry' ), $this->image() ) );
		$html = $this->block( 'work.images', $work );
		$this->assertSame( 3, substr_count( $html, '<img ' ) );
		$this->assertSame( 1, substr_count( $html, 'galerio-image-credit' ) );
	}
}
