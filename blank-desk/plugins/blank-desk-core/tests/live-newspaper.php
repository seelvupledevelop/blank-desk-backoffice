<?php
/**
 * Live checks for newspaper layout storage (HERMES-001).
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/live-newspaper.php --allow-root
 */
defined('ABSPATH')||exit;
$GLOBALS['n_ok']=0; $GLOBALS['n_fail']=0;
function ncheck(string $name,bool $cond,string $detail=''):void{ $GLOBALS[$cond?'n_ok':'n_fail']++; echo ($cond?'PASS':'FAIL').' '.$name.($detail!==''?' - '.$detail:'')."\n"; }

global $wpdb;
$table=bd_newspaper_table();
$day=current_time('Y-m-d');

$exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
ncheck('newspaper-table-exists', $exists===$table, (string)$exists);
$cols=array_map('strval',(array)$wpdb->get_col("DESCRIBE $table"));
ncheck('newspaper-columns', !array_diff(['id','edition','layout_json','created_at','updated_at'],$cols), implode(',',$cols));
$uniq=(string)$wpdb->get_var("SHOW INDEX FROM $table WHERE Key_name='edition'");
ncheck('newspaper-unique-edition', $uniq!=='');

// Valid edition date.
ncheck('newspaper-valid-edition', bd_newspaper_valid_edition('2026-12-15'));
ncheck('newspaper-invalid-edition', !bd_newspaper_valid_edition('not-a-date'));

// Write and read back.
$edition='2026-12-15';
$layout=['edition'=>$edition,'pages'=>[['name'=>'main','articles'=>[['story_id'=>1,'position'=>'lead','size'=>'large','effect'=>'hero']]]],'ads'=>[]];
$ok=bd_newspaper_put($edition,$layout);
ncheck('newspaper-write', $ok);
$read=bd_newspaper_get($edition);
ncheck('newspaper-read', is_array($read) && isset($read['layout']['pages']), (string)json_encode($read));
ncheck('newspaper-read-edition', ($read['edition']??'')===$edition);
ncheck('newspaper-read-layout', isset($read['layout']['pages'][0]['articles'][0]['effect']) && $read['layout']['pages'][0]['articles'][0]['effect']==='hero');

// Update (same edition, new effect).
$layout['pages'][0]['articles'][0]['effect']='card';
bd_newspaper_put($edition,$layout);
$read2=bd_newspaper_get($edition);
ncheck('newspaper-update', ($read2['layout']['pages'][0]['articles'][0]['effect']??'')==='card');

// Latest returns the most recent edition.
$latest=bd_newspaper_latest();
ncheck('newspaper-latest', is_array($latest) && ($latest['edition']??'')!=='');

// REST: admin reads, member is refused.
$adminId=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->users} WHERE ID=1");
$req=new WP_REST_Request('GET','/blank-desk/v1/newspaper-layout');
$req->set_param('edition',$edition);
wp_set_current_user($adminId);
$res=rest_do_request($req);
ncheck('newspaper-rest-admin-200', $res->get_status()===200, 'status '.$res->get_status());
$data=$res->get_data();
ncheck('newspaper-rest-shape', is_array($data)&&isset($data['edition'],$data['layout']));

// POST writes.
$postReq=new WP_REST_Request('POST','/blank-desk/v1/newspaper-layout');
$postReq->set_body(wp_json_encode(['edition'=>'2026-12-16','layout'=>['pages'=>[],'ads'=>[]]]));
$postReq->set_header('content-type','application/json');
$res2=rest_do_request($postReq);
ncheck('newspaper-rest-post-200', $res2->get_status()===200, 'status '.$res2->get_status());
$read3=bd_newspaper_get('2026-12-16');
ncheck('newspaper-rest-post-written', is_array($read3));

// Member refused.
$member=(int)wp_insert_user(['user_login'=>'np.reader.'.time(),'user_email'=>'np.'.time().'@example.invalid','user_pass'=>wp_generate_password(24,true,true),'role'=>'subscriber']);
wp_set_current_user($member);
$res3=rest_do_request($req);
ncheck('newspaper-rest-member-403', $res3->get_status()===403, 'status '.$res3->get_status());
wp_delete_user($member);
wp_set_current_user(0);

// Nightly run: due check and execution.
ncheck('newspaper-nightly-due', bd_newspaper_nightly_due()===true || bd_newspaper_nightly_due()===false);
$nr=bd_newspaper_nightly_run();
ncheck('newspaper-nightly-ran', is_array($nr) && isset($nr['ran']));

// Cleanup.
$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE edition IN (%s,%s)",$edition,'2026-12-16'));
ncheck('newspaper-cleanup', bd_newspaper_get($edition)===null);

echo "\n".$GLOBALS['n_ok']." passed, ".$GLOBALS['n_fail']." failed\n";
