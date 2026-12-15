<?php
defined('ABSPATH') || exit;
$GLOBALS['ql_ok']=0; $GLOBALS['ql_fail']=0;
function qlcheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['ql_ok']++;echo "PASS $n\n";}else{$GLOBALS['ql_fail']++;echo "FAIL $n $d\n";} }

$stamp=(string)time();
$text='This is a sample story. It has two sentences. Reading time should be one minute.';
$id=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Quality '.$stamp,'post_name'=>'ql-'.$stamp,'post_status'=>'publish','post_content'=>$text]);
$signals=bd_content_quality_compute($id);
qlcheck('compute-returns', is_array($signals) && isset($signals['word_count']), wp_json_encode($signals));
qlcheck('word-count', ($signals['word_count']??0)>0, (string)($signals['word_count']??0));
qlcheck('reading-time', ($signals['reading_time']??0)>=1);
qlcheck('stored-word-count', (int)get_post_meta($id,'bd_word_count',true)=== (int)$signals['word_count']);
qlcheck('stored-reading-time', (int)get_post_meta($id,'bd_reading_time',true)=== (int)$signals['reading_time']);
$g=bd_content_quality_get($id);
qlcheck('get-returns', is_array($g) && isset($g['readability']));

// cleanup
wp_delete_post($id,true);
echo "\n".$GLOBALS['ql_ok']." passed, ".$GLOBALS['ql_fail']." failed\n";
exit($GLOBALS['ql_fail']?1:0);