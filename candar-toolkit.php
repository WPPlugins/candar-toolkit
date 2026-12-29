<?php
/**
 * Plugin Name:       Candar Toolkit
 * Plugin URI:        https://candarteknoloji.com/plugins/candar-toolkit/
 * Description:       Companion plugin for Candar themes: settings screens, blocks, page sections, catalog tools, security, legal pages and demo content. Free, no ads, no upsells.
 * Version:           1.0.9
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Candar Teknoloji
 * Author URI:        https://candarteknoloji.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       candar-toolkit
 * Domain Path:       /languages
 *
 * @package Candar\Toolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'CANDAR_TOOLKIT_VER', '1.0.9' );
define( 'CANDAR_TOOLKIT_FORMAT', 1 );
define( 'CANDAR_TOOLKIT_FILE', __FILE__ );
define( 'CANDAR_TOOLKIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'CANDAR_TOOLKIT_URL', plugin_dir_url( __FILE__ ) );

require_once CANDAR_TOOLKIT_DIR . 'src/Autoloader.php';
Candar\Toolkit\Autoloader::register();

require_once CANDAR_TOOLKIT_DIR . 'includes/api.php';

register_deactivation_hook( __FILE__, array( 'Candar\\Toolkit\\Plugin', 'deactivate' ) );

Candar\Toolkit\Plugin::instance()->boot();
