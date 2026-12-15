<?php
/** Core backup and restore. One owner: table bd_backups. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_backup_table(): string { global $wpdb; return $wpdb->prefix.BD_BACKUP_TABLE; }

function bd_backup_install(): void {
    global $wpdb;
    // Real cron drives the schedule. Clear a WP-Cron event left by an older build so it cannot
    // fire twice; the self-check forbids bd_ WP-Cron events.
    bd_backup_cron_cleanup();
    if((string)get_option('bd_backup_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $cs=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE ".bd_backup_table()." (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL DEFAULT '',
        path VARCHAR(500) NOT NULL DEFAULT '',
        sha256 VARCHAR(64) NOT NULL DEFAULT '',
        size BIGINT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(16) NOT NULL DEFAULT 'done',
        kind VARCHAR(16) NOT NULL DEFAULT 'manual',
        manifest LONGTEXT NULL,
        error VARCHAR(500) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY status_day (status,created_at)
    ) {$cs};");
    update_option('bd_backup_schema','1',false);
    if(!get_option('bd_backup_settings')) update_option('bd_backup_settings',bd_backup_default_settings(),false);
}

function bd_backup_default_settings(): array {
    return ['enabled'=>1,'daily'=>1,'weekly'=>0,'daily_time'=>'02:00','weekly_day'=>0,'keep_last'=>7,'keep_days'=>30,'min_free_mb'=>100];
}
function bd_backup_settings(): array {
    $s=get_option('bd_backup_settings',[]);
    return array_merge(bd_backup_default_settings(),is_array($s)?$s:[]);
}
function bd_backup_save_settings(array $in): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $s=bd_backup_settings();
    $s['enabled']=!empty($in['enabled'])?1:0;
    $s['daily']=!empty($in['daily'])?1:0;
    $s['weekly']=!empty($in['weekly'])?1:0;
    $s['daily_time']=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',(string)($in['daily_time']??''))?(string)$in['daily_time']:'02:00';
    $s['weekly_day']=max(0,min(6,(int)($in['weekly_day']??0)));
    $s['keep_last']=max(1,min(100,(int)($in['keep_last']??7)));
    $s['keep_days']=max(1,min(3650,(int)($in['keep_days']??30)));
    $s['min_free_mb']=max(0,min(100000,(int)($in['min_free_mb']??100)));
    update_option('bd_backup_settings',$s,false);
    bd_backup_schedule_register();
    if(function_exists('bd_audit')) bd_audit(0,'backup:settings','settings_save','ok');
    return ['ok'=>true,'settings'=>$s];
}

function bd_backup_dir(): string {
    $dir=WP_CONTENT_DIR.'/bd-backups';
    if(!is_dir($dir)) wp_mkdir_p($dir);
    if(!is_dir($dir)||!is_writable($dir)){
        // Dev bind mounts can be read-only for the web user. Fall back to a local temp folder so backups still work; production uses wp-content.
        $fallback=sys_get_temp_dir().'/bd-backups-'.md5(ABSPATH);
        if(!is_dir($fallback)) wp_mkdir_p($fallback);
        if(is_dir($fallback)&&is_writable($fallback)) $dir=$fallback;
    }
    if(is_dir($dir)){
        if(!file_exists($dir.'/index.html')) @file_put_contents($dir.'/index.html','');
        if(!file_exists($dir.'/.htaccess')) @file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
    }
    return $dir;
}
function bd_backup_log(string $action,string $outcome,string $error=''): void {
    if(function_exists('bd_audit')) bd_audit(0,'backup',$action,$outcome,$error);
}

function bd_backup_plugins(): array {
    if(!function_exists('get_plugins')) require_once ABSPATH.'wp-admin/includes/plugin.php';
    $all=get_plugins(); $active=get_option('active_plugins',[]);
    $out=[];
    foreach($active as $file){
        $slug=dirname((string)$file);
        if($slug==='.'||$slug==='') $slug=basename((string)$file,'.php');
        $out[]=['slug'=>$slug,'file'=>(string)$file,'name'=>(string)($all[$file]['Name']??$slug),'version'=>(string)($all[$file]['Version']??'')];
    }
    return $out;
}
function bd_backup_tables(): array {
    global $wpdb;
    $rows=$wpdb->get_col('SHOW TABLES');
    return is_array($rows)?array_map('strval',$rows):[];
}
function bd_backup_db_dump(): array {
    global $wpdb;
    $dump=[];
    foreach(bd_backup_tables() as $t){
        $rows=$wpdb->get_results("SELECT * FROM `{$t}`",ARRAY_A);
        $dump[$t]=is_array($rows)?$rows:[];
    }
    return $dump;
}
function bd_backup_file_list(string $base,string $prefix): array {
    $out=[];
    if(!is_dir($base)) return $out;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($it as $f){
        if($f->isFile()){
            $rel=$prefix.ltrim(substr($f->getPathname(),strlen($base)),'/');
            $out[$rel]=['path'=>$f->getPathname(),'size'=>$f->getSize(),'sha256'=>hash_file('sha256',$f->getPathname())];
        }
    }
    return $out;
}
function bd_backup_redact_config(): string {
    $cfg=ABSPATH.'wp-config.php';
    if(!is_file($cfg)) return '';
    $s=(string)file_get_contents($cfg);
    $s=preg_replace("/(DB_PASSWORD|AUTH_KEY|SECURE_AUTH_KEY|LOGGED_IN_KEY|NONCE_KEY|AUTH_SALT|SECURE_AUTH_SALT|LOGGED_IN_SALT|NONCE_SALT|WORDPRESS_[A-Z_]+|BD_[A-Z_]*SECRET[A-Z_]*|BD_[A-Z_]*PASS[A-Z_]*|BD_[A-Z_]*KEY[A-Z_]*)(\s*['\",]\s*['\"])[^'\"]*(['\"])/",'$1$2[REDACTED]$3',$s);
    return is_string($s)?$s:'';
}
function bd_backup_manifest(array $files,array $dump): array {
    global $wpdb;
    $theme=wp_get_theme();
    $counts=[]; foreach($dump as $t=>$rows) $counts[$t]=count((array)$rows);
    return [
        'format'=>'bd-backup/1',
        'created_at'=>current_time('mysql'),
        'site_url'=>home_url('/'),
        'wp_version'=>get_bloginfo('version'),
        'php_version'=>PHP_VERSION,
        'db_version'=>method_exists($wpdb,'db_version')?(string)$wpdb->db_version():'',
        'schema_version'=>(string)get_option('bd_schema_version',''),
        'plugins'=>bd_backup_plugins(),
        'theme'=>['slug'=>$theme->get_stylesheet(),'name'=>$theme->get('Name'),'version'=>$theme->get('Version')],
        'tables'=>$counts,
        'table_count'=>count($counts),
        'files'=>$files,
        'file_count'=>count($files),
        'prefix'=>$wpdb->prefix,
    ];
}

/** Create one full backup. Returns row array or error. */
/** Large sites need room to build or read the dump. Raise the limit for this call, then put it back. */
function bd_backup_memory_headroom(string $limit='512M'): string {
    $prev=ini_get('memory_limit');
    if($prev===false||$prev==='-1') return '';
    if(function_exists('wp_convert_hr_to_bytes') && wp_convert_hr_to_bytes($prev)>0 && wp_convert_hr_to_bytes($prev)<wp_convert_hr_to_bytes($limit)) ini_set('memory_limit',$limit);
    return (string)$prev;
}
function bd_backup_memory_restore(string $prev): void {
    if($prev!==''&&$prev!=='-1') ini_set('memory_limit',$prev);
}

