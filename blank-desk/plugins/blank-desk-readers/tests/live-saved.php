<?php
/**
 * Live checks for saved articles, the local-to-Global news mix and the reader REST/UI.
 * Run: wp eval-file wp-content/plugins/blank-desk-readers/tests/live-saved.php --allow-root
 */
$GLOBALS['sv_ok']=0; $GLOBALS['sv_fail']=0;
function svcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['sv_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['sv_fail']++; echo "FAIL $name $extra\n"; }
}
$made=[]; $uid=0;
$login='saved.test.'.time();
$uid=(int)wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(24,true,true),'user_email'=>$login.'@example.invalid','role'=>'subscriber']);
if(is_wp_error($uid)) $uid=0;
svcheck('test-reader-created',$uid>0);

$local=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Saved Rome Story','post_name'=>'saved-rome-'.time(),'post_status'=>'publish','post_content'=>'']);
$glob=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Saved Global Story','post_name'=>'saved-global-'.time(),'post_status'=>'publish','post_content'=>'']);
$made[]=$local; $made[]=$glob;
update_post_meta($local,'bd_edition','rome'); update_post_meta($local,'bd_language','en'); update_post_meta($local,'bd_primary_section','economy');
update_post_meta($glob,'bd_edition','global'); update_post_meta($glob,'bd_language','en'); update_post_meta($glob,'bd_primary_section','economy');

wp_set_current_user(0);
$g=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/saved'));
svcheck('saved-rest-guest-refused',in_array($g->get_status(),[401,403],true),'status '.$g->get_status());

$t1=bd_saved_toggle($uid,$local);
$t2=bd_saved_toggle($uid,$glob);
svcheck('saved-toggle-add',($t1['ok']??false)&&($t1['saved']??false)&&($t2['ok']??false)&&bd_saved_ids($uid)===[$local,$glob],wp_json_encode([$t1,$t2]));
$list=bd_saved_list($uid);
svcheck('saved-list-order',$list[0]['id']===$local && $list[1]['id']===$glob && $list[0]['url']===bd_story_url($local),wp_json_encode($list));
$bad=bd_saved_toggle($uid,9999999);
svcheck('saved-rejects-non-story',($bad['ok']??true)===false);

// Local-to-Global news mix ordering.
bd_prefs_save(['theme'=>'2','language'=>'en','edition'=>'rome','mix'=>'local'],$uid);
svcheck('mix-stored',bd_prefs_for_user($uid)['mix']==='local' && \EclecticEdition\BlankDesk\Prefs::decode((string)($_COOKIE['bd_prefs']??''))['mix']==='local');
svcheck('mix-local-first',bd_saved_mix_order($uid,'rome',[$glob,$local])===[$local,$glob]);
bd_prefs_save(['mix'=>'global'],$uid);
svcheck('mix-global-first',bd_saved_mix_order($uid,'rome',[$local,$glob])===[$glob,$local]);
bd_prefs_save(['mix'=>'balanced'],$uid);
svcheck('mix-balanced-alternates',bd_saved_mix_order($uid,'rome',[$glob,$local])===[$local,$glob]);

// REST: logged-in reader saves and lists through the same functions.
wp_set_current_user($uid);
$req=new WP_REST_Request('POST','/blank-desk/v1/saved');
$req->set_header('content-type','application/json'); $req->set_body(wp_json_encode(['story_id'=>$local]));
$r=rest_do_request($req); $rd=$r->get_data();
svcheck('saved-rest-post',$r->get_status()===200 && ($rd['saved']??true)===false && !in_array($local,bd_saved_ids($uid),true),'status '.$r->get_status().' '.wp_json_encode($rd));
$r2=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/saved')); $d2=$r2->get_data();
svcheck('saved-rest-get',$r2->get_status()===200 && count((array)($d2['saved']??[]))===1 && ($d2['saved'][0]['id']??0)===$glob && ($d2['mix']??'')==='balanced',wp_json_encode($d2));

$html=bd_account_dashboard_html();
svcheck('dashboard-mix-saved-ui',str_contains($html,'name="bd_mix"') && str_contains($html,'Local to Global news mix') && str_contains($html,'Saved articles') && str_contains($html,'Saved Global Story'),'dashboard');
svcheck('dashboard-remove-form',str_contains($html,'value="bd_saved"') && str_contains($html,'value="'.$glob.'"'));
svcheck('mix-options-function',str_contains(bd_mix_options('local'),'value="local"') && str_contains(bd_mix_options('local'),'selected'));

// Cleanup.
delete_user_meta($uid,'bd_saved'); delete_user_meta($uid,'bd_prefs');
if($uid>0){ require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($uid); }
foreach($made as $id) if($id>0) wp_delete_post($id,true);
echo "\n".$GLOBALS['sv_ok'].' passed, '.$GLOBALS['sv_fail']." failed\n";
exit($GLOBALS['sv_fail']?1:0);
