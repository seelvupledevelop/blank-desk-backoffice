<?php
/**
 * Plugin Name: Blank Desk Ads
 * Description: Ad slots, placements, house ads and ads.txt.
 * Version: 0.3.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-ads
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/core-fallback.php';
use EclecticEdition\BlankDesk\Ads;
function bd_ad_for(array $ctx,bool $consent): ?array { return Ads::select(get_option('bd_ad_campaigns',[]),$ctx,$consent); }

/**
 * Slot registry: one list of the slots, the sizes each slot allows, and where
 * the slot sits on the page. The block-boundary slots name the block they
 * follow, so the insert code and the admin screen read one source.
 * The stored ad placements live in bd_ad_placements (see bd_ad_install()).
 * bd_placements stays the editorial front-page layout table; a different
 * feature, a different writer.
 */
function bd_ad_slot_registry(): array {
    return [
        'front_top'=>['label'=>'Front page, top','sizes'=>['728x90','320x50'],'position'=>'before the front page list','block'=>''],
        'front_grid'=>['label'=>'Front page, in the grid','sizes'=>['300x250','336x280'],'position'=>'inside the front page grid','block'=>''],
        'front_rail'=>['label'=>'Front page, right rail','sizes'=>['160x600','300x600','300x250'],'position'=>'in the front page rail','block'=>''],
        'front_bottom'=>['label'=>'Front page, bottom','sizes'=>['728x90','320x50'],'position'=>'after the front page list','block'=>''],
        'story_after_article'=>['label'=>'Story, after the first paragraph','sizes'=>['300x250','336x280'],'position'=>'after the first paragraph block of a story','block'=>'core/paragraph'],
    ];
}
/** Allowed sizes for one slot. Unknown slot gives an empty list. */
function bd_ad_slot_sizes(string $slot): array { $r=bd_ad_slot_registry(); return $r[$slot]['sizes']??[]; }
/** Escaped label for a slot. */
function bd_ad_slot_label(string $slot): string { $r=bd_ad_slot_registry(); return (string)($r[$slot]['label']??$slot); }

/**
 * The ad placement table. Name: bd_ad_placements.
 * `edition` holds the desk code (the product calls the desk an edition in
 * stored data). `start_at` and `end_at` are site-local datetimes; a NULL end
 * means the placement does not expire. `house` marks a house ad.
 */
function bd_ad_install(): void {
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_ad_placements (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 edition VARCHAR(64) NOT NULL DEFAULT '',
 language VARCHAR(16) NOT NULL DEFAULT '',
 slot VARCHAR(32) NOT NULL,
 size VARCHAR(16) NOT NULL DEFAULT '',
 campaign VARCHAR(128) NOT NULL DEFAULT '',
 network VARCHAR(16) NOT NULL DEFAULT 'adsense',
 unit VARCHAR(191) NOT NULL DEFAULT '',
 house TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 0,
 weight INT NOT NULL DEFAULT 0,
 approval VARCHAR(16) NOT NULL DEFAULT 'pending',
 approved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 approved_at DATETIME NULL,
 start_at DATETIME NULL,
 end_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
 PRIMARY KEY  (id),
 KEY pick (slot,edition,language,active),
 KEY window_end (end_at)
) $c;");
    // Legacy house ads stay approved; third-party rows need a fresh operator approval.
    $wpdb->query("UPDATE {$wpdb->prefix}bd_ad_placements SET approval='approved' WHERE house=1 AND approval='pending'");
    update_option('bd_ads_schema','2',false);
}
register_activation_hook(__FILE__,function(){ bd_ad_install(); if(function_exists('flush_rewrite_rules')) flush_rewrite_rules(false); });
// Existing installs: create the table once, without a reactivation.
add_action('plugins_loaded',function(){ if(get_option('bd_ads_schema')!=='2') bd_ad_install(); });

/** Rows for the admin screen, newest first. Prepared, bounded. */
function bd_ad_placements_all(int $limit=100): array {
    global $wpdb;
    $limit=max(1,min(500,$limit));
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements ORDER BY slot ASC, weight DESC, id DESC LIMIT %d",$limit),ARRAY_A)?:[];
}

