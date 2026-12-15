<?php
/**
 * Live checks for JSON intake on a clean install and a v1 -> v2 upgrade, plus the real
 * Blank Desk admin upload POST path (cookie login, nonce from the rendered form).
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-newsdesk/tests/live-intake-install.php
 */
defined('ABSPATH')||exit;
$GLOBALS['iii_ok']=0; $GLOBALS['iii_fail']=0;
function iiicheck(string $name,bool $pass,string $extra=''): void {
    if ($pass) { $GLOBALS['iii_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['iii_fail']++; echo "FAIL $name ".($extra!==''?'('.$extra.')':'')."\n"; }
}
global $wpdb;

function iii_legacy_v1_schema(string $p,string $charset): array {
    return [
        "CREATE TABLE {$p}bd_news_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 stage VARCHAR(16) NOT NULL,
 source_key CHAR(64) NOT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 payload LONGTEXT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'new',
 worker_id VARCHAR(120) NOT NULL DEFAULT '',
 claim_token VARCHAR(40) NOT NULL DEFAULT '',
 lease_until DATETIME(3) NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
 available_at DATETIME(3) NOT NULL,
 error TEXT NULL,
 result LONGTEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 finished_at DATETIME NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY job_once (desk,stage,source_key),
 KEY claim_idx (stage,state,available_at,lease_until),
 KEY desk_day (desk,day,stage,state)
) $charset;",
        "CREATE TABLE {$p}bd_news_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 source_key CHAR(64) NOT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 title VARCHAR(500) NOT NULL DEFAULT '',
 summary TEXT NULL,
 content_hash CHAR(64) NOT NULL,
 source_name VARCHAR(190) NOT NULL DEFAULT '',
 section VARCHAR(64) NOT NULL DEFAULT 'economy',
 origin VARCHAR(16) NOT NULL DEFAULT 'local',
 origin_desk VARCHAR(40) NOT NULL DEFAULT '',
 origin_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 published_at DATETIME NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'collected',
 fetched_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY item_url (desk,source_key),
 UNIQUE KEY item_text (desk,content_hash),
 KEY desk_day (desk,day,origin)
) $charset;",
        "CREATE TABLE {$p}bd_news_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 source_key CHAR(64) NOT NULL,
 language VARCHAR(10) NOT NULL,
 title VARCHAR(500) NOT NULL DEFAULT '',
 lead TEXT NULL,
 body MEDIUMTEXT NULL,
 section VARCHAR(64) NOT NULL DEFAULT 'economy',
 provider VARCHAR(80) NOT NULL DEFAULT '',
 wp_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 published_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY draft_once (desk,source_key,language),
 KEY wp_post (wp_post_id),
 KEY desk_day (desk,day)
) $charset;",
        "CREATE TABLE {$p}bd_news_reviews (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 job_id BIGINT UNSIGNED NOT NULL,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 stage VARCHAR(16) NOT NULL,
 source_key CHAR(64) NOT NULL,
 source_url VARCHAR(1024) NOT NULL DEFAULT '',
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 error TEXT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'open',
 created_at DATETIME NOT NULL,
 resolved_at DATETIME NULL,
 resolved_by VARCHAR(120) NOT NULL DEFAULT '',
 PRIMARY KEY  (id),
 UNIQUE KEY review_job (job_id),
 KEY desk_day (desk,day,status)
) $charset;",
        "CREATE TABLE {$p}bd_news_locks (
 desk VARCHAR(40) NOT NULL,
 owner VARCHAR(120) NOT NULL,
 acquired_at DATETIME NOT NULL,
 expires_at DATETIME NOT NULL,
 context VARCHAR(190) NOT NULL DEFAULT '',
 PRIMARY KEY  (desk)
) $charset;",
        "CREATE TABLE {$p}bd_news_days (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 desk VARCHAR(40) NOT NULL,
 day DATE NOT NULL,
 quota INT NOT NULL DEFAULT 20,
 languages VARCHAR(190) NOT NULL DEFAULT '',
 fetched INT NOT NULL DEFAULT 0,
 dup_url INT NOT NULL DEFAULT 0,
 dup_text INT NOT NULL DEFAULT 0,
 unique_items INT NOT NULL DEFAULT 0,
 kept_local INT NOT NULL DEFAULT 0,
 from_nearby INT NOT NULL DEFAULT 0,
 from_global INT NOT NULL DEFAULT 0,
 over_quota INT NOT NULL DEFAULT 0,
 shortfall INT NOT NULL DEFAULT 0,
 published_stories INT NOT NULL DEFAULT 0,
 published_versions INT NOT NULL DEFAULT 0,
 status VARCHAR(20) NOT NULL DEFAULT 'collected',
 log LONGTEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY day_once (desk,day)
) $charset;",
    ];
}

