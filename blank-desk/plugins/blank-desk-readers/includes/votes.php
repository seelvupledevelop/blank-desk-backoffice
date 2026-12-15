<?php
/**
 * Native reader votes on articles and announcements.
 * One local row per reader and item. Counts are read through one REST route.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_VOTES_SCHEMA='1';

function bd_vote_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_votes';
}

function bd_vote_install(bool $force=false): void {
    global $wpdb;
    if(!$force && (string)get_option('bd_votes_schema','')===BD_VOTES_SCHEMA) return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $t=bd_vote_table(); $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $t (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 item_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 value TINYINT NOT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY user_item (user_id,item_id),
 KEY item_value (item_id,value)
) $c;");
    $ok=((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))===$t);
    if($ok) update_option('bd_votes_schema',BD_VOTES_SCHEMA,false);
}
add_action('plugins_loaded','bd_vote_install',8);

/** Feature flag helper. Same rules as the editorial flag helper, standalone. */
function bd_votes_enabled(): bool {
    $f=get_option('bd_feature_flags',[]);
    if(!is_array($f)||!isset($f['votes'])||!is_array($f['votes'])) return false;
    $cfg=$f['votes'];
    if(empty($cfg['enabled'])) return false;
    $pct=(int)($cfg['percent']??100);
    if($pct>=100) return true;
    if($pct<=0) return false;
    $uid=get_current_user_id();
    $allow=array_map('intval',(array)($cfg['allow']??[]));
    if($uid>0 && in_array($uid,$allow,true)) return true;
    return abs(crc32('votes:'.$uid))%100 < $pct;
}

/** Post types that accept votes. A future announcement type can join through the filter. */
function bd_vote_post_types(): array {
    $types=apply_filters('bd_vote_post_types',['bd_story','post']);
    $types=array_map('sanitize_key',(array)$types);
    return array_values(array_unique(array_filter($types)));
}

function bd_vote_eligible(int $itemId): bool {
    if($itemId<=0) return false;
    $post=get_post($itemId);
    if(!$post || (string)$post->post_status!=='publish') return false;
    return in_array((string)$post->post_type,bd_vote_post_types(),true);
}

/** Totals for one item. */
function bd_vote_totals_for_item(int $itemId): array {
    global $wpdb;
    if($itemId<=0) return ['up'=>0,'down'=>0,'total'=>0,'score'=>0];
    $t=bd_vote_table();
    $row=$wpdb->get_row($wpdb->prepare(
        "SELECT COALESCE(SUM(value=1),0) AS up, COALESCE(SUM(value=-1),0) AS down, COUNT(*) AS total, COALESCE(SUM(value),0) AS score FROM $t WHERE item_id=%d",
        $itemId
    ),ARRAY_A);
    return [
        'up'=>(int)($row['up']??0),
        'down'=>(int)($row['down']??0),
        'total'=>(int)($row['total']??0),
        'score'=>(int)($row['score']??0),
    ];
}

/** Totals for several items in one query, keyed by item id. */
function bd_vote_totals_for_items(array $ids): array {
    global $wpdb;
    $ids=array_values(array_unique(array_filter(array_map('intval',$ids),fn($id)=>$id>0)));
    if(!$ids) return [];
    $out=[];
    foreach($ids as $id) $out[$id]=['up'=>0,'down'=>0,'total'=>0,'score'=>0];
    $t=bd_vote_table();
    $placeholders=implode(',',array_fill(0,count($ids),'%d'));
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT item_id, COALESCE(SUM(value=1),0) AS up, COALESCE(SUM(value=-1),0) AS down, COUNT(*) AS total, COALESCE(SUM(value),0) AS score FROM $t WHERE item_id IN ($placeholders) GROUP BY item_id",
        ...$ids
    ),ARRAY_A)?:[];
    foreach($rows as $row){
        $id=(int)$row['item_id'];
        if(!isset($out[$id])) continue;
        $out[$id]=[
            'up'=>(int)$row['up'],
            'down'=>(int)$row['down'],
            'total'=>(int)$row['total'],
            'score'=>(int)$row['score'],
        ];
    }
    return $out;
}