/**
 * One renderable placement for a slot and page context. One query.
 * Active, inside the date window, and matching the desk and language when the
 * row names them. Highest weight wins, then the lowest id.
 */
function bd_ad_placement_for(string $slot,array $ctx=[]): ?array {
    global $wpdb;
    if(!isset(bd_ad_slot_registry()[$slot])) return null;
    $key=$slot.'|'.(string)($ctx['edition']??'').'|'.(string)($ctx['language']??'');
    if(!isset($GLOBALS['bd_ad_memo'])||!is_array($GLOBALS['bd_ad_memo'])) $GLOBALS['bd_ad_memo']=[];
    if(array_key_exists($key,$GLOBALS['bd_ad_memo'])) return $GLOBALS['bd_ad_memo'][$key];
    $now=current_time('mysql');
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}bd_ad_placements
         WHERE slot=%s AND active=1 AND (start_at IS NULL OR start_at<=%s) AND (end_at IS NULL OR end_at>=%s)
         ORDER BY weight DESC, id ASC LIMIT 10",$slot,$now,$now),ARRAY_A)?:[];
    $pick=null;
    foreach($rows as $r){
        if(($r['approval']??'pending')!=='approved') continue;
        if(($r['edition']??'')!==''&&($ctx['edition']??'')!==''&&$r['edition']!==$ctx['edition']) continue;
        if(($r['language']??'')!==''&&($ctx['language']??'')!==''&&$r['language']!==$ctx['language']) continue;
        $pick=$r; break;
    }
    $GLOBALS['bd_ad_memo'][$key]=$pick;
    return $pick;
}

/** Shared placement validation and write. Operator saves need manage_options; proposals need the automation ads scope. */
function bd_ad_placement_upsert(int $uid,array $in,bool $proposal=false): array {
    global $wpdb;
    if($proposal){
        $allowed=function_exists('bd_automation_authorize')?bd_automation_authorize($uid,'ads:propose'):current_user_can('manage_options');
        if(!$allowed) return ['error'=>'denied'];
    } else if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $slot=(string)($in['slot']??'');
    $reg=bd_ad_slot_registry();
    if(!isset($reg[$slot])) return ['error'=>'bad_slot'];
    $size=trim((string)($in['size']??''));
    if($size==='') $size=(string)($reg[$slot]['sizes'][0]??'');
    if(!in_array($size,$reg[$slot]['sizes'],true)) return ['error'=>'bad_size'];
    $network=(string)($in['network']??'adsense');
    if(!in_array($network,['adsense','house'],true)) return ['error'=>'bad_network'];
    $house=(!empty($in['house'])||$network==='house')?1:0;
    if($proposal) $house=0;
    $edition=trim((string)($in['edition']??''));
    if($edition!==''&&function_exists('bd_editions_opt')){
        $found=false; foreach((array)bd_editions_opt() as $e){ if((string)($e['code']??'')===$edition){ $found=true; break; } }
        if(!$found) return ['error'=>'no_desk'];
    }
    $language=trim((string)($in['language']??''));
    if($language!==''&&!preg_match('/^[a-z]{2,8}$/',$language)) return ['error'=>'bad_language'];
    $campaign=mb_substr(trim((string)($in['campaign']??'')),0,128);
    $unit=trim((string)($in['unit']??''));
    if(!$house&&$unit==='') return ['error'=>'no_unit'];
    if(mb_strlen($unit)>191) return ['error'=>'bad_unit'];
    if($house&&$unit!==''&&!preg_match('#^https?://#i',$unit)) return ['error'=>'bad_house_url'];
    $weight=(int)($in['weight']??0); $weight=max(-1000,min(1000,$weight));
    $parse=function($v): ?string { $v=trim((string)$v); if($v==='') return null; $t=strtotime($v); return $t===false?null:gmdate('Y-m-d H:i:s',$t); };
    $start=$parse($in['start_at']??'');
    $end=$parse($in['end_at']??'');
    if($start!==null&&$end!==null&&$end<$start) return ['error'=>'bad_window'];
    // House ads are first-party and approved on save. Third-party creatives always start pending.
    $approval=$house?'approved':'pending';
    $row=['edition'=>$edition,'language'=>$language,'slot'=>$slot,'size'=>$size,'campaign'=>$campaign,
        'network'=>$network,'unit'=>$unit,'house'=>$house,'active'=>!empty($in['active'])?1:0,'weight'=>$weight,
        'approval'=>$approval,'approved_by'=>$house?$uid:0,'approved_at'=>$house?current_time('mysql'):null,
        'start_at'=>$start,'end_at'=>$end];
    $id=(int)($in['id']??0);
    if($id>0){
        $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id));
        if($exists<1) return ['error'=>'not_found'];
        $row['id']=$id;
        $wpdb->update("{$wpdb->prefix}bd_ad_placements",$row,['id'=>$id]);
        if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,$proposal?'propose':'save','ok');
        return ['ok'=>true,'id'=>$id,'approval'=>$approval,'house'=>$house];
    }
    $row['created_at']=current_time('mysql');
    $ok=$wpdb->insert("{$wpdb->prefix}bd_ad_placements",$row);
    if($ok===false) return ['error'=>'insert_failed'];
    $new=(int)$wpdb->insert_id;
    if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$new,$proposal?'propose':'save','ok');
    return ['ok'=>true,'id'=>$new,'approval'=>$approval,'house'=>$house];
}
/** Operator save. Third-party rows stay pending until a second operator decision (or the same operator later approves). */
function bd_ad_placement_save(int $uid,array $in): array { return bd_ad_placement_upsert($uid,$in,false); }
/** Hermes/Cowboy proposal: creates a third-party placement in pending approval state. */
function bd_ad_placement_propose(int $uid,array $in): array {
    $in['house']=0; $in['network']='adsense';
    return bd_ad_placement_upsert($uid,$in,true);
}
/** Operator approval of a placement creative. manage_options only. */
function bd_ad_placement_approve(int $id,int $uid): array {
    global $wpdb;
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(($row['approval']??'')==='rejected') return ['error'=>'rejected_cannot_approve'];
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",['approval'=>'approved','approved_by'=>$uid,'approved_at'=>current_time('mysql')],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,'approve','ok');
    return ['ok'=>true,'id'=>$id,'approval'=>'approved'];
}
/** Operator rejection of a placement creative. manage_options only. */
function bd_ad_placement_reject(int $id,int $uid): array {
    global $wpdb;
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",['approval'=>'rejected','approved_by'=>$uid,'approved_at'=>current_time('mysql')],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,'reject','ok');
    return ['ok'=>true,'id'=>$id,'approval'=>'rejected'];
}

