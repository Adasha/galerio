<?php
/**
 * Starts the plugin.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use Galerio\Core\Fields\Edit_Screen;
use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Types\Content_Types;

defined( 'ABSPATH' ) || exit;

/**
 * Starts Galerio Review once its needs are met: a Galerio Core recent enough,
 * on a site that has moved to native data. Pods copies relationships between
 * items as they're saved, so a held copy isn't safe while it stores them.
 */
final class Plugin {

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
		return class_exists( Content_Types::class ) && method_exists( Edit_Screen::class, 'edited_type' ) && is_callable( array( Meta_Adapter::class, 'rows' ) ) && Content_Types::active();
	}

	/**
	 * Say that changes aren't being held, so no one relies on it.
	 */
	public static function notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_admin_notice(
			esc_html__( 'Galerio Review isn’t holding any changes: it needs the latest Galerio Core, on a site that no longer stores Galerio’s data with Pods.', 'galerio-review' ),
			array( 'type' => 'warning' )
		);
	}
}
