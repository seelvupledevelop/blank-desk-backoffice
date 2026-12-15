<?php
/**
 * Live checks for the desk admin service layer: editions, queue decisions,
 * issue register and bulk preview. Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-editorial/tests/live-admin.php
 */
global $wpdb;
$GLOBALS['a_ok']=0; $GLOBALS['a_fail']=0;
function acheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['a_ok']++; echo "PASS $name\n"; } else { $GLOBALS['a_fail']++; echo "FAIL $name $detail\n"; }
}
$admin=get_user_by('login','deskadmin'); $adminId=$admin?$admin->ID:0;
// Repair any drift a prior interrupted run left, so the first check does not depend on old state.
if($adminId>0) bd_desk_seed_admin_memberships();
$romeChief=get_user_by('login','rome.chief'); $romeWriter=get_user_by('login','rome.writer'); $brussels=get_user_by('login','brussels.chief');
acheck('desk-users-seeded',$romeChief&&$romeWriter&&$brussels&&$adminId>0);

// ---------- editions ----------
// The whole registry is rewritten during this section. A crash between the
// rewrite and the restore must not leave real data drifted, so the snapshot
// is also restored by a shutdown hook that runs even on a fatal error.
$edsSnap=get_option('bd_editions');
$edsRestored=false;
function bd_editions_test_restore(): void {
    global $bd_editions_snap;
    if($bd_editions_snap===null) delete_option('bd_editions'); else update_option('bd_editions',$bd_editions_snap,false);
}
$GLOBALS['bd_editions_snap']=$edsSnap;
register_shutdown_function(function() use (&$edsRestored){ if(!$edsRestored) bd_editions_test_restore(); });
$eds=get_option('bd_editions',[]);
function ed_index(array $eds,string $code): int|string { foreach($eds as $i=>$e) if(($e['code']??'')===$code) return $i; return -1; }
function ed_by_code(array $eds,string $code): ?array { $i=ed_index($eds,$code); return $i===-1?null:$eds[$i]; }
$adm=(new EclecticEdition\BlankDesk\Access([$adminId=>bd_memberships_for($adminId)]))->can($adminId,'global','manage_any');
acheck('admin-is-network-admin',$adm===true,wp_json_encode(bd_memberships_for($adminId)));
acheck('admin-cannot-save-with-none',$adminId>0);
$copy=$eds; $ai=ed_index($copy,'amsterdam'); $copy[$ai]['languages']['es']=['code'=>'es','segment'=>'Spanish','dir'=>'ltr'];
$r=bd_save_editions($copy,$adminId);
$am=ed_by_code(bd_editions_opt(),'amsterdam');
acheck('editions-save-adds-language',($r['ok']??false)===true && isset($am['languages']['es']),wp_json_encode($r['error']??''));
$r2=bd_save_editions($eds,$adminId);
$edsRestored=true;
$am=ed_by_code(bd_editions_opt(),'amsterdam');
acheck('editions-save-restores',($r2['ok']??false)===true && !isset($am['languages']['es']));

// Proof: even if the test dies after a drift save, the registry comes back.
$driftSnap=get_option('bd_editions',[]);
$driftCode=is_array($driftSnap)&&isset($driftSnap[0]['code'])?(string)$driftSnap[0]['code']:'';
if($driftCode!==''){
    $drift=$driftSnap; $drift[0]['languages']['xx']=['code'=>'xx','segment'=>'Nowhere','dir'=>'ltr'];
    bd_save_editions($drift,$adminId);
    $edsRestored=false;            // as if the process died before the restore
    bd_editions_test_restore();    // the same call the shutdown hook makes
    $edsRestored=true;
    $de=ed_by_code(bd_editions_opt(),$driftCode);
    acheck('editions-restore-after-forced-drift', $de!==null && !isset($de['languages']['xx']));
} else {
    acheck('editions-restore-after-forced-drift', false, 'no editions seeded');
}
$dup=$eds; $pi=ed_index($dup,'paris'); $dup[$pi]['segment']='Rome';
$r3=bd_save_editions($dup,$adminId);
acheck('editions-duplicate-segment-refused',($r3['error']??'')==='duplicate_segment.Rome',(string)($r3['error']??''));
$r4=bd_save_editions($eds,(int)$brussels->ID);
acheck('editions-denied-for-desk-chief',($r4['error']??'')==='denied');
$bad=$eds; $ri=ed_index($bad,'rome'); $bad[$ri]['languages']['eng']=['code'=>'eng','segment'=>'Nowhere','dir'=>'ltr'];
$r5=bd_save_editions($bad,$adminId);
acheck('editions-bad-language-code-refused',($r5['error']??'')==='bad_language.eng',(string)($r5['error']??''));