function bd_vote_get(int $uid,int $itemId): array {
    global $wpdb;
    $totals=bd_vote_totals_for_item($itemId);
    $mine=0;
    if($uid>0){
        $t=bd_vote_table();
        $v=$wpdb->get_var($wpdb->prepare("SELECT value FROM $t WHERE item_id=%d AND user_id=%d",$itemId,$uid));
        if($v!==null && $v!=='') $mine=(int)$v;
    }
    return array_merge(['item_id'=>$itemId],$totals,[
        'my_vote'=>$mine,
        'can_vote'=>bd_votes_enabled() && bd_vote_eligible($itemId) && $uid>0,
    ]);
}

/** Set, change or withdraw one vote. The unique key is the final guard. */
function bd_vote_set(int $uid,int $itemId,int $value): array {
    if(!bd_votes_enabled()) return ['ok'=>false,'error'=>'disabled'];
    if($uid<=0) return ['ok'=>false,'error'=>'login_required'];
    if(!user_can($uid,'read')) return ['ok'=>false,'error'=>'denied'];
    if(!in_array($value,[-1,0,1],true)) return ['ok'=>false,'error'=>'bad_value'];
    if(!bd_vote_eligible($itemId)) return ['ok'=>false,'error'=>'not_eligible'];

    global $wpdb;
    $t=bd_vote_table();
    $current=$wpdb->get_var($wpdb->prepare("SELECT value FROM $t WHERE user_id=%d AND item_id=%d",$uid,$itemId));
    $has=($current!==null && $current!=='');
    $now=current_time('mysql');

    if($value===0){
        if(!$has) return array_merge(['ok'=>true,'changed'=>false],bd_vote_get($uid,$itemId));
        $ok=$wpdb->delete($t,['user_id'=>$uid,'item_id'=>$itemId],['%d','%d']);
        if($ok===false) return ['ok'=>false,'error'=>'db'];
        if(function_exists('bd_audit')) bd_audit($uid,'item:'.$itemId,'vote:withdraw','ok');
    } else {
        if($has && (int)$current===$value) return array_merge(['ok'=>true,'changed'=>false],bd_vote_get($uid,$itemId));
        $sql=$wpdb->prepare(
            "INSERT INTO $t (item_id,user_id,value,created_at,updated_at) VALUES (%d,%d,%d,%s,%s) ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=VALUES(updated_at)",
            $itemId,$uid,$value,$now,$now
        );
        $res=$wpdb->query($sql);
        if($res===false) return ['ok'=>false,'error'=>'db'];
        if(function_exists('bd_audit')) bd_audit($uid,'item:'.$itemId,$value===1?'vote:up':'vote:down','ok');
    }
    return array_merge(['ok'=>true,'changed'=>true],bd_vote_get($uid,$itemId));
}

function bd_vote_export_for_user(int $uid): array {
    if($uid<=0) return [];
    global $wpdb;
    $t=bd_vote_table();
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT item_id,value,created_at,updated_at FROM $t WHERE user_id=%d ORDER BY item_id ASC",
        $uid
    ),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $id=(int)$r['item_id'];
        $out[]=[
            'item_id'=>$id,
            'title'=>get_the_title($id),
            'value'=>(int)$r['value'],
            'created_at'=>(string)$r['created_at'],
            'updated_at'=>(string)$r['updated_at'],
        ];
    }
    return $out;
}

function bd_vote_forget_user(int $uid): int {
    if($uid<=0) return 0;
    global $wpdb;
    return (int)$wpdb->delete(bd_vote_table(),['user_id'=>$uid],['%d']);
}

function bd_vote_forget_item(int $itemId): int {
    if($itemId<=0) return 0;
    global $wpdb;
    return (int)$wpdb->delete(bd_vote_table(),['item_id'=>$itemId],['%d']);
}
add_action('before_delete_post',function($postId): void { bd_vote_forget_item((int)$postId); });
add_action('deleted_user',function($uid): void { bd_vote_forget_user((int)$uid); });

