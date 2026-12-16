<?php
/**
 * Live checks for the Global desk, 36 local desks, directory, translations and local appearance.
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/live-global-desk.php --allow-root
 */
global $wpdb;
$GLOBALS['g_ok']=0; $GLOBALS['g_fail']=0;
function gcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['g_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['g_fail']++; echo "FAIL $name $extra\n"; }
}

bd_seed();
if((int)get_option('bd_schema_version',0)<BD_SCHEMA_TARGET && function_exists('bd_migrate_run')) bd_migrate_run();

$eds=(array)get_option('bd_editions',[]);
$codes=array_map(fn($e)=>(string)($e['code']??''),$eds);
gcheck('roster-36-cities',\EclecticEdition\BlankDesk\Editions::local_count()===36 && count(\EclecticEdition\BlankDesk\Editions::seed())===39, (string)count(\EclecticEdition\BlankDesk\Editions::seed()));
gcheck('all-desks-seeded',count($eds)===39 && in_array('global',$codes,true) && in_array('sydney',$codes,true) && in_array('tokyo',$codes,true) && in_array('rome',$codes,true), (string)count($eds));
$sydney=null; foreach($eds as $e) if(($e['code']??'')==='sydney') $sydney=$e;
gcheck('desk-country-city',is_array($sydney) && ($sydney['country']??'')==='Australia' && ($sydney['city']??'')==='Sydney');
gcheck('schema-v10',(int)get_option('bd_schema_version',0)===10 && BD_SCHEMA_TARGET===10, 'v'.get_option('bd_schema_version'));

$dir=bd_directory();
gcheck('directory-shape',($dir['roster_count']??0)===36 && ($dir['desk_count']??0)===38 && isset($dir['countries']['Italy']['Rome']) && isset($dir['countries']['Japan']['Tokyo']), wp_json_encode(['r'=>$dir['roster_count']??null,'d'=>$dir['desk_count']??null]));
gcheck('allowed-languages',isset($dir['languages']['en'],$dir['languages']['it'],$dir['languages']['ja'],$dir['languages']['ar']) && $dir['languages']['it']==='Italian');
gcheck('directory-rest',(function(){ $r=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/directory')); $d=$r->get_data(); return $r->get_status()===200 && ($d['roster_count']??0)===36 && isset($d['countries']['Australia']['Sydney']); })());

$r=bd_routes();
gcheck('route-sydney',str_contains($r->url('sydney','en','economy'),'/Sydney/English/Economy/'), $r->url('sydney','en','economy'));
$res=$r->resolve('/Sydney/English/Economy/');
gcheck('resolve-sydney',($res['type']??'')==='section' && ($res['edition']??'')==='sydney' && ($res['language']??'')==='en' && ($res['section']??'')==='economy', wp_json_encode($res));
$res2=$r->resolve('/Tokyo/Japanese/Business/');
gcheck('resolve-tokyo',($res2['type']??'')==='section' && ($res2['edition']??'')==='tokyo' && ($res2['language']??'')==='ja', wp_json_encode($res2));

$admins=get_users(['role'=>'administrator','number'=>1,'fields'=>'ID']); $adminId=(int)($admins[0]??0); wp_set_current_user($adminId);
ob_start(); bd_directory_admin_page(); $html=(string)ob_get_clean();
gcheck('admin-directory-screen',str_contains($html,'Desk Directory') && str_contains($html,'Australia') && str_contains($html,'Sydney') && str_contains($html,'36-city production roster'));
do_action('admin_menu');
gcheck('admin-directory-submenu',(function(){ global $submenu; foreach(($submenu['bd']??[]) as $s) if(($s[2]??'')==='bd-directory') return true; return false; })());

$made=[];
$src=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'GD Translation Source','post_name'=>'gd-src-'.time(),'post_status'=>'publish','post_content'=>'']);
$tr=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'GD Traduzione','post_name'=>'gd-tr-'.time(),'post_status'=>'publish','post_content'=>'']);
$made[]=$src; $made[]=$tr;
update_post_meta($src,'bd_edition','global'); update_post_meta($src,'bd_language','en'); update_post_meta($src,'bd_primary_section','economy');
update_post_meta($tr,'bd_edition','rome'); update_post_meta($tr,'bd_language','it'); update_post_meta($tr,'bd_primary_section','economy');
$link=bd_story_link_translation($tr,$src);
$trans=bd_story_translations($src);
$byLang=[]; foreach($trans as $row) $byLang[$row['language']]=$row;
gcheck('translation-link',empty($link['error']) && ($link['group']??'')!=='' && count($trans)===2 && isset($byLang['en'],$byLang['it']), wp_json_encode($link));
gcheck('translation-urls',str_contains((string)($byLang['en']['url']??''),'/Global/English/Economy/') && str_contains((string)($byLang['it']['url']??''),'/Rome/Italian/'), wp_json_encode($byLang));

$gl=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'GD Global Local Desk','post_name'=>'gd-global-'.time(),'post_status'=>'publish','post_content'=>'']);
$made[]=$gl;
update_post_meta($gl,'bd_edition','global'); update_post_meta($gl,'bd_language','en'); update_post_meta($gl,'bd_primary_section','economy');
update_post_meta($gl,'bd_local_desks',['rome']);
$canon=bd_story_url($gl);
$ids=bd_landing_story_ids(['edition'=>'rome','language'=>'en','section'=>'economy']);
gcheck('global-story-in-rome-landing',in_array($gl,$ids,true), wp_json_encode($ids));
gcheck('global-story-keeps-global-url',str_contains($canon,'/Global/English/Economy/') && !str_contains($canon,'/Rome/'), $canon);
$same=get_posts(['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>-1,'meta_query'=>[['key'=>'bd_edition','value'=>'global'],['key'=>'bd_primary_section','value'=>'economy']],'fields'=>'ids']);
$copies=0; foreach($same as $sid) if(get_post_field('post_name',$sid)===get_post_field('post_name',$gl)) $copies++;
gcheck('no-copy-created',$copies===1, (string)$copies);
$landing=bd_landing_html(['edition'=>'rome','language'=>'en','section'=>'economy']);
gcheck('landing-html-shows-global',str_contains($landing,'GD Global Local Desk') && str_contains($landing,esc_url($canon)));

$apply=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'GD Hermes','post_name'=>'gd-hermes-'.time(),'post_status'=>'draft','post_content'=>'']);
$made[]=$apply;
bd_apply_payload($apply,['local_desks'=>['sydney','bad desk'],'translation_of'=>$src]);
gcheck('automation-local-desks-translation',bd_story_local_desks($apply)===['sydney'] && (string)get_post_meta($apply,'bd_story_group',true)===(string)get_post_meta($src,'bd_story_group',true), wp_json_encode(bd_story_local_desks($apply)));
$row=bd_story_row($apply);
gcheck('story-row-exposes-fields',($row['local_desks']??[] )===['sydney'] && is_array($row['translations']??null));

bd_story_set_local_desks($gl,[]);
gcheck('local-desk-remove',bd_story_local_desks($gl)===[] && !in_array($gl,bd_landing_story_ids(['edition'=>'rome','language'=>'en','section'=>'economy']),true));

foreach($made as $id) if($id>0) wp_delete_post($id,true);
echo "\n".$GLOBALS['g_ok'].' passed, '.$GLOBALS['g_fail']." failed\n";
exit($GLOBALS['g_fail']?1:0);
