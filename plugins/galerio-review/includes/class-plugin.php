<?php
/**
 * Starts the plugin.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

defined( 'ABSPATH' ) || exit;

/**
 * Starts Galerio Review if the Galerio Core version is supported. Versions
 * before 0.29.0 could store data in Pods, which syncs relationships on save and
 * is incompatible with held copies.
 */
final class Plugin {

	/**
	 * Minimum Galerio Core version.
	 */
	const CORE = '0.29.0-alpha.1';

	/**
	 * Initialise the plugin, or show a notice if requirements are not met.
	 */
	public static function boot() {
		if ( self::ready() ) {
			self::init();
		} else {
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/**
	 * Initialise all components.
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
	 * Whether the requirements are met.
	 *
	 * @return bool
	 */
	private static function ready() {
		return defined( 'GALERIO_CORE_VERSION' ) && version_compare( GALERIO_CORE_VERSION, self::CORE, '>=' );
	}

	/**
	 * Warn that changes are not being held.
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
