<?php
/**
 * Stand-in for the Pods plugin's API, for Test_Pods_Notice.
 *
 * @package Galerio\Tests
 */

/**
 * Pods' API, which knows the pods the test lists.
 *
 * @return object
 */
function pods_api() {
	return new class() {
		/**
		 * Whether a pod exists.
		 *
		 * @param array $params Its name.
		 * @return bool
		 */
		public function pod_exists( $params ) {
			return in_array( $params['name'], Test_Pods_Notice::$pods, true );
		}
	};
}
