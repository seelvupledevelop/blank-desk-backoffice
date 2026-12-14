<?php
/**
 * Live checks for blank-desk-compat (TST-101).
 * The two change_* shims must return the new registry data, and the shortcode
 * must print one escaped link. Nothing here writes a story or a route.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-compat/tests/live-compat.php
 */
global $wpdb;
$GLOBALS['c_ok']=0; $GLOBALS['c_fail']=0;
function ccheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['c_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['c_fail']++; echo "FAIL $name $detail\n"; }
}
bd_seed();
$story=bd_find_story('test-article');
$storyUrl=$story?bd_story_url($story):'';
$made=[];
$placementId=0;

// 1. Both shims are registered, so old theme code finds them.
ccheck('shim-url-exists', function_exists('change_newspaper_url'));
ccheck('shim-plan-exists', function_exists('change_front_plan'));

// 2. The URL shim returns the one canonical URL from the new registry.
$out=change_newspaper_url(['id'=>$story]);
ccheck('shim-url-matches-core', is_string($out) && $out===$storyUrl && $out!=='', 'got='.$out.' want='.$storyUrl);

// 3. The URL shim keeps the old fallback: no id means the home URL, no fatal.
ccheck('shim-url-bad-id-home', change_newspaper_url(['id'=>0])===home_url('/'));
ccheck('shim-url-no-args-home', change_newspaper_url()===home_url('/'));

// 4. A real placement row: the plan shim must read the bd_placements table.
$editions=bd_editions_opt(); $first=is_array($editions)?(array_values($editions)[0]??[]):[];
$ed=(string)($first['code']??'rome'); $langs=array_keys((array)($first['languages']??[])); $lang=(string)($langs[0]??'it');
$wpdb->insert("{$wpdb->prefix}bd_placements",['edition'=>$ed,'language'=>$lang,'slot'=>'compat-test','story_ids'=>wp_json_encode([$story]),'layout_token'=>'grid']);
$placementId=(int)$wpdb->insert_id;
$plan=change_front_plan(['edition'=>$ed,'language'=>$lang]);
$mine=array_values(array_filter($plan,fn($r)=>(string)$r['slot']==='compat-test'));
ccheck('shim-plan-reads-placement', $placementId>0 && count($mine)===1, 'rows='.count($plan));
ccheck('shim-plan-row-shape', isset($mine[0]['edition'],$mine[0]['language'],$mine[0]['slot'],$mine[0]['story_ids'])
    && $mine[0]['edition']===$ed && $mine[0]['language']===$lang
    && json_decode((string)$mine[0]['story_ids'],true)===[$story], json_encode($mine[0]??[]));

// 5. An unknown desk is an empty list, not a warning or a fatal.
ccheck('shim-plan-unknown-desk-empty', change_front_plan(['edition'=>'no-such-desk','language'=>'xx'])===[]);
ccheck('shim-plan-no-args-empty', change_front_plan()===[]);

// 6. The shims are reads only: two calls give the same answer.
ccheck('shim-plan-idempotent', change_front_plan(['edition'=>$ed,'language'=>$lang])===change_front_plan(['edition'=>$ed,'language'=>$lang]));

// 7. The shortcode prints one link to the canonical URL.
ccheck('shortcode-registered', shortcode_exists('bd_story'));
$html=do_shortcode('[bd_story id="'.$story.'"]');
ccheck('shortcode-link-canonical', str_contains($html,'href="'.esc_url($storyUrl).'"') && str_contains($html,esc_html(get_the_title($story))), $html);

// 8. The title is escaped, so a title with a special character is safe.
$escId=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Compat & Test','post_name'=>'compat-escape-test','post_status'=>'draft']);
$made[]=$escId;
$html=do_shortcode('[bd_story id="'.$escId.'"]');
// WordPress may write & as &#038; or &amp; here; both are safe. A bare & is not.
ccheck('shortcode-escapes-title', (bool)preg_match('~>Compat (?:&#038;|&amp;) Test</a>~',$html) && !str_contains($html,'>Compat & Test</a>'), $html);

// 9. An unknown id gives the home link, no fatal and no empty href.
$html=do_shortcode('[bd_story id="999999"]');
ccheck('shortcode-unknown-id-home', str_contains($html,'href="'.esc_url(home_url('/')).'"'), $html);

// Clean up what this test made.
foreach($made as $id) if($id>0) wp_delete_post($id,true);
if($placementId>0) $wpdb->delete("{$wpdb->prefix}bd_placements",['id'=>$placementId]);

echo "\n".$GLOBALS['c_ok'].' passed, '.$GLOBALS['c_fail']." failed\n";
