<?php
/**
 * Admin notice about conflicting Pods definitions.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Sites created before Galerio Core 0.14.0 defined the content types in Pods and
 * still have those definitions in the database. While Pods is active, it handles
 * linked items from its outdated copies, so relationships may display and save
 * incorrectly.
 */
final class Pods_Notice {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'show' ) );
	}

	/**
	 * Whether Pods is active and defines any of Galerio's types.
	 *
	 * @return bool
	 */
	public static function needed() {
		return function_exists( 'pods_api' ) && pods_api()->pod_exists( array( 'name' => 'galerio_work' ) );
	}

	/**
	 * Show the notice to users who can manage plugins.
	 */
	public static function show() {
		if ( ! current_user_can( 'activate_plugins' ) || ! self::needed() ) {
			return;
		}

		wp_admin_notice(
			sprintf(
				/* translators: %s: link to the Plugins screen. */
				__( 'Galerio no longer uses Pods, but Pods is active, so linked items may save wrongly. Deactivate Pods on the %s screen.', 'galerio-core' ),
				sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugins.php' ) ), esc_html__( 'Plugins', 'galerio-core' ) )
			),
			array( 'type' => 'warning' )
		);
	}
}
