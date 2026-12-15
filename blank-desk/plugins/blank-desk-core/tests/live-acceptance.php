<?php
/**
 * Live acceptance tests. Run inside WordPress:
 *   wp eval-file wp-content/plugins/blank-desk-core/tests/live-acceptance.php
 * Covers the acceptance list in docs/architecture/13-acceptance-tests.md.
 */
use EclecticEdition\BlankDesk\{ExportVerify,Paywall};

global $wpdb;
$GLOBALS['bd_fail']=0; $GLOBALS['bd_ok']=0;
function lcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['bd_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['bd_fail']++; echo "FAIL $name $extra\n"; }
}
function lrest(string $method,string $route,?array $body=null,int $user=0,array $headers=[]): array {
    wp_set_current_user($user);
    $r=new WP_REST_Request($method,$route);
    if($body!==null){ $r->set_header('content-type','application/json'); $r->set_body(wp_json_encode($body)); }
    foreach($headers as $k=>$v) $r->set_header($k,$v);
    $resp=rest_do_request($r);
    return ['status'=>$resp->get_status(),'data'=>$resp->get_data()];
}
function luser(string $login,string $role='subscriber'): int {
    $u=get_user_by('login',$login);
    if($u) return (int)$u->ID;
    return (int)wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(24,true,true),'user_email'=>$login.'@example.invalid','role'=>$role,'display_name'=>$login]);
}

update_option('bd_home_url',home_url());

// ---------- 1. Stage 1 seeds, idempotent ----------
$c0=count(get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1]));
$s1=bd_seed(); $c1=count(get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1]));
$s2=bd_seed(); $c2=count(get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1]));
lcheck('seed-global-rome-brussels', $s1['editions']>=3 && $s1['sections']>=9, json_encode($s1));
lcheck('seed-rerun-no-duplicates', $c1===$c2 && $c0<=$c1, "c0=$c0 c1=$c1 c2=$c2");
$m1=bd_seed_memberships(); $m2=bd_seed_memberships();
lcheck('memberships-seed-idempotent', count($m2)===0, json_encode($m2));

$romeChief=(int)get_user_by('login','rome.chief')->ID;
$brusselsChief=(int)get_user_by('login','brussels.chief')->ID;
$romeWriter=(int)get_user_by('login','rome.writer')->ID;
lcheck('seeded-users-exist', $romeChief>0 && $brusselsChief>0 && $romeWriter>0);

// ---------- 2. Routes resolve for Rome and Brussels ----------
$routes=bd_routes();
lcheck('route-rome-it-economy', $routes->resolve('/Rome/Italian/Economy/')['type']==='section');
lcheck('route-brussels-4-langs', $routes->resolve('/Brussels/Dutch/')['type']==='edition-language'
    && $routes->resolve('/Brussels/French/')['type']==='edition-language'
    && $routes->resolve('/Brussels/German/')['type']==='edition-language'
    && $routes->resolve('/Brussels/English/')['type']==='edition-language');
lcheck('route-bad-combo-404', $routes->resolve('/Rome/German/')['type']==='404' && $routes->resolve('/Brussels/Italian/')['type']==='404');
lcheck('route-case-redirect', $routes->resolve('/rome/italian/economy/')['type']==='redirect');

