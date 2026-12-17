<?php
/**
 * Live checks for rewrite-triggered scoring and backfill.
 * Run: wp eval-file wp-content/plugins/blank-desk-story-importance/tests/live-rewrite-scoring.php --allow-root
 * The test creates stories, checks the rewrite hooks, then removes what it made.
 */
defined('ABSPATH')||exit;
$GLOBALS['bdrw_ok']=0; $GLOBALS['bdrw_fail']=0;
function bdrw_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdrw_ok':'bdrw_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}
function bdrw_ai(string $cmd,array $body=[]): array {
    $r=new WP_REST_Request('POST','/blank-desk/v1/ai/'.$cmd);
    $r->set_param('command',$cmd);
    $r->set_header('content-type','application/json');
    $r->set_body(wp_json_encode($body));
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}

global $wpdb;
$table=bd_importance_table();
$prevUser=get_current_user_id();
$admin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($admin);

$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
$wanted=['scope','category','category_score','overall_score','probability_weight','scored_revision','source'];
bdrw_check('table-has-new-columns',array_diff($wanted,$cols)===[]);

$createdPosts=[];
$stamp=(string)time().'-'.wp_generate_password(4,false,false);

// 1. create-draft is the rewrite hook before publish.
$create=bdrw_ai('create-draft',[
    'edition'=>'milan','language'=>'it','primary_section'=>'economy',
    'title'=>'Rewrite scoring test '.$stamp,
    'slug'=>'rewrite-scoring-'.$stamp,
    'lead'=>'A local economy rewrite draft for scoring.',
    'blocks'=>[['type'=>'paragraph','text'=>'First paragraph of the rewritten article.']],
    'sources'=>[['url'=>'https://example.org/a','name'=>'Source A']],
    'tags'=>['desk:milan','lang:it','section:economy'],
    'idempotency_key'=>'rewrite-scoring-'.$stamp,
]);
$result=$create['data']['result']??(is_array($create['data'])?$create['data']:[]);
$id=(int)($result['id']??0);
bdrw_check('create-draft-ok',($create['status']??0)===200&&$id>0,'status='.($create['status']??'?').' result='.wp_json_encode($result));
if($id>0){
    $createdPosts[]=$id;
    $rec=bd_importance_get($id);
    $rev=(int)get_post_meta($id,'bd_revision',true);
    bdrw_check('create-scored-before-publish',!empty($rec['exists'])&&$rec['source']==='automatic');
    bdrw_check('create-scope-local',($rec['scope']??'')==='local','scope='.($rec['scope']??''));
    bdrw_check('create-category-economy',($rec['category']??'')==='economy','category='.($rec['category']??''));
    bdrw_check('create-scores-and-weight',($rec['category_score']??0)>0&&($rec['overall_score']??0)>0
        &&$rec['score']===$rec['overall_score']
        &&abs((float)$rec['probability_weight']-(20+(int)$rec['overall_score']))<0.001,
        'cat='.($rec['category_score']??'?').' overall='.($rec['overall_score']??'?'));
    bdrw_check('create-scored-revision',(int)($rec['scored_revision']??-1)===$rev,'scored='.($rec['scored_revision']??'?').' bd_revision='.$rev);
    bdrw_check('create-meta-cache',(int)get_post_meta($id,'bd_importance_overall_score',true)===(int)$rec['overall_score']
        &&(string)get_post_meta($id,'bd_importance_source',true)===('automatic')
        &&(string)get_post_meta($id,'bd_importance_category',true)==='economy');
    $beforeCat=(int)$rec['category_score'];
    $beforeRev=(int)$rec['scored_revision'];

    // 2. propose-revision is the rephrase/new-revision hook.
    $revise=bdrw_ai('propose-revision',[
        'id'=>$id,'expected_revision'=>$rev,
        'edition'=>'milan','language'=>'it','primary_section'=>'economy',
        'title'=>'Rewrite scoring test '.$stamp.' revised',
        'lead'=>'A rephrased local economy article for scoring.',
        'blocks'=>[['type'=>'paragraph','text'=>'Rephrased first paragraph with more detail.']],
        'sources'=>[
            ['url'=>'https://example.org/a','name'=>'Source A'],
            ['url'=>'https://example.org/b','name'=>'Source B'],
            ['url'=>'https://example.org/c','name'=>'Source C'],
        ],
        'tags'=>['desk:milan','lang:it','section:economy'],
    ]);
    bdrw_check('propose-revision-ok',($revise['status']??0)===200,'status='.($revise['status']??'?'));
    $rec2=bd_importance_get($id);
    $newRev=(int)get_post_meta($id,'bd_revision',true);
    bdrw_check('revision-increased',$newRev>$beforeRev,'before='.$beforeRev.' after='.$newRev);
    bdrw_check('revision-rescored',(int)($rec2['scored_revision']??-1)===$newRev,
        'scored='.($rec2['scored_revision']??'?').' bd_revision='.$newRev);
    bdrw_check('revision-score-refreshed',(int)($rec2['category_score']??0)>$beforeCat,
        'before='.$beforeCat.' after='.(int)($rec2['category_score']??0));
    bdrw_check('revision-invariant',($rec2['score']??-1)===$rec2['overall_score']);
    $rev2=(int)$rec2['scored_revision'];

    // 3. Editor corrects fields; automatic and AI writes must not overwrite.
    $editor=bdrw_ai('set-story-importance',[
        'story_id'=>$id,'scope'=>'world','category'=>'culture',
        'category_score'=>33,'overall_score'=>44,'score'=>44,
        'source'=>'editor','homepage_weight'=>50,
    ]);
    $rec3=bd_importance_get($id);
    bdrw_check('editor-correction-saved',($editor['status']??0)===200
        &&$rec3['scope']==='world'&&$rec3['category']==='culture'
        &&$rec3['category_score']===33&&$rec3['overall_score']===44&&$rec3['score']===44
        &&$rec3['source']==='editor'&&!empty($rec3['manual']));
    $revise2=bdrw_ai('propose-revision',[
        'id'=>$id,'expected_revision'=>(int)get_post_meta($id,'bd_revision',true),
        'title'=>'Rewrite scoring test '.$stamp.' locked revise',
        'sources'=>[['url'=>'https://example.org/a','name'=>'Source A']],
    ]);
    $rec4=bd_importance_get($id);
    bdrw_check('editor-lock-blocks-rewrite-rescore',($revise2['status']??0)===200
        &&$rec4['scope']==='world'&&$rec4['category']==='culture'
        &&$rec4['category_score']===33&&$rec4['overall_score']===44
        &&$rec4['source']==='editor'&&(int)$rec4['scored_revision']===$rev2,
        'revision='.get_post_meta($id,'bd_revision',true).' scored='.$rec4['scored_revision']);
    $lockedAi=bd_importance_apply_ai_suggestion($id,['category'=>'sport','category_score'=>90,'overall_score'=>95]);
    $rec5=bd_importance_get($id);
    bdrw_check('editor-lock-blocks-ai',is_wp_error($lockedAi)&&$lockedAi->get_error_code()==='bd_importance_locked'
        &&$rec5['category_score']===33&&$rec5['overall_score']===44);

    // 4. Validation rejects unknown/out-of-range through the command boundary.
    $badScope=bdrw_ai('set-story-importance',['story_id'=>$id,'scope'=>'regional']);
    $badCat=bdrw_ai('set-story-importance',['story_id'=>$id,'category'=>'weather']);
    $badScore=bdrw_ai('set-story-importance',['story_id'=>$id,'overall_score'=>150]);
    bdrw_check('command-rejects-unknown-scope',($badScope['status']??0)===400);
    bdrw_check('command-rejects-unknown-category',($badCat['status']??0)===400);
    bdrw_check('command-rejects-out-of-range',($badScore['status']??0)===400);
}

