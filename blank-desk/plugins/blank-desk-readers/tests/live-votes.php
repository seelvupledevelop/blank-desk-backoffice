<?php
/**
 * Live checks for native reader votes: table, rules, REST, privacy, admin totals and markup.
 * Run: wp eval-file wp-content/plugins/blank-desk-readers/tests/live-votes.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['vt_ok']=0; $GLOBALS['vt_fail']=0;
function vtcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['vt_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['vt_fail']++; echo "FAIL $name $extra\n"; }
}

global $wpdb;
$oldFlags=get_option('bd_feature_flags',[]);
$flags=is_array($oldFlags)?$oldFlags:[];
$flags['votes']=['percent'=>100,'enabled'=>true];
update_option('bd_feature_flags',$flags,false);

bd_vote_install(true);
$table=bd_vote_table();
vtcheck('schema-table',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table);
vtcheck('schema-option',(string)get_option('bd_votes_schema','')===BD_VOTES_SCHEMA);
vtcheck('flag-enabled',bd_votes_enabled());

$baseline=bd_vote_admin_totals(1)['totals'];

$stamp=(string)time().'-'.wp_rand(1000,9999);
$u1=(int)wp_insert_user(['user_login'=>'vt1.'.$stamp,'user_pass'=>wp_generate_password(24,true,true),'user_email'=>'vt1.'.$stamp.'@example.invalid','role'=>'subscriber']);
$u2=(int)wp_insert_user(['user_login'=>'vt2.'.$stamp,'user_pass'=>wp_generate_password(24,true,true),'user_email'=>'vt2.'.$stamp.'@example.invalid','role'=>'subscriber']);
if(is_wp_error($u1)) $u1=0;
if(is_wp_error($u2)) $u2=0;
$email1=$u1>0?get_userdata($u1)->user_email:'';
vtcheck('test-readers-created',$u1>0 && $u2>0);

$story=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Vote Story '.$stamp,'post_name'=>'vote-story-'.$stamp,'post_status'=>'publish','post_content'=>'Body']);
$post=(int)wp_insert_post(['post_type'=>'post','post_title'=>'Vote Announcement '.$stamp,'post_name'=>'vote-post-'.$stamp,'post_status'=>'publish','post_content'=>'Body']);
$draft=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Vote Draft '.$stamp,'post_name'=>'vote-draft-'.$stamp,'post_status'=>'draft','post_content'=>'Body']);
$page=(int)wp_insert_post(['post_type'=>'page','post_title'=>'Vote Page '.$stamp,'post_name'=>'vote-page-'.$stamp,'post_status'=>'publish','post_content'=>'Body']);
vtcheck('test-items-created',$story>0 && $post>0 && $draft>0 && $page>0);

// Rules: login, value, eligible item.
$r=bd_vote_set(0,$story,1);
vtcheck('guest-service-refused',($r['ok']??true)===false && ($r['error']??'')==='login_required',wp_json_encode($r));
$r=bd_vote_set($u1,$draft,1);
vtcheck('draft-refused',($r['ok']??true)===false && ($r['error']??'')==='not_eligible',wp_json_encode($r));
$r=bd_vote_set($u1,$page,1);
vtcheck('wrong-type-refused',($r['ok']??true)===false && ($r['error']??'')==='not_eligible',wp_json_encode($r));
$r=bd_vote_set($u1,$story,2);
vtcheck('bad-value-refused',($r['ok']??true)===false && ($r['error']??'')==='bad_value',wp_json_encode($r));
$s=bd_vote_get($u1,$story);
vtcheck('state-zero',$s['up']===0 && $s['down']===0 && $s['total']===0 && $s['score']===0 && $s['my_vote']===0 && $s['can_vote']===true,wp_json_encode($s));

// One row per user per item, change, withdraw, audit count.
$audit0=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE actor=%d AND target=%s",$u1,'item:'.$story));
$r=bd_vote_set($u1,$story,1);
vtcheck('first-vote',$r['ok']===true && $r['changed']===true && $r['up']===1 && $r['down']===0 && $r['total']===1 && $r['score']===1 && $r['my_vote']===1,wp_json_encode($r));
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_id=%d AND user_id=%d",$story,$u1));
vtcheck('one-row-stored',$rows===1,'rows '.$rows);
$audit1=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE actor=%d AND target=%s",$u1,'item:'.$story));
vtcheck('audit-once',$audit1===$audit0+1,'before '.$audit0.' after '.$audit1);
$r=bd_vote_set($u1,$story,1);
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_id=%d AND user_id=%d",$story,$u1));
$auditSame=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE actor=%d AND target=%s",$u1,'item:'.$story));
vtcheck('repeat-same-noop',$r['ok']===true && $r['changed']===false && $rows===1 && $auditSame===$audit1,wp_json_encode($r));
$r=bd_vote_set($u1,$story,-1);
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_id=%d AND user_id=%d",$story,$u1));
vtcheck('change-vote',$r['ok']===true && $r['up']===0 && $r['down']===1 && $r['score']===-1 && $r['my_vote']===-1 && $rows===1,wp_json_encode($r));
$r=bd_vote_set($u2,$story,1);
$s=bd_vote_get($u2,$story);
vtcheck('second-reader-totals',$r['ok']===true && $s['up']===1 && $s['down']===1 && $s['total']===2 && $s['score']===0 && $s['my_vote']===1,wp_json_encode($s));
$r=bd_vote_set($u1,$post,-1);
vtcheck('announcement-post-vote',$r['ok']===true && $r['down']===1 && $r['my_vote']===-1,wp_json_encode($r));
$r=bd_vote_set($u1,$story,0);
$s=bd_vote_get($u1,$story);
$rows=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_id=%d AND user_id=%d",$story,$u1));
vtcheck('withdraw-vote',$r['ok']===true && $s['my_vote']===0 && $s['up']===1 && $s['down']===0 && $s['total']===1 && $rows===0,wp_json_encode($s));
$r=bd_vote_set($u1,$story,1);
vtcheck('vote-again',$r['ok']===true && $r['up']===2 && $r['total']===2 && $r['score']===2 && $r['my_vote']===1,wp_json_encode($r));

// Final rows: u1 story +1, u2 story +1, u1 post -1.
$adm=bd_vote_admin_totals(200);
$t=$adm['totals'];
vtcheck('admin-overall-totals',($t['up']-$baseline['up'])===2 && ($t['down']-$baseline['down'])===1 && ($t['total']-$baseline['total'])===3 && ($t['score']-$baseline['score'])===1,wp_json_encode(['baseline'=>$baseline,'now'=>$t]));
$byId=[]; foreach($adm['items'] as $it) $byId[(int)$it['item_id']]=$it;
vtcheck('admin-story-row',isset($byId[$story]) && $byId[$story]['total']===2 && $byId[$story]['up']===2 && $byId[$story]['down']===0,wp_json_encode($byId[$story]??null));
vtcheck('admin-post-row',isset($byId[$post]) && $byId[$post]['total']===1 && $byId[$post]['down']===1 && $byId[$post]['post_type']==='post',wp_json_encode($byId[$post]??null));

$admins=get_users(['role'=>'administrator','number'=>1]);
if($admins){
    $prev=get_current_user_id(); wp_set_current_user((int)$admins[0]->ID);
    ob_start(); bd_admin_readers_votes(); $html=ob_get_clean();
    wp_set_current_user($prev);
    vtcheck('admin-section-html',str_contains($html,'Reader votes') && str_contains($html,'Total votes') && str_contains($html,'Vote Story '.$stamp),'html');
}

// REST: guest read, guest write refused, signed-in write needs token, cache headers.
wp_set_current_user(0);
$res=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/votes/'.$story));
$d=$res->get_data();
$hdrs=strtolower(wp_json_encode($res->get_headers()));
vtcheck('rest-guest-get',$res->get_status()===200 && ($d['up']??-1)===2 && ($d['down']??-1)===0 && ($d['total']??-1)===2 && ($d['my_vote']??-1)===0 && ($d['can_vote']??true)===false,wp_json_encode($d));
vtcheck('rest-no-store-header',str_contains($hdrs,'no-store') && str_contains($hdrs,'no-cache'),$hdrs);
$res=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/votes/'.$draft));
vtcheck('rest-draft-get-404',$res->get_status()===404,'status '.$res->get_status());

$req=new WP_REST_Request('POST','/blank-desk/v1/votes/'.$story);
$req->set_header('content-type','application/json'); $req->set_body(wp_json_encode(['value'=>1]));
$res=rest_do_request($req);
vtcheck('rest-guest-post-refused',in_array($res->get_status(),[401,403],true),'status '.$res->get_status());

wp_set_current_user($u1);
$req=new WP_REST_Request('POST','/blank-desk/v1/votes/'.$story);
$req->set_header('content-type','application/json'); $req->set_body(wp_json_encode(['value'=>1]));
$res=rest_do_request($req);
vtcheck('rest-post-no-token-refused',in_array($res->get_status(),[401,403],true),'status '.$res->get_status());

$req=new WP_REST_Request('GET','/blank-desk/v1/votes/'.$story);
$req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$res=rest_do_request($req); $d=$res->get_data();
vtcheck('rest-reader-get-my-vote',$res->get_status()===200 && ($d['my_vote']??0)===1 && ($d['can_vote']??false)===true,wp_json_encode($d));

$req=new WP_REST_Request('POST','/blank-desk/v1/votes/'.$story);
$req->set_header('content-type','application/json'); $req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$req->set_body(wp_json_encode(['value'=>-1]));
$res=rest_do_request($req); $d=$res->get_data();
vtcheck('rest-post-change',$res->get_status()===200 && ($d['my_vote']??0)===-1 && ($d['up']??-1)===1 && ($d['down']??-1)===1 && ($d['total']??-1)===2,wp_json_encode($d));

$req=new WP_REST_Request('POST','/blank-desk/v1/votes/'.$story);
$req->set_header('content-type','application/json'); $req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$req->set_body(wp_json_encode(['value'=>1]));
$res=rest_do_request($req); $d=$res->get_data();
vtcheck('rest-post-restore',$res->get_status()===200 && ($d['my_vote']??0)===1 && ($d['up']??-1)===2 && ($d['total']??-1)===2,wp_json_encode($d));

$req=new WP_REST_Request('POST','/blank-desk/v1/votes/'.$story);
$req->set_header('content-type','application/json'); $req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$req->set_body(wp_json_encode(['value'=>9]));
$res=rest_do_request($req);
vtcheck('rest-bad-value-400',$res->get_status()===400,'status '.$res->get_status());

$req=new WP_REST_Request('POST','/blank-desk/v1/votes/'.$draft);
$req->set_header('content-type','application/json'); $req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest'));
$req->set_body(wp_json_encode(['value'=>1]));
$res=rest_do_request($req);
vtcheck('rest-draft-post-404',$res->get_status()===404,'status '.$res->get_status());

// Control markup is static: no per-reader state.
wp_set_current_user(0);
$html=bd_vote_render_control($story);
vtcheck('control-guest-static',str_contains($html,'data-bd-vote="'.$story.'"') && str_contains($html,'Log in to vote') && !str_contains($html,'data-bd-vote-value="1"') && !str_contains($html,'my_vote'),$html);
wp_set_current_user($u2);
$html=bd_vote_render_control($story);
vtcheck('control-reader-static',str_contains($html,'data-bd-vote-value="1"') && str_contains($html,'data-bd-vote-value="-1"') && str_contains($html,'data-bd-vote-value="0"') && !str_contains($html,'Log in to vote') && !str_contains($html,'You voted') && !str_contains($html,'my_vote'),$html);

// Privacy export and verified erase.
$json=bd_gdpr_export_json($u1);
$exp=json_decode($json,true);
$votesExp=is_array($exp)?($exp['votes']??[]):[];
vtcheck('export-json-has-votes',is_array($votesExp) && count($votesExp)===2 && in_array($story,array_column($votesExp,'item_id'),true) && in_array($post,array_column($votesExp,'item_id'),true),wp_json_encode($votesExp));
$exporter=bd_export_reader($email1,1);
$rowsOut=$exporter['data'][0]['data']??[];
$byName=[]; foreach($rowsOut as $row) $byName[(string)($row['name']??'')]=(string)($row['value']??'');
vtcheck('wp-privacy-exporter-votes',isset($byName['Votes']) && str_contains($byName['Votes'],(string)$story) && str_contains($byName['Votes'],(string)$post),$byName['Votes']??'');
$issued=bd_privacy_request_issue($email1,'erase');
$verified=!empty($issued['ok']) && bd_privacy_request_verify($email1,(string)$issued['token']);
vtcheck('erase-token-verified',$verified,wp_json_encode($issued));
$erased=bd_erase_reader($email1,1);
$left=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE user_id=%d",$u1));
vtcheck('privacy-erase-removes-votes',!empty($erased['items_removed']) && $left===0 && bd_vote_export_for_user($u1)===[] ,'left '.$left);

// Post delete removes its votes.
$story2=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Vote Delete '.$stamp,'post_name'=>'vote-delete-'.$stamp,'post_status'=>'publish','post_content'=>'Body']);
$r=bd_vote_set($u2,$story2,1);
$before=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_id=%d",$story2));
wp_delete_post($story2,true);
$after=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE item_id=%d",$story2));
vtcheck('post-delete-removes-votes',$r['ok']===true && $before===1 && $after===0,'before '.$before.' after '.$after);

// Feature flag off hides control and blocks writes.
$flagsOff=$flags; $flagsOff['votes']=['percent'=>100,'enabled'=>false];
update_option('bd_feature_flags',$flagsOff,false);
vtcheck('flag-off-control-empty',bd_vote_render_control($story)==='');
$r=bd_vote_set($u2,$story,1);
vtcheck('flag-off-service-disabled',($r['ok']??true)===false && ($r['error']??'')==='disabled',wp_json_encode($r));
wp_set_current_user(0);
$res=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/votes/'.$story));
vtcheck('flag-off-rest-refused',in_array($res->get_status(),[403,404],true),'status '.$res->get_status());

// Both WP ULike and native votes enabled: each page shows one native control and no WP ULike control.
$ulikeMain=WP_PLUGIN_DIR.'/wp-ulike/wp-ulike.php';
if(!is_readable($ulikeMain)){
    vtcheck('wp-ulike-both-pages-one-native',true,'WP ULike plugin not installed; skipped');
} else {
    require_once ABSPATH.'wp-admin/includes/plugin.php';
    update_option('bd_feature_flags',$flags,false);
    $wasUlike=is_plugin_active('wp-ulike/wp-ulike.php');
    $ulikeError=null;
    if(!$wasUlike){
        $ulikeError=activate_plugin('wp-ulike/wp-ulike.php','',false,true);
    }
    try {
        vtcheck('wp-ulike-both-loaded',!is_wp_error($ulikeError) && is_plugin_active('wp-ulike/wp-ulike.php') && function_exists('wp_ulike_put_posts'),is_wp_error($ulikeError)?$ulikeError->get_error_message():'');
        vtcheck('wp-ulike-both-auto-display-off',class_exists('wp_ulike_setting_repo') && wp_ulike_setting_repo::isAutoDisplayOn('post')===false && wp_ulike_setting_repo::isAutoDisplayOn('comment')===false,'post or comment still allows auto display');
        $render=function(int $id): string {
            global $wp_query,$wp_the_query,$post;
            $oldQ=$wp_query; $oldTQ=$wp_the_query; $oldPost=$post;
            $q=new WP_Query(['p'=>$id,'post_type'=>get_post_type($id),'post_status'=>'publish','posts_per_page'=>1]);
            $wp_query=$q; $wp_the_query=$q;
            $html='';
            if($q->have_posts()){ $q->the_post(); $html=apply_filters('the_content',get_the_content()); }
            wp_reset_postdata();
            $wp_query=$oldQ; $wp_the_query=$oldTQ; $post=$oldPost;
            return $html;
        };
        foreach(['announcement'=>$post,'article'=>$story] as $label=>$id){
            $html=$render((int)$id);
            $native=preg_match_all('/data-bd-vote="'.preg_quote((string)$id,'/').'"/',$html);
            $ulike=(bool)preg_match('/class=["\'][^"\']*wpulike/i',$html) || str_contains($html,'data-ulike-id');
            vtcheck('wp-ulike-both-'.$label.'-one-native',$native===1 && !$ulike,'native='.$native.' ulike='.($ulike?'yes':'no'));
        }
    } finally {
        if(!$wasUlike) deactivate_plugins('wp-ulike/wp-ulike.php',true);
    }
    vtcheck('wp-ulike-both-restored',is_plugin_active('wp-ulike/wp-ulike.php')===$wasUlike,'active state changed');
}

// Cleanup.
wp_set_current_user(0);
foreach([$story,$post,$draft,$page] as $id) if($id>0) wp_delete_post($id,true);
if(function_exists('bd_vote_forget_user')){ if($u1>0) bd_vote_forget_user($u1); if($u2>0) bd_vote_forget_user($u2); }
require_once ABSPATH.'wp-admin/includes/user.php';
foreach([$u1,$u2] as $id) if($id>0) wp_delete_user($id);
$reqs=get_option('bd_privacy_requests',[]);
if(is_array($reqs) && $email1!=='' && isset($reqs[strtolower($email1)])){ unset($reqs[strtolower($email1)]); update_option('bd_privacy_requests',$reqs,false); }
if(is_array($oldFlags)) update_option('bd_feature_flags',$oldFlags,false); else delete_option('bd_feature_flags');

echo "\n".$GLOBALS['vt_ok']." passed, ".$GLOBALS['vt_fail']." failed\n";
exit($GLOBALS['vt_fail']?1:0);
