<?php
/**
 * Plugin Name:       Galerio Review
 * Plugin URI:        https://galerio.net
 * Description:       Holds changes to published works, profiles, collections and articles until an editor approves them, for people who can edit but not publish, and lets editors flag published items for review.
 * Version:           0.1.5-alpha.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  galerio-core
 * Author:            Adam Shailer
 * Author URI:        https://adasha.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       galerio-review
 * Domain Path:       /languages
 *
 * @package Galerio\Review
 */

defined( 'ABSPATH' ) || exit;

define( 'GALERIO_REVIEW_VERSION', '0.1.5-alpha.1' );
define( 'GALERIO_REVIEW_FILE', __FILE__ );
define( 'GALERIO_REVIEW_DIR', plugin_dir_path( __FILE__ ) );
define( 'GALERIO_REVIEW_URL', plugin_dir_url( __FILE__ ) );

/*
 * Review requires no setup. Changes are held for users who can edit but not
 * publish a type's published items. See Galerio\Review\Access.
 */

require_once GALERIO_REVIEW_DIR . 'includes/class-access.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-parts.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-changes.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-flags.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-submissions.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-checked.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-auto-flag.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-queue.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-emails.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-preview.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-view.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-screen.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-rest.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-editor.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-lists.php';
require_once GALERIO_REVIEW_DIR . 'includes/class-plugin.php';

// Not hosted on WordPress.org, so bundled translations need loading explicitly.
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'galerio-review', false, dirname( plugin_basename( GALERIO_REVIEW_FILE ) ) . '/languages' );
	},
	1
);

add_action( 'plugins_loaded', array( Galerio\Review\Plugin::class, 'boot' ) );