function iii_drop_temp_tables(string $tmp): void {
    global $wpdb;
    $rows=(array)$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($tmp).'%'));
    foreach ($rows as $t) {
        if (str_starts_with((string)$t,$tmp)) $wpdb->query('DROP TABLE IF EXISTS `'.str_replace('`','',(string)$t).'`');
    }
}

/** Create an isolated temporary table prefix with copies of the current WordPress/Blank Desk tables. */
function iii_temp_env(string $tag): array {
    global $wpdb;
    $orig=$wpdb->prefix;
    do {
        $tmp='bdcl'.substr(bin2hex(random_bytes(3)),0,6).'_';
        $exists=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE %s',$wpdb->esc_like($tmp).'%'));
    } while ($exists>0);
    $tables=(array)$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($orig).'%'));
    foreach ($tables as $table) {
        $table=(string)$table;
        if (str_starts_with($table,$orig.'bd_news_')) continue;
        $suffix=substr($table,strlen($orig));
        $wpdb->query('CREATE TABLE `'.$tmp.$suffix.'` LIKE `'.$table.'`');
    }
    $wpdb->query('INSERT INTO `'.$tmp.'options` SELECT * FROM `'.$orig.'options`');
    $wpdb->query('INSERT INTO `'.$tmp.'users` SELECT * FROM `'.$orig.'users`');
    $wpdb->query('INSERT INTO `'.$tmp.'usermeta` SELECT * FROM `'.$orig.'usermeta`');
    return [$tmp,$orig];
}

function iii_switch_prefix(string $prefix,string $orig): void {
    global $wpdb;
    $wpdb->set_prefix($prefix);
    wp_cache_flush();
    if ($prefix!==$orig) {
        delete_option('bd_news_db_version');
        wp_cache_delete('alloptions','options');
    }
}

function iii_index_info(string $table): array {
    global $wpdb;
    $out=[];
    foreach ((array)$wpdb->get_results('SHOW INDEX FROM `'.$table.'`',ARRAY_A) as $r) {
        $key=(string)$r['Key_name'];
        if (!isset($out[$key])) $out[$key]=['unique'=>((int)$r['Non_unique']===0),'cols'=>[]];
        $out[$key]['cols'][(int)$r['Seq_in_index']]=(string)$r['Column_name'];
    }
    foreach ($out as &$v) { ksort($v['cols']); $v['cols']=array_values($v['cols']); }
    return $out;
}

function iii_story(string $date,string $suffix,string $lang='it'): array {
    $story=[
        'desk'=>'rome','language'=>$lang,'section'=>'economy',
        'title'=>'Install intake '.$suffix,
        'lead'=>'Lead for install intake '.$suffix.'.',
        'body'=>"First paragraph for {$suffix}.\n\nSecond paragraph for {$suffix}.",
        'quotes'=>[['text'=>'We opened the new lane today.','speaker'=>'Anna Rossi','role'=>'Mayor','source'=>'https://fixture.local/quote/'.$suffix]],
        'tags'=>['Rome','Budget'],
        'source_url'=>'https://fixture.local/install-intake/'.$suffix.'.html',
        'date'=>$date,
    ];
    $story['content_hash']=hash('sha256',(string)wp_json_encode($story));
    return $story;
}

function iii_day_counts(string $day): array {
    global $wpdb;
    $desk='rome';
    return [
        'intake'=>(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_news_intake_table().' WHERE desk=%s AND day=%s',$desk,$day)),
        'jobs'=>(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_news_table('jobs').' WHERE desk=%s AND day=%s',$desk,$day)),
        'drafts'=>(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_news_table('drafts').' WHERE desk=%s AND day=%s',$desk,$day)),
        'posts'=>(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='bd_news_day' AND m.meta_value=%s AND p.post_type='bd_story' AND p.post_status='publish'",
            $day
        )),
    ];
}