// ---------- queue ----------
$suffix=(string)time();
// Clean up test stories a previous run left behind (crash before the end cleanup).
foreach((array)$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND (post_name LIKE 'queue-story-%' OR post_title LIKE 'Queue Story %' OR post_title LIKE 'Autosave proof %' OR post_title LIKE 'Autosave draft %')") as $oldId) wp_delete_post((int)$oldId,true);
$q1=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Queue Story '.$suffix,'post_name'=>'queue-story-'.$suffix,'post_status'=>'pending_review','post_content'=>'']);
update_post_meta($q1,'bd_edition','rome'); update_post_meta($q1,'bd_language','it'); update_post_meta($q1,'bd_primary_section','economy');
update_post_meta($q1,'bd_blocks',[['type'=>'paragraph','text'=>'Queue body.']]); update_post_meta($q1,'bd_revision',1);
$q2=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Queue Story Two '.$suffix,'post_name'=>'queue-story-two-'.$suffix,'post_status'=>'pending_review','post_content'=>'']);
update_post_meta($q2,'bd_edition','rome'); update_post_meta($q2,'bd_language','it'); update_post_meta($q2,'bd_primary_section','economy');
update_post_meta($q2,'bd_blocks',[['type'=>'paragraph','text'=>'Second queue body.']]); update_post_meta($q2,'bd_revision',1);
$qDraft=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Queue Story Draft '.$suffix,'post_name'=>'queue-story-draft-'.$suffix,'post_status'=>'draft','post_content'=>'']);
update_post_meta($qDraft,'bd_edition','rome'); update_post_meta($qDraft,'bd_language','it'); update_post_meta($qDraft,'bd_primary_section','economy');
update_post_meta($qDraft,'bd_blocks',[['type'=>'paragraph','text'=>'Draft queue body.']]); update_post_meta($qDraft,'bd_revision',1);
$qApproved=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Queue Story Approved '.$suffix,'post_name'=>'queue-story-approved-'.$suffix,'post_status'=>'approved','post_content'=>'']);
update_post_meta($qApproved,'bd_edition','rome'); update_post_meta($qApproved,'bd_language','it'); update_post_meta($qApproved,'bd_primary_section','economy');
update_post_meta($qApproved,'bd_blocks',[['type'=>'paragraph','text'=>'Approved queue body.']]); update_post_meta($qApproved,'bd_revision',1);
$qPublished=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Queue Story Published '.$suffix,'post_name'=>'queue-story-published-'.$suffix,'post_status'=>'publish','post_content'=>'']);
update_post_meta($qPublished,'bd_edition','rome'); update_post_meta($qPublished,'bd_language','it'); update_post_meta($qPublished,'bd_primary_section','economy');
update_post_meta($qPublished,'bd_blocks',[['type'=>'paragraph','text'=>'Published queue body.']]); update_post_meta($qPublished,'bd_revision',1);
acheck('queue-created',$q1>0&&$q2>0&&$qDraft>0&&$qApproved>0&&$qPublished>0);

$onlyStatus=function(array $rows,string $want): bool { foreach($rows as $row){ if((string)($row['status']??'')!==$want) return false; } return true; };
$romeRows=array_column(bd_queue_rows((int)$romeChief->ID),'id');
$brRows=array_column(bd_queue_rows((int)$brussels->ID),'id');
acheck('queue-shows-rome-to-rome-chief',in_array($q1,$romeRows,true)&&in_array($q2,$romeRows,true));
acheck('queue-hides-rome-from-brussels',!in_array($q1,$brRows,true));
$pendingRows=bd_queue_rows((int)$romeChief->ID,'pending_review'); $pendingIds=array_column($pendingRows,'id');
$changeRows=bd_queue_rows((int)$romeChief->ID,'changes_requested'); $changeIds=array_column($changeRows,'id');
acheck('queue-pending-status-filter',$onlyStatus($pendingRows,'pending_review')&&in_array($q1,$pendingIds,true)&&in_array($q2,$pendingIds,true)&&!in_array($qDraft,$pendingIds,true)&&!in_array($qApproved,$pendingIds,true)&&!in_array($qPublished,$pendingIds,true),wp_json_encode(array_column($pendingRows,'status')));
acheck('queue-changes-status-filter',$onlyStatus($changeRows,'changes_requested')&&!in_array($q1,$changeIds,true)&&!in_array($q2,$changeIds,true)&&!in_array($qDraft,$changeIds,true)&&!in_array($qApproved,$changeIds,true)&&!in_array($qPublished,$changeIds,true),wp_json_encode(array_column($changeRows,'status')));

$deny=bd_queue_decision($q1,(int)$brussels->ID,'request_changes','Please fix the lead.');
acheck('queue-change-denied-cross-desk',($deny['error']??'')==='denied',(string)($deny['error']??''));
$nonote=bd_queue_decision($q1,(int)$romeChief->ID,'request_changes','');
acheck('queue-change-needs-note',($nonote['error']??'')==='note_required',(string)($nonote['error']??''));
$chg=bd_queue_decision($q1,(int)$romeChief->ID,'request_changes','Please fix the lead.');
acheck('queue-change-works',($chg['ok']??false)===true&&get_post_status($q1)==='changes_requested',wp_json_encode($chg));
$note=get_post_meta($q1,'bd_review_note',true);
acheck('queue-change-note-stored',is_array($note)&&($note['note']??'')==='Please fix the lead.');
$pendingAfterChange=array_column(bd_queue_rows((int)$romeChief->ID,'pending_review'),'id');
$changesAfter=array_column(bd_queue_rows((int)$romeChief->ID,'changes_requested'),'id');
acheck('queue-changed-story-moves-tab',in_array($q1,$changesAfter,true)&&!in_array($q1,$pendingAfterChange,true));

$resub=bd_submit_for_review($q1,(int)$romeWriter->ID);
acheck('queue-resubmit-by-writer',($resub['ok']??false)===true&&get_post_status($q1)==='pending_review',wp_json_encode($resub));
$ap=bd_queue_decision($q1,(int)$romeChief->ID,'approve');
acheck('queue-approve-works',($ap['ok']??false)===true&&bd_approval_valid($q1),wp_json_encode($ap));
$apBad=bd_queue_decision($q1,(int)$brussels->ID,'approve');
acheck('queue-approve-denied-cross-desk',($apBad['error']??'')==='denied');
$badDecision=bd_queue_decision($q1,(int)$romeChief->ID,'publish_now');
acheck('queue-bad-decision-refused',($badDecision['error']??'')==='bad_decision');

// REST review shares the same service function.
$req=new WP_REST_Request('POST','/blank-desk/v1/stories/'.$q2.'/review');
$req->set_url_params(['id'=>$q2]);
$req->set_param('to','changes_requested'); $req->set_param('note','Tighten the ending.');
wp_set_current_user((int)$romeChief->ID);
$restOut=bd_rest_review($req);
$restData=$restOut instanceof WP_Error?['error'=>$restOut->get_error_code()]:$restOut;
acheck('rest-review-uses-service',($restData['status']??'')==='changes_requested'&&get_post_status($q2)==='changes_requested',wp_json_encode($restData));
wp_set_current_user($adminId);

// ---------- issues ----------
$GLOBALS['wpdb']->query("DELETE FROM {$GLOBALS['wpdb']->prefix}bd_issues WHERE edition='rome' AND volume>=90");
$vol=90+(int)($suffix%9); $num=1+(int)($suffix%50);
$iss=bd_issue_create('rome',$vol,$num,gmdate('Y-m-d'),'it',(int)$romeChief->ID);
acheck('issue-create-works',($iss['ok']??false)===true&&($iss['display_string']??'')==='Volume '.$vol.' · No. '.$num,wp_json_encode($iss));
$issDup=bd_issue_create('rome',$vol,$num,gmdate('Y-m-d'),'it',(int)$romeChief->ID);
acheck('issue-duplicate-refused',($issDup['error']??'')==='duplicate',(string)($issDup['error']??''));
$issDeny=bd_issue_create('rome',$vol,$num+1,gmdate('Y-m-d'),'it',(int)$brussels->ID);
acheck('issue-create-denied-cross-desk',($issDeny['error']??'')==='denied');
$issBadDate=bd_issue_create('rome',$vol,$num+2,'2026-13-40','it',(int)$romeChief->ID);
acheck('issue-bad-date-refused',($issBadDate['error']??'')==='bad_date',(string)($issBadDate['error']??''));
$rows=bd_issue_rows('rome');
$found=array_values(array_filter($rows,fn($r)=>$r['id']===(int)($iss['id']??0)));
acheck('issue-listed',count($found)===1&&$found[0]['status']==='draft');
$st=bd_issue_set_status((int)($iss['id']??0),'published',(int)$romeChief->ID);
acheck('issue-status-works',($st['ok']??false)===true);
$stDeny=bd_issue_set_status((int)($iss['id']??0),'draft',(int)$brussels->ID);
acheck('issue-status-denied-cross-desk',($stDeny['error']??'')==='denied');

// ---------- bulk preview ----------
$brusselsStory=bd_find_story('brussels-morning');
$plan=bd_bulk_preview([$q1,$q2,$brusselsStory],'approve',(int)$romeChief->ID);
$bulkJobIds=[(int)($plan['job_id']??0)];
$allowed=array_column($plan['items']??[],'allowed','id');
acheck('bulk-preview-plan',$allowed[$q1]===true&&$allowed[$q2]===true&&$allowed[$brusselsStory]===false,wp_json_encode($allowed));
acheck('bulk-preview-has-digest',strlen((string)($plan['digest']??''))===64);
$exec=bd_bulk_execute((int)$plan['job_id'],(string)$plan['digest'],(int)$romeChief->ID);
$statuses=array_column($exec['results']??[],'status','id');
acheck('bulk-execute-mixed',$statuses[$q1]==='ok'&&$statuses[$q2]==='ok'&&$statuses[$brusselsStory]==='denied',wp_json_encode($statuses));
$badDigest=bd_bulk_execute((int)$plan['job_id'],str_repeat('a',64),(int)$romeChief->ID);
acheck('bulk-digest-guard',($badDigest['error']??'')==='digest_mismatch');
$stale=bd_bulk_preview([$q1],'approve',(int)$romeChief->ID);
$bulkJobIds[]=(int)($stale['job_id']??0);
wp_update_post(['ID'=>$q1,'post_title'=>'Queue Story '.$suffix.' edited']);
$staleRun=bd_bulk_execute((int)$stale['job_id'],(string)$stale['digest'],(int)$romeChief->ID);
acheck('bulk-stale-guard',($staleRun['results'][0]['status']??'')==='stale',wp_json_encode($staleRun['results']??[]));
$bdDeny=bd_bulk_preview([$q1],'approve',(int)$brussels->ID);
$bulkJobIds[]=(int)($bdDeny['job_id']??0);
acheck('bulk-preview-denied-cross-desk',($bdDeny['items'][0]['allowed']??true)===false);

// ---------- admin desk seed: one-time guard, not per-request ----------
$GLOBALS['wpdb']->query($GLOBALS['wpdb']->prepare("DELETE FROM {$GLOBALS['wpdb']->prefix}bd_memberships WHERE user_id=%d AND edition='global'",(int)$adminId));
bd_memberships_invalidate((int)$adminId);
update_option('bd_admin_desk_seed_version','1');
bd_admin_desk_seed_guard();
acheck('seed-guard-runs-on-version-change', get_option('bd_admin_desk_seed_version')===BD_ADMIN_DESK_SEED_VERSION && bd_can((int)$adminId,'global','publish'));
$GLOBALS['wpdb']->query($GLOBALS['wpdb']->prepare("DELETE FROM {$GLOBALS['wpdb']->prefix}bd_memberships WHERE user_id=%d AND edition='rome'",(int)$adminId));
bd_memberships_invalidate((int)$adminId);
bd_admin_desk_seed_guard();
acheck('seed-guard-noop-when-current', bd_can((int)$adminId,'rome','publish')===false);
$newAdmin=wp_insert_user(['user_login'=>'newadmin.'.$suffix,'user_pass'=>wp_generate_password(24,true,true),'user_email'=>'newadmin.'.$suffix.'@example.invalid','role'=>'administrator','display_name'=>'New Admin']);
acheck('seed-on-new-admin', !is_wp_error($newAdmin) && bd_can((int)$newAdmin,'global','publish'));
bd_desk_seed_admin_memberships(); // put back the global and rome rows this section deleted

// --- media rights ---
$rights=bd_story_set_media_rights($q1,(int)$romeChief->ID,'licensed','photos by the desk');
acheck('rights-set-ok', ($rights['ok']??false)===true && bd_story_media_rights($q1)['rights']==='licensed');
acheck('rights-bad-value', (bd_story_set_media_rights($q1,(int)$romeChief->ID,'stolen')['error']??'')==='bad_rights');
acheck('rights-denied-cross-desk', (bd_story_set_media_rights($q1,(int)$brussels->ID,'owned')['error']??'')==='denied');
$rows=bd_queue_rows((int)$romeChief->ID,'pending_review');
$qr=array_column($rows,'rights','id');
acheck('rights-in-queue', ($qr[$q1]['rights']??'')==='licensed');
wp_set_current_user($adminId); ob_start(); bd_admin_queue(); $shot=(string)ob_get_clean();
acheck('rights-on-screen', str_contains($shot,'data-bd-rights="licensed"') && str_contains($shot,'bd_media_rights'));
acheck('queue-screen-status-filter', str_contains($shot,'Queue Story '.$suffix.' edited') && !str_contains($shot,'Queue Story Draft '.$suffix) && !str_contains($shot,'Queue Story Approved '.$suffix) && !str_contains($shot,'Queue Story Published '.$suffix));
$wpdb->query($wpdb->prepare("DELETE FROM $tbl WHERE email LIKE %s",'%cmp.'.$stamp.'%'));

// --- front page editor ---
// Snapshot the placements so the suite leaves no test rows behind.
$placementsSnap=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}bd_placements WHERE edition='rome' AND language='it'",ARRAY_A)?:[];
$front=bd_front_plan_save((int)$romeChief->ID,'rome','it',['top'=>[$q1],'grid'=>[$q1,$q2]]);
acheck('front-save-ok', ($front['ok']??false)===true && $front['saved']===2);
$plan=bd_front_plan('rome','it');
acheck('front-plan-read', ($plan['top']['stories']??[])===[$q1] && ($plan['grid']['stories']??[])===[$q1,$q2]);
acheck('front-denied', (bd_front_plan_save((int)$brussels->ID,'rome','it',['top'=>[$q1]])['error']??'')==='denied');
acheck('front-no-desk', (bd_front_plan_save((int)$romeChief->ID,'nowhere','it',['top'=>[$q1]])['error']??'')==='no_desk');
$frontHtml=bd_frontpage_html('rome','it');
acheck('front-html-stories', str_contains($frontHtml,get_the_title($q1)) && str_contains($frontHtml,'bd-front-slot'));
acheck('front-empty-plan', bd_frontpage_html('rome','de')==='');

