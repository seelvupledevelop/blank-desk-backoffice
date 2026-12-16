<?php
/**
 * Plugin Name: Blank Desk MCP
 * Description: Model Context Protocol server for a Blank Desk site. AI agents list and call scoped tools over one endpoint with hashed keys, safe mode, dry run, rate limit and audit.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * License: GPL-2.0-or-later
 * Text Domain: blank-desk-mcp
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

define('BD_MCP_VERSION','1.1.0');
define('BD_MCP_TABLE','bd_mcp_keys');
define('BD_MCP_DB','1');

require_once __DIR__.'/includes/audit.php';
require_once __DIR__.'/includes/keys.php';
require_once __DIR__.'/includes/reads.php';
require_once __DIR__.'/includes/tools.php';
require_once __DIR__.'/includes/resources.php';
require_once __DIR__.'/includes/server.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/cli.php';

add_action('plugins_loaded','bd_mcp_maybe_install',6);
register_activation_hook(__FILE__,'bd_mcp_install');