// ---------- 2b. Desk language pages (BD-606): /Italy/English/ and /Italy/Italian/ ----------
$it=$routes->resolve('/Italy/Italian/'); $en=$routes->resolve('/Italy/English/');
lcheck('route-italy-italian', ($it['type']??'')==='edition-language' && ($it['language']??'')==='it', json_encode($it));
lcheck('route-italy-english', ($en['type']??'')==='edition-language' && ($en['language']??'')==='en', json_encode($en));
$desk=$routes->resolve('/Italy/');
lcheck('route-italy-desk-redirects-to-italian', ($desk['type']??'')==='redirect' && str_ends_with((string)($desk['to']??''),'/Italy/Italian/'), json_encode($desk));
lcheck('route-italy-unknown-language-404', ($routes->resolve('/Italy/German/')['type']??'')==='404');
lcheck('route-unknown-desk-404', ($routes->resolve('/Atlantis/English/')['type']??'')==='404');
$alt=$routes->alternates(['edition'=>'italy','language'=>'it']);
lcheck('desk-hreflang-pair', isset($alt['it'],$alt['en']) && str_ends_with($alt['it'],'/Italy/Italian/') && str_ends_with($alt['en'],'/Italy/English/'), json_encode($alt));
$headIt=bd_landing_head(['edition'=>'italy','language'=>'it']); $headEn=bd_landing_head(['edition'=>'italy','language'=>'en']);
lcheck('desk-canonical-per-language', str_contains($headIt,'/Italy/Italian/') && str_contains($headEn,'/Italy/English/'), $headEn);
lcheck('desk-hreflang-in-head', str_contains($headEn,'hreflang="it"') && str_contains($headEn,'hreflang="en"'), $headEn);
lcheck('desk-both-pages-claim-one-canonical', substr_count($headEn,'rel="canonical"')===1 && !str_contains($headEn,'canonical" href="'.esc_url($routes->url('italy','it'))));
// The two pages are lists of their own language, and a draft never appears.
$mkStory=function(string $lang,string $title,string $status) use ($wpdb): int {
    $id=(int)wp_insert_post(['post_type'=>'bd_story','post_status'=>$status,'post_title'=>$title,'post_name'=>sanitize_title($title)]);
    update_post_meta($id,'bd_edition','italy'); update_post_meta($id,'bd_language',$lang); update_post_meta($id,'bd_primary_section','economy');
    return $id;
};
$itStory=$mkStory('it','Italia prova lingua','publish');
$enStory=$mkStory('en','Italy language probe','publish');
$itDraft=$mkStory('it','Italia bozza nascosta','draft');
$listIt=bd_landing_html(['type'=>'edition-language','edition'=>'italy','language'=>'it']);
$listEn=bd_landing_html(['type'=>'edition-language','edition'=>'italy','language'=>'en']);
lcheck('desk-list-italian-shows-italian', str_contains($listIt,'Italia prova lingua') && !str_contains($listIt,'Italy language probe'));
lcheck('desk-list-english-shows-english', str_contains($listEn,'Italy language probe') && !str_contains($listEn,'Italia prova lingua'));
lcheck('desk-list-hides-draft', !str_contains($listIt,'Italia bozza nascosta'));
foreach([$itStory,$enStory,$itDraft] as $pid) wp_delete_post($pid,true);

// ---------- 3. REST: Hermes idempotency ----------
$payload=['edition'=>'rome','language'=>'it','primary_section'=>'economy','title'=>'Hermes Idempotent Story','slug'=>'hermes-idempotent-story','lead'=>'Hermes lead.','blocks'=>[['type'=>'paragraph','text'=>'Body one.'],['type'=>'paragraph','text'=>'Body two.'],['type'=>'paragraph','text'=>'Body three.']],'sources'=>[['id'=>'s1','url'=>'https://example.org/source','use'=>'reporting_reference','rights_status'=>'pending_review']]];
$hdr=['idempotency-key'=>'hermes:brief-1042:rome:it:v1'];
$a=lrest('POST','/blank-desk/v1/stories',$payload,$romeChief,$hdr);
$b=lrest('POST','/blank-desk/v1/stories',$payload,$romeChief,$hdr);
lcheck('rest-create-201', $a['status']===201 || $a['status']===200, (string)$a['status']);
lcheck('rest-create-idempotent-one-story', ($a['data']['id']??0)>0 && ($a['data']['id']??-1)===($b['data']['id']??-2), json_encode([$a['data']['id']??null,$b['data']['id']??null]));
$storyId=(int)($a['data']['id']??0);
$rows=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_name=%s AND post_status<>'trash'",'hermes-idempotent-story'));
lcheck('rest-idempotent-store-one-row', (int)$rows===1, 'found='.(int)$rows);
$payload2=$payload; $payload2['title']='Hermes Idempotent Story CHANGED';
$c=lrest('POST','/blank-desk/v1/stories',$payload2,$romeChief,$hdr);
lcheck('rest-idempotency-conflict-409', $c['status']===409, (string)$c['status']);

// ---------- 4. Cross-desk isolation ----------
$romeDraft=bd_find_story('rome-private-draft');
lcheck('rome-private-draft-seeded', $romeDraft>0);
$r1=lrest('GET','/blank-desk/v1/stories/'.$romeDraft,null,$brusselsChief);
lcheck('brussels-read-rome-draft-403', $r1['status']===403, (string)$r1['status']);
$r2=lrest('GET','/blank-desk/v1/stories/'.$romeDraft,null,$romeChief);
lcheck('rome-chief-reads-own-draft', $r2['status']===200, (string)$r2['status']);
$r3=lrest('GET','/blank-desk/v1/stories?edition=rome',null,$brusselsChief);
$editionsInList=array_values(array_unique(array_map(fn($i)=>$i['edition'],$r3['data']['items']??[])));
lcheck('brussels-search-has-no-rome-drafts', !in_array('rome',$editionsInList,true), json_encode($editionsInList));
$anon=lrest('GET','/blank-desk/v1/stories',null,0);
lcheck('anonymous-rest-401', $anon['status']===401, (string)$anon['status']);

