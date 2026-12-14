<?php
/**
 * Desk doctor. One page of PASS / FAIL / WARN / INFO lines for a live desk.
 * Run: wp eval-file wp-content/plugins/blank-desk-core/install/doctor.php --allow-root
 * Exit code 1 when any check FAILs, else 0. WARN and INFO never fail.
 * Security checks: salts source, no fixed salt, audit write, default admin password.
 */
$GLOBALS['d_fail']=0;
function dchk(string $name,string $status,string $detail=''): void {
    if($status==='FAIL') $GLOBALS['d_fail']++;
    echo $status.' '.$name.($detail!==''?' ('.$detail.')':'')."\n";
}
global $wpdb;

dchk('PHP >= 8.2',version_compare(PHP_VERSION,'8.2','>=')?'PASS':'FAIL',PHP_VERSION);
dchk('WordPress installed',is_blog_installed()?'PASS':'FAIL',(string)get_bloginfo('url'));

// The package is declared once, in bd_plugin_dirs(). Every plugin it names must be on disk and active, and a
// blank-desk-* folder that the package does not name is a FAIL: that is how an untracked plugin shows up.
$pkg=function_exists('bd_plugin_dirs')?bd_plugin_dirs():[];
foreach($pkg as $p){
    dchk('plugin '.$p.' present',is_dir(WP_PLUGIN_DIR.'/'.$p)?'PASS':'FAIL',$p);
    dchk('plugin '.$p.' active',in_array($p,array_map('dirname',(array)get_option('active_plugins',[])),true)?'PASS':'FAIL');
}
if(function_exists('bd_plugin_dirs_untracked')){
    $un=bd_plugin_dirs_untracked();
    $onDisk=[]; foreach((array)glob(WP_PLUGIN_DIR.'/blank-desk-*',GLOB_ONLYDIR) as $d) $onDisk[]=basename($d);
    dchk('plugin package complete',$pkg!==[]&&$un===[]&&count($onDisk)===count($pkg)?'PASS':'FAIL',count($onDisk).' on disk, '.count($pkg).' in the package'.($un?', untracked: '.implode(', ',$un):''));
} else dchk('plugin package complete','FAIL','bd_plugin_dirs_untracked missing');
foreach(['bd_jobs','bd_newsletter','bd_idempotency','bd_story_meta','bd_audit'] as $t){
    $shown=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->prefix.$t));
    dchk('table '.$t,$shown===$wpdb->prefix.$t?'PASS':'FAIL');
}
// Audit writes (BD-401): a probe row proves the table takes a write. A failure leaves
// option bd_audit_last_error, which is what the Health screen shows.
if(function_exists('bd_audit')){
    $ok=bd_audit(0,'doctor','probe','ok');
    $aerr=get_option('bd_audit_last_error',null);
    if($ok) dchk('audit write ok','PASS','probe row written');
    else dchk('audit write ok','FAIL',is_array($aerr)?(($aerr['at']??'?').' '.substr((string)($aerr['error']??''),0,120)):'insert failed, no error recorded');
} else dchk('audit write ok','FAIL','bd_audit() missing');
$ed=get_option('bd_editions',[]);
dchk('editions seeded',is_array($ed)&&$ed!==[]?'PASS':'FAIL',is_array($ed)?count($ed).' desks':'none');

// Release upgrade path: schema at target, no pending migration, versions stamped.
if(function_exists('bd_migrate_status')){
    $ms=bd_migrate_status();
    $labels=array_map(fn($p)=>'v'.$p['version'].' '.$p['label'],$ms['pending']);
    dchk('schema at target',$ms['pending_count']===0?'PASS':'FAIL','schema '.$ms['current'].' of '.$ms['target'].($ms['pending_count']?', pending: '.implode('; ',$labels):''));
} else dchk('schema at target','FAIL','bd_migrate_status missing');
if(function_exists('bd_versions_current')){
    $now=bd_versions_current(); $was=bd_versions_stamped();
    $drift=[];
    foreach($now as $dir=>$v){ if((string)($was[$dir]??'')!==$v) $drift[]=$dir.' '.($was[$dir]??'unstamped').'->'.$v; }
    $want=function_exists('bd_plugin_dirs_present')?count(bd_plugin_dirs_present()):count($now);
    dchk('plugin versions stamped',$drift===[]&&$want>0&&count($now)===$want?'PASS':'FAIL',count($now).'/'.$want.' recorded'.($drift?', changed: '.implode(', ',$drift):''));
    dchk('plugin versions',($drift===[])&&($now!==[])?'INFO':'WARN',implode(' ',$now));
} else dchk('plugin versions stamped','FAIL','bd_versions_current missing');

