<?php
/**
 * Campaign facts and Morning mail (BD-707).
 *
 * This plugin owns campaign facts: what was written, for which list, and whether it was queued. It does not own
 * the subscriber row or the consent. Sending goes through the queue (bd_queue_job), never straight from a save.
 *
 * Automatic post-to-email is OFF and has no caller: a publish hook never creates a campaign. If the operator
 * wants it later, turn on option bd_nl_auto_post_to_email and add the caller in one place.
 */
defined('ABSPATH')||exit;

function bd_nl_table(): string { global $wpdb; return $wpdb->prefix.'bd_nl_campaign'; }

function bd_nl_install(): void {
    if(get_option('bd_nl_schema')==='1') return;
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_nl_campaign (
     id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
     list_key VARCHAR(32) NOT NULL,
     subject VARCHAR(191) NOT NULL DEFAULT '',
     body LONGTEXT NULL,
     status VARCHAR(16) NOT NULL DEFAULT 'draft',
     created_by BIGINT NOT NULL DEFAULT 0,
     created_at DATETIME NOT NULL,
     queued_at DATETIME NULL,
     PRIMARY KEY  (id),
     KEY list_status (list_key,status)
    ) $c;");
    update_option('bd_nl_schema','1',false);
}

/** Automatic post-to-email is off unless the operator turns it on. There is no caller in this release. */
function bd_nl_auto_post_enabled(): bool {
    return (bool)get_option('bd_nl_auto_post_to_email',0) && (bool)apply_filters('bd_nl_allow_auto_post',true);
}

/**
 * Save one campaign as a draft. The body keeps post HTML only (wp_kses_post) and the subject is plain text.
 *
 * @return array{ok:bool,id:int,error?:string}
 */
function bd_nl_save(array $in): array {
    global $wpdb;
    $list=sanitize_key((string)($in['list_key']??''));
    if(!bd_nl_list_exists($list)) return ['ok'=>false,'id'=>0,'error'=>'unknown list'];
    $subject=substr(sanitize_text_field((string)($in['subject']??'')),0,191);
    if($subject==='') return ['ok'=>false,'id'=>0,'error'=>'a subject is needed'];
    $body=wp_kses_post((string)($in['body']??''));
    $id=(int)($in['id']??0);
    $now=current_time('mysql',true);
    if($id>0&&(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.bd_nl_table().' WHERE id=%d',$id))===1){
        $wpdb->update(bd_nl_table(),['list_key'=>$list,'subject'=>$subject,'body'=>$body],['id'=>$id]);
        return ['ok'=>true,'id'=>$id];
    }
    $wpdb->insert(bd_nl_table(),['list_key'=>$list,'subject'=>$subject,'body'=>$body,'status'=>'draft','created_by'=>get_current_user_id(),'created_at'=>$now]);
    return ['ok'=>true,'id'=>(int)$wpdb->insert_id];
}

function bd_nl_campaign(int $id): ?array {
    global $wpdb;
    $r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_nl_table().' WHERE id=%d',$id),ARRAY_A);
    return is_array($r)?$r:null;
}

function bd_nl_campaigns(int $limit=20): array {
    global $wpdb;
    $limit=max(1,min(200,$limit));
    return $wpdb->get_results($wpdb->prepare('SELECT id,list_key,subject,status,created_at,queued_at FROM '.bd_nl_table().' ORDER BY id DESC LIMIT %d',$limit),ARRAY_A)?:[];
}

/** What Morning mail would carry for one list: the newest published stories of that desk and language. */
function bd_nl_morning_plan(string $list,int $limit=5): array {
    $list=sanitize_key($list);
    if(!bd_nl_list_exists($list)) return ['ok'=>false,'list'=>$list,'stories'=>[],'error'=>'unknown list'];
    $def=bd_nl_list_defs()[$list];
    $args=['post_type'=>'bd_story','post_status'=>'publish','posts_per_page'=>max(1,min(10,$limit)),'no_found_rows'=>true,'ignore_sticky_posts'=>true];
    $meta=[];
    if((string)$def['edition']!=='') $meta[]=['key'=>'bd_edition','value'=>(string)$def['edition']];
    if((string)$def['language']!=='') $meta[]=['key'=>'bd_language','value'=>(string)$def['language']];
    if($meta!==[]) $args['meta_query']=$meta;
    $q=new WP_Query($args);
    $out=[];
    foreach($q->posts as $p) $out[]=['id'=>(int)$p->ID,'title'=>(string)get_the_title($p),'link'=>(string)get_permalink($p)];
    return ['ok'=>true,'list'=>$list,'stories'=>$out,'count'=>count($out)];
}

/** Which lists Morning mail covers. Empty means all three. */
function bd_nl_morning_lists(): array {
    $saved=get_option('bd_nl_morning_lists',null);
    if(!is_array($saved)||$saved===[]) return bd_nl_list_keys();
    return array_values(array_intersect(bd_nl_list_keys(),array_map('strval',$saved)));
}

