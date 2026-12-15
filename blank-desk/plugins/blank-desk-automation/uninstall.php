<?php
/**
 * Keep data by default. Removing the plugin leaves its options and bd_* rows in
 * place so an operator can restore or migrate, including bd_webhook_endpoints
 * and bd_webhook_outbox. A buyer who wants a hard delete must do it as an
 * explicit database operation after a backup.
 */
defined('WP_UNINSTALL_PLUGIN')||exit;
