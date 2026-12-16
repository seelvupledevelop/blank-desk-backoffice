<?php
/**
 * Live checks for StatDesk. Run:
 * wp eval-file wp-content/plugins/blank-desk-statdesk/tests/live-statdesk.php --allow-root
 * Uses the consent cookie directly. Every row the test writes is deleted at the end.
 */
defined('ABSPATH')||exit;
$GLOBALS['sd_ok']=0; $GLOBALS['sd_fail']=0;
function sdcheck(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'sd_ok':'sd_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
global $wpdb;
$geo=bd_statdesk_geo_table(); $heat=bd_statdesk_heat_table();
$oldCookie=$_COOKIE[BD_CONSENT_COOKIE]??null;
$oldServerCf=$_SERVER['HTTP_CF_IPCOUNTRY']??null;

sdcheck('geo-table-exists',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$geo))===$geo);
sdcheck('heat-table-exists',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$heat))===$heat);
$geoCols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $geo"));
$heatCols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $heat"));
sdcheck('geo-columns',!array_diff(['country','desk','language','day','views'],$geoCols),implode(',',$geoCols));
sdcheck('heat-columns',!array_diff(['day','hour','views'],$heatCols),implode(',',$heatCols));
$personal=array_filter(array_merge($geoCols,$heatCols),fn($c)=>preg_match('/ip|user|cookie|agent|session|url/i',$c));
sdcheck('no-personal-columns',$personal===[]);
$uniq=(string)$wpdb->get_var("SHOW INDEX FROM $geo WHERE Key_name='geo_day'");
sdcheck('geo-unique-key',$uniq!=='');
$uniq2=(string)$wpdb->get_var("SHOW INDEX FROM $heat WHERE Key_name='heat_day_hour'");
sdcheck('heat-unique-key',$uniq2!=='');

sdcheck('country-normalise',bd_statdesk_country_code('it')==='IT'&&bd_statdesk_country_code('Italy')==='ZZ'&&bd_statdesk_country_code('')==='ZZ');

// --- No consent: fail closed, nothing written, endpoint refuses ---
unset($_COOKIE[BD_CONSENT_COOKIE]);
sdcheck('no-consent-deny',bd_statdesk_consent_ok()===false);
$beforeG=(int)$wpdb->get_var("SELECT COUNT(*) FROM $geo");
$r=bd_statdesk_record('IT','rome','it');
sdcheck('no-consent-no-write',$r===false&&(int)$wpdb->get_var("SELECT COUNT(*) FROM $geo")===$beforeG);

$req=new WP_REST_Request('POST','/blank-desk/v1/statdesk/hit');
$req->set_header('Content-Type','application/json');
$req->set_body(wp_json_encode(['desk'=>'rome','language'=>'it','nonce'=>wp_create_nonce('bd_statdesk_hit')]));
$resp=rest_do_request($req);
sdcheck('beacon-refuses-without-consent',$resp->get_status()===403,'status '.$resp->get_status());
sdcheck('beacon-refusal-wrote-nothing',(int)$wpdb->get_var("SELECT COUNT(*) FROM $geo")===$beforeG);

