<?php
/**
 * Settings page tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Settings\Features;
use Galerio\Core\Settings\Settings_Page;

/**
 * The page stores what Features reads.
 *
 * @covers \Galerio\Core\Settings\Settings_Page
 */
class Test_Settings_Page extends Galerio_TestCase {

	/**
	 * A switch left unticked is saved as off, not as missing, which would read as on.
	 */
	public function test_switch_off_stays_off() {
		update_option( Features::PREFIX . 'show_portraits', Settings_Page::sanitize( null, 'switch' ) );
		$this->assertFalse( Features::enabled( 'show_portraits' ) );

		update_option( Features::PREFIX . 'show_portraits', Settings_Page::sanitize( '1', 'switch' ) );
		$this->assertTrue( Features::enabled( 'show_portraits' ) );

		delete_option( Features::PREFIX . 'show_portraits' );
	}

	/**
	 * Other values are cleaned.
	 */
	public function test_sanitize() {
		$this->assertSame( 'EUR', Settings_Page::sanitize( 'EUR', 'currency' ) );
		$this->assertSame( 'GBP', Settings_Page::sanitize( 'nonsense', 'currency' ) );
		$this->assertSame( 'a@example.org', Settings_Page::sanitize( 'a@example.org', 'email' ) );
		$this->assertSame( '', Settings_Page::sanitize( 'not an email', 'email' ) );
	}
}