// Suite version (BD-709): one number for the package of plugins, stamped on the desk.
$sv=defined('BD_SUITE_VERSION')?BD_SUITE_VERSION:'';
$svStored=(string)get_option('bd_suite_version','');
dchk('suite version',$sv!==''&&$sv===$svStored?'PASS':'WARN',$sv!==''?($sv.' (stamped '.($svStored?:'none').')'):'BD_SUITE_VERSION not defined');

// Hermes AI setup: the command map, the AI route, the service identity and the health payload.
if(function_exists('bd_ai_commands')){
    $cmds=bd_ai_commands();
    dchk('hermes ai commands',$cmds!==[]?'PASS':'FAIL',$cmds===[]?'none mapped':count($cmds).': '.implode(', ',array_keys($cmds)));
} else dchk('hermes ai commands','FAIL','bd_ai_commands() missing');
$aiRoute=''; foreach(array_keys((array)rest_get_server()->get_routes()) as $r){ if(str_contains((string)$r,'/blank-desk/v1/ai/')){ $aiRoute=(string)$r; break; } }
dchk('hermes ai route',$aiRoute!==''?'PASS':'FAIL',$aiRoute?:'no /ai/ route registered');
$hsvc=get_user_by('login','hermes.service');
$hok=$hsvc instanceof WP_User && function_exists('bd_has_service') && bd_has_service((int)$hsvc->ID);
dchk('hermes service identity',$hok?'PASS':'WARN',$hsvc instanceof WP_User?('user '.(int)$hsvc->ID.($hok?' with the hermes role':' without a hermes membership')):'no hermes.service user');
if(function_exists('bd_upgrade_log')){
    $log=bd_upgrade_log(5);
    if($log===[]) dchk('upgrade log','INFO','no entries yet');
    else { $last=$log[0]; dchk('upgrade log','PASS',count($log).' recent, last '.$last['event'].' v'.(int)$last['schema'].' at '.gmdate('Y-m-d H:i',$last['at']).' UTC'); }
} else dchk('upgrade log','WARN','bd_upgrade_log missing');

// WordPress salts must be per install (BD-401). A derived fallback or a shared value is a FAIL.
$bd_key_names=['AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT'];
$bd_key_vals=[];$bd_empty=[];
foreach($bd_key_names as $k){ $v=defined($k)?(string)constant($k):''; $bd_key_vals[$k]=$v; if($v==='') $bd_empty[]=$k; }
dchk('WordPress salts set',$bd_empty?'FAIL':'PASS',$bd_empty?implode(',',$bd_empty):count($bd_key_names).' keys');
$bd_src=defined('BD_WP_KEYS_SOURCE')?(string)BD_WP_KEYS_SOURCE:'';
// env or file passes; derived is a FAIL (BD-401); '' means a wp-config not written by this
// project, so the source is unknown here and the line is INFO, not a guess.
dchk('WordPress salts per install',$bd_src==='derived'?'FAIL':($bd_src===''?'INFO':'PASS'),$bd_src==='derived'?'derived fallback: cookies are weak. Set WORDPRESS_* keys or keep wp-content/bd-keys.php':($bd_src===''?'source unknown (wp-config not from this project): check by hand':'source '.$bd_src));
dchk('WordPress salts unique',count($bd_key_vals)-count(array_unique($bd_key_vals))===0?'PASS':'FAIL',(count($bd_key_vals)-count(array_unique($bd_key_vals))).' duplicate value(s)');
$bd_old=['85a0c6f36167dfdd77f3d438de7a45b1170ed610','c0d7c08896e462af852c9e9b864399b4199cde7b','3c7e1ef6ff11b0354f47424c4ae496db82d75d02','ac46d089cb59c7efcea71eefe57261450449bba6','65057b10bb46126ccf5689ccf9bedf171f080783','2e7dd3b8bb608e4f225ea88de3377521f6a45bee','424a209fbb1a5017da8b4681c94a69c26a98d3a9','c369044fa8dec989c075e94e4f9ebef1d383c580'];
$bd_shared=array_intersect($bd_key_vals,$bd_old);
dchk('no shared fixed salt',$bd_shared?'FAIL':'PASS',$bd_shared?implode(',',array_keys($bd_shared)):'');

