<?php
/** WP-CLI: wp bd-backup create|list|verify|restore|schedule */
declare(strict_types=1);
defined('ABSPATH')||exit;

if(defined('WP_CLI')&&WP_CLI){
    WP_CLI::add_command('bd-backup',function($args,$assoc){
        $cmd=$args[0]??'list';
        if($cmd==='create'){ $r=bd_backup_create('cli'); WP_CLI::line($r['error']??('OK '.$r['name'].' '.$r['sha256'])); return; }
        if($cmd==='list'){ foreach(bd_backup_list(20) as $r) WP_CLI::line($r['id'].' '.$r['name'].' '.$r['status'].' '.$r['kind'].' '.$r['size']); return; }
        if($cmd==='verify'){ $row=bd_backup_get((int)($args[1]??0)); $r=$row?bd_backup_verify_path((string)$row['path']):['ok'=>false]; WP_CLI::line(empty($r['ok'])?'FAIL':'OK'); return; }
        if($cmd==='restore'){ $r=bd_backup_restore((int)($args[1]??0),true); WP_CLI::line($r['error']??('OK safety='.$r['safety_id'].' missing='.implode(',',array_column($r['report']['missing'],'slug')))); return; }
        if($cmd==='schedule'){ bd_backup_schedule_register(); WP_CLI::line('last_daily='.get_option('bd_backup_last_daily',0).' last_weekly='.get_option('bd_backup_last_weekly',0)); return; }
        WP_CLI::error('use create|list|verify|restore|schedule');
    });
}
