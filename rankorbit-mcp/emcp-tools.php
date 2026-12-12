<?php
/**
 * Plugin Name:       TST MCP
 * Plugin URI:        https://mcp.trickysofttech.com
 * Description:       TST MCP (MCP by Tricky Soft Tech) connects AI agents (Claude, Cursor, ChatGPT and other MCP clients) to your WordPress site so they can build Elementor pages and manage content through the Model Context Protocol.
 * Version:           3.29.3
 * Requires at least: 6.9
 * Tested up to:      7.1
 * Requires PHP:      8.1
 * Author:            Tricky Soft Tech
 * Author URI:        https://trickysofttech.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       emcp-tools
 * Domain Path:       /languages
 * Update URI:        https://mcp.trickysofttech.com
 *
 * TST MCP (MCP by Tricky Soft Tech) is distributed under the GNU GPL v2 or
 * later. Internal PHP symbols, option names and the MCP ability namespace use
 * the `emcp_tools` / `emcp-tools` prefixes. Updates are delivered through the
 * Tricky Soft Tech license server.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single-instance guard.
 *
 * TST MCP shares its internal PHP class names with any other plugin built on
 * the same code base, so both cannot run in the same request. If another such
 * copy already booted, stay paused and tell the administrator to deactivate it.
 */
if ( defined( 'EMCP_TOOLS_VERSION' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>';
			echo wp_kses(
				__( '<strong>TST MCP is paused.</strong> Another plugin that uses the same internal code base is also active. Deactivate that plugin to use TST MCP.', 'emcp-tools' ),
				array( 'strong' => array() )
			);
			echo '</p></div>';
		}
	);
	return;
}

/**
 * Legacy coexistence guard.
 *
 * This plugin was renamed from the `elementor-mcp` folder/slug to `emcp-tools`.
 * On an existing site the old `elementor-mcp/elementor-mcp.php` plugin may still
 * be active alongside this one during the transition. All PHP symbols were
 * re-prefixed (EMCP_Tools_* / emcp_tools_*) so the two can coexist without
 * "cannot redeclare" fatals — but they would still both register the same MCP
 * abilities/server and share data. So while the old plugin is active we do NOT
 * boot: we snapshot its settings (admin only) and show a notice, then bail
 * before defining constants, initializing Freemius, or registering anything.
 */
require_once __DIR__ . '/includes/class-migration.php';

if ( EMCP_Tools_Migration::is_legacy_plugin_active() ) {
	// Snapshot the old plugin's settings into the new keys WHILE it's still
	// installed — once the user deletes it, its uninstall hook wipes them.
	if ( is_admin() ) {
		EMCP_Tools_Migration::migrate();
	}
	add_action(
		'admin_notices',
		function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>';
			echo wp_kses(
				__( '<strong>TST MCP:</strong> An older MCP plugin (folder <code>elementor-mcp</code>) is still active. Please <strong>deactivate and delete</strong> it. TST MCP stays paused until then.', 'emcp-tools' ),
				array(
					'strong' => array(),
					'code'   => array(),
				)
			);
			echo '</p></div>';
		}
	);
	// Bail before booting anything else (no constants, no Freemius, no abilities).
	return;
}

// Plugin constants.
define( 'EMCP_TOOLS_VERSION', '3.29.3' );
define( 'EMCP_TOOLS_DIR', plugin_dir_path( __FILE__ ) );
define( 'EMCP_TOOLS_URL', plugin_dir_url( __FILE__ ) );
define( 'EMCP_TOOLS_BASENAME', plugin_basename( __FILE__ ) );

// While the official MCP Adapter plugin is active, serve the whole WP\MCP
// namespace from it, at file load, before another plugin's bundled copy can
// answer for part of it (a mixed copy kills the MCP session, #99). Lazy:
// registers a resolver, loads nothing.
require_once EMCP_TOOLS_DIR . 'includes/class-mcp-adapter-bootstrap.php';
EMCP_Tools_Adapter_Bootstrap::preload_namespace();

/**
 * Licensing stub.
 *
 * Some code paths ask a licensing SDK whether premium code may run. TST MCP
 * ships without that SDK and without any private premium overlay, so every
 * check answers "no" and the standard feature set runs on its own. Any method
 * such a check calls that is not listed here also answers false.
 */
if ( ! class_exists( 'RankOrbit_MCP_No_License' ) ) {
	final class RankOrbit_MCP_No_License {
		public function can_use_premium_code(): bool {
			return false;
		}
		public function is_premium(): bool {
			return false;
		}
		public function add_filter( ...$args ): void {}
		public function add_action( ...$args ): void {}
		public function __call( $name, $args ) {
			return false;
		}
	}
}
if ( ! function_exists( 'emcp_tools_fs' ) ) {
	function emcp_tools_fs(): RankOrbit_MCP_No_License {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new RankOrbit_MCP_No_License();
		}
		return $instance;
	}
}

// Uninstall cleanup (this previously ran through a licensing SDK after_uninstall action).
require_once EMCP_TOOLS_DIR . 'includes/class-uninstaller.php';
register_uninstall_hook( __FILE__, array( 'EMCP_Tools_Uninstaller', 'run' ) );

// Deactivation stops EMCP's recurring maintenance events; their owners schedule
// them again on the next load after reactivation.
require_once EMCP_TOOLS_DIR . 'includes/class-deactivator.php';
register_deactivation_hook( __FILE__, array( 'EMCP_Tools_Deactivator', 'run' ) );

/**
 * Where "learn more" links point. Kept under the original function name
 * because the admin screens call it.
 */
if ( ! function_exists( 'emcp_tools_upgrade_url' ) ) {
	function emcp_tools_upgrade_url(): string {
		return class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::vendor_url( 'https://mcp.trickysofttech.com' ) : 'https://mcp.trickysofttech.com';
	}
}

// Hand off to the bootstrap (loads classes + wires hooks) once dependencies
// like Elementor are available.
require_once EMCP_TOOLS_DIR . 'includes/class-bootstrap.php';
add_action( 'plugins_loaded', array( 'EMCP_Tools_Bootstrap', 'boot' ), 20 );
