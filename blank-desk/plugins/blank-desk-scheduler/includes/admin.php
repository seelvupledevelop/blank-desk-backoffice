<?php
/**
 * JobDesk screen: queue runner state, counts, and one row per item with its
 * attempts, Action Scheduler id and per-item outcome.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    add_menu_page('Background Jobs','Background Jobs','manage_options','bd-jobdesk','bd_sched_admin_page','dashicons-update',33);
},20);

function bd_sched_admin_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    $h=bd_sched_health();
    echo '<div class="wrap"><h1>Background Jobs — JobDesk</h1>';
    echo '<p>Queue runner: <b>'.esc_html($h['runner']==='action-scheduler'?'Action Scheduler':'real cron (Action Scheduler not installed)').'</b>. Blank Desk owns authorization, duplicate prevention, retries and each item outcome.</p>';
    echo '<p>Queued '.(int)$h['counts']['queued'].' · running '.(int)$h['counts']['running'].' · done '.(int)$h['counts']['done'].' · failed '.(int)$h['counts']['failed'].' · refused '.(int)$h['counts']['refused'].'</p>';
    echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Kind</th><th>Target</th><th>Status</th><th>Attempts</th><th>AS action</th><th>Outcome</th><th>Updated</th></tr></thead><tbody>';
    foreach(bd_sched_items(50) as $r){
        echo '<tr><td>'.esc_html((string)$r['id']).'</td><td>'.esc_html((string)$r['kind']).'</td><td>'.esc_html((string)$r['target']).'</td><td>'.esc_html((string)$r['status']).'</td><td>'.esc_html((int)$r['attempts'].'/'.(int)$r['max_attempts']).'</td><td>'.esc_html((string)$r['as_action_id']).'</td><td>'.esc_html((string)$r['outcome']).'</td><td>'.esc_html((string)$r['updated_at']).'</td></tr>';
    }
    echo '</tbody></table><p>Data is kept '.(int)BD_SCHED_RETENTION_DAYS.' days.</p></div>';
}
