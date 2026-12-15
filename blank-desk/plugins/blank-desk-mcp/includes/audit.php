<?php
/**
 * One audit row per MCP tool call. Uses bd_audit() when Guard or Core is active.
 * Without them it writes the same bd_audit table itself, so a sold copy keeps its trail.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

if(!function_exists('bd_mcp_audit')){
    function bd_mcp_audit(int $actor,string $target,string $action,string $outcome): bool {
        if(function_exists('bd_audit')) return bd_audit($actor,$target,$action,$outcome);
        global $wpdb;
        static $ready=false;
        if(!$ready){
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate();
            dbDelta("CREATE TABLE {$wpdb->prefix}bd_audit (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, actor BIGINT NOT NULL DEFAULT 0, target VARCHAR(128) NOT NULL, action VARCHAR(64) NOT NULL, outcome VARCHAR(32) NOT NULL, request_id VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY actor_time (actor,created_at)) $c;");
            $ready=true;
        }
        return $wpdb->insert("{$wpdb->prefix}bd_audit",[
            'actor'=>$actor,
            'target'=>substr($target,0,128),
            'action'=>substr($action,0,64),
            'outcome'=>substr($outcome,0,32),
            'request_id'=>wp_generate_password(12,false),
            'created_at'=>current_time('mysql'),
        ])!==false;
    }
}
