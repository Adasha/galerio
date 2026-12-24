<?php
/**
 * Base test case.
 *
 * @package Galerio\Tests
 */

/**
 * Base for tests that use Galerio's content types.
 */
abstract class Galerio_TestCase extends WP_UnitTestCase {

	/**
	 * Drop the REST server a previous class may have set up, so results don't
	 * depend on which classes ran before.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebuilt on first use.
	}
}