// --- With statistics consent: record works ---
$consent=['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>['functional'=>true,'statistics'=>true,'ads'=>false,'media'=>false],'at'=>gmdate('c')];
$_COOKIE[BD_CONSENT_COOKIE]=wp_json_encode($consent);
sdcheck('consent-allow',bd_statdesk_consent_ok()===true);

$day=current_time('Y-m-d'); $hour=(int)current_time('G');
$baseGeo=(int)$wpdb->get_var($wpdb->prepare("SELECT views FROM $geo WHERE country=%s AND desk=%s AND language=%s AND day=%s",'IT','','',$day));
$baseHeat=(int)$wpdb->get_var($wpdb->prepare("SELECT views FROM $heat WHERE day=%s AND hour=%d",$day,$hour));
$ok1=bd_statdesk_record('IT','rome','it',$day,$hour);
$ok2=bd_statdesk_record('it','rome','it',$day,$hour);
sdcheck('consent-record-ok',$ok1&&$ok2);
$geoRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $geo WHERE country=%s AND desk=%s AND language=%s AND day=%s",'IT','','',$day),ARRAY_A);
$heatRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM $heat WHERE day=%s AND hour=%d",$day,$hour),ARRAY_A);
sdcheck('geo-row-counts',(int)($geoRow['views']??0)===$baseGeo+2,'views '.(int)($geoRow['views']??0));
// Default data level is 'minimal', so no heat row is written.
sdcheck('heat-row-not-written',!$heatRow||(int)($heatRow['views']??0)===$baseHeat,'views '.(int)($heatRow['views']??0));

// Beacon writes with consent; country comes from the server lookup filter.
$baseFr=(int)$wpdb->get_var($wpdb->prepare("SELECT views FROM $geo WHERE country=%s AND desk=%s AND language=%s AND day=%s",'FR','','',$day));
add_filter('bd_statdesk_country',fn($c,$ip)=>'FR',10,2);
$req2=new WP_REST_Request('POST','/blank-desk/v1/statdesk/hit');
$req2->set_header('Content-Type','application/json');
$req2->set_body(wp_json_encode(['desk'=>'rome','language'=>'it','nonce'=>wp_create_nonce('bd_statdesk_hit')]));
$resp2=rest_do_request($req2);
$fr=(int)$wpdb->get_var($wpdb->prepare("SELECT views FROM $geo WHERE country=%s AND desk=%s AND language=%s AND day=%s",'FR','','',$day));
sdcheck('beacon-writes-with-consent',$resp2->get_status()===200&&$fr===$baseFr+1,'status '.$resp2->get_status().' fr '.$fr);
remove_all_filters('bd_statdesk_country');

// --- Totals and REST access ---
$t=bd_statdesk_totals($day,$day);
sdcheck('totals-shape',isset($t['total'],$t['countries'],$t['desks'],$t['languages'],$t['days'],$t['heat'])&&(int)$t['total']>=3,'total '.(int)$t['total']);
sdcheck('totals-country',isset($t['countries']['IT'],$t['countries']['FR']));
sdcheck('totals-desk',isset($t['desks']['']));
sdcheck('totals-language',isset($t['languages']['']));
$tRome=bd_statdesk_totals($day,$day,'');
sdcheck('totals-desk-filter',(int)$tRome['total']>=3);
$tOther=bd_statdesk_totals($day,$day,'brussels');
sdcheck('totals-other-desk-empty',(int)$tOther['total']===0);

$admin=get_users(['role'=>'administrator','number'=>1]);
$oldUser=get_current_user_id();
wp_set_current_user(0);
$get=new WP_REST_Request('GET','/blank-desk/v1/statdesk');
$get->set_param('from',$day); $get->set_param('to',$day);
$r403=rest_do_request($get);
sdcheck('rest-totals-refused-guest',in_array($r403->get_status(),[401,403],true),'status '.$r403->get_status());
if($admin){
    wp_set_current_user($admin[0]->ID);
    $r200=rest_do_request($get);
    $data=$r200->get_data();
    sdcheck('rest-totals-200-admin',$r200->get_status()===200&&isset($data['countries']['IT']),'status '.$r200->get_status());
}
wp_set_current_user($oldUser);

// --- Retention: 120-day rows are purged, 10-day rows stay ---
$oldDay=gmdate('Y-m-d',strtotime($day.' 00:00:00 UTC')-120*86400);
$keepDay=gmdate('Y-m-d',strtotime($day.' 00:00:00 UTC')-10*86400);
$wpdb->query($wpdb->prepare("DELETE FROM $geo WHERE day IN (%s,%s)",$oldDay,$keepDay));
$wpdb->query($wpdb->prepare("DELETE FROM $heat WHERE day IN (%s,%s)",$oldDay,$keepDay));
$wpdb->insert($geo,['country'=>'IT','desk'=>'rome','language'=>'it','day'=>$oldDay,'views'=>9]);
$wpdb->insert($heat,['day'=>$oldDay,'hour'=>3,'views'=>9]);
$wpdb->insert($geo,['country'=>'IT','desk'=>'rome','language'=>'it','day'=>$keepDay,'views'=>4]);
$wpdb->insert($heat,['day'=>$keepDay,'hour'=>3,'views'=>4]);
$purged=bd_statdesk_purge_old($day);
sdcheck('retention-purges-old',$purged>=2&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $geo WHERE day=%s",$oldDay))===0&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $heat WHERE day=%s",$oldDay))===0);
sdcheck('retention-keeps-recent',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $geo WHERE day=%s",$keepDay))===1&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $heat WHERE day=%s",$keepDay))===1);

