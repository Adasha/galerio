<?php
/**
 * Starts the plugin.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

defined( 'ABSPATH' ) || exit;

/**
 * Starts Galerio Review if Galerio Core is recent enough. Before 0.29.0 it could
 * keep its data in Pods, which copies relationships between items as they're
 * saved, so a held copy wasn't safe.
 */
final class Plugin {

	/**
	 * Oldest Galerio Core it works with.
	 */
	const CORE = '0.29.0-alpha.1';

	/**
	 * Start, or explain why not.
	 */
	public static function boot() {
		if ( self::ready() ) {
			self::init();
		} else {
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/**
	 * Hook every part into WordPress.
	 */
	public static function init() {
		Access::init();
		Changes::init();
		Rest::init();
		Editor::init();
		Lists::init();
		Submissions::init();
		Screen::init();
		Auto_Flag::init();
		Preview::init();
		Emails::init();
	}

	/**
	 * Whether the site has what the plugin needs.
	 *
	 * @return bool
	 */
	private static function ready() {
		return defined( 'GALERIO_CORE_VERSION' ) && version_compare( GALERIO_CORE_VERSION, self::CORE, '>=' );
	}

	/**
	 * Say that changes aren't being held, so no one relies on it.
	 */
	public static function notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_admin_notice(
			esc_html__( 'Galerio Review isn’t holding changes. It needs the latest Galerio Core.', 'galerio-review' ),
			array( 'type' => 'warning' )
		);
	}
}
