<?php
/**
 * Plugin Name: SiteByter Link Monitor
 * Plugin URI: https://sitebyter.com
 * Description: Scan your site for broken links, missing images, redirect chains and 404 errors, see exactly which pages are affected, and get help fixing them.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: MNdesign Group
 * Author URI: https://mndsign.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sitebyter-link-monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SBLM_VERSION', '1.0.0' );
define( 'SBLM_FILE', __FILE__ );
define( 'SBLM_PATH', plugin_dir_path( __FILE__ ) );
define( 'SBLM_URL', plugin_dir_url( __FILE__ ) );

require_once SBLM_PATH . 'includes/class-sblm-license.php';
require_once SBLM_PATH . 'includes/class-sblm-db.php';
require_once SBLM_PATH . 'includes/class-sblm-settings.php';
require_once SBLM_PATH . 'includes/class-sblm-extractor.php';
require_once SBLM_PATH . 'includes/class-sblm-checker.php';
require_once SBLM_PATH . 'includes/class-sblm-scanner.php';
require_once SBLM_PATH . 'includes/class-sblm-admin.php';

register_activation_hook( __FILE__, array( 'SBLM_DB', 'install' ) );

add_action( 'plugins_loaded', array( 'SBLM_DB', 'maybe_upgrade' ) );
add_action( 'plugins_loaded', array( 'SBLM_Scanner', 'init' ) );
add_action( 'plugins_loaded', array( 'SBLM_Admin', 'init' ) );