// --- Gate HTML helper and uninstall guard ---
sdcheck('gate-passes-script-with-consent',bd_consent_gate('statistics','<script></script>')==='<script></script>');
sdcheck('uninstall-guarded',is_file(dirname(__DIR__).'/uninstall.php')&&str_contains((string)file_get_contents(dirname(__DIR__).'/uninstall.php'),"defined('WP_UNINSTALL_PLUGIN')"));


// HG-215: statdesk-refresh command.
$statAdmin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($statAdmin);
$oldStatCache=get_option('bd_statdesk_cache',null);
update_option('bd_statdesk_cache',['sentinel'=>1],false);
$statDry=bd_automation_run_ai_command('statdesk-refresh',$statAdmin,['days'=>7,'dry_run'=>true]);
sdcheck('statdesk-command-dry-run', !is_wp_error($statDry) && ($statDry['dry_run']??false)===true && (get_option('bd_statdesk_cache')['sentinel']??0)===1, is_wp_error($statDry)?$statDry->get_error_code():json_encode(get_option('bd_statdesk_cache')));
$statCmd=bd_automation_run_ai_command('statdesk-refresh',$statAdmin,['days'=>7]);
$statCache=get_option('bd_statdesk_cache',[]);
sdcheck('statdesk-command-refresh', !is_wp_error($statCmd) && ($statCmd['ok']??false)===true && isset($statCache['total'],$statCache['generated_at']) && !isset($statCache['sentinel']), is_wp_error($statCmd)?$statCmd->get_error_code():json_encode($statCache));
$statAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:statdesk-refresh'));
sdcheck('statdesk-command-audited', $statAudit>0, 'rows='.$statAudit);
if($oldStatCache===null) delete_option('bd_statdesk_cache'); else update_option('bd_statdesk_cache',$oldStatCache,false);

// Cleanup: restore or delete only the rows this test touched.
if($baseGeo===0) $wpdb->query($wpdb->prepare("DELETE FROM $geo WHERE country=%s AND desk=%s AND language=%s AND day=%s",'IT','','',$day));
else $wpdb->query($wpdb->prepare("UPDATE $geo SET views=%d WHERE country=%s AND desk=%s AND language=%s AND day=%s",$baseGeo,'IT','','',$day));
if($baseFr===0) $wpdb->query($wpdb->prepare("DELETE FROM $geo WHERE country=%s AND desk=%s AND language=%s AND day=%s",'FR','','',$day));
else $wpdb->query($wpdb->prepare("UPDATE $geo SET views=%d WHERE country=%s AND desk=%s AND language=%s AND day=%s",$baseFr,'FR','','',$day));
if($baseHeat===0) $wpdb->query($wpdb->prepare("DELETE FROM $heat WHERE day=%s AND hour=%d",$day,$hour));
else $wpdb->query($wpdb->prepare("UPDATE $heat SET views=%d WHERE day=%s AND hour=%d",$baseHeat,$day,$hour));
$wpdb->query($wpdb->prepare("DELETE FROM $geo WHERE day IN (%s,%s) AND country=%s AND desk=%s AND language=%s",$oldDay,$keepDay,'IT','rome','it'));
$wpdb->query($wpdb->prepare("DELETE FROM $heat WHERE day IN (%s,%s) AND hour=%d",$oldDay,$keepDay,3));
if($oldCookie===null) unset($_COOKIE[BD_CONSENT_COOKIE]); else $_COOKIE[BD_CONSENT_COOKIE]=$oldCookie;
if($oldServerCf===null) unset($_SERVER['HTTP_CF_IPCOUNTRY']); else $_SERVER['HTTP_CF_IPCOUNTRY']=$oldServerCf;
$left=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $geo WHERE day IN (%s,%s)",$oldDay,$keepDay));
$leftHeat=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $heat WHERE day IN (%s,%s)",$oldDay,$keepDay));
sdcheck('test-cleaned-up',$left===0&&$leftHeat===0,'geo '.$left.' heat '.$leftHeat);

echo "\n".(int)$GLOBALS['sd_ok'].' passed, '.(int)$GLOBALS['sd_fail'].' failed'."\n";
exit($GLOBALS['sd_fail']?1:0);
