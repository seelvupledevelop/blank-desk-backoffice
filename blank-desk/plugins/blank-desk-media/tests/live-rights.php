<?php
defined('ABSPATH') || exit;
$GLOBALS['mr_ok']=0; $GLOBALS['mr_fail']=0;
function mrcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['mr_ok']++;echo "PASS $n\n";}else{$GLOBALS['mr_fail']++;echo "FAIL $n $d\n";} }

$att=(int)wp_insert_attachment(['post_title'=>'rights test','post_mime_type'=>'image/png','post_status'=>'inherit'],'',0);
mrcheck('attachment-created', $att>0);
// default unknown
mrcheck('default-unknown', bd_media_rights($att)==='unknown');
// set valid
$r=bd_media_rights_set($att,'licensed','CC-BY 4.0');
mrcheck('set-ok', ($r['ok']??false)===true, wp_json_encode($r));
mrcheck('stored', bd_media_rights($att)==='licensed');
mrcheck('licence-stored', (string)get_post_meta($att,'bd_media_licence',true)==='CC-BY 4.0');
// invalid rights
$r2=bd_media_rights_set($att,'bogus');
mrcheck('bad-rights', ($r2['error']??'')==='bad_rights');
// non-attachment
$r3=bd_media_rights_set(999999,'owned');
mrcheck('non-attachment', ($r3['error']??'')==='not_attachment');
// label
mrcheck('label', bd_media_rights_label('licensed')==='Licensed');

// cleanup
wp_delete_attachment($att,true);
echo "\n".$GLOBALS['mr_ok']." passed, ".$GLOBALS['mr_fail']." failed\n";
exit($GLOBALS['mr_fail']?1:0);