<?php
/**
 * WP-CLI commands that move a site between Pods and native data.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\CLI;

use Galerio\Core\Fields\Check;
use Galerio\Core\Fields\Pods_Adapter;
use Galerio\Core\Pods\Link_Store;
use Galerio\Core\Types\Content_Types;
use WP_CLI;
use WP_CLI\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Move this site from Pods to Galerio's native data, or back.
 *
 * Both store the same values in the same place, so no content is converted.
 */
class Native_Command {

	/**
	 * Pods' plugin file.
	 */
	const PODS = 'pods/init.php';

	/**
	 * Show whether this site runs on Pods or on native data.
	 *
	 * ## EXAMPLES
	 *
	 *     wp galerio native status
	 */
	public function status() {
		$pods = self::pods_active();

		WP_CLI::log( 'Site:  ' . home_url() );
		WP_CLI::log( 'Data:  ' . ( Content_Types::active() ? 'native' : 'Pods' ) );
		WP_CLI::log( 'Pods:  ' . ( $pods ? 'active' : ( self::pods_installed() ? 'installed, not active' : 'not installed' ) ) );

		if ( Content_Types::active() && $pods ) {
			WP_CLI::warning( 'Pods is active on a site using native data, so both handle the same content. Deactivate Pods, or go back to it with wp galerio native rollback.' );
		} elseif ( ! Content_Types::active() && ! $pods ) {
			WP_CLI::warning( 'This site needs Pods, which is not active.' );
		}
	}

	/**
	 * Move this site from Pods to native data.
	 *
	 * Runs the same checks as `wp galerio fields check` first, and stops if
	 * they find a problem. Then it turns native data on and deactivates Pods.
	 * Pods' own data stays in the database, so leave Pods installed and don't
	 * reset or uninstall it while you might still want to go back.
	 *
	 * Back up the database first: wp db export
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Run the checks without changing anything.
	 *
	 * [--force]
	 * : Go ahead despite problems, such as one-way links to repair afterwards
	 * with `wp galerio fields repair`.
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp galerio native switch --dry-run
	 *     wp galerio native switch
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function switch( $args, $assoc_args ) {
		$this->refuse_network_pods();

		if ( Content_Types::active() ) {
			WP_CLI::error( 'This site already uses native data.' );
		}

		$adapter = new Pods_Adapter();

		if ( ! self::pods_active() || ! $adapter->is_available() ) {
			WP_CLI::error( 'Pods has to be active, so that what it reads can be compared with what is stored.' );
		}

		WP_CLI::log( sprintf( 'Checking %s...', home_url() ) );

		$results  = ( new Check( galerio_fields(), $adapter ) )->run();
		$problems = count( wp_list_filter( $results, array( 'level' => Check::PROBLEM ) ) );

		if ( $results ) {
			Utils\format_items( 'table', $results, array( 'level', 'check', 'item', 'detail' ) );
		}

		if ( $problems && ! Utils\get_flag_value( $assoc_args, 'force', false ) ) {
			WP_CLI::error( sprintf( '%d problem(s) found, so nothing was changed. Sort them out, or use --force to go ahead anyway.', $problems ) );
		}

		if ( Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			WP_CLI::success( 'Dry run: this site can move to native data. Nothing was changed.' );
			return;
		}

		WP_CLI::confirm( sprintf( 'Move %s to native data and deactivate Pods? Back up the database first.', home_url() ), $assoc_args );

		// On before Pods goes, so the content types are never missing from the site.
		update_option( Content_Types::OPTION, '1' );
		deactivate_plugins( self::PODS );

		if ( self::pods_active() ) {
			update_option( Content_Types::OPTION, '0' );
			WP_CLI::error( 'Pods could not be deactivated, so the site stays on Pods.' );
		}

		self::refresh();

		WP_CLI::success( 'This site now uses native data. Run wp galerio fields check, clear any page cache, and look over the site.' );
		WP_CLI::log( 'To go back: wp galerio native rollback' );
	}

	/**
	 * Move this site from native data back to Pods.
	 *
	 * Changes made on native data are kept. Pods has its own copies of
	 * relationship and image lists, which are brought up to date first.
	 *
	 * Back up the database first: wp db export
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show how many of Pods' lists are out of date, without changing anything.
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp galerio native rollback --dry-run
	 *     wp galerio native rollback
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function rollback( $args, $assoc_args ) {
		$this->refuse_network_pods();

		if ( ! Content_Types::active() ) {
			WP_CLI::error( 'This site already uses Pods.' );
		}

		if ( self::pods_active() ) {
			WP_CLI::error( 'Deactivate Pods first (wp plugin deactivate pods), so its lists can be brought up to date. This command activates it again.' );
		}

		if ( ! self::pods_installed() ) {
			WP_CLI::error( 'Pods is not installed. Install it without activating it: wp plugin install pods' );
		}

		if ( ! Link_Store::has_definitions() ) {
			WP_CLI::error( "Pods' definitions of Galerio's fields are no longer in the database, so this site can't go back to Pods as it is. Restore a backup instead." );
		}

		$dry_run = Utils\get_flag_value( $assoc_args, 'dry-run', false );

		if ( ! $dry_run ) {
			WP_CLI::confirm( sprintf( 'Move %s back to Pods? Back up the database first.', home_url() ), $assoc_args );
		}

		$counts = Link_Store::rebuild( $dry_run );

		if ( is_wp_error( $counts ) ) {
			WP_CLI::error( $counts->get_error_message() . ' The site stays on native data.' );
		}

		WP_CLI::log( sprintf( "%d of Pods' %d lists %s out of date.", $counts['changed'], $counts['checked'], $dry_run ? 'are' : 'were' ) );

		if ( $dry_run ) {
			WP_CLI::success( 'Dry run: nothing was changed.' );
			return;
		}

		$activated = activate_plugin( self::PODS );

		if ( is_wp_error( $activated ) ) {
			WP_CLI::error( 'Pods could not be activated, so the site stays on native data: ' . $activated->get_error_message() );
		}

		update_option( Content_Types::OPTION, '0' );
		self::refresh();

		WP_CLI::success( 'This site is back on Pods. Run wp galerio fields check, clear any page cache, and look over the site.' );
	}

	/**
	 * Stop if Pods is active for a whole network, which one site can't change.
	 */
	private function refuse_network_pods() {
		self::load_plugin_functions();

		if ( is_plugin_active_for_network( self::PODS ) ) {
			WP_CLI::error( 'Pods is active for the whole network. Activate it on each site that needs it instead, then try again.' );
		}
	}

	/**
	 * Whether Pods is active.
	 *
	 * @return bool
	 */
	private static function pods_active() {
		self::load_plugin_functions();

		return is_plugin_active( self::PODS );
	}

	/**
	 * Whether Pods' files are there.
	 *
	 * @return bool
	 */
	private static function pods_installed() {
		return file_exists( WP_PLUGIN_DIR . '/' . self::PODS );
	}

	/**
	 * Load WordPress's plugin functions, which the front end goes without.
	 */
	private static function load_plugin_functions() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	/**
	 * Drop everything cached from before. The next request rebuilds the
	 * addresses, once the right plugins have registered the content types.
	 */
	private static function refresh() {
		if ( function_exists( 'pods_api' ) ) {
			pods_api()->cache_flush_pods();
		}

		delete_option( 'rewrite_rules' );
		wp_cache_flush();
	}
}
