<?php
/**
 * Plugin Name:       Khushal Content Bridge for AI
 * Description:       Connect Claude, ChatGPT, Cursor and other AI apps to WordPress with a built-in MCP server. AI suggests, you approve.
 * Version:           0.5.3
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Khushal Tank
 * Author URI:        https://myprograming.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       khushal-content-bridge
 *
 * @package Khushal_Content_Bridge
 */

defined( 'ABSPATH' ) || exit;

define( 'KHUSHAL_CONTENT_BRIDGE_VERSION', '0.5.3' );
define( 'KHUSHAL_CONTENT_BRIDGE_FILE', __FILE__ );
define( 'KHUSHAL_CONTENT_BRIDGE_PATH', plugin_dir_path( __FILE__ ) );
define( 'KHUSHAL_CONTENT_BRIDGE_URL', plugin_dir_url( __FILE__ ) );
define( 'KHUSHAL_CONTENT_BRIDGE_BASENAME', plugin_basename( __FILE__ ) );

require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-permissions.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-auth.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-content.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-proposals.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-rest-api.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-oauth.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-mcp-server.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'admin/class-khushal-content-bridge-admin.php';
require_once KHUSHAL_CONTENT_BRIDGE_PATH . 'includes/class-khushal-content-bridge-core.php';

register_activation_hook( KHUSHAL_CONTENT_BRIDGE_FILE, array( 'Khushal_Content_Bridge_Core', 'activate' ) );
register_deactivation_hook( KHUSHAL_CONTENT_BRIDGE_FILE, array( 'Khushal_Content_Bridge_Core', 'deactivate' ) );

Khushal_Content_Bridge_Core::instance();