/** Remove one placement. manage_options only. */
function bd_ad_placement_delete(int $id): array {
    global $wpdb;
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    if($id<1) return ['error'=>'bad_id'];
    $wpdb->delete("{$wpdb->prefix}bd_ad_placements",['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit(get_current_user_id(),'adplacement:'.$id,'remove','ok');
    return ['ok'=>true];
}

/** Safe markup for one placement row. House ads carry rel="sponsored". */
function bd_ad_placement_html(array $row,array $ctx=[]): string {
    $slot=(string)($row['slot']??'');
    if($slot===''||!isset(bd_ad_slot_registry()[$slot])) return '';
    if(($row['approval']??'pending')!=='approved') return '';
    if(!empty($row['house'])){
        $label=trim((string)($row['campaign']??''));
        if($label==='') $label='House advertisement';
        $url=trim((string)($row['unit']??''));
        if($url===''||!preg_match('#^https?://#i',$url)) $url=home_url('/');
        return '<div class="bd-ad bd-ad-house" data-placement="'.esc_attr($slot).'">'
            .'<a class="bd-house-ad" href="'.esc_url($url).'" rel="sponsored noopener">'.esc_html($label).'</a></div>';
    }
    $unit=trim((string)($row['unit']??''));
    if($unit==='') return '';
    $size=(string)($row['size']??'');
    if(!in_array($size,bd_ad_slot_sizes($slot),true)) return '';
    $unitName=trim((string)($row['campaign']??''))!==''?(string)$row['campaign']:$slot;
    return '<div class="bd-ad" data-placement="'.esc_attr($slot).'" data-size="'.esc_attr($size).'">'
        .'<ins class="adsbygoogle" style="display:block" data-ad-client="'.esc_attr($unit).'" data-ad-slot="'.esc_attr($unitName).'" data-ad-format="fixed" data-ad-size="'.esc_attr($size).'"></ins></div>';
}

/**
 * Insert the story placement after the first paragraph block of one story,
 * once per page. `render_block` gives the block content; the ad is appended
 * after that block, never inside it.
 */
add_filter('render_block',function($content,$block){
    if(!is_string($content)||!is_array($block)) return $content;
    if(($block['blockName']??'')!==(string)(bd_ad_slot_registry()['story_after_article']['block']??'core/paragraph')) return $content;
    if(!empty($GLOBALS['bd_ad_boundary_done'])) return $content;
    if(is_admin()||wp_doing_ajax()||(defined('REST_REQUEST')&&REST_REQUEST)) return $content;
    $obj=get_queried_object();
    if(!($obj instanceof WP_Post)||$obj->post_type!=='bd_story'||$obj->post_status!=='publish') return $content;
    $ctx=['edition'=>(string)get_post_meta($obj->ID,'bd_edition',true),'language'=>(string)get_post_meta($obj->ID,'bd_language',true)];
    $html=bd_ad_slot_html('story_after_article',$ctx);
    if($html==='') return $content;
    $GLOBALS['bd_ad_boundary_done']=1;
    return $content.$html;
},10,2);

/**
 * ads.txt body from option bd_ads_txt_lines: one record per line, tags
 * stripped, control characters removed. Empty means there is nothing to serve.
 * Never store a secret here: ads.txt is public.
 */
function bd_ads_txt_body(): string {
    $raw=(string)get_option('bd_ads_txt_lines','');
    if($raw==='') return '';
    $out=[];
    foreach(preg_split('/\r\n|\r|\n/',$raw)?:[] as $line){
        $line=trim((string)preg_replace('/[\x00-\x1F\x7F]/','',wp_strip_all_tags($line)));
        if($line===''||str_starts_with($line,'#')) continue;
        $out[]=$line;
    }
    return $out===[]?'':implode("\n",$out)."\n";
}

/** /ads.txt: rewrite rule, query var, plain text, 404 when empty. */
add_action('init',function(){ add_rewrite_rule('^ads\.txt$','index.php?bd_ads_txt=1','top'); },5);
add_filter('query_vars',function($vars){ $vars=(array)$vars; if(!in_array('bd_ads_txt',$vars,true)) $vars[]='bd_ads_txt'; return $vars; });
add_action('wp_loaded',function(){ if(get_option('bd_ads_rules')!=='1'){ flush_rewrite_rules(false); update_option('bd_ads_rules','1',false); } });
add_action('template_redirect',function(){
    if(!get_query_var('bd_ads_txt')) return;
    $body=bd_ads_txt_body();
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if($body===''){ status_header(404); echo "Not found\n"; exit; }
    status_header(200);
    header('Cache-Control: public, max-age=300');
    echo $body;
    exit;
});

require_once __DIR__.'/includes/admin.php';

// Hermes / MCP commands for operator placement approval and rejection.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('approve-placement', [
        'description' => 'Approve one pending ad placement creative. Operator action.',
        'ability' => 'ads:approve', 'kind' => 'write', 'maps_to' => 'ads',
        'schema' => ['type' => 'object', 'required' => ['id'], 'properties' => [
            'id' => ['type' => 'integer', 'minimum' => 1],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_ad_placement_approve((int)($args['id'] ?? 0), $uid);
            if (isset($out['error'])) return new WP_Error('bd_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'not_found' ? 404 : 400]);
            return $out;
        },
    ]);
    bd_hermes_register_command('reject-placement', [
        'description' => 'Reject one ad placement creative. Operator action.',
        'ability' => 'ads:reject', 'kind' => 'write', 'maps_to' => 'ads',
        'schema' => ['type' => 'object', 'required' => ['id'], 'properties' => [
            'id' => ['type' => 'integer', 'minimum' => 1],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $out = bd_ad_placement_reject((int)($args['id'] ?? 0), $uid);
            if (isset($out['error'])) return new WP_Error('bd_' . $out['error'], (string)$out['error'], ['status' => $out['error'] === 'not_found' ? 404 : 400]);
            return $out;
        },
    ]);
}, 20);
