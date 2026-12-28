<?php
/**
 * Plugin Name:       Galerio Blocks
 * Plugin URI:        https://galerio.net
 * Description:       Blocks for galleries, artists and publishers: a carousel, a gallery, exhibition dates and related items, for exhibitions, works and creators.
 * Version:           0.20.0-alpha.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Adam Shailer
 * Author URI:        https://adasha.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       galerio-blocks
 * Domain Path:       /languages
 *
 * @package Galerio\Blocks
 */

defined( 'ABSPATH' ) || exit;

define( 'GALERIO_BLOCKS_VERSION', '0.20.0-alpha.1' );
define( 'GALERIO_BLOCKS_FILE', __FILE__ );
define( 'GALERIO_BLOCKS_DIR', plugin_dir_path( __FILE__ ) );

/*
 * Blocks read posts, terms and featured images through WordPress, so Galerio
 * Core is optional. `npm run build` compiles scripts and styles into build/.
 */

require_once GALERIO_BLOCKS_DIR . 'includes/class-slider-controls.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-carousel-block.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-gallery-layouts.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-gallery-block.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-work-image.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-exhibitions.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-exhibition-dates-block.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-query-variations.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-related-query.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-query-rows.php';
require_once GALERIO_BLOCKS_DIR . 'includes/class-loop-covers.php';

// Not hosted on WordPress.org, so bundled translations need loading explicitly.
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'galerio-blocks', false, dirname( plugin_basename( GALERIO_BLOCKS_FILE ) ) . '/languages' );
	},
	1
);

// Version in the address of each block's stylesheet, so that browsers and CDNs fetch it again after an update.
add_filter(
	'block_type_metadata',
	function ( $metadata ) {
		if ( isset( $metadata['file'] ) && 0 === strpos( $metadata['file'], wp_normalize_path( realpath( GALERIO_BLOCKS_DIR ) ) . '/' ) ) {
			$metadata['version'] = GALERIO_BLOCKS_VERSION;
		}

		return $metadata;
	}
);

Galerio\Blocks\Carousel_Block::init();
Galerio\Blocks\Gallery_Block::init();
Galerio\Blocks\Work_Image::init();
Galerio\Blocks\Exhibition_Dates_Block::init();
Galerio\Blocks\Query_Variations::init();
Galerio\Blocks\Related_Query::init();
Galerio\Blocks\Query_Rows::init();
Galerio\Blocks\Loop_Covers::init();