function bd_backup_create(string $kind='manual'): array {
    if(!current_user_can('manage_options') && $kind!=='cron' && $kind!=='safety' && $kind!=='cli') return ['error'=>'denied'];
    if(!class_exists('ZipArchive')) return ['error'=>'no_zip'];
    $s=bd_backup_settings();
    $free=@disk_free_space(WP_CONTENT_DIR);
    if($free!==false && $free < ((int)$s['min_free_mb'])*1024*1024) return ['error'=>'low_disk'];
    $lock=(int)get_transient('bd_backup_lock');
    if($lock && $lock>time()-900) return ['error'=>'locked'];
    delete_transient('bd_backup_lock');
    $dir=bd_backup_dir();
    $stamp=gmdate('Ymd-His');
    $name='bd-backup-'.$stamp.($kind!=='manual'?'-'.$kind:'');
    $stage=$dir.'/.tmp-'.$stamp.'-'.wp_generate_password(6,false);
    wp_mkdir_p($stage);
    $zipPath=$dir.'/'.$name.'.zip';
    $zipOk=false;
    $prevMem=bd_backup_memory_headroom();
    try {
        $dump=bd_backup_db_dump();
        set_transient('bd_backup_lock',time(),3600);
        file_put_contents($stage.'/db.json',wp_json_encode($dump,JSON_UNESCAPED_SLASHES));
        // uploads
        $up=wp_upload_dir();
        $uploadsBase=$up['basedir'];
        if(is_dir($uploadsBase)){
            $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadsBase,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
            foreach($it as $f){ if($f->isFile()){ $rel=ltrim(substr($f->getPathname(),strlen($uploadsBase)),'/'); wp_mkdir_p(dirname($stage.'/uploads/'.$rel)); copy($f->getPathname(),$stage.'/uploads/'.$rel); } }
        }
        // config (redacted) + htaccess
        wp_mkdir_p($stage.'/config'); file_put_contents($stage.'/config/wp-config.redacted.php',bd_backup_redact_config());
        $ht=ABSPATH.'.htaccess'; if(is_file($ht)) file_put_contents($stage.'/config/htaccess',file_get_contents($ht));
        if(is_file(WP_CONTENT_DIR.'/bd-keys.php')) file_put_contents($stage.'/config/bd-keys.present','1');
        // collect files with checksums (db.json, uploads, config). Plugin/theme folders go in as zips below.
        $files=bd_backup_file_list($stage,'');
        // add plugin + theme folders as separate zip entries via addFile with recursive walk
        $manifest=bd_backup_manifest($files,$dump);
        file_put_contents($stage.'/manifest.json',wp_json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
        $zip=new ZipArchive();
        if($zip->open($zipPath,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new Exception('zip_open_failed');
        $addDir=function(string $base,string $prefix) use ($zip){
            $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
            foreach($it as $f){ if($f->isFile()){ $rel=$prefix.ltrim(substr($f->getPathname(),strlen($base)),'/'); $zip->addFile($f->getPathname(),$rel); } }
        };
        $addDir($stage,'');
        foreach(bd_backup_plugins() as $pl){
            $base=WP_PLUGIN_DIR.'/'.$pl['slug'];
            if(is_dir($base)) $addDir($base,'plugins/'.$pl['slug'].'/');
        }
        $tbase=get_template_directory();
        if(is_dir($tbase)) $addDir($tbase,'theme/');
        $zip->close();
        $zipOk=is_file($zipPath);
        if(!$zipOk) throw new Exception('zip_write_failed');
        $sha=hash_file('sha256',$zipPath);
        file_put_contents($zipPath.'.sha256',$sha.'  '.basename($zipPath)."\n");
        global $wpdb;
        $wpdb->insert(bd_backup_table(),['name'=>$name,'path'=>$zipPath,'sha256'=>$sha,'size'=>filesize($zipPath),'status'=>'done','kind'=>substr($kind,0,16),'manifest'=>wp_json_encode($manifest,JSON_UNESCAPED_SLASHES),'created_at'=>current_time('mysql')]);
        $id=(int)$wpdb->insert_id;
        bd_backup_log('create','ok');
        bd_backup_retention();
        return ['ok'=>true,'id'=>$id,'name'=>$name,'path'=>$zipPath,'sha256'=>$sha,'size'=>filesize($zipPath),'manifest'=>$manifest];
    } catch(Throwable $e) {
        global $wpdb;
        $wpdb->insert(bd_backup_table(),['name'=>$name,'path'=>$zipPath,'status'=>'failed','kind'=>substr($kind,0,16),'error'=>substr($e->getMessage(),0,500),'created_at'=>current_time('mysql')]);
        bd_backup_log('create','failed',$e->getMessage());
        return ['error'=>'failed','detail'=>$e->getMessage()];
    } finally {
        bd_backup_memory_restore($prevMem);
        delete_transient('bd_backup_lock');
        if(is_dir($stage)){ $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST); foreach($it as $f){ $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname()); } rmdir($stage); }
    }
}

function bd_backup_list(int $limit=50): array {
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.bd_backup_table().' ORDER BY id DESC LIMIT %d',$limit),ARRAY_A);
    return is_array($rows)?$rows:[];
}
function bd_backup_get(int $id): ?array {
    global $wpdb;
    $r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_backup_table().' WHERE id=%d',$id),ARRAY_A);
    return is_array($r)?$r:null;
}
function bd_backup_manifest_of(array $row): array {
    $m=json_decode((string)($row['manifest']??''),true);
    return is_array($m)?$m:[];
}
function bd_backup_delete(int $id): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    global $wpdb;
    $row=bd_backup_get($id); if(!$row) return ['error'=>'not_found'];
    if(!empty($row['path'])&&is_file((string)$row['path'])) unlink((string)$row['path']);
    if(!empty($row['path'])&&is_file((string)$row['path'].'.sha256')) unlink((string)$row['path'].'.sha256');
    $wpdb->delete(bd_backup_table(),['id'=>$id]);
    bd_backup_log('delete','ok');
    return ['ok'=>true];
}
function bd_backup_retention(): int {
    $s=bd_backup_settings(); $keep=(int)$s['keep_last']; $days=(int)$s['keep_days'];
    $rows=bd_backup_list(500); $n=0; $cut=strtotime('-'.$days.' days');
    foreach($rows as $i=>$row){
        $old=($i>=$keep)||(strtotime((string)$row['created_at'])<$cut);
        if($old){ if(!empty($row['path'])&&is_file((string)$row['path'])) unlink((string)$row['path']); if(!empty($row['path'])&&is_file((string)$row['path'].'.sha256')) unlink((string)$row['path'].'.sha256'); global $wpdb; $wpdb->delete(bd_backup_table(),['id'=>(int)$row['id']]); $n++; }
    }
    return $n;
}

