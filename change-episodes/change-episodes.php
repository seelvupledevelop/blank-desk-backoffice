<?php
/**
 * Plugin Name:       Change Episodes
 * Description:       Podcast episodes of the paper: the episode type, the episode fields, the episode page and player, the list for any theme, a widget and the podcast feed. Works with any theme and keeps the design in the plugin.
 * Version:           0.2.2
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            change
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       change-episodes
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

namespace ChangeEpisodes;

defined( 'ABSPATH' ) || exit;

define( 'CHANGE_EPISODES_VERSION', '0.2.2' );
define( 'CHANGE_EPISODES_DIR', __DIR__ );
define( 'CHANGE_EPISODES_URL', plugin_dir_url( __FILE__ ) );

require_once CHANGE_EPISODES_DIR . '/inc/helpers.php';
require_once CHANGE_EPISODES_DIR . '/inc/type.php';
require_once CHANGE_EPISODES_DIR . '/inc/front.php';
require_once CHANGE_EPISODES_DIR . '/inc/feed.php';
require_once CHANGE_EPISODES_DIR . '/inc/widget.php';
require_once CHANGE_EPISODES_DIR . '/inc/api.php';
