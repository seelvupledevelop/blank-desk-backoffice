<?php
/**
 * Plugin Name:       Change Video
 * Description:       A YouTube or Vimeo film in a story: in the page, or in a popup. One shortcode for the writer, five plain calls for any theme, no library and no theme file. Works with any theme.
 * Version:           0.1.5
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-video
 *
 * @package ChangeVideo
 */

declare( strict_types = 1 );

namespace ChangeVideo;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_VIDEO_VERSION', '0.1.5' );
define( 'CHANGE_VIDEO_DIR', __DIR__ );
define( 'CHANGE_VIDEO_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_VIDEO_DIR . '/inc/helpers.php';
require_once CHANGE_VIDEO_DIR . '/inc/embed.php';
require_once CHANGE_VIDEO_DIR . '/inc/render.php';
require_once CHANGE_VIDEO_DIR . '/inc/shortcode.php';
require_once CHANGE_VIDEO_DIR . '/inc/auto.php';
require_once CHANGE_VIDEO_DIR . '/inc/api.php';