// ===== 1. Clean install: activation hook creates v2 schema, then import publishes. =====
$cleanTmp=''; $origPrefix=$wpdb->prefix;
try {
    [$cleanTmp,$origPrefix]=iii_temp_env('clean');
    iii_switch_prefix($cleanTmp,$origPrefix);
    $beforeTables=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE %s',$wpdb->esc_like($cleanTmp.'bd_news_').'%'));
    $hasHook=has_action('activate_blank-desk-newsdesk/blank-desk-newsdesk.php')!==false;
    do_action('activate_blank-desk-newsdesk/blank-desk-newsdesk.php');
    $afterTables=(array)$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($cleanTmp.'bd_news_').'%'));
    $expected=['jobs','items','drafts','reviews','locks','days','intake'];
    sort($expected);
    $made=[]; foreach ((array)$afterTables as $t) $made[]=substr((string)$t,strlen($cleanTmp.'bd_news_'));
    sort($made);
    iiicheck('clean-prior-no-newsdesk-tables',$beforeTables===0,'count='.$beforeTables);
    iiicheck('clean-activation-hook-registered',$hasHook);
    iiicheck('clean-activation-creates-seven-tables',$made===$expected,implode(',',$made));
    iiicheck('clean-activation-db-version-2',(string)get_option('bd_news_db_version')==='2',(string)get_option('bd_news_db_version'));

    $idxClean=iii_index_info($cleanTmp.'bd_news_intake');
    iiicheck('clean-intake-unique-hash-key',($idxClean['intake_hash']['unique']??false)&&($idxClean['intake_hash']['cols']??[] )===['desk','content_hash'],wp_json_encode($idxClean['intake_hash']??null));
    iiicheck('clean-intake-unique-jobkey-key',($idxClean['intake_jobkey']['unique']??false)&&($idxClean['intake_jobkey']['cols']??[] )===['desk','job_key'],wp_json_encode($idxClean['intake_jobkey']??null));
    $draftColsClean=array_map(fn($r)=>$r->Field,(array)$wpdb->get_results('SHOW COLUMNS FROM `'.$cleanTmp.'bd_news_drafts`'));
    iiicheck('clean-draft-quotes-tags-columns',in_array('quotes_json',$draftColsClean,true)&&in_array('tags_json',$draftColsClean,true),implode(',',$draftColsClean));

    $cleanStory=iii_story('2025-03-01','clean-'.getmypid());
    $cleanRes=bd_news_intake_import((string)wp_json_encode($cleanStory));
    $cleanPost=(int)($cleanRes['post_id']??0);
    $cleanKey=(string)($wpdb->get_var($wpdb->prepare('SELECT source_key FROM `'.$cleanTmp.'bd_news_intake` WHERE id=%d',(int)($cleanRes['id']??0))) ?: '');
    iiicheck('clean-import-publishes-post',$cleanRes['ok']===true&&$cleanRes['status']==='imported'&&$cleanPost>0&&get_post_type($cleanPost)==='bd_story'&&get_post_status($cleanPost)==='publish',
        wp_json_encode(['ok'=>$cleanRes['ok']??null,'status'=>$cleanRes['status']??null,'error'=>$cleanRes['error']??'','post'=>$cleanPost]));
    iiicheck('clean-import-normal-meta',
        get_post_meta($cleanPost,'bd_edition',true)==='rome'
        &&get_post_meta($cleanPost,'bd_language',true)==='it'
        &&get_post_meta($cleanPost,'bd_primary_section',true)==='economy'
        &&get_post_meta($cleanPost,'bd_story_group',true)==='news-rome-'.substr($cleanKey,0,12)
        &&get_post_meta($cleanPost,'bd_news_day',true)==='2025-03-01'
        &&get_post_meta($cleanPost,'bd_lead',true)===$cleanStory['lead']
        &&get_post_meta($cleanPost,'bd_news_source_key',true)===$cleanKey,
        wp_json_encode(['group'=>get_post_meta($cleanPost,'bd_story_group',true),'day'=>get_post_meta($cleanPost,'bd_news_day',true)]));
    $cleanBlocks=(array)get_post_meta($cleanPost,'bd_blocks',true);
    $cleanQuote=false; foreach ($cleanBlocks as $b) if (is_array($b)&&($b['type']??'')==='quote') $cleanQuote=true;
    $cleanJobs=$wpdb->get_results('SELECT stage,state FROM `'.$cleanTmp.'bd_news_jobs` WHERE desk=\'rome\' AND day=\'2025-03-01\' AND source_key=\''.$cleanKey.'\' ORDER BY stage',ARRAY_A);
    $cleanStages=[]; foreach ((array)$cleanJobs as $j) $cleanStages[]=$j['stage'].':'.$j['state'];
    iiicheck('clean-import-queue-and-quote-blocks',$cleanQuote&&$cleanStages===['publish:done','rewrite:done'],wp_json_encode($cleanStages));
    $cleanIntake=$wpdb->get_row('SELECT status,raw_json,content_hash FROM `'.$cleanTmp.'bd_news_intake` WHERE id='.(int)($cleanRes['id']??0),ARRAY_A);
    iiicheck('clean-import-stores-raw-and-hash',$cleanIntake&&$cleanIntake['status']==='published'&&$cleanIntake['raw_json']===(string)wp_json_encode($cleanStory)&&$cleanIntake['content_hash']===$cleanStory['content_hash'],
        wp_json_encode(['status'=>$cleanIntake['status']??null]));
} catch (Throwable $e) {
    iiicheck('clean-install-no-exception',false,$e->getMessage());
} finally {
    iii_switch_prefix($origPrefix,$origPrefix);
    if ($cleanTmp!=='') iii_drop_temp_tables($cleanTmp);
}

