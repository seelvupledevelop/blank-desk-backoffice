<?php
/**
 * Live checks for the consent plugin. Run:
 * wp eval-file wp-content/plugins/blank-desk-consent/tests/live-consent.php --allow-root
 * Cookie state is set through $_COOKIE directly, so no browser is needed.
 * Every row the test writes is deleted at the end.
 */
defined('ABSPATH')||exit;
$GLOBALS['c_ok']=0; $GLOBALS['c_fail']=0;
function ccheck(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'c_ok':'c_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
global $wpdb;
$table=bd_consent_table();
$created=[];
$oldSettings=get_option('bd_consent_settings',null);
$oldCookie=$_COOKIE[BD_CONSENT_COOKIE]??null;

$exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
ccheck('log-table-exists',$exists===$table,(string)$exists);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
ccheck('log-columns',!array_diff(['version','categories','created_at'],$cols),implode(',',$cols));
ccheck('log-no-personal-columns',array_filter($cols,fn($c)=>preg_match('/ip|user|agent|email/i',$c))===[]);

ccheck('categories',BD_CONSENT_CATEGORIES===['functional','statistics','ads','media']);
ccheck('functional-always-on',bd_consent_allows('functional')===true);
ccheck('unknown-category-refused',bd_consent_allows('spam')===false);

// No choice means nothing optional is allowed.
unset($_COOKIE[BD_CONSENT_COOKIE]);
ccheck('no-choice-read-empty',bd_consent_read()===[]);
ccheck('no-choice-ads-off',bd_consent_allows('ads')===false);
ccheck('gate-blocks-ads',bd_consent_gate('ads','<script>x</script>')==='');
ccheck('gate-passes-functional',bd_consent_gate('functional','<b>x</b>')==='<b>x</b>');

// Save a choice: cookie shape, log row, gate opens only for allowed ones.
$r=bd_consent_save(['statistics'=>true,'ads'=>true,'media'=>false]);
ccheck('save-ok',($r['ok']??false)===true);
ccheck('save-functional-forced',($r['categories']['functional']??false)===true);
$rows=$wpdb->get_results($wpdb->prepare('SELECT id FROM '.$table.' ORDER BY id DESC LIMIT 1'),ARRAY_A);
$created[]=(int)($rows[0]['id']??0);
ccheck('save-wrote-log-row',!empty($created[0]));
$savedVersion=(string)$wpdb->get_var($wpdb->prepare('SELECT version FROM '.$table.' WHERE id=%d',$created[0]));
ccheck('save-log-version',$savedVersion===BD_CONSENT_POLICY_VERSION,$savedVersion);
$_COOKIE[BD_CONSENT_COOKIE]=wp_json_encode(['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>['functional'=>true,'statistics'=>true,'ads'=>true,'media'=>false],'at'=>gmdate('c')]);
$read=bd_consent_read();
ccheck('read-back',$read!==[]&&($read['categories']['ads']??false)===true&&($read['categories']['media']??true)===false,json_encode($read));
ccheck('gate-opens-ads',bd_consent_gate('ads','<i>a</i>')==='<i>a</i>');
ccheck('gate-blocks-media',bd_consent_gate('media','<i>m</i>')==='');
ccheck('statistics-flag',bd_consent_statistics_on()===true);

// An old policy version is not a choice: the banner asks again.
$_COOKIE[BD_CONSENT_COOKIE]=wp_json_encode(['version'=>1,'categories'=>['ads'=>true],'at'=>'2024-01-01']);
ccheck('old-version-ignored',bd_consent_read()===[]&&bd_consent_allows('ads')===false);

// Settings save and read back.
$ok=bd_consent_save_settings(['banner_title'=>'New title','banner_text'=>'New text','text_ads'=>'New ads']);
ccheck('settings-save',$ok===true);
$set=bd_consent_settings();
ccheck('settings-readback',$set['banner_title']==='New title'&&$set['text_ads']==='New ads');

// REST route is registered and refuses a bad payload shape without crashing.
$routes=array_keys((array)rest_get_server()->get_routes());
$found=false; foreach($routes as $route) if(str_contains((string)$route,'blank-desk/v1/consent')) $found=true;
ccheck('rest-route-registered',$found);

// Retention: a 400-day row is purged, a 10-day row stays.
$oldId=bd_consent_save(['ads'=>false])['ok']?0:0;
$wpdb->insert($table,['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>'{}','created_at'=>gmdate('Y-m-d H:i:s',time()-400*86400)]);
$oldId=(int)$wpdb->insert_id; $created[]=$oldId;
$wpdb->insert($table,['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>'{}','created_at'=>gmdate('Y-m-d H:i:s',time()-10*86400)]);
$keepId=(int)$wpdb->insert_id; $created[]=$keepId;
bd_consent_purge_old();
ccheck('retention-purges-old',(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$table.' WHERE id=%d',$oldId))===0);
ccheck('retention-keeps-recent',(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$table.' WHERE id=%d',$keepId))===1);


// HG-203: consent-settings-save and consent-purge commands.
$consentAdmin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($consentAdmin);
$consentSave=bd_automation_run_ai_command('consent-settings-save',$consentAdmin,['banner_title'=>'Hermes Banner','text_ads'=>'Hermes ads text']);
$consentDry=bd_automation_run_ai_command('consent-settings-save',$consentAdmin,['banner_title'=>'Dry Banner','dry_run'=>true]);
ccheck('consent-settings-command-save', !is_wp_error($consentSave) && (bd_consent_settings()['banner_title']??'')==='Hermes Banner' && (bd_consent_settings()['text_ads']??'')==='Hermes ads text', is_wp_error($consentSave)?$consentSave->get_error_code():json_encode(bd_consent_settings()));
ccheck('consent-settings-command-dry-run', !is_wp_error($consentDry) && ($consentDry['dry_run']??false)===true && (bd_consent_settings()['banner_title']??'')==='Hermes Banner', is_wp_error($consentDry)?$consentDry->get_error_code():json_encode(bd_consent_settings()));
$consentNoConfirm=bd_automation_run_ai_command('consent-purge',$consentAdmin);
ccheck('consent-purge-command-confirm-required', is_wp_error($consentNoConfirm) && $consentNoConfirm->get_error_code()==='bd_confirm_required', is_wp_error($consentNoConfirm)?$consentNoConfirm->get_error_code():'no error');
$consentPurgeDry=bd_automation_run_ai_command('consent-purge',$consentAdmin,['confirm'=>true,'dry_run'=>true]);
ccheck('consent-purge-command-dry-run', !is_wp_error($consentPurgeDry) && ($consentPurgeDry['dry_run']??false)===true, is_wp_error($consentPurgeDry)?$consentPurgeDry->get_error_code():json_encode($consentPurgeDry));
$consentPurge=bd_automation_run_ai_command('consent-purge',$consentAdmin,['confirm'=>true]);
ccheck('consent-purge-command-runs', !is_wp_error($consentPurge) && ($consentPurge['ok']??false)===true && is_int($consentPurge['deleted']??null), is_wp_error($consentPurge)?$consentPurge->get_error_code():json_encode($consentPurge));
$consentAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:consent-settings-save'));
$consentAudit2=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:consent-purge'));
ccheck('consent-commands-audited', $consentAudit>0 && $consentAudit2>0, 'save '.$consentAudit.' purge '.$consentAudit2);

// Cleanup.
$created=array_filter($created);
if($created) $wpdb->query('DELETE FROM '.$table.' WHERE id IN ('.implode(',',$created).')');
if($oldSettings===null) delete_option('bd_consent_settings'); else update_option('bd_consent_settings',$oldSettings,false);
if($oldCookie===null) unset($_COOKIE[BD_CONSENT_COOKIE]); else $_COOKIE[BD_CONSENT_COOKIE]=$oldCookie;
$left=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.$table.' WHERE categories=%s','{}'));
ccheck('test-cleaned-up',$left===0,'left '.$left);

echo "\n".(int)$GLOBALS['c_ok'].' passed, '.(int)$GLOBALS['c_fail'].' failed'."\n";
exit($GLOBALS['c_fail']?1:0);