// Local default passwords (BD-103 S5). The dev install scripts use these; a live site must not.
// WARN on a local or development site, so the install path still prints DOCTOR_OK. FAIL elsewhere.
$bd_defaults=['local_test_only','local_only','freshpass','root','password','admin','changeme'];
$bd_weak=[];
foreach(get_users(['role'=>'administrator','number'=>-1]) as $u){
    foreach($bd_defaults as $p){ if(wp_check_password($p,$u->user_pass,$u->ID)){ $bd_weak[]=$u->user_login; break; } }
}
$bd_local=in_array(wp_get_environment_type(),['local','development'],true)||in_array((string)parse_url(home_url(),PHP_URL_HOST),['127.0.0.1','localhost','::1'],true);
dchk('no default admin password',$bd_weak?($bd_local?'WARN':'FAIL'):'PASS',$bd_weak?('change it for: '.implode(', ',$bd_weak).($bd_local?' (local site: WARN)':'')):'matches no local default');

// Test data a sweep left behind (BD-605). WARN while test rows stay; the cleaner removes them.
$bd_td_file=__DIR__.'/clean-test-data.php';
if(is_file($bd_td_file)&&!function_exists('bd_test_data_counts')){ if(!defined('BD_TEST_DATA_LIB')) define('BD_TEST_DATA_LIB',true); require_once $bd_td_file; }
if(function_exists('bd_test_data_counts')){
    $td=bd_test_data_counts(); $tdn=array_sum($td);
    dchk('test data clean',$tdn===0?'PASS':'WARN',$tdn===0?'no test rows':$tdn.' test row(s): '.implode(', ',array_map(fn($k,$v)=>$k.' '.$v,array_keys($td),$td)).' (run clean-test-data.php)');
} else dchk('test data clean','WARN','clean-test-data.php missing');

// Mail: transport config and reachability.
if(function_exists('bd_mail_config')){
    $c=bd_mail_config();
    if($c['host']==='') dchk('mail transport','INFO','no SMTP host set (dev catcher or BD_SMTP_HOST)');
    else {
        $s=@fsockopen($c['host'],(int)$c['port'],$err,$estr,3);
        dchk('mail transport',$s?'PASS':'FAIL',$c['host'].':'.$c['port']);
        if($s) fclose($s);
        // Probe: send one mail and look for it in the catcher API.
        $probe='doctor.probe.'.(int)time().'@example.invalid';
        $r=bd_mail_send($probe,'Desk doctor probe','Probe mail from scripts/doctor.php.','');
        $found=false;
        if($r['ok']){
            $body=wp_remote_get('http://'.preg_replace('/^https?:\/\//','',(string)$c['host']).':8025/api/v1/messages');
            if(!is_wp_error($body)){
                $d=json_decode(wp_remote_retrieve_body($body),true);
                foreach((array)($d['messages']??[]) as $m){
                    foreach((array)($m['To']??[]) as $t) if(($t['Address']??'')===$probe){ $found=true; break 2; }
                }
            }
        }
        dchk('mail delivered to catcher',$found?'PASS':'FAIL',$probe);
    }
    dchk('last mail sent',get_option('bd_last_mail_at')?'PASS':'INFO','none yet');
} else dchk('mail transport','FAIL','bd_mail_config missing');

// Cron: no Blank Desk WP-Cron event, and the real runner works the queue.
$bad=[];
foreach((array)_get_cron_array() as $hooks) foreach((array)$hooks as $hook=>$evs) if(str_starts_with((string)$hook,'bd_')&&$hook!=='wp_scheduled_delete') $bad[]=(string)$hook;
dchk('no Blank Desk WP-Cron event',$bad?'WARN':'PASS',$bad?implode(',',array_unique($bad)):'');
if(function_exists('bd_queue_job')&&function_exists('bd_cron_run')){
    $id=bd_queue_job('webhook','doctor_probe',['provider'=>'doctor_probe']);
    bd_cron_run(5);
    $r=$wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$id),ARRAY_A);
    dchk('cron runner works the queue',$r&&$r['status']==='done'?'PASS':'FAIL','job '.$id);
    // The probe is our own row, not desk data. Remove it, so the test-data line below stays true.
    $wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$id]);
} else dchk('cron runner works the queue','FAIL','bd_cron_run missing');
dchk('cron last run',get_option('bd_cron_last_run')?'PASS':'WARN');
if(function_exists('bd_job_health')){
    $worst=null;
    foreach(bd_job_health() as $r) if(($r['oldest_age_minutes']??0)>($worst??0)) $worst=(int)$r['oldest_age_minutes'];
    dchk('oldest queue age','INFO',($worst===null||$worst===0)?'empty queue':$worst.' min');
}

