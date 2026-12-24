<?php
/**
 * Admin notice while Pods also handles Galerio's content.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Sites set up before Galerio Core 0.14.0 defined Galerio's content types in
 * the Pods plugin, and still have those definitions in their database. With
 * Pods active they apply again: it answers for linked items from its own older
 * copies, so they may show and save wrongly.
 */
final class Pods_Notice {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'show' ) );
	}

	/**
	 * Whether Pods is active and defines Galerio's types. It may be there for
	 * something else, with none of them.
	 *
	 * @return bool
	 */
	public static function needed() {
		return function_exists( 'pods_api' ) && pods_api()->pod_exists( array( 'name' => 'galerio_work' ) );
	}

	/**
	 * Show the notice to people who can fix it.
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