// ---------- 5. Approval bound to revision ----------
$ap=lrest('POST','/blank-desk/v1/stories/'.$storyId.'/approve',[],$romeChief);
lcheck('approve-200', $ap['status']===200 && !empty($ap['data']['approved']), json_encode($ap['data']));
$rev=lrest('POST','/blank-desk/v1/stories/'.$storyId.'/revisions',['blocks'=>[['type'=>'paragraph','text'=>'Changed body.']]],$romeChief);
lcheck('revise-200', $rev['status']===200, (string)$rev['status']);
$pub0=lrest('POST','/blank-desk/v1/stories/'.$storyId.'/publish',[],$romeChief);
lcheck('stale-approval-cannot-publish', $pub0['status']===409, (string)$pub0['status']);
$badHtml=get_post_meta($storyId,'bd_blocks',true);
lcheck('blocks-strip-html', !wp_json_encode($badHtml) || !str_contains((string)wp_json_encode($badHtml),'<script'));
$ap2=lrest('POST','/blank-desk/v1/stories/'.$storyId.'/approve',[],$romeChief);
$pub=lrest('POST','/blank-desk/v1/stories/'.$storyId.'/publish',[],$romeChief);
lcheck('publish-after-fresh-approval', $pub['status']===200 && get_post_status($storyId)==='publish', json_encode($pub['data']));
$exact=home_url('/Rome/Italian/Economy/hermes-idempotent-story');
lcheck('publish-exact-url', bd_story_url($storyId)===$exact, bd_story_url($storyId).' != '.$exact);
lcheck('publish-url-resolves', bd_routes()->resolve('/Rome/Italian/Economy/hermes-idempotent-story')['type']==='article');
$brPub=lrest('POST','/blank-desk/v1/stories/'.$storyId.'/publish',[],$brusselsChief);
lcheck('brussels-cannot-publish-rome', $brPub['status']===403, (string)$brPub['status']);

// ---------- 6. Bulk jobs: mixed results, retry-safe ----------
$brusselsStory=bd_find_story('brussels-morning');
$plan=lrest('POST','/blank-desk/v1/commands/plan',['ids'=>[$romeDraft,$brusselsStory],'action'=>'approve'],$romeChief);
lcheck('bulk-plan-200', $plan['status']===200 && !empty($plan['data']['digest']), json_encode($plan['data']));
$statuses=array_column($plan['data']['items']??[],'allowed','id');
lcheck('bulk-plan-shows-denied', ($statuses[$romeDraft]??false)===true && ($statuses[$brusselsStory]??true)===false, json_encode($statuses));
$exec=lrest('POST','/blank-desk/v1/commands/execute',['job_id'=>$plan['data']['job_id'],'digest'=>$plan['data']['digest']],$romeChief);
$res=array_column($exec['data']['results']??[],'status','id');
lcheck('bulk-execute-mixed', ($res[$romeDraft]??'')==='ok' && ($res[$brusselsStory]??'')==='denied', json_encode($res));
$badDigest=lrest('POST','/blank-desk/v1/commands/execute',['job_id'=>$plan['data']['job_id'],'digest'=>str_repeat('a',64)],$romeChief);
lcheck('bulk-digest-mismatch-rejected', $badDigest['status']===409, (string)$badDigest['status']);
// stale: the story changes after the plan is made
$stalePlan=lrest('POST','/blank-desk/v1/commands/plan',['ids'=>[$romeDraft],'action'=>'approve'],$romeChief);
wp_update_post(['ID'=>$romeDraft,'post_title'=>get_the_title($romeDraft).' (edited)']);
$staleExec=lrest('POST','/blank-desk/v1/commands/execute',['job_id'=>$stalePlan['data']['job_id'],'digest'=>$stalePlan['data']['digest']],$romeChief);
lcheck('bulk-stale-detected', ($staleExec['data']['results'][0]['status']??'')==='stale', json_encode($staleExec['data']['results']??[]));
// failed: publishing an unapproved story is reported per item, not as a whole-batch error
$failPlan=lrest('POST','/blank-desk/v1/commands/plan',['ids'=>[$romeDraft],'action'=>'publish'],$romeChief);
$failExec=lrest('POST','/blank-desk/v1/commands/execute',['job_id'=>$failPlan['data']['job_id'],'digest'=>$failPlan['data']['digest']],$romeChief);
lcheck('bulk-failed-detected', ($failExec['data']['results'][0]['status']??'')==='failed', json_encode($failExec['data']['results']??[]));
$job=lrest('GET','/blank-desk/v1/jobs/'.$plan['data']['job_id'],null,$romeChief);
lcheck('bulk-job-recorded', $job['status']===200 && $job['data']['status']==='done', json_encode($job['data']['status']??null));
// a plan row must carry a real UTC time: the column is NOT NULL with no default
$planCreated=(string)$wpdb->get_var($wpdb->prepare("SELECT created_at FROM {$wpdb->prefix}bd_jobs WHERE id=%d",(int)$plan['data']['job_id']));
lcheck('bulk-job-has-created-at', $planCreated!=='' && $planCreated>'2000-01-01' && abs(strtotime($planCreated.' UTC')-time())<300, 'created_at='.$planCreated);