// ===== 2. v1 -> v2 upgrade: old six tables plus rows upgrade to intake schema. =====
$upTmp='';
try {
    [$upTmp,$origPrefix]=iii_temp_env('upgrade');
    iii_switch_prefix($upTmp,$origPrefix);
    $charset=$wpdb->get_charset_collate();
    foreach (iii_legacy_v1_schema($upTmp,$charset) as $sql) $wpdb->query($sql);
    $v1Tables=(array)$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($upTmp.'bd_news_').'%'));
    iiicheck('upgrade-v1-has-six-tables',count($v1Tables)===6,'tables='.count($v1Tables));
    $legacyKey=hash('sha256','https://fixture.local/intake-legacy-v1');
    $wpdb->query($wpdb->prepare("INSERT INTO `{$upTmp}bd_news_jobs` (desk,day,stage,source_key,source_url,state,max_attempts,available_at,created_at,updated_at) VALUES ('rome','2025-02-13','rewrite',%s,'https://fixture.local/intake-legacy-v1','done',3,NOW(),NOW(),NOW())",$legacyKey));
    $wpdb->query($wpdb->prepare("INSERT INTO `{$upTmp}bd_news_drafts` (desk,day,source_key,language,title,lead,body,section,provider,created_at,updated_at) VALUES ('rome','2025-02-13',%s,'it','Legacy v1 draft','Legacy lead','Legacy body','economy','stub',NOW(),NOW())",$legacyKey));
    update_option('bd_news_db_version','1',false);
    wp_cache_delete('alloptions','options');
    bd_news_install();
    iiicheck('upgrade-db-version-2',(string)get_option('bd_news_db_version')==='2',(string)get_option('bd_news_db_version'));
    $upHasIntake=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=%s',$upTmp.'bd_news_intake'));
    iiicheck('upgrade-creates-intake-table',$upHasIntake===1);
    $idxUp=iii_index_info($upTmp.'bd_news_intake');
    iiicheck('upgrade-intake-unique-keys',
        ($idxUp['intake_hash']['unique']??false)&&($idxUp['intake_hash']['cols']??[] )===['desk','content_hash']
        &&($idxUp['intake_jobkey']['unique']??false)&&($idxUp['intake_jobkey']['cols']??[] )===['desk','job_key'],
        wp_json_encode($idxUp));
    $draftColsUp=array_map(fn($r)=>$r->Field,(array)$wpdb->get_results('SHOW COLUMNS FROM `'.$upTmp.'bd_news_drafts`'));
    iiicheck('upgrade-adds-draft-quotes-tags',in_array('quotes_json',$draftColsUp,true)&&in_array('tags_json',$draftColsUp,true),implode(',',$draftColsUp));
    $legacyJob=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM `'.$upTmp.'bd_news_jobs` WHERE source_key=%s',$legacyKey));
    $legacyDraft=$wpdb->get_row($wpdb->prepare('SELECT title,quotes_json,tags_json FROM `'.$upTmp.'bd_news_drafts` WHERE source_key=%s',$legacyKey),ARRAY_A);
    iiicheck('upgrade-preserves-v1-rows',$legacyJob===1&&$legacyDraft&&$legacyDraft['title']==='Legacy v1 draft'&&$legacyDraft['quotes_json']===null&&$legacyDraft['tags_json']===null,
        wp_json_encode(['job'=>$legacyJob,'draft'=>$legacyDraft]));

    $upStory=iii_story('2025-03-02','upgrade-'.getmypid());
    $upRes=bd_news_intake_import((string)wp_json_encode($upStory));
    $upPost=(int)($upRes['post_id']??0);
    iiicheck('upgrade-import-publishes-post',$upRes['ok']===true&&$upRes['status']==='imported'&&$upPost>0&&get_post_type($upPost)==='bd_story'&&get_post_status($upPost)==='publish'
        &&get_post_meta($upPost,'bd_edition',true)==='rome'&&get_post_meta($upPost,'bd_language',true)==='it'&&get_post_meta($upPost,'bd_primary_section',true)==='economy'
        &&(string)get_post_meta($upPost,'bd_story_group',true)!==''&&get_post_meta($upPost,'bd_news_day',true)==='2025-03-02',
        wp_json_encode(['status'=>$upRes['status']??null,'error'=>$upRes['error']??'','post'=>$upPost]));
} catch (Throwable $e) {
    iiicheck('upgrade-no-exception',false,$e->getMessage());
} finally {
    iii_switch_prefix($origPrefix,$origPrefix);
    if ($upTmp!=='') iii_drop_temp_tables($upTmp);
}