// 5. Global edition gets world scope; AI suggestion path writes source=ai.
$globalCreate=bdrw_ai('create-draft',[
    'edition'=>'global','language'=>'en','primary_section'=>'global-politics',
    'title'=>'Global rewrite scoring test '.$stamp,
    'slug'=>'global-rewrite-scoring-'.$stamp,
    'lead'=>'A global desk rewrite for scoring.',
    'blocks'=>[['type'=>'paragraph','text'=>'Global article paragraph.']],
    'sources'=>[['url'=>'https://example.org/g1','name'=>'Wire One']],
    'idempotency_key'=>'global-rewrite-scoring-'.$stamp,
]);
$gResult=$globalCreate['data']['result']??(is_array($globalCreate['data'])?$globalCreate['data']:[]);
$gid=(int)($gResult['id']??0);
if($gid>0){
    $createdPosts[]=$gid;
    $gRec=bd_importance_get($gid);
    bdrw_check('global-desk-scope-world',($gRec['scope']??'')==='world','scope='.($gRec['scope']??''));
    bdrw_check('global-desk-category-normalized',($gRec['category']??'')==='world','category='.($gRec['category']??''));
    $ai=bd_importance_apply_ai_suggestion($gid,['category_score'=>77,'overall_score'=>88,'scored_revision'=>(int)get_post_meta($gid,'bd_revision',true)]);
    $gRec2=bd_importance_get($gid);
    bdrw_check('ai-suggestion-saves-source-ai',is_array($ai)&&$gRec2['source']==='ai'
        &&$gRec2['category_score']===77&&$gRec2['overall_score']===88&&$gRec2['score']===88
        &&abs((float)$gRec2['probability_weight']-108.0)<0.001);
    $aiBad=bd_importance_apply_ai_suggestion($gid,['overall_score'=>150]);
    $gRec3=bd_importance_get($gid);
    bdrw_check('ai-suggestion-rejects-range',is_wp_error($aiBad)&&$gRec3['overall_score']===88);
} else {
    bdrw_check('global-create-draft-ok',false,'status='.($globalCreate['status']??'?').' result='.wp_json_encode($gResult));
}