/** Build one draft body for Morning mail: headline, lead image of the newest story, and links. */
function bd_nl_morning_body(string $list): string {
    $plan=bd_nl_morning_plan($list,5);
    $stories=(array)($plan['stories']??[]);
    if($stories===[]) return '';
    $first=$stories[0];
    $body='<h2>'.esc_html((string)$first['title']).'</h2>';
    $img=(int)get_post_thumbnail_id((int)$first['id']);
    if($img>0){
        $src=(string)wp_get_attachment_image_url($img,'large');
        if($src!=='') $body.='<p><img src="'.esc_url($src).'" alt="'.esc_attr((string)get_post_meta($img,'_wp_attachment_image_alt',true)).'" style="max-width:100%;height:auto"></p>';
    }
    $lines=[];
    foreach($stories as $s) $lines[]='<li><a href="'.esc_url((string)$s['link']).'">'.esc_html((string)$s['title']).'</a></li>';
    $body.='<p>'.esc_html('Today on the desk:').'</p><ul>'.implode('',$lines).'</ul>';
    return wp_kses_post($body);
}

/**
 * Queue one Morning mail for a list. Off unless the operator turned it on; then one job, one campaign row.
 *
 * @return array{queued:bool,job:int,campaign:int,reason:string,stories:int}
 */
function bd_nl_morning_queue(string $list): array {
    $list=sanitize_key($list);
    $out=['queued'=>false,'job'=>0,'campaign'=>0,'reason'=>'','stories'=>0];
    if(!bd_nl_list_exists($list)){ $out['reason']='unknown list'; return $out; }
    if(!(bool)get_option('bd_nl_morning_enabled',0)){ $out['reason']='morning mail is off'; return $out; }
    $plan=bd_nl_morning_plan($list);
    $out['stories']=(int)($plan['count']??0);
    if($out['stories']===0){ $out['reason']='no published stories'; return $out; }
    $def=bd_nl_list_defs()[$list];
    $subject=sprintf('Morning mail: %s',(string)$def['label']);
    $saved=bd_nl_save(['list_key'=>$list,'subject'=>$subject,'body'=>bd_nl_morning_body($list)]);
    $cid=(int)($saved['id']??0);
    // bd_queue_job() takes a string target. The newsletter worker reads `edition:language`,
    // the same shape bd_queue_newsletter() writes, and the rest of the detail travels in payload.
    $target=((string)$def['edition']).':'.((string)$def['language']);
    $job=function_exists('bd_queue_job')
        ? (int)bd_queue_job('newsletter',$target,['list'=>$list,'edition'=>(string)$def['edition'],'language'=>(string)$def['language'],'stories'=>array_column($plan['stories'],'id'),'campaign'=>$cid])
        : 0;
    if($job>0){
        global $wpdb;
        $wpdb->update(bd_nl_table(),['status'=>'queued','queued_at'=>current_time('mysql',true)],['id'=>$cid]);
        $out['queued']=true; $out['job']=$job; $out['campaign']=$cid; $out['reason']='queued';
    } else { $out['reason']='queue is not available'; }
    return $out;
}

/**
 * Daily Morning mail tick. Real cron only: bd_cron_run() fires bd_cron_tick every
 * minute; this check runs once a day per list. No WP-Cron event is registered.
 */
function bd_nl_morning_tick(): void {
    if(!(bool)get_option('bd_nl_morning_enabled',0)) return;
    $today=gmdate('Y-m-d');
    foreach(bd_nl_morning_lists() as $list){
        if((string)get_option('bd_nl_morning_last_'.$list,'')===$today) continue;
        $r=bd_nl_morning_queue($list);
        update_option('bd_nl_morning_last_'.$list,$today,false);
        if(!empty($r['queued'])) update_option('bd_nl_morning_job_'.$list,(int)$r['job'],false);
    }
}
add_action('bd_cron_tick','bd_nl_morning_tick');

add_action('rest_api_init',function(): void {
    $admin=fn(): bool => current_user_can('manage_options');
    // Hermes and operators draft through one save path. A save never sends. Admin only:
    // Hermes reaches this through the automation commands, which check the scope first.
    register_rest_route('blank-desk/v1','/newsletter/campaigns',[
        'methods'=>'POST','permission_callback'=>$admin,
        'callback'=>function(\WP_REST_Request $r): \WP_REST_Response {
            $d=$r->get_json_params()?:[];
            $res=bd_nl_save(['id'=>(int)($d['id']??0),'list_key'=>(string)($d['list_key']??''),'subject'=>(string)($d['subject']??''),'body'=>(string)($d['body']??'')]);
            return new \WP_REST_Response($res,($res['ok']??false)?200:400);
        },
    ]);
    register_rest_route('blank-desk/v1','/newsletter/lists',[
        'methods'=>'GET','permission_callback'=>$admin,
        'callback'=>fn(): \WP_REST_Response => new \WP_REST_Response(['lists'=>bd_nl_list_defs(),'counts'=>bd_nl_counts()],200),
    ]);
    register_rest_route('blank-desk/v1','/newsletter/campaigns',[
        'methods'=>'GET','permission_callback'=>$admin,
        'callback'=>fn(): \WP_REST_Response => new \WP_REST_Response(['campaigns'=>bd_nl_campaigns(50),'morning_enabled'=>(bool)get_option('bd_nl_morning_enabled',0)],200),
    ]);
});