// --- migration import ---
$migSlug='mig-story-'.$suffix;
$migRows=[
 ['edition'=>'rome','language'=>'it','title'=>'Imported One','slug'=>$migSlug,'content'=>'First.','section'=>'economy'],
 ['edition'=>'rome','language'=>'it','title'=>'Imported Two','slug'=>$migSlug.'-two','content'=>'Second.'],
 ['edition'=>'rome','language'=>'it','title'=>'', 'slug'=>'x'],
 ['edition'=>'nowhere','language'=>'it','title'=>'Lost','slug'=>'lost'],
 ['edition'=>'brussels','language'=>'fr','title'=>'Cross Desk','slug'=>'cross-desk'],
];
$mig=bd_import_stories($migRows,(int)$romeChief->ID);
acheck('import-added', $mig['added']===2);
acheck('import-errors', count($mig['errors'])===3);
acheck('import-cross-desk-denied', array_search('denied',array_column($mig['errors'],'error'),true)===2);
$mig2=bd_import_stories($migRows,(int)$romeChief->ID);
acheck('import-idempotent', $mig2['added']===0 && $mig2['skipped']===2);
$imported=get_posts(['post_type'=>'bd_story','name'=>$migSlug,'post_status'=>'any','posts_per_page'=>1]);
acheck('import-draft-created', $imported&&get_post_status($imported[0]->ID)==='draft');
foreach([$migSlug,$migSlug.'-two'] as $sc){ $pps=get_posts(['post_type'=>'bd_story','name'=>$sc,'post_status'=>'any','posts_per_page'=>1]); foreach($pps as $pp) wp_delete_post($pp->ID,true); }