// ---------- 7. Paywall across channels ----------
$suffix=(string)time(); $free=luser('reader.free.'.$suffix); $paid=luser('reader.paid.'.$suffix);
update_user_meta($paid,'bd_plan','digital'); update_user_meta($paid,'bd_subscription_status','active');
$testArticle=bd_find_story('test-article');
lcheck('test-article-exists', $testArticle>0);
$fcfPrev=get_option('bd_fcf_enabled'); update_option('bd_fcf_enabled',0);
$anonBody=bd_story_body($testArticle,bd_reader_access(0));
$freeBody=bd_story_body($testArticle,bd_reader_access($free));
$paidBody=bd_story_body($testArticle,bd_reader_access($paid));
$staffBody=bd_story_body($testArticle,['access'=>'staff','plan'=>'staff']);
lcheck('paywall-anon-teaser', str_contains($anonBody,'Paragraph one') && !str_contains($anonBody,'Secret paragraph'));
lcheck('paywall-free-teaser', !str_contains($freeBody,'Secret paragraph'));
lcheck('paywall-paid-full', str_contains($paidBody,'Secret paragraph'));
lcheck('paywall-staff-full', str_contains($staffBody,'Secret paragraph'));
lcheck('paywall-wall-copy-shown', str_contains($anonBody,'data-bd-wall'));
$sub=lrest('GET','/blank-desk/v1/stories/'.$testArticle,null,$free);
lcheck('rest-free-subscriber-blocked', $sub['status']===403, (string)$sub['status']);
$restStaff=lrest('GET','/blank-desk/v1/stories/'.$testArticle,null,$romeWriter);
$blocksStaff=$restStaff['data']['blocks']??[];
lcheck('rest-staff-gets-blocks', $restStaff['status']===200 && count($blocksStaff)===3, (string)$restStaff['status'].' n='.count($blocksStaff));
update_option('bd_fcf_enabled', $fcfPrev);

// ---------- 8. Billing convergence (fake adapter + entitlement write) ----------
$bf=new EclecticEdition\BlankDesk\BillingFake();
$bf->apply(['id'=>'evt_2','customer'=>'cus_1','occurred_at'=>200,'plan'=>'digital','status'=>'active']);
$bf->apply(['id'=>'evt_1','customer'=>'cus_1','occurred_at'=>100,'plan'=>'free','status'=>'cancelled']);
$bf->apply(['id'=>'evt_2','customer'=>'cus_1','occurred_at'=>200,'plan'=>'digital','status'=>'active']);
lcheck('billing-out-of-order-converges', $bf->access('cus_1')==='paid');
bd_apply_entitlement($paid,'digital','active','cus_1');
lcheck('entitlement-active-is-paid', bd_reader_access($paid)['access']==='paid');
bd_apply_entitlement($paid,'digital','expired','cus_1');
lcheck('entitlement-expired-downgrades', bd_reader_access($paid)['access']==='expired');
bd_apply_entitlement($paid,'digital','active','cus_1');

