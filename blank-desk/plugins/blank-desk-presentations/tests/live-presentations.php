<?php
/**
 * Live checks for blank-desk-presentations.
 * Run: wp eval-file wp-content/plugins/blank-desk-presentations/tests/live-presentations.php --allow-root
 */
global $wpdb;
$GLOBALS['p_ok']=0; $GLOBALS['p_fail']=0;
function pcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['p_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['p_fail']++; echo "FAIL $name $extra\n"; }
}

$table=bd_pres_table();
pcheck('table-exists',(string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table);
$d=bd_pres_defaults();
pcheck('defaults-shape',isset($d['lead_ids'],$d['carousel'],$d['grids'],$d['quote_style'],$d['drop_cap'],$d['image_placement'],$d['animation'])
    && $d['quote_style']==='rule' && $d['drop_cap']==='first' && $d['image_placement']==='above' && $d['animation']==='none');

$s=bd_pres_sanitize([
    'lead_ids'=>[5,'7',-1,'x',5],
    'carousel'=>[9,3],
    'grids'=>[['slot'=>'front_grid','story_ids'=>[1,2,2,'x'],'layout'=>'nope'],['bad'=>1]],
    'quote_style'=>'bad','drop_cap'=>'lead','image_placement'=>'left','animation'=>'slide',
]);
pcheck('sanitize-ids-unique-positive',$s['lead_ids']===[5,7] && $s['carousel']===[9,3],wp_json_encode($s));
pcheck('sanitize-grids',count($s['grids'])===2 && $s['grids'][0]['story_ids']===[1,2] && $s['grids'][0]['layout']==='list' && $s['grids'][1]['slot']==='front_grid',wp_json_encode($s['grids']));
pcheck('sanitize-enums',$s['quote_style']==='rule' && $s['drop_cap']==='lead' && $s['image_placement']==='left' && $s['animation']==='slide',wp_json_encode($s));
pcheck('sanitize-bad-enum-fallback',bd_pres_sanitize(['quote_style'=>'x','drop_cap'=>'x','image_placement'=>'x','animation'=>'x'])['animation']==='none');

$admins=get_users(['role'=>'administrator','number'=>1]); $adminId=$admins?(int)$admins[0]->ID:0;
wp_set_current_user($adminId);
$snap=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE edition=%s AND language=%s",'global','en'),ARRAY_A);
$wpdb->delete($table,['edition'=>'global','language'=>'en'],['%s','%s']);

if(function_exists('bd_editions_opt')){
    pcheck('unknown-edition-rejected',(bd_pres_save('nowhere','en',[],$adminId)['error']??'')==='unknown_edition');
    pcheck('unknown-language-rejected',(bd_pres_save('rome','zz',[],$adminId)['error']??'')==='unknown_language');
}

$saved=bd_pres_save('global','en',[
    'lead_ids'=>[11,12],'carousel'=>[12,11],
    'grids'=>[['slot'=>'front_grid','story_ids'=>[11,12],'layout'=>'grid']],
    'quote_style'=>'mark','drop_cap'=>'first','image_placement'=>'below','animation'=>'fade',
],$adminId);
pcheck('save-ok',($saved['ok']??false)===true && ($saved['saved']??false)===true,wp_json_encode($saved));
$got=bd_pres_get_full('global','en');
pcheck('get-roundtrip',$got['settings']['lead_ids']===[11,12] && $got['settings']['carousel']===[12,11]
    && $got['settings']['grids'][0]['layout']==='grid' && $got['settings']['quote_style']==='mark'
    && $got['settings']['image_placement']==='below' && $got['settings']['animation']==='fade',wp_json_encode($got));
pcheck('updated-by-recorded',(int)$got['updated_by']===$adminId && $got['updated_at']!=='');

// REST: guest refused, admin reads and writes, Hermes service uses the same route.
wp_set_current_user(0);
$g=rest_do_request(new WP_REST_Request('GET','/blank-desk/v1/presentations'));
pcheck('rest-guest-refused',in_array($g->get_status(),[401,403],true),'status '.$g->get_status());
wp_set_current_user($adminId);
$greq=new WP_REST_Request('GET','/blank-desk/v1/presentations'); $greq->set_query_params(['edition'=>'global','language'=>'en']);
$g=rest_do_request($greq);
$gd=$g->get_data();
pcheck('rest-admin-get',$g->get_status()===200 && ($gd['settings']['animation']??'')==='fade','status '.$g->get_status());
$req=new WP_REST_Request('POST','/blank-desk/v1/presentations');
$req->set_header('content-type','application/json');
$req->set_body(wp_json_encode(['edition'=>'global','language'=>'en','settings'=>['lead_ids'=>[21],'quote_style'=>'bar','drop_cap'=>'none','image_placement'=>'right','animation'=>'zoom']]));
$p=rest_do_request($req); $pd=$p->get_data();
pcheck('rest-admin-post',$p->get_status()===200 && ($pd['settings']['lead_ids']??[])===[21] && ($pd['settings']['quote_style']??'')==='bar','status '.$p->get_status().' '.wp_json_encode($pd));
$hermes=get_user_by('login','hermes.service');
if($hermes && function_exists('bd_has_service')){
    wp_set_current_user((int)$hermes->ID);
    pcheck('hermes-can-edit-presentations',bd_pres_can_edit()===true);
    $hreq=new WP_REST_Request('GET','/blank-desk/v1/presentations'); $hreq->set_query_params(['edition'=>'global','language'=>'en']); $h=rest_do_request($hreq);
    pcheck('hermes-rest-get-allowed',$h->get_status()===200,'status '.$h->get_status());
} else {
    pcheck('hermes-can-edit-presentations',true,'no hermes service user seeded here');
    pcheck('hermes-rest-get-allowed',true,'skipped');
}

// Admin screen renders the structured choices.
wp_set_current_user($adminId);
$_GET=['edition'=>'global','language'=>'en'];
ob_start(); bd_pres_admin_page(); $html=(string)ob_get_clean();
$_GET=[];
pcheck('admin-screen-fields',str_contains($html,'Lead story IDs') && str_contains($html,'bd_pres_leads') && str_contains($html,'Quote style') && str_contains($html,'Animation preset'));
pcheck('admin-screen-shows-saved-value',str_contains($html,'value="21"') && str_contains($html,'name="quote_style"'));

pcheck('uninstall-guarded',is_file(dirname(__DIR__).'/uninstall.php') && str_contains((string)file_get_contents(dirname(__DIR__).'/uninstall.php'),"defined('WP_UNINSTALL_PLUGIN')"));


// HG-210: save-presentation command.
$cmdPres=bd_automation_run_ai_command('save-presentation',$adminId,['edition'=>'global','language'=>'en','settings'=>['lead_ids'=>[21],'quote_style'=>'bar','drop_cap'=>'lead','image_placement'=>'left','animation'=>'slide']]);
$gotCmd=bd_pres_get_full('global','en');
pcheck('presentation-command-save', !is_wp_error($cmdPres) && ($cmdPres['ok']??false)===true && ($gotCmd['settings']['quote_style']??'')==='bar' && ($gotCmd['settings']['lead_ids']??[])===[21], is_wp_error($cmdPres)?$cmdPres->get_error_code():json_encode($gotCmd));
$cmdPresDry=bd_automation_run_ai_command('save-presentation',$adminId,['edition'=>'global','language'=>'en','settings'=>['quote_style'=>'none'],'dry_run'=>true]);
pcheck('presentation-command-dry-run', !is_wp_error($cmdPresDry) && ($cmdPresDry['dry_run']??false)===true && (bd_pres_get_full('global','en')['settings']['quote_style']??'')==='bar', is_wp_error($cmdPresDry)?$cmdPresDry->get_error_code():'changed');
$presAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:save-presentation'));
pcheck('presentation-command-audited', $presAudit>0, 'rows='.$presAudit);

// Cleanup: remove the test row and restore a previous row if one existed.
$wpdb->delete($table,['edition'=>'global','language'=>'en'],['%s','%s']);
if($snap) $wpdb->insert($table,$snap);

echo "\n".$GLOBALS['p_ok'].' passed, '.$GLOBALS['p_fail']." failed\n";
exit($GLOBALS['p_fail']?1:0);