// Webhook and REST health.
$admin=get_users(['role'=>'administrator','number'=>1]);
if($admin){ wp_set_current_user($admin[0]->ID); }
$preq=new WP_REST_Request('POST','/blank-desk/v1/webhooks/stripe'); $preq->set_body('{}'); $preq->set_header('Content-Type','application/json');
$resp=rest_do_request($preq);
dchk('webhook route alive',$resp->get_status()===503?'PASS':'WARN','status '.$resp->get_status().' (503 = not configured, route is there)');
$resp=rest_do_request('/blank-desk/v1/health');
dchk('REST health',($resp->get_status()===200&&$admin)?'PASS':'WARN','status '.$resp->get_status());

// Pretty REST URL over real HTTP, same path a browser and Stripe docs use.
// 401 on an authenticated route means the rewrite works; 404 means it does not.
// BD_SITE_PROBE lets the check run from a build container that cannot reach
// the site's public port: it connects to the web container by name, and sends
// the site's own Host header so WordPress does not redirect.
$home=home_url('/');
$probe_base=getenv('BD_SITE_PROBE'); $probe_base=($probe_base===false||$probe_base==='')?$home:rtrim($probe_base,'/').'/';
$home_host=(string)parse_url($home,PHP_URL_HOST).(parse_url($home,PHP_URL_PORT)?':'.parse_url($home,PHP_URL_PORT):'');
$probe_host=(string)parse_url($probe_base,PHP_URL_HOST).(parse_url($probe_base,PHP_URL_PORT)?':'.parse_url($probe_base,PHP_URL_PORT):'');
$hdr=($home_host!==$probe_host&&$home_host!=='')?['Host'=>$home_host]:[];
$okcodes=[200,301,302,401,403];
$pretty=wp_remote_get($probe_base.'wp-json/blank-desk/v1/health',['timeout'=>10,'headers'=>$hdr,'redirection'=>0]);
$ps=is_wp_error($pretty)?0:(int)wp_remote_retrieve_response_code($pretty);
dchk('pretty /wp-json/ reachable',in_array($ps,$okcodes,true)?'PASS':'FAIL',is_wp_error($pretty)?$pretty->get_error_message():'status '.$ps.($ps===404?' (404: rewrite missing, check AllowOverride and .htaccess)':''));
$ping=wp_remote_get($probe_base.'wp-json/',['timeout'=>10,'headers'=>$hdr,'redirection'=>0]);
$qs=is_wp_error($ping)?0:(int)wp_remote_retrieve_response_code($ping);
dchk('pretty /wp-json/ index',in_array($qs,$okcodes,true)?'PASS':'FAIL',is_wp_error($ping)?$ping->get_error_message():'status '.$qs);

// Stripe: informational only. Never required.
$cfg=function_exists('bd_stripe_config')?bd_stripe_config():null;
$misc=function_exists('bd_stripe_misconfigured')?bd_stripe_misconfigured():'';
$sec=$cfg?$cfg['webhook_secret']:'';
// Shape check runs even when Stripe is empty: unset is INFO, wrong prefix is FAIL.
dchk('webhook secret shape',$sec===''?'INFO':(str_starts_with($sec,'whsec_')?'PASS':'FAIL'),$sec===''?'not set (webhook answers 503)':(str_starts_with($sec,'whsec_')?'whsec_... set':'must start with whsec_'));
if(!$cfg||($cfg['secret_key']===''&&$cfg['webhook_secret']==='')) dchk('Stripe','INFO','not configured (webhook will answer 503)');
elseif($misc==='live_key_in_test_mode') dchk('Stripe','FAIL','live key in test mode');
else dchk('Stripe','PASS','mode '.$cfg['mode']);

echo $GLOBALS['d_fail']?("\nDOCTOR_FAIL\n"):("\nDOCTOR_OK\n");
exit($GLOBALS['d_fail']?1:0);