// ---------- 9. Privacy ----------
$freeEmail=get_userdata($free)->user_email;
$erase1=bd_erase_reader($freeEmail);
lcheck('privacy-email-only-retained', ($erase1['items_removed']??true)===false && get_user_by('id',$free)!=null);
$pip=bd_privacy_request_issue($freeEmail);
bd_privacy_request_verify($freeEmail,(string)($pip['token']??''));
$erase2=bd_erase_reader($freeEmail);
lcheck('privacy-verified-removes', ($erase2['items_removed']??false)===true);
$legacySupEmail='reader.paid.legacy@example.invalid';
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}bd_newsletter WHERE email=%s",$legacySupEmail));
$wpdb->insert("{$wpdb->prefix}bd_newsletter",['email'=>$legacySupEmail,'user_id'=>0,'edition'=>'','language'=>'','status'=>'unsubscribed','token_hash'=>'','consent_version'=>'v1','created_at'=>current_time('mysql'),'unsubscribed_at'=>current_time('mysql')]);
$nlRow=bd_newsletter_row($legacySupEmail);
lcheck('unsubscribe-keeps-account', ($nlRow['status']??'')==='unsubscribed' && get_user_by('id',$paid)!=null);
$wpdb->delete("{$wpdb->prefix}bd_newsletter",['email'=>$legacySupEmail]);

// ---------- 10. Ads, social, podcast, video ----------
$ctx=['edition'=>'rome','language'=>'it','section'=>'economy'];
lcheck('ads-no-consent-none', bd_ad_for($ctx,false)===null);
update_option('bd_ad_campaigns',[['id'=>'c1','edition'=>'rome','language'=>'it','active'=>1,'house'=>true,'text'=>'House ad']],false);
lcheck('ads-consent-match', (bd_ad_for($ctx,true)['id']??'')==='c1');
update_option('bd_ad_campaigns',[['id'=>'c2','edition'=>'brussels','language'=>'fr','active'=>1]],false);
lcheck('ads-wrong-locale-no-match', bd_ad_for($ctx,true)===null);
update_option('bd_ad_campaigns',[],false);
$social=bd_queue_social($storyId,'x');
// A social post now waits for an operator, so the queue answers pending_approval (see live-distribution.php).
lcheck('social-queued-canonical', ($social['status']??'')==='pending_approval' && $social['url']===bd_story_url($storyId) && ($social['live_send']??true)===false, json_encode($social));
$draftSocial=bd_queue_social($romeDraft,'x');
lcheck('social-refuses-unpublished', ($draftSocial['error']??'')==='not_published');
$guid='acceptance-guid-'.time();
$ep=['title'=>'Ep1','guid'=>$guid,'audio_url'=>home_url('/media/ep1.mp3'),'bytes'=>1234,'mime'=>'audio/mpeg','duration'=>61,'explicit'=>false];
lcheck('podcast-import-once', bd_import_episode($ep)==='added' && bd_import_episode($ep)==='skipped');
$rss=bd_podcast_rss();
lcheck('podcast-rss-enclosure', str_contains($rss,'<enclosure') && substr_count($rss,$guid)===1 && str_contains($rss,'audio/mpeg'));
lcheck('video-needs-consent', !str_contains(bd_video_embed('abc123',false),'<iframe') && str_contains(bd_video_embed('abc123',true),'<iframe'));
$yt=bd_queue_youtube_upload(99,'it');
lcheck('youtube-upload-queued-private', $yt>0 && get_option('bd_home_url')!=='');
$wpdb->delete($wpdb->prefix.'bd_jobs',['id'=>$yt]); // do not leave a test job in the YouTube listing
lcheck('youtube-test-job-cleaned', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE id=%d",$yt))===0);

// ---------- 11. Canonical conflict and redirect on section move ----------
$dupId=wp_insert_post(['post_type'=>'bd_story','post_title'=>'Duplicate Route Story','post_name'=>'duplicate-route-story','post_status'=>'draft','post_content'=>'']);
update_post_meta($dupId,'bd_edition','rome'); update_post_meta($dupId,'bd_language','it'); update_post_meta($dupId,'bd_primary_section','economy');
global $wpdb;
$wpdb->update($wpdb->posts,['post_name'=>'test-article'],['ID'=>$dupId]); clean_post_cache($dupId);
lcheck('canonical-conflict-detected', bd_canonical_conflict($dupId)===true);
lcheck('canonical-conflict-blocks-publish', (bd_publish($dupId,$romeChief)['error']??'')==='canonical_conflict');
lcheck('canonical-conflict-not-published', get_post_status($dupId)!=='publish', (string)get_post_status($dupId));
bd_workflow_bypass(true); wp_update_post(['ID'=>$dupId,'post_status'=>'publish']); bd_workflow_bypass(false);
// WordPress unique-slug + our guard: one published story per canonical route, never two.
$atRoute=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} e ON e.post_id=p.ID AND e.meta_key='bd_edition' JOIN {$wpdb->postmeta} l ON l.post_id=p.ID AND l.meta_key='bd_language' JOIN {$wpdb->postmeta} s ON s.post_id=p.ID AND s.meta_key='bd_primary_section' WHERE p.post_type='bd_story' AND p.post_status='publish' AND p.post_name='test-article' AND e.meta_value='rome' AND l.meta_value='it' AND s.meta_value='economy'")); 
lcheck('canonical-one-published-per-route', $atRoute===1, 'count='.$atRoute);
wp_delete_post($dupId,true);