/** Admin totals: overall counts and the top voted items. */
function bd_vote_admin_totals(int $limit=25): array {
    global $wpdb;
    $limit=max(1,min(200,$limit));
    $t=bd_vote_table();
    $tot=$wpdb->get_row(
        "SELECT COALESCE(SUM(value=1),0) AS up, COALESCE(SUM(value=-1),0) AS down, COUNT(*) AS total, COALESCE(SUM(value),0) AS score FROM $t",
        ARRAY_A
    )?:[];
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT v.item_id, p.post_title, p.post_type, p.post_status, COALESCE(SUM(v.value=1),0) AS up, COALESCE(SUM(v.value=-1),0) AS down, COUNT(*) AS total, COALESCE(SUM(v.value),0) AS score, MAX(v.updated_at) AS last_vote
         FROM $t v INNER JOIN {$wpdb->posts} p ON p.ID=v.item_id
         GROUP BY v.item_id, p.post_title, p.post_type, p.post_status
         ORDER BY total DESC, v.item_id DESC LIMIT %d",
        $limit
    ),ARRAY_A)?:[];
    $items=[];
    foreach($rows as $row){
        $items[]=[
            'item_id'=>(int)$row['item_id'],
            'title'=>(string)$row['post_title'],
            'post_type'=>(string)$row['post_type'],
            'post_status'=>(string)$row['post_status'],
            'up'=>(int)$row['up'],
            'down'=>(int)$row['down'],
            'total'=>(int)$row['total'],
            'score'=>(int)$row['score'],
            'last_vote'=>(string)$row['last_vote'],
        ];
    }
    return [
        'totals'=>[
            'up'=>(int)($tot['up']??0),
            'down'=>(int)($tot['down']??0),
            'total'=>(int)($tot['total']??0),
            'score'=>(int)($tot['score']??0),
        ],
        'items'=>$items,
    ];
}

/** Static vote control. It holds no counts and no reader state. */
function bd_vote_render_control(int $itemId): string {
    if(!bd_votes_enabled() || !bd_vote_eligible($itemId)) return '';
    $logged=is_user_logged_in();
    $login=function_exists('bd_account_url')?bd_account_url():home_url('/account/');
    $h='<div class="bd-vote" data-bd-vote="'.esc_attr((string)$itemId).'" data-bd-vote-auth="'.($logged?'1':'0').'">';
    if($logged){
        $h.='<div class="bd-vote-actions">';
        $h.='<button type="button" class="bd-vote-btn bd-vote-up" data-bd-vote-value="1" aria-pressed="false"><span aria-hidden="true">&#9650;</span> '.esc_html__('Vote up','blank-desk-readers').' <span class="bd-vote-count" data-bd-vote-count="up"></span></button>';
        $h.='<button type="button" class="bd-vote-btn bd-vote-down" data-bd-vote-value="-1" aria-pressed="false"><span aria-hidden="true">&#9660;</span> '.esc_html__('Vote down','blank-desk-readers').' <span class="bd-vote-count" data-bd-vote-count="down"></span></button>';
        $h.='<button type="button" class="bd-vote-withdraw" data-bd-vote-value="0" hidden>'.esc_html__('Withdraw vote','blank-desk-readers').'</button>';
        $h.='</div>';
    } else {
        $h.='<p class="bd-vote-login"><a href="'.esc_url($login).'">'.esc_html__('Log in to vote','blank-desk-readers').'</a></p>';
    }
    $h.='<p class="bd-vote-summary" data-bd-vote-summary role="status" aria-live="polite"></p>';
    return $h.'</div>';
}

function bd_vote_append_control(string $content): string {
    if(!bd_votes_enabled() || is_admin() || is_feed() || !is_singular() || !in_the_loop() || !is_main_query()) return $content;
    $id=(int)get_the_ID();
    if($id<=0 || !bd_vote_eligible($id)) return $content;
    return $content.bd_vote_render_control($id);
}
add_filter('the_content','bd_vote_append_control',30);

function bd_vote_assets(): void {
    if(!bd_votes_enabled() || !is_singular(bd_vote_post_types())) return;
    $base=plugin_dir_url(dirname(__DIR__).'/blank-desk-readers.php');
    wp_enqueue_style('bd-votes',$base.'assets/votes.css',[],'1.0.0');
    wp_enqueue_script('bd-votes',$base.'assets/votes.js',[],'1.0.0',true);
    wp_localize_script('bd-votes','bdVotesConfig',[
        'rest'=>esc_url_raw(rest_url('blank-desk/v1/votes/')),
        'nonce'=>is_user_logged_in()?wp_create_nonce('wp_rest'):'',
        'loggedIn'=>is_user_logged_in()?'1':'0',
        'loginUrl'=>function_exists('bd_account_url')?bd_account_url():home_url('/account/'),
    ]);
}
add_action('wp_enqueue_scripts','bd_vote_assets');