/** Extract a backup zip to a temp dir. Returns dir or error. */
function bd_backup_extract(string $zipPath): array {
    if(!class_exists('ZipArchive')||!is_file($zipPath)) return ['error'=>'bad_zip'];
    $dir=bd_backup_dir().'/.restore-'.gmdate('Ymd-His').'-'.wp_generate_password(6,false);
    wp_mkdir_p($dir);
    $zip=new ZipArchive();
    if($zip->open($zipPath)!==true) return ['error'=>'bad_zip'];
    $zip->extractTo($dir); $zip->close();
    return ['ok'=>true,'dir'=>$dir];
}
function bd_backup_verify_path(string $zipPath): array {
    $ex=bd_backup_extract($zipPath);
    if(isset($ex['error'])) return ['ok'=>false,'error'=>$ex['error']];
    $dir=$ex['dir'];
    $manifest=json_decode((string)@file_get_contents($dir.'/manifest.json'),true);
    if(!is_array($manifest)) return ['ok'=>false,'error'=>'no_manifest'];
    $bad=[];
    foreach(($manifest['files']??[]) as $rel=>$meta){
        $p=$dir.'/'.$rel;
        if(!is_file($p)){ $bad[]=$rel; continue; }
        if(hash_file('sha256',$p)!==($meta['sha256']??'')) $bad[]=$rel;
    }
    // Do not decode the whole dump here. A large database makes json_decode use
    // several times the file size in memory, and verify only needs to know the
    // dump is present and shaped like a JSON object. Restore reads it for real.
    $dbPath=$dir.'/db.json';
    $dbOk=is_file($dbPath)&&filesize($dbPath)>2;
    if($dbOk){
        $fh=fopen($dbPath,'rb');
        $head=$fh?fread($fh,1):'';
        if($fh){ fseek($fh,-1,SEEK_END); $tail=fread($fh,1); fclose($fh); }
        $dbOk=trim((string)$head)==='{'&&trim((string)$tail)==='}';
    }
    if(!$dbOk) $bad[]='db.json';
    return ['ok'=>!$bad,'bad'=>$bad,'manifest'=>$manifest,'dir'=>$dir];
}
function bd_backup_verify(int $id): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $row=bd_backup_get($id); if(!$row) return ['error'=>'not_found'];
    $r=bd_backup_verify_path((string)$row['path']);
    bd_backup_log('verify',$r['ok']?'ok':'failed');
    return $r;
}
/** Compare manifest plugins with the current site. Never installs anything. */
function bd_backup_plugin_report(array $manifest): array {
    $have=[]; foreach(bd_backup_plugins() as $p) $have[$p['slug']]=$p;
    $present=[];$missing=[];$extra=[];
    foreach(($manifest['plugins']??[]) as $p){
        if(isset($have[$p['slug']])) $present[]=['slug'=>$p['slug'],'name'=>$p['name'],'backup_version'=>$p['version'],'current_version'=>$have[$p['slug']]['version']];
        else $missing[]=['slug'=>$p['slug'],'name'=>$p['name'],'version'=>$p['version']];
    }
    foreach($have as $slug=>$p){ $found=false; foreach(($manifest['plugins']??[]) as $mp){ if(($mp['slug']??'')===$slug){$found=true;break;} } if(!$found) $extra[]=['slug'=>$slug,'name'=>$p['name'],'version'=>$p['version']]; }
    return ['present'=>$present,'missing'=>$missing,'extra'=>$extra];
}
function bd_backup_erased_snapshot(): array {
    global $wpdb;
    $out=[];
    $rows=$wpdb->get_results("SELECT ID,user_email FROM {$wpdb->users} WHERE user_email LIKE 'deleted+%'",ARRAY_A);
    foreach((array)$rows as $r) $out[(int)$r['ID']]=(string)$r['user_email'];
    $reqs=get_option('bd_privacy_requests',[]);
    if(is_array($reqs)) foreach($reqs as $email=>$v){ if(!empty($v['verified'])) $out[strtolower((string)$email)]=strtolower((string)$email); }
    return $out;
}
function bd_backup_preserve_erased(array $snap): void {
    global $wpdb;
    if(function_exists('wp_cache_flush')) wp_cache_flush();
    foreach($snap as $key=>$email){
        $uid=is_int($key)?$key:0;
        if($uid>0){
            // Read the row direct from the database. The user cache can still hold the pre-restore (erased) row.
            $row=$wpdb->get_row($wpdb->prepare("SELECT ID,user_email FROM {$wpdb->users} WHERE ID=%d",$uid),ARRAY_A);
            if($row && strpos((string)$row['user_email'],'deleted+')!==0){ $anon='deleted+'.$uid.'@example.invalid'; $plain=strtolower((string)$row['user_email']); $wpdb->update($wpdb->prefix.'bd_newsletter',['email'=>$anon],['email'=>$plain]); $wpdb->update($wpdb->prefix.'bd_consent',['email'=>$anon],['email'=>$plain]); $wpdb->update($wpdb->users,['user_email'=>$anon,'display_name'=>'Deleted reader'],['ID'=>$uid]); foreach(['bd_plan','bd_subscription_status','bd_customer','bd_saved','bd_prefs','bd_last_login','bd_access_until','bd_email_verified','bd_email_verify_hash','bd_email_verify_expires'] as $k) delete_user_meta($uid,$k); }
        }
        else { $row=$wpdb->get_row($wpdb->prepare("SELECT ID,user_email FROM {$wpdb->users} WHERE user_email=%s",sanitize_email((string)$email)),ARRAY_A); if($row && strpos((string)$row['user_email'],'deleted+')!==0){ bd_backup_preserve_erased([(int)$row['ID']=>strtolower((string)$row['user_email'])]); } }
    }
    if(function_exists('wp_cache_flush')) wp_cache_flush();
}
function bd_backup_restore_db(array $dump,array $manifest): array {
    global $wpdb;
    $origPrefix=(string)($manifest['prefix']??$wpdb->prefix);
    $done=0;$failed=[];
    foreach($dump as $table=>$rows){
        $target=$table;
        if($origPrefix && strpos($table,$origPrefix)===0) $target=$wpdb->prefix.substr($table,strlen($origPrefix));
        $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$target));
        if(!$exists) continue;
        $wpdb->query("DELETE FROM `{$target}`");
        foreach((array)$rows as $row){
            if(!is_array($row)) continue;
            $cols=array_keys($row); $placeholders=[]; $vals=[];
            foreach($row as $v){ if($v===null){ $placeholders[]='NULL'; } elseif(is_int($v)){ $placeholders[]='%d'; $vals[]=$v; } elseif(is_float($v)){ $placeholders[]='%f'; $vals[]=$v; } else { $placeholders[]='%s'; $vals[]=(string)$v; } }
            $q="INSERT INTO `{$target}` (`".implode('`,`',$cols)."`) VALUES (".implode(',',$placeholders).")";
            $r=$wpdb->query($vals?$wpdb->prepare($q,...$vals):$q);
            if($r===false) $failed[]=$target;
        }
        $done++;
    }
    return ['tables'=>$done,'failed'=>array_values(array_unique($failed))];
}
function bd_backup_copy_over(string $src,string $dst): int {
    $n=0; if(!is_dir($src)) return 0; wp_mkdir_p($dst);
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($it as $f){ if($f->isFile()){ $rel=ltrim(substr($f->getPathname(),strlen($src)),'/'); wp_mkdir_p(dirname($dst.'/'.$rel)); copy($f->getPathname(),$dst.'/'.$rel); $n++; } }
    return $n;
}
/** Restore a backup. Safety backup first. Never installs plugins. */
function bd_backup_restore(int $id,bool $safety=true): array {
    global $wpdb;
    if(!current_user_can('manage_options') && !defined('WP_CLI')) return ['error'=>'denied'];
    $row=bd_backup_get($id); if(!$row) return ['error'=>'not_found'];
    $verify=bd_backup_verify_path((string)$row['path']);
    if(empty($verify['ok'])) return ['error'=>'verify_failed','bad'=>($verify['bad']??[])];
    $manifest=$verify['manifest']; $dir=$verify['dir'];
    $report=bd_backup_plugin_report($manifest);
    $safetyId=0; $safetyRow=null;
    if($safety){ $sb=bd_backup_create('safety'); if(!empty($sb['error'])) return ['error'=>'safety_failed','detail'=>$sb['error']]; $safetyId=(int)($sb['id']??0); $safetyRow=bd_backup_get($safetyId); }
    $snap=bd_backup_erased_snapshot();
    // A restore must read the whole dump. Give the decode and the inserts room on a large database.
    $prevMem=bd_backup_memory_headroom();
    $dump=json_decode((string)file_get_contents($dir.'/db.json'),true);
    $db=bd_backup_restore_db(is_array($dump)?$dump:[],$manifest);
    bd_backup_memory_restore($prevMem);
    $up=wp_upload_dir(); $files=bd_backup_copy_over($dir.'/uploads',$up['basedir']);
    if($safetyRow){ $exists=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_backup_table().' WHERE id=%d',$safetyId)); if(!$exists){ $wpdb->insert(bd_backup_table(),$safetyRow); } }
    bd_backup_preserve_erased($snap);
    delete_transient('bd_backup_lock');
    if(function_exists('wp_cache_flush')) wp_cache_flush();
    wp_cache_delete('alloptions','options');
    flush_rewrite_rules(true);
    bd_backup_log('restore','ok');
    return ['ok'=>true,'safety_id'=>$safetyId,'db'=>$db,'files'=>$files,'report'=>$report,'manifest'=>$manifest];
}