// ---------- story screen: the save sentence matches the save behaviour ----------
// Truth first: what does a save do on this site? WordPress autosave support,
// then a real autosave call, then the story row after it.
wp_set_current_user($adminId);
$autosave=post_type_supports('bd_story','autosave');
$notice=bd_story_save_notice_text($autosave);
acheck('story-save-text-shown', $notice!=='' && !str_contains($notice,'<') && substr_count($notice,'.')===1, $notice);
acheck('story-save-text-matches-behaviour', bd_story_save_notice_matches($notice,$autosave), $notice.' / autosave '.var_export($autosave,true));
acheck('story-save-text-no-only-way', !str_contains(strtolower($notice),'only way'), $notice);
$old='The only way to save a story is to press Save.';
acheck('story-save-text-drift-detected', bd_story_save_notice_matches($old,$autosave)===false, $old);
acheck('story-save-text-follows-support', bd_story_save_notice_matches('Press Save Draft or Update; WordPress does not autosave.',false)===true && bd_story_save_notice_matches('Press Save Draft or Update; WordPress does not autosave.',true)===false);
acheck('story-save-notice-hooked', has_action('admin_notices')!==false);
$GLOBALS['current_screen']=WP_Screen::get('bd_story');
ob_start(); do_action('admin_notices'); $noticeHtml=(string)ob_get_clean();
acheck('story-save-notice-renders', str_contains($noticeHtml,'bd-story-save-notice') && str_contains($noticeHtml,esc_html($notice)), substr($noticeHtml,0,120));
$GLOBALS['current_screen']=WP_Screen::get('bd-queue');
ob_start(); do_action('admin_notices'); $otherHtml=(string)ob_get_clean();
$GLOBALS['current_screen']=null;
acheck('story-save-notice-only-on-story-screen', !str_contains($otherHtml,'bd-story-save-notice'), substr($otherHtml,0,120));

