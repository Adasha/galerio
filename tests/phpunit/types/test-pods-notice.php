<?php
/**
 * Pods notice tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Types\Pods_Notice;

/**
 * Administrators are warned while Pods defines Galerio's types too.
 *
 * @covers \Galerio\Core\Types\Pods_Notice
 */
class Test_Pods_Notice extends Galerio_TestCase {

	/**
	 * Pods that exist.
	 *
	 * @var string[]
	 */
	public static $pods = array();

	/**
	 * Load the stand-in for Pods.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once dirname( __DIR__ ) . '/includes/pods-api.php';
	}

	/**
	 * The notice as someone sees it.
	 *
	 * @param string $role Their role.
	 * @return string
	 */
	private function notice( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		return get_echo( array( Pods_Notice::class, 'show' ) );
	}

	/**
	 * It shows to people who can switch plugins off.
	 */
	public function test_warns_administrators() {
		self::$pods = array( 'galerio_work' );

		$this->assertStringContainsString( 'Deactivate Pods', $this->notice( 'administrator' ) );
		$this->assertSame( '', $this->notice( 'editor' ) );
	}

	/**
	 * Pods may be there for other things, without any of Galerio's types.
	 */
	public function test_quiet_when_pods_is_for_something_else() {
		self::$pods = array( 'recipe' );

		$this->assertSame( '', $this->notice( 'administrator' ) );
	}
}
