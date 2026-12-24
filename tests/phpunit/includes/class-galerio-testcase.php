<?php
/**
 * Base test case.
 *
 * @package Galerio\Tests
 */

/**
 * Base class for tests of Galerio's content types.
 */
abstract class Galerio_TestCase extends WP_UnitTestCase {

	/**
	 * Reset the REST server, so that results do not depend on test order.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebuilt on first use.
	}
}