/** Schedule: real cron only. bd_cron_run() fires bd_cron_tick every minute; this plugin checks due times here. No WP-Cron event is registered (project rule: real cron, not WP-Cron). */
function bd_backup_tick(): void {
    $s=bd_backup_settings();
    if(empty($s['enabled'])) return;
    $now=time();
    if(!empty($s['daily'])){
        $last=(int)get_option('bd_backup_last_daily',0);
        if($last===0 || $now-$last>=86400){ update_option('bd_backup_last_daily',$now,false); bd_backup_create('cron'); }
    }
    if(!empty($s['weekly'])){
        $last=(int)get_option('bd_backup_last_weekly',0);
        if($last===0 || $now-$last>=604800){ update_option('bd_backup_last_weekly',$now,false); bd_backup_create('cron'); }
    }
}
add_action('bd_cron_tick','bd_backup_tick');
function bd_backup_cron_cleanup(): void {
    foreach(['bd_backup_daily','bd_backup_weekly'] as $h){
        if(wp_next_scheduled($h)!==false) wp_clear_scheduled_hook($h);
    }
}
function bd_backup_schedule_register(): void {
    // Kept for activation and CLI compatibility. Real cron drives the schedule; record the next due time.
    bd_backup_cron_cleanup();
    $s=bd_backup_settings();
    if(!empty($s['enabled'])&&!empty($s['daily'])&&!(int)get_option('bd_backup_last_daily',0)) update_option('bd_backup_last_daily',time(),false);
}
function bd_backup_schedule_unregister(): void { delete_option('bd_backup_last_daily'); delete_option('bd_backup_last_weekly'); }
