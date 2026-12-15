<?php
/**
 * JobDesk screen: queue runner state, counts, and one row per item with its
 * attempts, Action Scheduler id and per-item outcome.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    // UI phase 1: Background Jobs is a submenu of Blank Desk. The slug and capability do not change.
    add_submenu_page('bd','Background Jobs','Background Jobs','manage_options','bd-jobdesk','bd_sched_admin_page');
},20);

function bd_sched_admin_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    $h=bd_sched_health();
    bd_ui_page_open();
    bd_ui_header('Background Jobs — JobDesk','Queue runner state and one row per item with attempts, Action Scheduler id and outcome.');
    bd_ui_notice('Queue runner: '.($h['runner']==='action-scheduler'?'Action Scheduler':'real cron (Action Scheduler not installed)').'. Blank Desk owns authorization, duplicate prevention, retries and each item outcome.','info');
    $stats=[['label'=>'Queued','value'=>(string)(int)$h['counts']['queued']],['label'=>'Running','value'=>(string)(int)$h['counts']['running']],['label'=>'Done','value'=>(string)(int)$h['counts']['done']],['label'=>'Failed','value'=>(string)(int)$h['counts']['failed']],['label'=>'Refused','value'=>(string)(int)$h['counts']['refused']]];
    echo '<div class="bd-ui-stat-grid">';
    foreach($stats as $s) echo '<div class="bd-ui-stat-card"><span class="bd-ui-stat-label">'.esc_html($s['label']).'</span><span class="bd-ui-stat-value">'.esc_html($s['value']).'</span></div>';
    echo '</div>';
    $items=bd_sched_items(50);
    echo '<h2>Items ('.count($items).')</h2>';
    if($items===[]){ echo bd_ui_empty('No background jobs yet. Queued work appears here after the next cron tick.'); bd_ui_page_close(); return; }
    bd_ui_table_open();
    echo '<thead><tr><th>ID</th><th>Kind</th><th>Target</th><th>Status</th><th>Attempts</th><th>AS action</th><th>Outcome</th><th>Updated</th></tr></thead><tbody>';
    foreach($items as $r){
        echo '<tr><td>'.esc_html((string)$r['id']).'</td><td>'.esc_html((string)$r['kind']).'</td><td>'.esc_html((string)$r['target']).'</td><td>'.bd_ui_badge((string)$r['status']).'</td><td>'.esc_html((int)$r['attempts'].'/'.(int)$r['max_attempts']).'</td><td>'.esc_html((string)$r['as_action_id']).'</td><td>'.esc_html((string)$r['outcome']).'</td><td>'.esc_html((string)$r['updated_at']).'</td></tr>';
    }
    echo '</tbody>';
    bd_ui_table_close();
    echo '<p>Data is kept '.(int)BD_SCHED_RETENTION_DAYS.' days.</p>';
    bd_ui_page_close();
}
