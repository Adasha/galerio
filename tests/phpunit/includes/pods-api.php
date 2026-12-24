<?php
/**
 * Stub of the Pods API, for Test_Pods_Notice.
 *
 * @package Galerio\Tests
 */

/**
 * Stub API object, using the pods defined by the test.
 *
 * @return object
 */
function pods_api() {
	return new class() {
		/**
		 * Whether a pod exists.
		 *
		 * @param array $params Parameters, including the name.
		 * @return bool
		 */
		public function pod_exists( $params ) {
			return in_array( $params['name'], Test_Pods_Notice::$pods, true );
		}
	};
}
