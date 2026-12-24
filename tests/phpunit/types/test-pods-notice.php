<?php
/**
 * Pods notice tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Types\Pods_Notice;

/**
 * Tests the warning about Pods definitions of Galerio's types.
 *
 * @covers \Galerio\Core\Types\Pods_Notice
 */
class Test_Pods_Notice extends Galerio_TestCase {

	/**
	 * Existing pods.
	 *
	 * @var string[]
	 */
	public static $pods = array();

	/**
	 * Load the Pods stub.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once dirname( __DIR__ ) . '/includes/pods-api.php';
	}

	/**
	 * Render the notice for a role.
	 *
	 * @param string $role Role.
	 * @return string
	 */
	private function notice( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		return get_echo( array( Pods_Notice::class, 'show' ) );
	}

	/**
	 * Users who can deactivate plugins see the notice.
	 */
	public function test_warns_administrators() {
		self::$pods = array( 'galerio_work' );

		$this->assertStringContainsString( 'Deactivate Pods', $this->notice( 'administrator' ) );
		$this->assertSame( '', $this->notice( 'editor' ) );
	}

	/**
	 * No notice is shown when Pods defines none of Galerio's types.
	 */
	public function test_quiet_when_pods_is_for_something_else() {
		self::$pods = array( 'recipe' );

		$this->assertSame( '', $this->notice( 'administrator' ) );
	}
}