// ===== 3. Real logged-in admin POST through admin-post.php. =====
function iii_http(string $url,string $cookieJar='',mixed $postFields=null): array {
    $ch=curl_init($url);
    $opts=[
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_HEADER=>true,
        CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>10,
        CURLOPT_TIMEOUT=>30,
    ];
    if ($cookieJar!=='') {
        $opts[CURLOPT_COOKIEJAR]=$cookieJar;
        $opts[CURLOPT_COOKIEFILE]=$cookieJar;
    }
    $parts=wp_parse_url($url);
    $host=strtolower((string)($parts['host']??''));
    $port=(int)($parts['port']??((($parts['scheme']??'http')==='https')?443:80));
    if (in_array($host,['127.0.0.1','localhost'],true)) {
        $target=(string)getenv('BD_INTAKE_HTTP_CONNECT');
        if ($target==='') $target='wp:80';
        $tp=explode(':',$target,2);
        $thost=$tp[0]!==''?$tp[0]:'wp';
        $tport=isset($tp[1])&&$tp[1]!==''?(int)$tp[1]:80;
        $ip=gethostbyname($thost);
        if ($ip && $ip!==$thost) $opts[CURLOPT_CONNECT_TO]=[$host.':'.$port.':'.$thost.':'.$tport];
    }
    if ($postFields!==null) {
        $opts[CURLOPT_POST]=true;
        $opts[CURLOPT_POSTFIELDS]=$postFields;
    }
    curl_setopt_array($ch,$opts);
    $resp=curl_exec($ch);
    $err=curl_error($ch);
    $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    $hsize=(int)curl_getinfo($ch,CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return ['code'=>$code,'headers'=>substr((string)$resp,0,$hsize),'body'=>substr((string)$resp,$hsize),'error'=>$err];
}
function iii_http_counts(string $day): array { return iii_day_counts($day); }

$httpDays=['2025-02-15','2025-02-16','2025-02-17'];
foreach ($httpDays as $d) bd_news_purge('rome',$d);
$base=rtrim((string)home_url('/'),'/');
$stamp=time().'-'.wp_rand(1000,9999);
$login='intake_http_'.substr(md5($stamp),0,10);
$email=$login.'@example.invalid';
$pass=wp_generate_password(20,false,false);
$uid=(int)wp_insert_user(['user_login'=>$login,'user_pass'=>$pass,'user_email'=>$email,'role'=>'administrator']);
$jar=sys_get_temp_dir().'/bd-intake-cookie-'.getmypid().'-'.substr(md5($stamp),0,6).'.txt';
@unlink($jar);
$files=[];
wp_set_current_user(0);
try {
    iiicheck('http-admin-user-created',$uid>0&&!is_wp_error($uid),'uid='.$uid);
    $loginPage=iii_http($base.'/wp-login.php',$jar);
    iiicheck('http-login-page', $loginPage['code']===200&&str_contains($loginPage['body'],'user_login'),'code='.$loginPage['code'].' err='.$loginPage['error']);
    $loginRes=iii_http($base.'/wp-login.php',$jar,http_build_query([
        'log'=>$login,'pwd'=>$pass,'wp-submit'=>'Log In',
        'redirect_to'=>$base.'/wp-admin/','testcookie'=>'1',
    ]));
    $jarTxt=@file_get_contents($jar)?:'';
    iiicheck('http-login-real-session',$loginRes['code']===302&&str_contains($jarTxt,'wordpress_logged_in_'),
        'code='.$loginRes['code'].' err='.$loginRes['error'].' body='.substr(strip_tags($loginRes['body']),0,180));

    $screen=iii_http($base.'/wp-admin/admin.php?page=bd-newsdesk-intake',$jar);
    $nonce=''; $nonceFields=0;
    if (preg_match_all('/<form\b[^>]*>(.*?)<\/form>/si',$screen['body'],$forms)) {
        foreach ($forms[1] as $formBody) {
            if (!str_contains($formBody,'bd_news_intake_upload')) continue;
            if (preg_match_all('/name=["\']_wpnonce["\']/i',$formBody,$nm)) $nonceFields+=count($nm[0]);
            if (preg_match('/name=["\']_wpnonce["\'][^>]*value=["\']([^"\']+)["\']/i',$formBody,$m)) $nonce=$m[1];
            break;
        }
    }
    iiicheck('http-admin-screen-renders-form', $screen['code']===200&&$nonce!==''&&$nonceFields===1&&str_contains($screen['body'],'bd_news_intake_upload')&&str_contains($screen['body'],'enctype="multipart/form-data"'),
        'code='.$screen['code'].' nonce='.$nonce.' fields='.$nonceFields.' len='.strlen($screen['body']));
    $adminUrl=$base.'/wp-admin/admin.php?page=bd-newsdesk-intake';

    // Valid request: logged-in admin, real nonce from the rendered form, file upload.
    $validStory=iii_story('2025-02-15','http-valid-'.$stamp);
    $validFile=sys_get_temp_dir().'/bd-intake-valid-'.getmypid().'-'.substr(md5($stamp),0,6).'.json';
    file_put_contents($validFile,(string)wp_json_encode($validStory)); $files[]=$validFile;
    $validPost=iii_http($base.'/wp-admin/admin-post.php',$jar,[
        'action'=>'bd_news_intake_upload',
        '_wpnonce'=>$nonce,
        '_wp_http_referer'=>wp_parse_url($adminUrl,PHP_URL_PATH).'?page=bd-newsdesk-intake',
        'job_key'=>'http-upload-'.$stamp,
        'story_json'=>new CURLFile($validFile,'application/json','story.json'),
    ]);
    $validIntake=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_news_intake_table().' WHERE desk=%s AND source_url=%s',$validStory['desk'],$validStory['source_url']),ARRAY_A);
    $validPostId=$validIntake?(int)$validIntake['post_id']:0;
    $validJobs=$wpdb->get_results($wpdb->prepare('SELECT stage,state FROM '.bd_news_table('jobs').' WHERE desk=%s AND day=%s AND source_key=%s ORDER BY stage',$validStory['desk'],$validStory['date'],(string)($validIntake['source_key']??'')),ARRAY_A);
    $validStages=[]; foreach ((array)$validJobs as $j) $validStages[]=$j['stage'].':'.$j['state'];
    iiicheck('http-admin-valid-post-redirect-imported',$validPost['code']===302&&preg_match('/Location:[^\r\n]*bd_msg=imported/i',$validPost['headers'])===1&&str_contains($validPost['headers'],'bd_post='),
        'code='.$validPost['code'].' err='.$validPost['error'].' headers='.substr(str_replace("\r\n",' | ',$validPost['headers']),0,400));
    iiicheck('http-admin-valid-created-intake-jobs-post',$validIntake&&$validIntake['status']==='published'&&$validPostId>0
        &&get_post_type($validPostId)==='bd_story'&&get_post_status($validPostId)==='publish'
        &&get_post_meta($validPostId,'bd_edition',true)==='rome'&&get_post_meta($validPostId,'bd_language',true)==='it'
        &&get_post_meta($validPostId,'bd_primary_section',true)==='economy'&&get_post_meta($validPostId,'bd_news_day',true)==='2025-02-15'
        &&$validStages===['publish:done','rewrite:done'],
        wp_json_encode(['intake'=>$validIntake?['status'=>$validIntake['status'],'post_id'=>$validIntake['post_id']]:null,'post_status'=>$validPostId?get_post_status($validPostId):null,'stages'=>$validStages]));
    iiicheck('http-admin-valid-stores-raw-and-hash',$validIntake&&$validIntake['raw_json']===file_get_contents($validFile)&&$validIntake['content_hash']===$validStory['content_hash']);

    // Anonymous request: no login cookie, no handler run, no rows.
    $anonStory=iii_story('2025-02-16','http-anon-'.$stamp);
    $anonFile=sys_get_temp_dir().'/bd-intake-anon-'.getmypid().'-'.substr(md5($stamp),0,6).'.json';
    file_put_contents($anonFile,(string)wp_json_encode($anonStory)); $files[]=$anonFile;
    $beforeAnon=iii_http_counts('2025-02-16');
    $anonPost=iii_http($base.'/wp-admin/admin-post.php','',[
        'action'=>'bd_news_intake_upload',
        '_wpnonce'=>'whatever',
        'story_json'=>new CURLFile($anonFile,'application/json','story.json'),
    ]);
    $afterAnon=iii_http_counts('2025-02-16');
    iiicheck('http-admin-anonymous-refused',in_array($anonPost['code'],[302,400,401,403],true)&&!str_contains($anonPost['headers'],'bd_msg=imported'),
        'code='.$anonPost['code'].' err='.$anonPost['error'].' headers='.substr(str_replace("\r\n",' | ',$anonPost['headers']),0,250));
    iiicheck('http-admin-anonymous-no-rows',$beforeAnon===$afterAnon&&$afterAnon===['intake'=>0,'jobs'=>0,'drafts'=>0,'posts'=>0],wp_json_encode(['before'=>$beforeAnon,'after'=>$afterAnon]));

    // Wrong nonce as logged-in admin: refused, no rows.
    $badStory=iii_story('2025-02-17','http-badnonce-'.$stamp);
    $badFile=sys_get_temp_dir().'/bd-intake-badnonce-'.getmypid().'-'.substr(md5($stamp),0,6).'.json';
    file_put_contents($badFile,(string)wp_json_encode($badStory)); $files[]=$badFile;
    $beforeBad=iii_http_counts('2025-02-17');
    $badPost=iii_http($base.'/wp-admin/admin-post.php',$jar,[
        'action'=>'bd_news_intake_upload',
        '_wpnonce'=>'bad-'.substr(md5($stamp),0,16),
        '_wp_http_referer'=>wp_parse_url($adminUrl,PHP_URL_PATH).'?page=bd-newsdesk-intake',
        'story_json'=>new CURLFile($badFile,'application/json','story.json'),
    ]);
    $afterBad=iii_http_counts('2025-02-17');
    iiicheck('http-admin-wrong-nonce-refused',in_array($badPost['code'],[400,403],true)&&!str_contains($badPost['headers'],'bd_msg=imported'),
        'code='.$badPost['code'].' err='.$badPost['error']);
    iiicheck('http-admin-wrong-nonce-no-rows',$beforeBad===$afterBad&&$afterBad===['intake'=>0,'jobs'=>0,'drafts'=>0,'posts'=>0],wp_json_encode(['before'=>$beforeBad,'after'=>$afterBad]));
} catch (Throwable $e) {
    iiicheck('http-admin-no-exception',false,$e->getMessage());
} finally {
    wp_set_current_user(0);
    if ($uid>0) {
        require_once ABSPATH.'wp-admin/includes/user.php';
        wp_delete_user($uid);
    }
    foreach ($httpDays as $d) bd_news_purge('rome',$d);
    foreach ($files as $f) @unlink($f);
    @unlink($jar);
}
$leftHttp=0; foreach ($httpDays as $d) { $c=iii_http_counts($d); $leftHttp+=$c['intake']+$c['jobs']+$c['drafts']+$c['posts']; }
iiicheck('http-admin-cleanup-removed-rows',$leftHttp===0,'left='.$leftHttp);
$leftTemp=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE %s','bdcl%'));
iiicheck('temp-schema-cleanup-removed-tables',$leftTemp===0,'left='.$leftTemp);

echo "\n".$GLOBALS['iii_ok'].' passed, '.$GLOBALS['iii_fail']." failed\n";
if ($GLOBALS['iii_fail']>0) exit(1);
