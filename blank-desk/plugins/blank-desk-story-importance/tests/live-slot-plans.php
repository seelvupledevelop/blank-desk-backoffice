<?php
/**
 * Live checks for page slot plans, detail mode, required rules and commands.
 * Run: wp eval-file wp-content/plugins/blank-desk-story-importance/tests/live-slot-plans.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['bdsp_ok']=0; $GLOBALS['bdsp_fail']=0;
function bdsp_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdsp_ok':'bdsp_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
function bdsp_ai(string $cmd,array $body=[]): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    $r->set_header('content-type','application/json');
    $r->set_body(wp_json_encode($body));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
function bdsp_rest_get(string $path): array {
    $parts=explode('?',$path,2);
    $route=$parts[0];
    $r=new WP_REST_Request('GET',$route);
    if(isset($parts[1])){
        parse_str($parts[1],$q);
        foreach($q as $k=>$v){ $r->set_param((string)$k,$v); }
    }
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}

$prevUser=get_current_user_id();
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);
$prevRules=get_option('bd_required_rules', null);
$prevPresets=get_option('bd_front_mix_presets', null);
$stamp=(string)time().'-'.wp_generate_password(4,false,false);
$GLOBALS['stamp']=$stamp;
$created=[];

function bdsp_story(string $edition,string $lang,string $section,string $title,string $scope,string $category,int $catScore,int $overall): int {
    $id=(int)wp_insert_post([
        'post_title'=>$title,'post_content'=>'Body text for slot plan test.','post_status'=>'publish',
        'post_type'=>'bd_story','post_name'=>sanitize_title($title).'-'.$GLOBALS['stamp'],
    ]);
    update_post_meta($id,'bd_edition',$edition);
    update_post_meta($id,'bd_language',$lang);
    update_post_meta($id,'bd_primary_section',$section);
    update_post_meta($id,'bd_revision',2);
    bd_importance_set($id,[
        'scope'=>$scope,'category'=>$category,'category_score'=>$catScore,'overall_score'=>$overall,'score'=>$overall,
        'tier'=>$overall>=80?'breaking':($overall>=60?'important':($overall>=35?'notable':'routine')),
        'source'=>'automatic','reasons'=>['major_development'],'homepage_weight'=>$overall,
    ],0,'automatic');
    return $id;
}

// 1. One local breaking story, one local ordinary story, one world story.
$l1=bdsp_story('milan','it','economy','Slot plan local breaking '.$stamp,'local','economy',82,92);
$l2=bdsp_story('milan','it','culture','Slot plan local culture '.$stamp,'local','culture',55,61);
$w1=bdsp_story('global','it','world','Slot plan world story '.$stamp,'world','world',72,78);
$created=[$l1,$l2,$w1];
foreach([$l1,$l2,$w1] as $pid){ if($pid>0) $created[]=$pid; }
update_post_meta($w1,'bd_local_desks',['milan']);
$pin=bd_pin_set($w1,['desk'=>'milan','language'=>'it','reason'=>'major_development','pin_rank'=>1],$admin,'human');
bdsp_check('front-pin-created',is_array($pin),is_wp_error($pin)?$pin->get_error_message():'');

$plan=ec_front_mix_order('milan','it');
$slots=$plan['slots']??[];
bdsp_check('front-slots-present',is_array($slots)&&count($slots)>=3,'count='.count($slots));
bdsp_check('pin-first',($slots[0]['slot_type']??'')==='editor_pin'&&($slots[0]['story_id']??0)===$w1);
bdsp_check('required-second',($slots[1]['slot_type']??'')==='required'&&($slots[1]['story_id']??0)===$l1&&($slots[1]['scope']??'')==='local');
bdsp_check('probability-last',isset($slots[2])&&($slots[2]['slot_type']??'')==='probability'&&($slots[2]['story_id']??0)===$l2);
bdsp_check('slot-fields',isset($slots[0]['overall_score'],$slots[0]['category_score'],$slots[0]['probability'],$slots[0]['reason'],$slots[0]['preset'])
    &&$slots[0]['overall_score']===78&&$slots[0]['category_score']===72&&$slots[0]['preset']==='balanced');
bdsp_check('preset-counts',($plan['local']??0)===2&&($plan['world']??0)===1&&($plan['pinned']??0)===1
    &&$plan['preset']==='balanced'&&$plan['local_percent']===50&&$plan['world_percent']===50,
    'local='.($plan['local']??'?').' world='.($plan['world']??'?'));
$req=array_values(array_filter($plan['required_rules']??[],fn($r)=>($r['rule']??'')==='require_world'));
bdsp_check('pin-satisfies-world-required',count($req)===1&&($req[0]['status']??'')==='satisfied_by_existing'&&($req[0]['story_id']??0)===$w1);
$planAgain=ec_front_mix_order('milan','it');
bdsp_check('plan-deterministic',$planAgain===$plan);

// 2. Public REST hides internal fields; admin detail shows them.
wp_set_current_user(0);
$pub=bdsp_rest_get('/eclectic/v1/front-page?desk=milan&lang=it');
$pubSlots=$pub['data']['slots']??[];
bdsp_check('rest-public-ok',($pub['status']??0)===200&&is_array($pubSlots)&&count($pubSlots)===count($slots));
$pubSlot0=$pubSlots[0]??[];
bdsp_check('rest-public-hides-internal',!array_key_exists('overall_score',$pubSlot0)&&!array_key_exists('category_score',$pubSlot0)
    &&!array_key_exists('reason',$pubSlot0)&&!array_key_exists('probability',$pubSlot0)
    &&($pub['data']['detail']??true)===false&&!isset($pub['data']['required_rules']));
bdsp_check('rest-public-keeps-shape',isset($pub['data']['ids'],$pub['data']['local'],$pub['data']['world'],$pub['data']['pinned'],$pub['data']['preset'],$pub['data']['preset_label']));
wp_set_current_user($admin);
$det=bdsp_rest_get('/eclectic/v1/front-page?desk=milan&lang=it&detail=1');
$detSlot0=$det['data']['slots'][0]??[];
bdsp_check('rest-detail-ok',($det['status']??0)===200&&($det['data']['detail']??false)===true
    &&isset($detSlot0['overall_score'],$detSlot0['category_score'],$detSlot0['probability'],$detSlot0['reason'])
    &&isset($det['data']['required_rules']));

// 3. Section page slot plan.
$sp=bd_pin_set($l1,['desk'=>'milan','language'=>'it','section'=>'economy','reason'=>'public_safety','pin_rank'=>1],$admin,'human');
bdsp_check('section-pin-created',is_array($sp),is_wp_error($sp)?$sp->get_error_message():'');
$sec=ec_section_page_data('milan','it','economy',true);
$secSlots=$sec['slots']??[];
bdsp_check('section-slots-present',is_array($secSlots)&&count($secSlots)>=1);
bdsp_check('section-pin-first',($secSlots[0]['slot_type']??'')==='editor_pin'&&($secSlots[0]['story_id']??0)===$l1&&($secSlots[0]['category_required']??'')==='economy');
bdsp_check('section-required-no-duplicate',count(array_filter($secSlots,fn($s)=>($s['slot_type']??'')==='required'))===0);
bdsp_check('section-required-status',count(array_filter($sec['required_rules']??[],fn($r)=>($r['rule']??'')==='require_section'&&($r['status']??'')==='satisfied_by_existing'))===1);
$secPub=ec_section_page_data('milan','it','economy',false);
bdsp_check('section-public-hides-internal',!array_key_exists('overall_score',$secPub['slots'][0]??[])&&!isset($secPub['required_rules']));
$secRest=bdsp_rest_get('/eclectic/v1/front-page?desk=milan&lang=it&page=economy&detail=1');
bdsp_check('section-rest-detail',($secRest['status']??0)===200&&isset($secRest['data']['slots'][0]['overall_score']));

// 4. Commands: get-page-selection and required rules.
$cmd=bdsp_ai('get-page-selection',['desk'=>'milan','language'=>'it','page'=>'front']);
$cmdData=$cmd['data']['result']??$cmd['data']??[];
bdsp_check('command-page-selection',($cmd['status']??0)===200&&($cmdData['ok']??false)===true
    &&($cmdData['slots'][0]['slot_type']??'')==='editor_pin'&&isset($cmdData['slots'][0]['overall_score']),
    'status='.($cmd['status']??'?').' keys='.implode(',',array_keys(is_array($cmdData)?$cmdData:[])));
$cmdSec=bdsp_ai('get-page-selection',['desk'=>'milan','language'=>'it','page'=>'economy']);
$cmdSecData=$cmdSec['data']['result']??$cmdSec['data']??[];
bdsp_check('command-page-selection-section',($cmdSec['status']??0)===200&&($cmdSecData['page']??'')==='economy'&&isset($cmdSecData['slots'][0]['slot_type']));
$badPage=bdsp_ai('get-page-selection',['desk'=>'milan','language'=>'it','page'=>'weather']);
bdsp_check('command-page-bad-page',($badPage['status']??0)===400);
$expires=gmdate('Y-m-d H:i:s',time()+3600);
$rule=bdsp_ai('set-required-rule',['desk'=>'milan','language'=>'it','page'=>'front','rule'=>'require_local','reason'=>'Editor check '.$stamp,'expires_at'=>$expires]);
$ruleData=$rule['data']['result']??$rule['data']??[];
$ruleId=(string)($ruleData['rule']['id']??'');
bdsp_check('command-required-rule-set',($rule['status']??0)===200&&$ruleId!=='',is_array($ruleData)?wp_json_encode($ruleData):'');
$list=bdsp_ai('list-required-rules',['desk'=>'milan','language'=>'it','page'=>'front']);
$listData=$list['data']['result']??$list['data']??[];
bdsp_check('command-required-rule-list',($list['status']??0)===200&&in_array($ruleId,array_column((array)($listData['rules']??[]),'id'),true));
$badRule=bdsp_ai('set-required-rule',['desk'=>'milan','language'=>'it','rule'=>'must_be_local','reason'=>'bad']);
bdsp_check('command-required-rule-bad',($badRule['status']??0)===400);
$clear=bdsp_ai('clear-required-rule',['id'=>$ruleId]);
$clearData=$clear['data']['result']??$clear['data']??[];
bdsp_check('command-required-rule-clear',($clear['status']??0)===200&&($clearData['cleared']??0)===1);

// 5. Mix preset matrix still 80 scopes x 8 pages = 640; bad keys rejected.
$matrix=bdsp_rest_get('/eclectic/v1/mix-presets');
$mdata=$matrix['data']??[];
$scopes=is_array($mdata['scopes']??null)?$mdata['scopes']:[];
$pages=is_array($mdata['pages']??null)?$mdata['pages']:[];
$entries=0; $allPreset=true;
foreach($scopes as $sc){ $pm=(array)($sc['pages']??[]); $entries+=count($pm); foreach($pm as $p){ if(!in_array($p['preset']??'',['local','balanced','global','world'],true)) $allPreset=false; } }
bdsp_check('matrix-rest-shape',($matrix['status']??0)===200&&count($scopes)===80&&count($pages)===8&&$entries===640&&$allPreset,
    'scopes='.count($scopes).' pages='.count($pages).' entries='.$entries);
$badPreset=bdsp_ai('set-front-mix-preset',['desk'=>'milan','language'=>'it','preset'=>'custom-65']);
bdsp_check('command-rejects-non-preset',($badPreset['status']??0)===400);
$settingsReq=new WP_REST_Request('POST','/eclectic/v1/settings');
$settingsReq->set_header('content-type','application/json');
$settingsReq->set_body(wp_json_encode(['settings'=>['mix'=>['milan'=>['world'=>70,'local'=>30]]]]));
$settingsResp=rest_do_request($settingsReq);
$settingsData=$settingsResp->get_data();
bdsp_check('rest-settings-rejects-raw-pair',($settingsResp->get_status()??0)===400
    &&is_array($settingsData)&&($settingsData['code']??'')==='eclectic_invalid_mix',
    'status='.$settingsResp->get_status().' code='.($settingsData['code']??''));
$goodPreset=bdsp_ai('set-front-mix-preset',['desk'=>'milan','language'=>'it','preset'=>'balanced']);
$goodPresetData=$goodPreset['data']['result']??$goodPreset['data']??[];
bdsp_check('command-accepts-preset',($goodPreset['status']??0)===200&&($goodPresetData['mix']['key']??'')==='balanced');

// Cleanup.
bd_pin_clear($w1,'milan','it',$admin,'');
bd_pin_clear($l1,'milan','it',$admin,'economy');
foreach(array_values(array_unique($created)) as $pid){
    wp_delete_post($pid,true);
    global $wpdb;
    $wpdb->delete(bd_importance_table(),['story_id'=>$pid]);
    if(function_exists('bd_importance_delete_meta')) bd_importance_delete_meta($pid);
}
if($prevRules===null) delete_option('bd_required_rules'); else update_option('bd_required_rules',$prevRules,false);
if($prevPresets===null) delete_option('bd_front_mix_presets'); else update_option('bd_front_mix_presets',$prevPresets,false);
wp_set_current_user($prevUser);
echo "\nSLOT PLANS: {$GLOBALS['bdsp_ok']} passed, {$GLOBALS['bdsp_fail']} failed\n";
