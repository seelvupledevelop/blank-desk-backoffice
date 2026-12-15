<?php
defined('ABSPATH') || exit;
$GLOBALS['rs_ok']=0; $GLOBALS['rs_fail']=0;
function rscheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['rs_ok']++;echo "PASS $n\n";}else{$GLOBALS['rs_fail']++;echo "FAIL $n $d\n";} }

// Bad URL.
$f=bd_nl_rss_fetch('');
rscheck('bad-url', isset($f['error']));

// Mock HTTP response with an RSS feed.
$feed='<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><item><title>Item One</title><link>https://example.invalid/1</link><description>Desc one</description><pubDate>Mon, 01 Jan 2024 00:00:00 GMT</pubDate></item><item><title>Item Two</title><link>https://example.invalid/2</link><description>Desc two</description></item></channel></rss>';
add_filter('pre_http_request',function($pre,$args,$url) use ($feed){
    return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'body'=>$feed];
},10,3);
$f=bd_nl_rss_fetch('https://example.invalid/feed.xml');
rscheck('fetch-ok', !empty($f['ok']), wp_json_encode($f));
rscheck('items-count', count($f['items']??[])===2, (string)count($f['items']??[]));
remove_all_filters('pre_http_request');

// Draft creation.
$cid=0;
add_filter('pre_http_request',function($pre,$args,$url) use ($feed){
    return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'body'=>$feed];
},10,3);
$d=bd_nl_rss_draft('global','https://example.invalid/feed.xml',2);
rscheck('draft-ok', !empty($d['ok']), wp_json_encode($d));
rscheck('draft-items', ($d['items']??0)===2, (string)($d['items']??0));
$cid=(int)($d['id']??0);
remove_all_filters('pre_http_request');

// Verify draft stored.
if($cid>0){
    $camp=bd_nl_campaign($cid);
    rscheck('draft-subject', is_array($camp) && str_contains((string)($camp['subject']??''),'Item One'), (string)($camp['subject']??''));
    rscheck('draft-body-has-item', is_array($camp) && str_contains((string)($camp['body']??''),'Item Two'));
}

// cleanup
if($cid>0){ global $wpdb; $wpdb->delete(bd_nl_table(),['id'=>$cid]); }
echo "\n".$GLOBALS['rs_ok']." passed, ".$GLOBALS['rs_fail']." failed\n";
exit($GLOBALS['rs_fail']?1:0);