function bd_vote_rest_response(array $data): WP_REST_Response {
    $res=rest_ensure_response($data);
    $headers=$res->get_headers();
    $res->set_headers(array_merge(is_array($headers)?$headers:[],wp_get_nocache_headers()));
    return $res;
}

function bd_rest_vote_can_read($request=null): bool|WP_Error {
    if(!bd_votes_enabled()) return new WP_Error('bd_votes_disabled',__('Voting is off.','blank-desk-readers'),['status'=>403]);
    return true;
}

function bd_rest_vote_can_write(WP_REST_Request $request): bool|WP_Error {
    if(!bd_votes_enabled()) return new WP_Error('bd_votes_disabled',__('Voting is off.','blank-desk-readers'),['status'=>403]);
    if(!is_user_logged_in()) return new WP_Error('bd_vote_login_required',__('Log in to vote.','blank-desk-readers'),['status'=>401]);
    $nonce=(string)$request->get_header('X-WP-Nonce');
    if($nonce==='' || !wp_verify_nonce($nonce,'wp_rest')) return new WP_Error('bd_vote_bad_nonce',__('Refresh the page and try again.','blank-desk-readers'),['status'=>403]);
    if(!current_user_can('read')) return new WP_Error('bd_vote_denied',__('This account cannot vote.','blank-desk-readers'),['status'=>403]);
    return true;
}

function bd_rest_vote_get(WP_REST_Request $request): WP_REST_Response|WP_Error {
    $itemId=(int)$request['item_id'];
    if(!bd_vote_eligible($itemId)) return new WP_Error('bd_vote_not_found',__('Vote item not found.','blank-desk-readers'),['status'=>404]);
    return bd_vote_rest_response(bd_vote_get(get_current_user_id(),$itemId));
}

function bd_rest_vote_post(WP_REST_Request $request): WP_REST_Response|WP_Error {
    $itemId=(int)$request['item_id'];
    if(!bd_vote_eligible($itemId)) return new WP_Error('bd_vote_not_found',__('Vote item not found.','blank-desk-readers'),['status'=>404]);
    $raw=$request->get_json_params();
    if(!is_array($raw)) $raw=[];
    $value=array_key_exists('value',$raw)?$raw['value']:$request->get_param('value');
    $int=null;
    if(is_int($value)) $int=$value;
    elseif(is_string($value)&&in_array($value,['-1','0','1'],true)) $int=(int)$value;
    if($int===null || !in_array($int,[-1,0,1],true)) return new WP_Error('bd_vote_bad_value',__('Vote must be 1, -1 or 0.','blank-desk-readers'),['status'=>400]);
    if(function_exists('bd_rate_limited') && bd_rate_limited('vote',30,60,'item:'.$itemId)) return new WP_Error('bd_vote_rate_limited',__('Too many votes. Wait a minute and try again.','blank-desk-readers'),['status'=>429]);
    $out=bd_vote_set(get_current_user_id(),$itemId,$int);
    if(empty($out['ok'])){
        $err=(string)($out['error']??'failed');
        $map=['login_required'=>401,'denied'=>403,'disabled'=>403,'not_eligible'=>404,'bad_value'=>400,'db'=>500];
        return new WP_Error('bd_vote_'.$err,__('Vote could not be saved.','blank-desk-readers'),['status'=>$map[$err]??400]);
    }
    unset($out['ok'],$out['changed']);
    return bd_vote_rest_response($out);
}

add_action('rest_api_init',function(): void {
    register_rest_route('blank-desk/v1','/votes/(?P<item_id>\d+)',[
        [
            'methods'=>WP_REST_Server::READABLE,
            'callback'=>'bd_rest_vote_get',
            'permission_callback'=>'bd_rest_vote_can_read',
        ],
        [
            'methods'=>WP_REST_Server::CREATABLE,
            'callback'=>'bd_rest_vote_post',
            'permission_callback'=>'bd_rest_vote_can_write',
        ],
    ]);
});