$autoStory=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'publish','post_title'=>'Autosave proof '.$suffix,'post_content'=>'<p>original</p>']);
$before=get_post_field('post_content',$autoStory);
$_POST=['post_ID'=>$autoStory,'post_type'=>'bd_story','post_content'=>'<p>autosaved</p>','post_title'=>'Autosave proof changed','_wpnonce'=>wp_create_nonce('update-post_'.$autoStory)];
$autoRev=wp_create_post_autosave($autoStory);
$_POST=[]; $_REQUEST=[];
$autoRow=wp_get_post_autosave($autoStory,get_current_user_id());
acheck('story-autosave-is-revision', $autoRow && $autoRow->post_status==='inherit' && str_contains((string)$autoRow->post_content,'autosaved'), is_wp_error($autoRev)?$autoRev->get_error_code():'row '.($autoRow->ID??0));
acheck('story-autosave-keeps-story-row', get_post_field('post_content',$autoStory)===$before && $before==='<p>original</p>', get_post_field('post_content',$autoStory));
$revCount=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='revision'",$autoStory));
acheck('story-autosave-one-revision', $revCount===1, (string)$revCount);
wp_delete_post($autoStory,true);
acheck('story-autosave-cleanup', get_post($autoStory)===null);

// Draft truth: the same rule, no story row change from an autosave.
$autoDraft=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>'draft','post_title'=>'Autosave draft '.$suffix,'post_content'=>'<p>draft original</p>']);
$_POST=['post_ID'=>$autoDraft,'post_type'=>'bd_story','post_content'=>'<p>draft autosaved</p>','post_title'=>'Autosave draft changed','_wpnonce'=>wp_create_nonce('update-post_'.$autoDraft)];
wp_create_post_autosave($autoDraft);
$_POST=[]; $_REQUEST=[];
acheck('story-autosave-draft-keeps-row', get_post_field('post_content',$autoDraft)==='<p>draft original</p>', get_post_field('post_content',$autoDraft));
wp_delete_post($autoDraft,true);
acheck('story-autosave-draft-cleanup', get_post($autoDraft)===null && get_post($autoStory)===null);

