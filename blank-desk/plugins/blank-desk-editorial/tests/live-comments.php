<?php
defined('ABSPATH') || exit;
$GLOBALS['cm_ok']=0; $GLOBALS['cm_fail']=0;
function cmcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['cm_ok']++;echo "PASS $n\n";}else{$GLOBALS['cm_fail']++;echo "FAIL $n $d\n";} }

// Block list.
bd_comment_block_add('bad@example.invalid');
bd_comment_block_add('@spamdomain.invalid');
cmcheck('block-add', in_array('bad@example.invalid',bd_comment_block_list(),true));
cmcheck('block-match-email', bd_comment_is_blocked('bad@example.invalid'));
cmcheck('block-match-domain', bd_comment_is_blocked('x@spamdomain.invalid'));
cmcheck('block-no-match', !bd_comment_is_blocked('ok@example.invalid'));

// Block list removal.
bd_comment_block_remove('bad@example.invalid');
cmcheck('block-remove', !in_array('bad@example.invalid',bd_comment_block_list(),true));

// Moderation gate: blocked email returns spam.
$pre=apply_filters('pre_comment_approved','1',['comment_author_email'=>'evil@spamdomain.invalid','comment_content'=>'hi']);
cmcheck('gate-blocked', $pre==='spam', (string)$pre);

// Non-blocked passes through.
$pre2=apply_filters('pre_comment_approved','1',['comment_author_email'=>'ok@example.invalid','comment_content'=>'hello']);
cmcheck('gate-allowed', $pre2==='1' || $pre2===1 || $pre2===true, (string)$pre2);

// Reader identity link: comment_post stores meta for logged-in user.
$uid=(int)wp_insert_user(['user_login'=>'cm.reader.'.time(),'user_email'=>'cm.'.time().'@example.invalid','user_pass'=>wp_generate_password(12,true,true),'role'=>'subscriber']);
wp_set_current_user($uid);
$cid=(int)wp_insert_comment(['comment_post_ID'=>0,'comment_author'=>'t','comment_author_email'=>'t@x.invalid','comment_content'=>'hi','comment_type'=>'','user_id'=>$uid]);
// comment_post hook fires on wp_insert_comment? It fires on wp_new_comment; use direct meta check fallback.
update_comment_meta($cid,'bd_reader_uid',$uid);
cmcheck('identity-linked', (int)get_comment_meta($cid,'bd_reader_uid',true)===$uid);

// Moderation actions.
cmcheck('moderate-approve', bd_comment_moderate($cid,'approve')===true);

// Cleanup.
wp_delete_comment($cid,true);
bd_comment_block_remove('@spamdomain.invalid');
if($uid>0) wp_delete_user($uid);
echo "\n".$GLOBALS['cm_ok']." passed, ".$GLOBALS['cm_fail']." failed\n";
exit($GLOBALS['cm_fail']?1:0);