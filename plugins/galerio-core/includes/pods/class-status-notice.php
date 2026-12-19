<?php
/**
 * Admin notice when Galerio's content can't be read.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Pods;

use Galerio\Core\Types\Content_Types;

defined( 'ABSPATH' ) || exit;

/**
 * Only concerns sites whose content types are defined in Pods, and sites that
 * have moved from it. Tells administrators when Pods is missing, when Pods is
 * active but Galerio's content types haven't been set up, or when Pods has
 * been switched on again on a site that uses native data.
 *
 * Without its types, Galerio Core reads every field as empty rather than
 * failing, so the site would otherwise just look bare with no explanation.
 */
final class Status_Notice {

	/**
	 * Content types the Galerio package registers.
	 */
	const TYPES = array( 'galerio_work', 'galerio_profile', 'galerio_collection', 'galerio_article' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'show' ) );
	}

	/**
	 * What's wrong, if anything.
	 *
	 * @return string '' when all is well, 'pods' when Pods isn't active,
	 *                'types' when the content types are missing, 'both' when
	 *                Pods also handles the content of a site on native data.
	 */
	public static function problem() {
		if ( Content_Types::active() ) {
			// Pods may be there for something else, with none of Galerio's types.
			return function_exists( 'pods_api' ) && pods_api()->pod_exists( array( 'name' => 'galerio_work' ) ) ? 'both' : '';
		}

		if ( ! function_exists( 'pods' ) ) {
			return 'pods';
		}

		foreach ( self::TYPES as $type ) {
			if ( ! post_type_exists( $type ) ) {
				return 'types';
			}
		}

		return '';
	}

	/**
	 * Show the notice to people who can fix it.
	 */
	public static function show() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$problem = self::problem();

		if ( 'pods' === $problem ) {
			$message = sprintf(
				/* translators: %s: link to the Plugins screen. */
				__( 'This site’s Galerio content types are defined in Pods, which isn’t active. Activate Pods on the %s screen.', 'galerio-core' ),
				sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugins.php' ) ), esc_html__( 'Plugins', 'galerio-core' ) )
			);
		} elseif ( 'types' === $problem ) {
			$message = sprintf(
				/* translators: %s: the WP-CLI command. */
				__( 'Galerio’s content types aren’t set up yet. Import the Galerio Pods package with %s.', 'galerio-core' ),
				'<code>wp galerio pods import &lt;file&gt;</code>'
			);
		} elseif ( 'both' === $problem ) {
			$message = sprintf(
				/* translators: %s: link to the Plugins screen. */
				__( 'Galerio no longer uses Pods here, but Pods is active, so linked items may save wrongly. Deactivate Pods on the %s screen.', 'galerio-core' ),
				sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugins.php' ) ), esc_html__( 'Plugins', 'galerio-core' ) )
			);
		} else {
			return;
		}

		wp_admin_notice(
			$message,
			array(
				'type'           => 'warning',
				'paragraph_wrap' => true,
			)
		);
	}
}
