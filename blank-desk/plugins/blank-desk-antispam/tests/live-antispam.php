<?php
/**
 * Live checks for Blank Desk Anti-Spam. Run:
 * wp eval-file wp-content/plugins/blank-desk-antispam/tests/live-antispam.php --allow-root
 *
 * The suite uses synthetic qxbdsp* tokens for training tests and puts every option,
 * list, counter, model value, log row, comment, post and audit row back at the end.
 */
defined('ABSPATH')||exit;
$GLOBALS['bdsp_ok']=0; $GLOBALS['bdsp_fail']=0;
function bdsp_check(string $name,bool $cond,string $detail=''): void {
    $GLOBALS[$cond?'bdsp_ok':'bdsp_fail']++;
    echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n";
}

global $wpdb;
$logTable=bd_spam_table_log();
$tokenTable=bd_spam_table_tokens();
$optionKeys=['bd_spam_settings','bd_spam_blocklist','bd_spam_allowlist','bd_spam_stats','bd_spam_model'];
$snap=[];
foreach($optionKeys as $k) $snap[$k]=get_option($k,null);
$startLog=(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM $logTable");
$auditTable=$wpdb->prefix.'bd_audit';
$startAudit=bd_spam_table_exists($auditTable)?(int)$wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM $auditTable"):0;
$oldPost=$_POST; $oldServer=$_SERVER; $oldUser=get_current_user_id();
$createdComments=[]; $createdPosts=[]; $usedIps=[];
$admins=get_users(['role'=>'administrator','number'=>1,'fields'=>'ID']);
$adminId=$admins?(int)$admins[0]:1;
$_POST=[];
$_SERVER['REMOTE_ADDR']='203.0.113.5';
$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (X11; Linux x86_64) AntiSpamTest';
add_filter('notify_moderator','__return_false');
add_filter('notify_post_author','__return_false');
add_filter('comment_flood_filter','__return_false');

function bdsp_insert_log(array $over=[]): int {
    global $wpdb;
    $now=bd_spam_utc_now();
    $row=array_merge([
        'source'=>'generic','source_ref'=>0,'form_ref'=>'','verdict'=>'hold','status'=>'new','score'=>0.75,
        'reasons'=>'[]','author'=>'','email'=>'','excerpt'=>'','ip_hash'=>'','learned'=>0,'created_at'=>$now,'updated_at'=>$now,
    ],$over);
    if(is_array($row['reasons'])) $row['reasons']=wp_json_encode($row['reasons']);
    $wpdb->insert(bd_spam_table_log(),$row);
    return (int)$wpdb->insert_id;
}

function bdsp_ip(string $ip): string {
    $GLOBALS['usedIps'][]=$ip;
    return $ip;
}

// ---------------------------------------------------------------------------
// 1. Schema and seed
// ---------------------------------------------------------------------------
bdsp_check('log table exists',bd_spam_table_exists($logTable));
bdsp_check('token table exists',bd_spam_table_exists($tokenTable));
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $logTable"));
$need=['source','source_ref','form_ref','verdict','status','score','reasons','author','email','excerpt','ip_hash','learned','created_at','updated_at'];
bdsp_check('log columns complete',array_diff($need,$cols)===[],implode(',',array_diff($need,$cols)));
$model=bd_spam_model();
bdsp_check('seed spam docs',(int)$model['doc_spam']>=60,(string)$model['doc_spam']);
bdsp_check('seed safe docs',(int)$model['doc_ham']>=80,(string)$model['doc_ham']);
$vocab=(int)$wpdb->get_var("SELECT COUNT(*) FROM $tokenTable");
bdsp_check('seed vocabulary', $vocab>=1500,(string)$vocab);
bdsp_check('seed stamped',(int)$model['seed_version']===BD_SPAM_SEED_VERSION);

// ---------------------------------------------------------------------------
// 2. Classifier preview
// ---------------------------------------------------------------------------
$spamText='Buy cheap viagra online without prescription, best prices and fast delivery. Click here now!';
$hamText='I have a news tip about the construction work on Main Street. Please contact me by email.';
$statsBefore=bd_spam_stats(); $countsBefore=bd_spam_log_counts(); $modelBefore=bd_spam_model();
$r=bd_spam_preview(['content'=>$spamText,'author'=>'','email'=>'','skip_ua'=>true]);
bdsp_check('preview obvious spam', $r['verdict']==='spam'&&$r['score']>=0.90,'score '.$r['score']);
bdsp_check('preview spam has reasons',$r['reasons']!==[]);
$r=bd_spam_preview(['content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','skip_ua'=>true]);
bdsp_check('preview obvious ham', $r['verdict']==='ham'&&$r['score']<0.50,'score '.$r['score']);
$r=bd_spam_preview(['content'=>'Free concert tickets are available for local residents this Saturday. Visit our website for details.','author'=>'Events Desk','email'=>'events@example.org','skip_ua'=>true]);
bdsp_check('preview local event ham',$r['verdict']==='ham','score '.$r['score']);
$r=bd_spam_preview(['content'=>'Hey, I make $10k a month from home and you can too. Message me on Telegram.','author'=>'Mark','email'=>'mark@gmail.com','skip_ua'=>true]);
bdsp_check('preview income scam spam',$r['verdict']==='spam','score '.$r['score']);
$r=bd_spam_preview(['content'=>'WARNING: Your computer is infected. Call this number immediately to fix it.','author'=>'Support','email'=>'support@example.com','skip_ua'=>true]);
bdsp_check('preview tech support scam spam',$r['verdict']==='spam','score '.$r['score']);
$r=bd_spam_preview(['content'=>'Your website is not on the first page of Google. I can help with backlinks.','author'=>'SEO','email'=>'seo@example.com','skip_ua'=>true]);
bdsp_check('preview seo solicitation caught',$r['verdict']!=='ham','verdict '.$r['verdict'].' score '.$r['score']);
bdsp_check('preview changes no stats',bd_spam_stats()===$statsBefore);
bdsp_check('preview changes no log',bd_spam_log_counts()===$countsBefore);
bdsp_check('preview changes no model',bd_spam_model()===$modelBefore);

// ---------------------------------------------------------------------------
// 3. Form engine: allow, block, test mode, hard clues
// ---------------------------------------------------------------------------
$s0=bd_spam_stats();
$res=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$spamText,'author'=>'Promo','email'=>'promo@example.com','form_id'=>'42','ip'=>'203.0.113.10','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('form spam blocked',$res['verdict']==='spam'&&$res['apply']==='block'&&$res['blocked']===true,'apply '.$res['apply'].' score '.$res['score']);
bdsp_check('form spam logged',$res['log_id']>0);
$row=bd_spam_log_get((int)$res['log_id']);
bdsp_check('log row fields',$row&&$row['source']==='contact-form-7'&&$row['form_ref']==='42'&&$row['verdict']==='spam'&&$row['status']==='new');
bdsp_check('log keeps excerpt',$row&&str_contains((string)$row['excerpt'],'viagra'));
bdsp_check('log reasons stored',$row&&str_contains((string)$row['reasons'],'code'));
bdsp_check('log IP is hashed only',$row&&strlen((string)$row['ip_hash'])===64&&(string)$row['ip_hash']!=='203.0.113.10');
$s1=bd_spam_stats();
bdsp_check('stats count block',$s1['checked']===$s0['checked']+1&&$s1['spam']===$s0['spam']+1&&$s1['blocked']===$s0['blocked']+1);

$res=bd_spam_check(['source'=>'wpforms','context'=>'form','content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','ip'=>'203.0.113.11','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('form ham delivered',$res['verdict']==='ham'&&$res['apply']==='allow'&&$res['blocked']===false&&$res['log_id']===0);

// Review-band form message: logged, not blocked.
$tmp=$snap['bd_spam_settings']; $tmp['spam_threshold']=0.99; $tmp['hold_threshold']=0.90; update_option('bd_spam_settings',bd_spam_normalise_settings($tmp),false);
$review=bd_spam_check(['source'=>'elementor','context'=>'form','content'=>'Your website is not on the first page of Google. I can help with backlinks.','author'=>'SEO','email'=>'seo@example.com','ip'=>'203.0.113.12','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('form review band is hold',$review['verdict']==='hold','score '.$review['score']);
bdsp_check('form review band is delivered',$review['apply']==='allow'&&$review['blocked']===false&&$review['log_id']>0);
update_option('bd_spam_settings',$snap['bd_spam_settings'],false);

$tmp=$snap['bd_spam_settings']; $tmp['mode']='test'; update_option('bd_spam_settings',bd_spam_normalise_settings($tmp),false);
$testMode=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$spamText,'author'=>'Promo','email'=>'promo@example.com','ip'=>'203.0.113.13','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('test mode classifies but allows',$testMode['verdict']==='spam'&&$testMode['apply']==='allow'&&$testMode['enforced']===false&&$testMode['blocked']===false&&$testMode['log_id']>0);
update_option('bd_spam_settings',$snap['bd_spam_settings'],false);

$hp=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'Bot','email'=>'bot@example.com','honeypot'=>'filled by bot','ip'=>'203.0.113.14','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('honeypot blocks',$hp['verdict']==='spam'&&$hp['hard']===true&&$hp['apply']==='block');
bdsp_check('honeypot reason',in_array('honeypot',array_column($hp['reasons'],'code'),true));

$fast=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','timestamp'=>(int)round(microtime(true)*1000)-200,'ip'=>'203.0.113.15','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('too fast blocks',$fast['verdict']==='spam'&&in_array('too_fast',array_column($fast['reasons'],'code'),true));
$slow=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','timestamp'=>(int)round(microtime(true)*1000)-5000,'ip'=>'203.0.113.16','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('normal timing allowed',$slow['verdict']==='ham'&&!in_array('too_fast',array_column($slow['reasons'],'code'),true));

// ---------------------------------------------------------------------------
// 4. Lists, allowlist and rate limit
// ---------------------------------------------------------------------------
bd_spam_save_list('blocklist','email','spammer@example.invalid');
bd_spam_save_list('blocklist','domain','bad-domain.invalid');
bd_spam_save_list('blocklist','keyword','qxbdspforbiddenword');
bd_spam_add_to_list('blocklist','ip',"203.0.113.55\nnot-an-ip");
$blk=bd_spam_lists_all('blocklist');
bdsp_check('list email sanitized',in_array('spammer@example.invalid',$blk['email'],true));
bdsp_check('list IP hashed and invalid skipped',count($blk['ip'])===1&&$blk['ip'][0]===bd_spam_ip_hash('203.0.113.55'));
$rawOption=maybe_serialize(get_option('bd_spam_blocklist',[]));
bdsp_check('raw IP not stored in option',!str_contains($rawOption,'203.0.113.55'));
$e=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'X','email'=>'spammer@example.invalid','ip'=>'203.0.113.17','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('blocked email caught',$e['verdict']==='spam'&&in_array('blocked_email',array_column($e['reasons'],'code'),true));
$d=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'X','email'=>'x@sub.bad-domain.invalid','ip'=>'203.0.113.18','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('blocked domain caught',in_array('blocked_domain',array_column($d['reasons'],'code'),true));
$k=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>'A normal note with qxbdspforbiddenword inside.','author'=>'X','email'=>'x@example.org','ip'=>'203.0.113.19','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('blocked keyword caught',in_array('blocked_keyword',array_column($k['reasons'],'code'),true));
$ipr=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','ip'=>'203.0.113.55','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('blocked IP caught',in_array('blocked_ip',array_column($ipr['reasons'],'code'),true));
bd_spam_save_list('allowlist','email','trusted@example.invalid');
bd_spam_save_list('blocklist','email',"spammer@example.invalid\ntrusted@example.invalid");
$al=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$spamText,'author'=>'Trusted','email'=>'trusted@example.invalid','ip'=>'203.0.113.20','user_agent'=>'Mozilla/5.0','skip_rate_limit'=>true]);
bdsp_check('allowlist skips all checks',$al['verdict']==='ham'&&$al['apply']==='allow'&&!empty($al['allowlisted'])&&$al['log_id']===0);
update_option('bd_spam_blocklist',$snap['bd_spam_blocklist'],false);
update_option('bd_spam_allowlist',$snap['bd_spam_allowlist'],false);

$san=bd_spam_sanitize_list('email',"Good@Example.com\n@domain.invalid\nnot-an-email");
bdsp_check('email list parsing',$san===['good@example.com','@domain.invalid'],implode(',',$san));
$sandom=bd_spam_sanitize_list('domain',"*.Bad.Example\nhttp://x.test\nplain.com");
bdsp_check('domain list parsing',$sandom===['bad.example','plain.com'],implode(',',$sandom));

$tmp=$snap['bd_spam_settings']; $tmp['rate_limit']=2; $tmp['rate_window']=600; update_option('bd_spam_settings',bd_spam_normalise_settings($tmp),false);
$rlIp='203.0.113.77'; bd_spam_rate_reset(bd_spam_ip_hash($rlIp)); $usedIps[]=$rlIp;
for($i=1;$i<=2;$i++){
    $ok=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','ip'=>$rlIp,'user_agent'=>'Mozilla/5.0']);
    bdsp_check('rate limit allows call '.$i,$ok['verdict']==='ham',($ok['verdict']??'').' '.($ok['score']??''));
}
$third=bd_spam_check(['source'=>'contact-form-7','context'=>'form','content'=>$hamText,'author'=>'Tom','email'=>'tom@example.org','ip'=>$rlIp,'user_agent'=>'Mozilla/5.0']);
bdsp_check('rate limit blocks third call',$third['verdict']==='spam'&&in_array('rate_limit',array_column($third['reasons'],'code'),true));
bd_spam_rate_reset(bd_spam_ip_hash($rlIp));
update_option('bd_spam_settings',$snap['bd_spam_settings'],false);

// ---------------------------------------------------------------------------
// 5. Learning, feedback, review and retention
// ---------------------------------------------------------------------------
$learnBefore=bd_spam_stats();
$okS=bd_spam_train('qxbdspalpha qxbdspalpha qxbdspbeta qxbdspgamma qxbdspdelta','spam');
$okH=bd_spam_train('qxbdspone qxbdspone qxbdspsecond qxbdspthird qxbdspfourth','ham');
bdsp_check('train spam and ham',$okS===true&&$okH===true);
$modelAfter=bd_spam_model();
bdsp_check('training bumps doc counts',(int)$modelAfter['doc_spam']===(int)$snap['bd_spam_model']['doc_spam']+1&&(int)$modelAfter['doc_ham']===(int)$snap['bd_spam_model']['doc_ham']+1);
$alpha=(int)$wpdb->get_var($wpdb->prepare("SELECT spam FROM $tokenTable WHERE token=%s",'qxbdspalpha'));
bdsp_check('trained token stored and capped',$alpha===2,(string)$alpha);
$nb=bd_spam_nb_score('qxbdspalpha qxbdspbeta qxbdspgamma qxbdspdelta');
bdsp_check('trained spam scores positive',$nb['log_odds']>0.5,(string)$nb['log_odds']);
$learnBefore=bd_spam_stats();
$fid=bdsp_insert_log(['source'=>'generic','verdict'=>'hold','status'=>'new','excerpt'=>'qxbdspfeedback qxbdspfeedback qxbdspsecond','author'=>'qxbdspauthor','email'=>'qx@example.invalid']);
bdsp_check('feedback spam returns true',bd_spam_feedback($fid,'spam')===true);
$frow=bd_spam_log_get($fid);
$learnAfter=bd_spam_stats();
bdsp_check('feedback spam learns once',$frow['status']==='spam'&&(int)$frow['learned']===1&&$learnAfter['learned_spam']===$learnBefore['learned_spam']+1);
$fbToken=(int)$wpdb->get_var($wpdb->prepare("SELECT spam FROM $tokenTable WHERE token=%s",'qxbdspfeedback'));
bdsp_check('feedback token learned',$fbToken>0,(string)$fbToken);
bd_spam_feedback($fid,'ham');
$frow=bd_spam_log_get($fid);
bdsp_check('feedback correction trains ham',$frow['status']==='ham'&&(int)$frow['learned']===1);
$learnMid=bd_spam_stats();
bd_spam_feedback($fid,'ham');
$learnSame=bd_spam_stats();
bdsp_check('same feedback does not retrain',$learnSame['learned_spam']===$learnMid['learned_spam']&&$learnSame['learned_ham']===$learnMid['learned_ham']);
bdsp_check('review delete removes row',bd_spam_admin_review($fid,'delete')===true&&bd_spam_log_get($fid)===null);
bdsp_check('review missing row fails',bd_spam_admin_review(99999999,'spam')===false);

$oldId=bdsp_insert_log(['verdict'=>'spam','created_at'=>gmdate('Y-m-d H:i:s',time()-100*86400)]);
$newId=bdsp_insert_log(['verdict'=>'spam']);
$purged=bd_spam_purge_old(30);
bdsp_check('retention deletes old row',bd_spam_log_get($oldId)===null&&$purged>=1);
bdsp_check('retention keeps new row',bd_spam_log_get($newId)!==null);
bd_spam_admin_review($newId,'delete');

$handleId=bdsp_insert_log(['excerpt'=>'qxbdspadminsample qxbdspsecond qxbdspthird','author'=>'qxbdspauthor']);
$handled=bd_spam_admin_handle('review',['log_id'=>$handleId,'decision'=>'ham']);
$hrow=bd_spam_log_get($handleId);
bdsp_check('admin review handler works',($handled['msg']??'')==='review_ham'&&$hrow&&$hrow['status']==='ham'&&(int)$hrow['learned']===1);
bd_spam_admin_handle('review',['log_id'=>$handleId,'decision'=>'delete']);
bdsp_check('admin delete handler works',bd_spam_log_get($handleId)===null);

// Admin settings save with lists.
$savePost=[
    'enabled'=>'1','protect_comments'=>'1','protect_forms'=>'1','mode'=>'live','spam_threshold'=>'0.90','hold_threshold'=>'0.70',
    'rate_limit'=>'8','rate_window'=>'600','retention_days'=>'30',
    'blocklist_email'=>'new@example.invalid','blocklist_domain'=>'bad.example.invalid','blocklist_keyword'=>'qxbdspkeyword',
    'blocklist_ips'=>"203.0.113.99\nnot-an-ip",'allowlist_email'=>'allow@example.invalid','allowlist_domain'=>'','allowlist_ips'=>'',
];
$saved=bd_spam_admin_handle('save_settings',$savePost);
$blk2=bd_spam_lists_all('blocklist'); $alw2=bd_spam_lists_all('allowlist');
bdsp_check('admin settings save',$saved['msg']==='settings_saved'&&in_array('new@example.invalid',$blk2['email'],true)&&in_array('qxbdspkeyword',$blk2['keyword'],true));
bdsp_check('admin settings IP added hashed',count($blk2['ip'])===1&&$blk2['ip'][0]===bd_spam_ip_hash('203.0.113.99'));
bdsp_check('admin allowlist saved',in_array('allow@example.invalid',$alw2['email'],true));
update_option('bd_spam_settings',$snap['bd_spam_settings'],false);
update_option('bd_spam_blocklist',$snap['bd_spam_blocklist'],false);
update_option('bd_spam_allowlist',$snap['bd_spam_allowlist'],false);

$norm=bd_spam_normalise_settings(['mode'=>'bogus','spam_threshold'=>0.60,'hold_threshold'=>0.80,'rate_limit'=>-5,'retention_days'=>99999]);
bdsp_check('settings clamp',$norm['mode']==='live'&&$norm['hold_threshold']<$norm['spam_threshold']&&$norm['rate_limit']===0&&$norm['retention_days']===3650,wp_json_encode($norm));

// ---------------------------------------------------------------------------
// 6. Comment integration
// ---------------------------------------------------------------------------
$postId=(int)wp_insert_post(['post_title'=>'Anti-Spam live test','post_content'=>'Test post for anti-spam.','post_status'=>'publish','post_type'=>'post']);
$createdPosts[]=$postId;
bdsp_check('test post created',$postId>0);
wp_set_current_user(0);
$_SERVER['REMOTE_ADDR']='203.0.113.150'; $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (X11; Linux x86_64) AntiSpamTest';
$_POST=['bdsp_hp_field'=>'i am a bot','bdsp_ts'=>(int)round(microtime(true)*1000)-5000];
$learnBefore=bd_spam_stats();
$cid=wp_new_comment(['comment_post_ID'=>$postId,'comment_author'=>'qxbdspauthor','comment_author_email'=>'qxbdsp@example.invalid','comment_author_url'=>'','comment_content'=>'qxbdspcommentalpha qxbdspcommentbeta qxbdspcommentgamma','comment_author_IP'=>'203.0.113.150','comment_agent'=>'Mozilla/5.0','comment_type'=>'comment'],true);
if(is_int($cid)&&$cid>0) $createdComments[]=$cid;
bdsp_check('comment honeypot spam inserted',is_int($cid)&&$cid>0,'cid '.var_export($cid,true));
$comment=get_comment($cid);
bdsp_check('comment goes to spam status',$comment&&(string)$comment->comment_approved==='spam','status '.($comment->comment_approved??'?'));
$clogId=(int)get_comment_meta($cid,'bd_spam_log_id',true);
$clog=bd_spam_log_get($clogId);
bdsp_check('comment log linked',$clog&&$clog['source']==='comment'&&(int)$clog['source_ref']===$cid&&$clog['verdict']==='spam');
bdsp_check('comment meta stored',(string)get_comment_meta($cid,'bd_spam_verdict',true)==='spam'&&(float)get_comment_meta($cid,'bd_spam_score',true)>0.9);
bdsp_check('comment transition trains once',bd_spam_admin_review($clogId,'ham')===true);
$afterReview=get_comment($cid); $clogAfter=bd_spam_log_get($clogId); $learnAfter=bd_spam_stats();
bdsp_check('comment approved after not-spam review',$afterReview&&wp_get_comment_status($cid)==='approved');
bdsp_check('comment log updated after review',$clogAfter&&$clogAfter['status']==='ham'&&(int)$clogAfter['learned']===1);
bdsp_check('comment review trained once',$learnAfter['learned_ham']===$learnBefore['learned_ham']+1,'before '.$learnBefore['learned_ham'].' after '.$learnAfter['learned_ham']);

// Hold path using a test-only verdict filter and synthetic text.
function bdsp_force_hold($value,$data){
    if($value===null&&isset($data['content'])&&str_contains((string)$data['content'],'qxbdspforcehold')){
        return ['verdict'=>'hold','score'=>0.75,'reasons'=>[['code'=>'test_hold','text'=>'Test hold rule','weight'=>0.75]]];
    }
    return $value;
}
add_filter('bd_spam_pre_verdict','bdsp_force_hold',10,2);
$_POST=['bdsp_ts'=>(int)round(microtime(true)*1000)-5000];
$_SERVER['REMOTE_ADDR']='203.0.113.151';
$holdCid=wp_new_comment(['comment_post_ID'=>$postId,'comment_author'=>'qxbdspauthor','comment_author_email'=>'qxbdsp@example.invalid','comment_author_url'=>'','comment_content'=>'qxbdspforcehold qxbdspsecond qxbdspthird','comment_author_IP'=>'203.0.113.151','comment_agent'=>'Mozilla/5.0','comment_type'=>'comment'],true);
if(is_int($holdCid)&&$holdCid>0) $createdComments[]=$holdCid;
remove_filter('bd_spam_pre_verdict','bdsp_force_hold',10);
$holdComment=get_comment($holdCid);
bdsp_check('comment hold is pending',$holdComment&&(string)$holdComment->comment_approved==='0','status '.($holdComment->comment_approved??'?').(is_wp_error($holdCid)?' error '.$holdCid->get_error_message():''));
$hlogId=(int)get_comment_meta((int)$holdCid,'bd_spam_log_id',true); $hrow=bd_spam_log_get($hlogId);
bdsp_check('hold comment logged',$hrow&&$hrow['verdict']==='hold'&&(int)$hrow['source_ref']===(int)$holdCid);
bd_spam_admin_review($hlogId,'spam');
bdsp_check('hold comment marked spam',$holdCid&&wp_get_comment_status((int)$holdCid)==='spam');
$hrow=bd_spam_log_get($hlogId);
bdsp_check('hold comment log marked spam',$hrow&&$hrow['status']==='spam'&&(int)$hrow['learned']===1);

// Approval-status filters and privileged skip.
$trash=apply_filters('pre_comment_approved','trash',['bd_spam_enforced'=>true,'bd_spam_verdict'=>'spam']);
bdsp_check('approved filter keeps trash',$trash==='trash');
$spamFiltered=apply_filters('pre_comment_approved',1,['bd_spam_enforced'=>true,'bd_spam_verdict'=>'spam']);
$holdFiltered=apply_filters('pre_comment_approved',1,['bd_spam_enforced'=>true,'bd_spam_verdict'=>'hold']);
$testFiltered=apply_filters('pre_comment_approved',1,['bd_spam_enforced'=>false,'bd_spam_verdict'=>'spam']);
bdsp_check('approved filter applies verdict',$spamFiltered==='spam'&&$holdFiltered==='0'&&$testFiltered===1);
wp_set_current_user($adminId);
$adminData=bd_spam_filter_comment(['comment_post_ID'=>$postId,'comment_author'=>'Admin','comment_author_email'=>'admin@example.invalid','comment_content'=>$spamText,'comment_author_URL'=>'','comment_author_IP'=>'203.0.113.152','comment_agent'=>'Mozilla/5.0']);
bdsp_check('moderator comments are skipped',!isset($adminData['bd_spam_verdict']));
wp_set_current_user(0);

// ---------------------------------------------------------------------------
// 7. Form plugin hook simulations
// ---------------------------------------------------------------------------
bdsp_check('hooks registered',
    has_filter('preprocess_comment','bd_spam_filter_comment')!==false
    &&has_filter('pre_comment_approved','bd_spam_comment_approved')!==false
    &&has_action('transition_comment_status','bd_spam_comment_transition')!==false
    &&has_filter('wpcf7_spam','bd_spam_cf7_spam')!==false
    &&has_filter('wpcf7_form_elements','bd_spam_cf7_form_fields')!==false
    &&has_action('wpforms_process','bd_spam_wpforms_process')!==false
    &&has_action('elementor_pro/forms/validation','bd_spam_elementor_validation')!==false
    &&has_filter('jetpack_contact_form_is_spam','bd_spam_jetpack_is_spam')!==false
    &&has_filter('jetpack_contact_form_html','bd_spam_inject_form_fields')!==false
);
$integrations=bd_spam_integrations();
bdsp_check('integration detection',!empty($integrations['comments']['active'])&&isset($integrations['contact-form-7'],$integrations['wpforms'],$integrations['elementor'],$integrations['jetpack']));
$fieldsHtml=bd_spam_form_fields();
bdsp_check('form fields rendered',str_contains($fieldsHtml,'bdsp_hp_field')&&str_contains($fieldsHtml,'bdsp_ts')&&str_contains($fieldsHtml,'Date.now()'));
$injected=bd_spam_inject_form_fields('<form action="/x"><input name="a"></form>');
bdsp_check('inject fields before closing form',substr_count($injected,'bdsp_hp_field')===1&&strpos($injected,'bdsp_hp_field')<strpos($injected,'</form>'));
bdsp_check('shortcode registered',shortcode_exists('bd_spam_fields'));

class BD_Spam_Fake_CF7_Form { public $id; public function __construct(string $id){ $this->id=$id; } public function id(){ return $this->id; } }
class BD_Spam_Fake_CF7_Submission {
    public $data; public $ip; public $formId; public $logs=[];
    public function __construct(array $data,string $ip,string $formId='42'){ $this->data=$data; $this->ip=$ip; $this->formId=$formId; }
    public function get_posted_data($name=''){ if($name!=='') return $this->data[$name]??null; return $this->data; }
    public function get_contact_form(){ return new BD_Spam_Fake_CF7_Form($this->formId); }
    public function get_meta($key=''){ return $key==='remote_ip'?$this->ip:''; }
    public function add_spam_log($data=[]){ $this->logs[]=$data; }
}
$_POST=[];
$cfSpam=new BD_Spam_Fake_CF7_Submission(['your-name'=>'Promo','your-email'=>'promo@example.com','your-subject'=>'Offer','your-message'=>$spamText],bdsp_ip('203.0.113.160'));
$cfResult=apply_filters('wpcf7_spam',false,$cfSpam);
bdsp_check('CF7 spam marked', $cfResult===true&&$cfSpam->logs!==[]);
$cfLog=$wpdb->get_row($wpdb->prepare("SELECT * FROM $logTable WHERE source=%s ORDER BY id DESC LIMIT 1",'contact-form-7'),ARRAY_A);
bdsp_check('CF7 spam logged with form id',$cfLog&&$cfLog['form_ref']==='42'&&(int)$cfLog['source_ref']===0);
$cfHam=new BD_Spam_Fake_CF7_Submission(['your-name'=>'Tom','your-email'=>'tom@example.org','your-subject'=>'News tip','your-message'=>$hamText],bdsp_ip('203.0.113.161'));
$cfHamResult=apply_filters('wpcf7_spam',false,$cfHam);
bdsp_check('CF7 ham allowed',$cfHamResult===false&&$cfHam->logs===[]);

$jpSpamForm=['comment_author'=>'Promo','comment_author_email'=>'promo@example.com','comment_author_url'=>'http://bit.ly/x','contact_form_subject'=>'Offer','comment_content'=>$spamText,'user_ip'=>bdsp_ip('203.0.113.162')];
$jpHamForm=['comment_author'=>'Tom','comment_author_email'=>'tom@example.org','comment_author_url'=>'','contact_form_subject'=>'News tip','comment_content'=>$hamText,'user_ip'=>bdsp_ip('203.0.113.163')];
bdsp_check('Jetpack spam marked',apply_filters('jetpack_contact_form_is_spam',false,$jpSpamForm)===true);
bdsp_check('Jetpack ham allowed',apply_filters('jetpack_contact_form_is_spam',false,$jpHamForm)===false);
$jpLog=$wpdb->get_row($wpdb->prepare("SELECT * FROM $logTable WHERE source=%s ORDER BY id DESC LIMIT 1",'jetpack'),ARRAY_A);
bdsp_check('Jetpack spam logged',$jpLog&&$jpLog['source']==='jetpack');

if(!function_exists('wpforms')){
    class BD_Spam_Fake_WPForms { public $process; public function __construct(){ $this->process=new stdClass(); $this->process->errors=[]; } }
    function wpforms(){ static $instance=null; if($instance===null) $instance=new BD_Spam_Fake_WPForms(); return $instance; }
}
$wpformsStub=function_exists('wpforms')&&isset(wpforms()->process)&&property_exists(wpforms()->process,'errors');
if($wpformsStub){
    $_SERVER['REMOTE_ADDR']=bdsp_ip('203.0.113.164'); $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0';
    wpforms()->process->errors=[];
    $wfFields=[1=>['name'=>'Name','value'=>'Promo','type'=>'text'],2=>['name'=>'Email','value'=>'promo@example.com','type'=>'email'],3=>['name'=>'Message','value'=>$spamText,'type'=>'textarea']];
    do_action('wpforms_process',$wfFields,[],['id'=>7]);
    bdsp_check('WPForms spam blocked',!empty(wpforms()->process->errors[7]['header']));
    bdsp_check('WPForms email disable filter',apply_filters('wpforms_disable_all_emails',false)===true);
    $wfLog=$wpdb->get_row($wpdb->prepare("SELECT * FROM $logTable WHERE source=%s ORDER BY id DESC LIMIT 1",'wpforms'),ARRAY_A);
    bdsp_check('WPForms spam logged',$wfLog&&$wfLog['form_ref']==='7');
    $_SERVER['REMOTE_ADDR']=bdsp_ip('203.0.113.165'); wpforms()->process->errors=[];
    $wfHam=[1=>['name'=>'Name','value'=>'Tom','type'=>'text'],2=>['name'=>'Email','value'=>'tom@example.org','type'=>'email'],3=>['name'=>'Message','value'=>$hamText,'type'=>'textarea']];
    do_action('wpforms_process',$wfHam,[],['id'=>7]);
    bdsp_check('WPForms ham passes',empty(wpforms()->process->errors));
} else {
    bdsp_check('WPForms real plugin present; stub checks skipped',true);
}

class BD_Spam_Fake_Elementor_Record {
    public $fields; public $form;
    public function __construct(array $fields,array $form){ $this->fields=$fields; $this->form=$form; }
    public function get($key){ return $key==='fields'?$this->fields:[]; }
    public function get_form_settings($key=''){ if($key!=='') return $this->form[$key]??null; return $this->form; }
}
class BD_Spam_Fake_Elementor_Handler {
    public $errors=[]; public $messages=[];
    public function add_error($field,$message=''){ $this->errors[$field]=$message; }
    public function add_error_message($message){ $this->messages[]=$message; }
}
$_SERVER['REMOTE_ADDR']=bdsp_ip('203.0.113.166'); $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0';
$elSpamFields=[
    'name'=>['id'=>'name','title'=>'Name','type'=>'text','value'=>'Promo'],
    'email'=>['id'=>'email','title'=>'Email','type'=>'email','value'=>'promo@example.com'],
    'message'=>['id'=>'message','title'=>'Message','type'=>'textarea','value'=>$spamText],
];
$elHandler=new BD_Spam_Fake_Elementor_Handler();
do_action('elementor_pro/forms/validation',new BD_Spam_Fake_Elementor_Record($elSpamFields,['id'=>'el-form-1','form_name'=>'Contact']),$elHandler);
bdsp_check('Elementor spam blocked',$elHandler->errors!==[]&&$elHandler->messages!==[]);
$elLog=$wpdb->get_row($wpdb->prepare("SELECT * FROM $logTable WHERE source=%s ORDER BY id DESC LIMIT 1",'elementor'),ARRAY_A);
bdsp_check('Elementor spam logged',$elLog&&$elLog['form_ref']==='el-form-1');
$_SERVER['REMOTE_ADDR']=bdsp_ip('203.0.113.167');
$elHamFields=[
    'name'=>['id'=>'name','title'=>'Name','type'=>'text','value'=>'Tom'],
    'email'=>['id'=>'email','title'=>'Email','type'=>'email','value'=>'tom@example.org'],
    'message'=>['id'=>'message','title'=>'Message','type'=>'textarea','value'=>$hamText],
];
$elHamHandler=new BD_Spam_Fake_Elementor_Handler();
do_action('elementor_pro/forms/validation',new BD_Spam_Fake_Elementor_Record($elHamFields,['id'=>'el-form-1','form_name'=>'Contact']),$elHamHandler);
bdsp_check('Elementor ham passes',$elHamHandler->errors===[]&&$elHamHandler->messages===[]);

// ---------------------------------------------------------------------------
// 8. REST routes
// ---------------------------------------------------------------------------
wp_set_current_user(0);
$anon=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/spam'));
bdsp_check('REST refuses anonymous',in_array($anon->get_status(),[401,403],true),'status '.$anon->get_status());
wp_set_current_user($adminId);
$status=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/spam'));
$sdata=$status->get_data();
bdsp_check('REST status route',$status->get_status()===200&&!empty($sdata['ok'])&&isset($sdata['data']['stats'],$sdata['data']['model'],$sdata['data']['integrations']));
$quarantine=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/spam/quarantine'));
$qdata=$quarantine->get_data();
bdsp_check('REST quarantine route',$quarantine->get_status()===200&&!empty($qdata['ok'])&&isset($qdata['data']['rows'],$qdata['counts']));
$classifyReq=new WP_REST_Request('POST','/blank-desk/v1/spam/classify');
$classifyReq->set_param('content',$spamText); $classifyReq->set_param('author','Promo'); $classifyReq->set_param('email','promo@example.com');
$classify=rest_do_request($classifyReq); $cldata=$classify->get_data();
bdsp_check('REST classify route',$classify->get_status()===200&&($cldata['data']['verdict']??'')==='spam');
$rid=bdsp_insert_log(['excerpt'=>'qxbdsprestsample qxbdspresttwo qxbdsprestthree','author'=>'qxbdspauthor']);
$fbReq=new WP_REST_Request('POST','/blank-desk/v1/spam/quarantine/'.$rid.'/feedback'); $fbReq->set_param('feedback','ham');
$fb=rest_do_request($fbReq); $fbdata=$fb->get_data();
bdsp_check('REST feedback ham',$fb->get_status()===200&&($fbdata['row']['status']??'')==='ham'&&(int)($fbdata['row']['learned']??0)===1);
$delReq=new WP_REST_Request('POST','/blank-desk/v1/spam/quarantine/'.$rid.'/feedback'); $delReq->set_param('feedback','delete');
$del=rest_do_request($delReq); $ddata=$del->get_data();
bdsp_check('REST feedback delete',$del->get_status()===200&&array_key_exists('row',$ddata)&&$ddata['row']===null&&bd_spam_log_get($rid)===null);
$badReq=new WP_REST_Request('POST','/blank-desk/v1/spam/quarantine/99999999/feedback'); $badReq->set_param('feedback','spam');
$bad=rest_do_request($badReq);
bdsp_check('REST missing item returns 404',$bad->get_status()===404);

// ---------------------------------------------------------------------------
// 9. Admin screens and CLI
// ---------------------------------------------------------------------------
foreach(['dashboard'=>'Blank Desk Anti-Spam','quarantine'=>'Quarantine','settings'=>'Save settings','tools'=>'Test a message'] as $tab=>$needle){
    $_GET=['page'=>'bd-antispam','tab'=>$tab];
    ob_start(); bd_spam_admin_page(); $html=(string)ob_get_clean();
    bdsp_check('admin tab renders '.$tab,str_contains($html,$needle)&&!str_contains($html,'Fatal error')&&!str_contains($html,'Warning:'));
}
unset($_GET['tab'],$_GET['page']);
bdsp_check('admin menu registered',has_action('admin_menu','bd_spam_admin_menu')!==false);
bdsp_check('admin post handler registered',has_action('admin_post_bd_spam_action','bd_spam_admin_post')!==false);
bdsp_check('CLI command class loaded',class_exists('BD_Spam_CLI_Command'));
$cron=(array)_get_cron_array(); $ourCron=[];
foreach($cron as $hooks){ foreach((array)$hooks as $hook=>$x){ if(str_starts_with((string)$hook,'bd_spam')) $ourCron[]=(string)$hook; } }
bdsp_check('no WP-Cron events scheduled by plugin',$ourCron===[]);

// ---------------------------------------------------------------------------
// Cleanup: put every option, row and object back.
// ---------------------------------------------------------------------------
foreach($createdComments as $id){ if($id>0&&get_comment($id)) wp_delete_comment((int)$id,true); }
foreach($createdPosts as $id){ if($id>0) wp_delete_post((int)$id,true); }
$wpdb->query($wpdb->prepare("DELETE FROM $logTable WHERE id > %d",$startLog));
$wpdb->query("DELETE FROM $tokenTable WHERE token LIKE '%qxbdsp%'");
foreach($optionKeys as $k){ if($snap[$k]===null) delete_option($k); else update_option($k,$snap[$k],false); }
if($startAudit>0&&bd_spam_table_exists($auditTable)) $wpdb->query($wpdb->prepare("DELETE FROM $auditTable WHERE id > %d",$startAudit));
foreach(array_unique($usedIps) as $ip) bd_spam_rate_reset(bd_spam_ip_hash($ip));
wp_set_current_user($oldUser);
$_POST=$oldPost; $_SERVER=$oldServer;

echo "\n".$GLOBALS['bdsp_ok'].' passed, '.$GLOBALS['bdsp_fail']." failed\n";
exit($GLOBALS['bdsp_fail']?1:0);
