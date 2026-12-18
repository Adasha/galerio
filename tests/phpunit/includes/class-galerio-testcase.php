<?php
/**
 * Base test case.
 *
 * @package Galerio\Tests
 */

/**
 * Makes sure the Galerio content model exists before each test class runs.
 */
abstract class Galerio_TestCase extends WP_UnitTestCase {

	/**
	 * Install the Pods package, and drop the REST server a previous class may
	 * have set up, so results don't depend on which classes ran before.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebuilt on first use.
		galerio_tests_install_pods_package( dirname( __DIR__, 3 ) . '/data/pods/galerio.json' );
	}
}