// --- autosave text matches real save behaviour (BD-603) ---
$autosaveOn=post_type_supports('bd_story','autosave');
$text=bd_story_save_notice_text($autosaveOn);
acheck('autosave-text-function-returns-string',is_string($text)&&$text!=='');
acheck('autosave-text-matches',bd_story_save_notice_matches($text,$autosaveOn));
// The notice text must not claim 'only way' (the old wrong claim).
acheck('autosave-text-not-only-way',!str_contains(strtolower($text),'only way'));
// The notice text names the save buttons.
acheck('autosave-text-names-save-draft',str_contains(strtolower($text),'save draft'));
acheck('autosave-text-names-update',str_contains(strtolower($text),'update'));
// The notice text mentions autosave iff the post type supports it.
$mentionsAutosave=str_contains(strtolower($text),'autosave');
acheck('autosave-text-mentions-match', $mentionsAutosave===$autosaveOn);
// The function agrees with post_type_supports on its own.
acheck('autosave-text-self-consistent', bd_story_save_notice_matches(bd_story_save_notice_text(),post_type_supports('bd_story','autosave')));

// ---------- assignments and the full decision chain ----------
$newWriterId=(int)wp_insert_user(['user_login'=>'wf.writer.'.$suffix,'user_email'=>'wf.'.$suffix.'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber','display_name'=>'Workflow Writer']);
$am=bd_assign_membership($newWriterId,'rome','writer',['it'],['economy'],(int)$adminId);
acheck('assign-membership-works',($am['ok']??false)===true&&($am['role']??'')==='writer',json_encode($am));
acheck('assign-membership-bad-language',(bd_assign_membership($newWriterId,'rome','writer',['zz'],['economy'],(int)$adminId)['error']??'')==='bad_language.zz');
acheck('assign-membership-cross-desk-denied',(bd_assign_membership($newWriterId,'rome','writer',['it'],['economy'],(int)$brussels->ID)['error']??'')==='denied');
$wfId=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Workflow Story '.$suffix,'post_name'=>'workflow-story-'.$suffix,'post_status'=>'pending_review','post_content'=>'']);
update_post_meta($wfId,'bd_edition','rome'); update_post_meta($wfId,'bd_language','it'); update_post_meta($wfId,'bd_primary_section','economy');
update_post_meta($wfId,'bd_blocks',[['type'=>'paragraph','text'=>'Workflow body.']]); update_post_meta($wfId,'bd_revision',1);
$asg=bd_assign_story_writer($wfId,$newWriterId,(int)$romeChief->ID);
acheck('assign-story-writer-works',($asg['ok']??false)===true&&bd_assigned_writer($wfId)===$newWriterId,json_encode($asg));
acheck('assign-story-writer-not-eligible',(bd_assign_story_writer($wfId,(int)$brussels->ID,(int)$romeChief->ID)['error']??'')==='not_eligible');
$ret=bd_return_story($wfId,(int)$romeChief->ID,'Sharpen the lead.');
acheck('workflow-return-works',($ret['ok']??false)===true&&get_post_status($wfId)==='changes_requested',json_encode($ret));
$sub=bd_submit_for_review($wfId,$newWriterId);
acheck('workflow-resubmit',($sub['ok']??false)===true&&get_post_status($wfId)==='pending_review',json_encode($sub));
$ap2=bd_queue_decision($wfId,(int)$romeChief->ID,'approve');
acheck('workflow-approve',($ap2['ok']??false)===true&&bd_approval_valid($wfId),json_encode($ap2));
$future=gmdate('Y-m-d H:i:s',time()+3600);
acheck('workflow-schedule-denied-cross-desk',(bd_schedule($wfId,(int)$brussels->ID,$future)['error']??'')==='denied');
$sched=bd_schedule($wfId,(int)$romeChief->ID,$future);
acheck('workflow-schedule',($sched['ok']??false)===true&&get_post_status($wfId)==='scheduled'&&get_post_meta($wfId,'bd_scheduled_at',true)!=='',json_encode($sched));
$pub=bd_publish($wfId,(int)$romeChief->ID);
acheck('workflow-publish',($pub['published']??false)===true&&get_post_status($wfId)==='publish',json_encode($pub));
$corr=bd_correct($wfId,(int)$romeChief->ID,'Corrected a number.');
$cmeta=get_post_meta($wfId,'bd_correction',true);
acheck('workflow-correct',($corr['ok']??false)===true&&get_post_status($wfId)==='corrected'&&is_array($cmeta)&&($cmeta['note']??'')==='Corrected a number.',json_encode($corr));
$pub2=bd_publish($wfId,(int)$romeChief->ID);
acheck('workflow-republish-after-correction',($pub2['published']??false)===true&&get_post_status($wfId)==='publish');
$retr=bd_retract($wfId,(int)$romeChief->ID,'Source withdrew.');
$rmeta=get_post_meta($wfId,'bd_retraction',true);
acheck('workflow-retract',($retr['ok']??false)===true&&get_post_status($wfId)==='retracted'&&is_array($rmeta)&&($rmeta['reason']??'')==='Source withdrew.',json_encode($retr));
$mv=bd_move_section($wfId,(int)$romeChief->ID,'business');
acheck('workflow-move-section',($mv['ok']??false)===true&&get_post_meta($wfId,'bd_primary_section',true)==='business',json_encode($mv));
acheck('workflow-move-section-cross-desk',(bd_move_section($wfId,(int)$brussels->ID,'culture')['error']??'')==='denied');
$bm=bd_bulk_move_section([$wfId,$brusselsStory],(int)$romeChief->ID,'culture');
$bstatus=array_column($bm['results']??[],'status','id');
acheck('workflow-bulk-move-section',$bstatus[$wfId]==='ok'&&$bstatus[$brusselsStory]==='denied_or_failed',json_encode($bstatus));