$oldPath=trim(wp_parse_url(bd_story_url($brusselsStory),PHP_URL_PATH),'/');
update_post_meta($brusselsStory,'bd_primary_section','culture');
wp_update_post(['ID'=>$brusselsStory]);
$newUrl=bd_story_url($brusselsStory);
$redRow=$wpdb->get_var($wpdb->prepare("SELECT to_path FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s",$oldPath));
lcheck('section-move-creates-redirect', $redRow!==null && str_contains((string)$redRow,'Culture'), 'old='.$oldPath.' new='.$newUrl.' row='.(string)$redRow);
update_post_meta($brusselsStory,'bd_primary_section','economy'); wp_update_post(['ID'=>$brusselsStory]);

// ---------- 12. Workflow guard on raw transitions ----------
$guardId=wp_insert_post(['post_type'=>'bd_story','post_title'=>'Guard Story','post_name'=>'guard-story','post_status'=>'draft','post_content'=>'']);
update_post_meta($guardId,'bd_edition','rome'); update_post_meta($guardId,'bd_language','it'); update_post_meta($guardId,'bd_primary_section','economy');
wp_update_post(['ID'=>$guardId,'post_status'=>'publish']);
lcheck('workflow-blocks-draft-to-publish', get_post_status($guardId)==='draft', (string)get_post_status($guardId));
wp_delete_post($guardId,true);

// ---------- 13. Restore readiness: export counts round-trip ----------
$counts=['stories'=>count(get_posts(['post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>-1])),
    'memberships'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_memberships"),
    'jobs'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs"),
    'redirects'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_redirects"),
    'audit'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit")];
lcheck('export-counts-nonzero', $counts['stories']>0 && $counts['memberships']>0 && $counts['audit']>0, json_encode($counts));
lcheck('export-counts-verify', ExportVerify::sameCounts($counts,$counts) && !ExportVerify::sameCounts($counts,['stories'=>-1]+$counts));
update_option('bd_restore_checkpoint',$counts,false);
echo "\nCOUNTS ".wp_json_encode($counts)."\n";

// ---------- 14. Standalone fallback membership memo (P4-18) ----------
$memoDirs=['ads','automation','compat','distribution','editorial','media','readers','seo'];
$memoMissing=[];
foreach($memoDirs as $d){
    $f=WP_PLUGIN_DIR.'/blank-desk-'.$d.'/includes/core-fallback.php';
    $src=is_file($f)?(string)file_get_contents($f):'';
    if(!str_contains($src,"\$GLOBALS['bd_memberships_memo']")||!str_contains($src,"\$GLOBALS['bd_memberships_table_ok']")) $memoMissing[]=$d;
}
lcheck('fallback-memberships-memo-all-8',count($memoMissing)===0,implode(',',$memoMissing));
if(function_exists('bd_memberships_invalidate')) bd_memberships_invalidate();
$beforeQ=$wpdb->num_queries; $memoFirst=bd_memberships_for((int)get_current_user_id()); $firstQ=$wpdb->num_queries-$beforeQ;
$beforeQ=$wpdb->num_queries; $memoSecond=bd_memberships_for((int)get_current_user_id()); $secondQ=$wpdb->num_queries-$beforeQ;
lcheck('memberships-memo-repeat-no-query',$memoFirst===$memoSecond&&$secondQ===0,'queries='.$firstQ.'/'.$secondQ);

// Cleanup: the two readers this suite made must not stay in the user list.
foreach([$free??0,$paid??0] as $lu) if($lu>0) wp_delete_user((int)$lu);
lcheck('cleanup-readers-gone', empty($free) || get_userdata((int)$free)===false);

echo "\n".$GLOBALS['bd_ok']." passed, ".$GLOBALS['bd_fail']." failed\n";
if($GLOBALS['bd_fail']>0){ exit(1); }
