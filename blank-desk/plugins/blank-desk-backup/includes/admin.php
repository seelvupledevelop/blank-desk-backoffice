<?php
/** Admin screen: backup, schedule, verify, restore, delete. */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    // UI phase 1: Backup is a submenu of Blank Desk. The slug and capability do not change.
    add_submenu_page('bd','Backup','Backup','manage_options','bd-backup','bd_backup_admin_page');
},20);

function bd_backup_admin_page(): void {
    if(!current_user_can('manage_options')) wp_die('Not allowed.');
    $msg='';
    if(isset($_POST['bd_backup_create'])&&check_admin_referer('bd_backup_create')){
        $r=bd_backup_create('manual');
        $msg=empty($r['error'])?'Backup done: '.esc_html($r['name']):'Backup failed: '.esc_html($r['error']);
    }
    if(isset($_POST['bd_backup_save'])&&check_admin_referer('bd_backup_settings')){
        $r=bd_backup_save_settings(array_map('wp_unslash',(array)$_POST));
        $msg=empty($r['error'])?'Schedule saved.':'Save failed.';
    }
    if(isset($_POST['bd_backup_verify'])&&check_admin_referer('bd_backup_verify')){
        $r=bd_backup_verify((int)($_POST['id']??0));
        $msg=empty($r['ok'])?'Verify failed.':'Verify OK. Checksums match.';
    }
    if(isset($_POST['bd_backup_restore'])&&check_admin_referer('bd_backup_restore')){
        $confirm=(string)($_POST['confirm']??'');
        if($confirm!=='RESTORE'){ $msg='Type RESTORE to restore.'; }
        else { $r=bd_backup_restore((int)($_POST['id']??0),true); $msg=empty($r['error'])?'Restore done. Safety backup ID '.$r['safety_id'].'. Missing plugins: '.implode(', ',array_column($r['report']['missing'],'slug')).'Restore never installs plugins.':'Restore failed: '.esc_html($r['error']); }
    }
    if(isset($_POST['bd_backup_delete'])&&check_admin_referer('bd_backup_delete')){
        bd_backup_delete((int)($_POST['id']??0)); $msg='Backup deleted.';
    }
    $s=bd_backup_settings();
    $lastD=(int)get_option('bd_backup_last_daily',0); $cronDaily=$lastD?date_i18n('Y-m-d H:i',$lastD+86400):'due on next cron tick';
    $lastW=(int)get_option('bd_backup_last_weekly',0); $cronWeekly=$lastW?date_i18n('Y-m-d H:i',$lastW+604800):'not set';
    bd_ui_page_open();
    bd_ui_header('Backup and Restore','Full backup: database, media, plugins, theme and config, with a checksummed manifest. Works alongside UpdraftPlus.');
    if($msg) bd_ui_notice($msg,'ok');
    echo '<div class="bd-ui-form-section"><h2>Back up now</h2><form method="post">'.wp_nonce_field('bd_backup_create').'<p><input type="submit" name="bd_backup_create" class="button button-primary" value="Back up now"></p></form></div>';
    echo '<div class="bd-ui-form-section"><h2>Schedule</h2><form method="post"><table class="form-table"><tbody>';
    $chk=function(string $k,string $label) use ($s){ echo '<tr><th scope="row"><label><input type="checkbox" name="'.$k.'" value="1"'.checked(!empty($s[$k]),true,false).'> '.esc_html($label).'</label></th></tr>'; };
    $chk('enabled','Schedule on'); $chk('daily','Daily'); $chk('weekly','Weekly');
    echo '<tr><th scope="row"><label for="bd_daily_time">Daily time</label></th><td><input type="time" id="bd_daily_time" name="daily_time" value="'.esc_attr($s['daily_time']).'"></td></tr>';
    echo '<tr><th scope="row"><label for="bd_keep_last">Keep last N</label></th><td><input type="number" id="bd_keep_last" name="keep_last" value="'.esc_attr((string)$s['keep_last']).'" min="1" max="100"></td></tr>';
    echo '<tr><th scope="row"><label for="bd_keep_days">Keep days</label></th><td><input type="number" id="bd_keep_days" name="keep_days" value="'.esc_attr((string)$s['keep_days']).'" min="1" max="3650"></td></tr>';
    echo '<tr><th scope="row"><label for="bd_min_free_mb">Min free MB</label></th><td><input type="number" id="bd_min_free_mb" name="min_free_mb" value="'.esc_attr((string)$s['min_free_mb']).'" min="0"></td></tr>';
    echo '</tbody></table>';
    wp_nonce_field('bd_backup_settings'); submit_button('Save schedule');
    echo '</form><p>Next daily: '.esc_html($cronDaily).'. Next weekly: '.esc_html($cronWeekly).'. Scheduler: system cron runs bd_cron_run() every minute; SafeDesk checks due times on that tick. No WP-Cron event.</p></div>';
    $rows=bd_backup_list();
    echo '<h2>Backups ('.count($rows).')</h2>';
    if($rows===[]){ echo bd_ui_empty('No backups yet. Back up now to create the first one.','',''); bd_ui_page_close(); return; }
    bd_ui_table_open();
    echo '<thead><tr><th>ID</th><th>Name</th><th>Kind</th><th>Status</th><th>Size</th><th>Created</th><th>Actions</th></tr></thead><tbody>';
    foreach($rows as $r){
        $m=bd_backup_manifest_of($r);
        echo '<tr><td>'.esc_html((string)$r['id']).'</td><td>'.esc_html((string)$r['name']).'<br><small>plugins: '.esc_html((string)count($m['plugins']??[])).', tables: '.esc_html((string)($m['table_count']??0)).', files: '.esc_html((string)($m['file_count']??0)).'</small></td><td>'.esc_html((string)$r['kind']).'</td><td>'.bd_ui_badge((string)$r['status']).'</td><td>'.esc_html(number_format_i18n((int)$r['size'])).'</td><td>'.esc_html((string)$r['created_at']).'</td><td><div class="bd-ui-row-actions">';
        echo '<form method="post">'.wp_nonce_field('bd_backup_verify').'<input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'"><input type="submit" name="bd_backup_verify" class="button" value="Verify"></form> ';
        echo '<form method="post">'.wp_nonce_field('bd_backup_restore').'<input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'"><input type="text" name="confirm" placeholder="RESTORE" size="8"><input type="submit" name="bd_backup_restore" class="button" value="Restore"></form> ';
        echo '<form method="post">'.wp_nonce_field('bd_backup_delete').'<input type="hidden" name="id" value="'.esc_attr((string)$r['id']).'"><input type="submit" name="bd_backup_delete" class="button" value="Delete"></form>';
        echo '</div></td></tr>';
    }
    echo '</tbody>';
    bd_ui_table_close();
    echo '<p>Restore always makes a safety backup first. Restore never installs or activates a plugin. It lists missing plugins by name and version.</p>';
    bd_ui_page_close();
}