// 6. Old row backfill derives fields and recomputes scores; locked row stays locked.
$legacyId=(int)wp_insert_post([
    'post_title'=>'Legacy importance row '.$stamp,'post_content'=>'','post_status'=>'publish',
    'post_type'=>'bd_story','post_name'=>'legacy-importance-'.$stamp,
]);
if($legacyId>0){
    $createdPosts[]=$legacyId;
    update_post_meta($legacyId,'bd_edition','global');
    update_post_meta($legacyId,'bd_language','en');
    update_post_meta($legacyId,'bd_primary_section','science');
    update_post_meta($legacyId,'bd_sources',[['url'=>'https://example.org/l1','name'=>'L1']]);
    $now=bd_importance_now();
    $wpdb->insert($table,[
        'story_id'=>$legacyId,'revision'=>1,'desk'=>'global','language'=>'en','tier'=>'notable','score'=>55,
        'reasons'=>wp_json_encode(['automatic_curate']),'evidence'=>'[]','popup_allowed'=>0,'popup_priority'=>0,
        'popup_expires_at'=>null,'homepage_weight'=>0,'manual'=>0,'importance_version'=>'1','updated_by'=>0,
        'created_at'=>$now,'updated_at'=>$now,
    ]);
    $affected=bd_importance_backfill(true);
    $legacy=bd_importance_get($legacyId);
    bdrw_check('legacy-row-backfilled',$affected>=1&&$legacy['scope']==='world'&&$legacy['category']==='science'
        &&$legacy['score']===$legacy['overall_score']&&$legacy['overall_score']>0
        &&$legacy['source']==='automatic','affected='.$affected.' rec='.wp_json_encode($legacy));
    // A locked legacy row keeps its score but gets derived scope/category.
    $wpdb->update($table,['scope'=>'','category'=>'','overall_score'=>0,'category_score'=>0,'probability_weight'=>0,
        'scored_revision'=>0,'source'=>'editor','manual'=>1,'score'=>71],['story_id'=>$legacyId]);
    bd_importance_backfill(true);
    $lockedLegacy=bd_importance_get($legacyId);
    bdrw_check('legacy-locked-row-preserved',$lockedLegacy['source']==='editor'&&!empty($lockedLegacy['manual'])
        &&$lockedLegacy['score']===71&&$lockedLegacy['overall_score']===71
        &&$lockedLegacy['scope']==='world'&&$lockedLegacy['category']==='science');
}

// Cleanup.
foreach($createdPosts as $pid){
    wp_delete_post($pid,true);
    $wpdb->delete($table,['story_id'=>$pid]);
    bd_importance_delete_meta($pid);
}
wp_set_current_user($prevUser);
echo "\nREWRITE SCORING: {$GLOBALS['bdrw_ok']} passed, {$GLOBALS['bdrw_fail']} failed\n";
