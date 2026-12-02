<?php
/**
 * Plugin Name: Velnex MCP
 * Plugin URI:  https://github.com/velnex/velnex-mcp
 * Description: Secure bridge for Velnex MCP — manage WordPress from ChatGPT, Cursor, and other AI clients.
 * Version:     1.1.0
 * Author:      Velnex
 * License:     GPL-2.0-or-later
 * Text Domain: velnex-mcp
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VELNEX_MCP_VERSION', '1.1.0' );
define( 'VELNEX_MCP_FILE', __FILE__ );
define( 'VELNEX_MCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'VELNEX_MCP_URL', plugin_dir_url( __FILE__ ) );

require_once VELNEX_MCP_DIR . 'includes/class-velnex-auth.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-rate-limit.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-audit.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-approvals.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-content.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-media.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-cli.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-theme.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-files.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-snippets.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-elementor.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-uploads.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-admin.php';
require_once VELNEX_MCP_DIR . 'includes/class-velnex-rest.php';

add_action(
	'plugins_loaded',
	static function () {
		Velnex_REST::init();
		Velnex_Approvals::init();
		Velnex_Theme::init();
		Velnex_Uploads::init();
		Velnex_Admin::init();
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		if ( ! wp_next_scheduled( 'velnex_mcp_cleanup' ) ) {
			wp_schedule_event( time(), 'hourly', 'velnex_mcp_cleanup' );
		}
		add_option( 'velnex_mcp_rate_limit_enabled', true );
		add_option( 'velnex_mcp_rate_limit', 120 );
		add_option( 'velnex_mcp_log_enabled', true );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'velnex_mcp_cleanup' );
	}
);