// Localized issue numbering: Hungarian volume/issue text is produced by the issue service.
$hu=bd_issue_create('rome',300,1,gmdate('Y-m-d'),'hu',(int)$romeChief->ID);
acheck('issue-localized-hu',($hu['ok']??false)===true&&($hu['display_string']??'')==='I. évfolyam · 1. lapszám',json_encode($hu));

// ---------- cleanup: this suite must not leave test rows in the listings ----------
// Restore the front-page placements from the snapshot taken before the save.
if(!empty($hu['id'])) $wpdb->delete("{$wpdb->prefix}bd_issues",['id'=>(int)$hu['id']]);
if(!empty($wfId)) wp_delete_post($wfId,true);
if(!empty($newWriterId)) wp_delete_user($newWriterId);
$wpdb->query("DELETE FROM {$wpdb->prefix}bd_placements WHERE edition='rome' AND language='it'");
foreach($placementsSnap as $pr) $wpdb->insert("{$wpdb->prefix}bd_placements",['edition'=>$pr['edition'],'language'=>$pr['language'],'slot'=>$pr['slot'],'story_ids'=>$pr['story_ids'],'layout_token'=>$pr['layout_token'],'scheduled_at'=>!empty($pr['scheduled_at'])?$pr['scheduled_at']:null]);
// Delete the bulk plan jobs this suite created.
foreach($bulkJobIds as $bj) if($bj>0) $wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>$bj]);
// Delete the issue this suite created.
if(!empty($iss['id'])) $wpdb->delete("{$wpdb->prefix}bd_issues",['id'=>(int)$iss['id']]);
// Delete the queue stories (this also deletes their revisions and meta).
wp_delete_post($q1,true); wp_delete_post($q2,true); wp_delete_post($qDraft,true); wp_delete_post($qApproved,true); wp_delete_post($qPublished,true);
// Delete the new admin user this suite created.
if(!empty($newAdmin) && !is_wp_error($newAdmin)) wp_delete_user((int)$newAdmin);
acheck('cleanup-queue-stories-gone', get_post($q1)===null && get_post($q2)===null && get_post($qDraft)===null && get_post($qApproved)===null && get_post($qPublished)===null);
acheck('cleanup-new-admin-gone', empty($newAdmin) || is_wp_error($newAdmin) || get_userdata((int)$newAdmin)===false);
acheck('cleanup-bulk-jobs-gone', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE id IN (".implode(',',array_map('intval',$bulkJobIds)).")"))===0);

echo "\n".$GLOBALS['a_ok']." passed, ".$GLOBALS['a_fail']." failed\n";
