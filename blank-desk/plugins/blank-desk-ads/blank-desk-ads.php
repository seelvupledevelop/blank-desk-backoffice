<?php
/**
 * Plugin Name: Blank Desk Ads
 * Description: Ad slots, placements, house ads and ads.txt.
 * Version: 0.4.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-ads
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/core-fallback.php';
require_once __DIR__.'/includes/data.php';
require_once __DIR__.'/includes/creatives.php';
require_once __DIR__.'/includes/orders.php';
require_once __DIR__.'/includes/schedule.php';
require_once __DIR__.'/includes/stats.php';
require_once __DIR__.'/includes/hermes.php';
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
 created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 check_status VARCHAR(16) NOT NULL DEFAULT 'pending',
 check_json LONGTEXT NULL,
 checked_at DATETIME NULL,
 reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 review_note VARCHAR(255) NOT NULL DEFAULT '',
 click_url VARCHAR(255) NOT NULL DEFAULT '',
 creative_kind VARCHAR(16) NOT NULL DEFAULT '',
 creative_url VARCHAR(255) NOT NULL DEFAULT '',
 creative_mime VARCHAR(64) NOT NULL DEFAULT '',
 creative_width INT NOT NULL DEFAULT 0,
 creative_height INT NOT NULL DEFAULT 0,
 creative_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
 float_enabled TINYINT(1) NOT NULL DEFAULT 0,
 float_seconds INT NOT NULL DEFAULT 10,
 schedule_state VARCHAR(16) NOT NULL DEFAULT '',
 order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 start_at DATETIME NULL,
 end_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
 PRIMARY KEY  (id),
 KEY pick (slot,edition,language,active),
 KEY window_end (end_at),
 KEY approval (approval)
) $c;");
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_ad_approvals (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 placement_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 actor BIGINT UNSIGNED NOT NULL DEFAULT 0,
 decision VARCHAR(24) NOT NULL DEFAULT '',
 note VARCHAR(255) NOT NULL DEFAULT '',
 check_status VARCHAR(16) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
 PRIMARY KEY  (id),
 KEY placement_time (placement_id,created_at),
 KEY actor_time (actor,created_at)
) $c;");
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_ad_creatives (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 placement_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 kind VARCHAR(16) NOT NULL DEFAULT '',
 file_url VARCHAR(255) NOT NULL DEFAULT '',
 mime VARCHAR(64) NOT NULL DEFAULT '',
 width INT NOT NULL DEFAULT 0,
 height INT NOT NULL DEFAULT 0,
 bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
 hash VARCHAR(64) NOT NULL DEFAULT '',
 uploaded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
 PRIMARY KEY  (id),
 KEY order_id (order_id),
 KEY placement_id (placement_id)
) $c;");
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_ad_orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 token VARCHAR(64) NOT NULL DEFAULT '',
 advertiser VARCHAR(128) NOT NULL DEFAULT '',
 email VARCHAR(190) NOT NULL DEFAULT '',
 company VARCHAR(128) NOT NULL DEFAULT '',
 legal_name VARCHAR(128) NOT NULL DEFAULT '',
 country VARCHAR(64) NOT NULL DEFAULT '',
 tax_id VARCHAR(64) NOT NULL DEFAULT '',
 edition VARCHAR(64) NOT NULL DEFAULT '',
 language VARCHAR(16) NOT NULL DEFAULT '',
 slot VARCHAR(32) NOT NULL DEFAULT '',
 size VARCHAR(16) NOT NULL DEFAULT '',
 start_at DATETIME NULL,
 end_at DATETIME NULL,
 amount INT UNSIGNED NOT NULL DEFAULT 0,
 currency VARCHAR(8) NOT NULL DEFAULT 'eur',
 payment_state VARCHAR(16) NOT NULL DEFAULT 'unpaid',
 payment_method VARCHAR(16) NOT NULL DEFAULT '',
 payment_reference VARCHAR(190) NOT NULL DEFAULT '',
 payment_proof_url VARCHAR(255) NOT NULL DEFAULT '',
 invoice_no VARCHAR(32) NOT NULL DEFAULT '',
 tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0,
 tax_amount INT UNSIGNED NOT NULL DEFAULT 0,
 invoice_json LONGTEXT NULL,
 billed_at DATETIME NULL,
 stripe_session_id VARCHAR(191) NOT NULL DEFAULT '',
 checkout_url VARCHAR(255) NOT NULL DEFAULT '',
 placement_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 creative_kind VARCHAR(16) NOT NULL DEFAULT '',
 creative_url VARCHAR(255) NOT NULL DEFAULT '',
 creative_mime VARCHAR(64) NOT NULL DEFAULT '',
 creative_width INT NOT NULL DEFAULT 0,
 creative_height INT NOT NULL DEFAULT 0,
 creative_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
 link VARCHAR(255) NOT NULL DEFAULT '',
 message TEXT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'new',
 reply_note TEXT NULL,
 created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
 updated_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
 paid_at DATETIME NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY token (token),
 KEY status (status),
 KEY payment_state (payment_state)
) $c;");
    dbDelta("CREATE TABLE {$wpdb->prefix}bd_ad_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 day DATE NOT NULL DEFAULT '1970-01-01',
 event_key CHAR(64) NOT NULL DEFAULT '',
 placement_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 slot VARCHAR(32) NOT NULL DEFAULT '',
 campaign VARCHAR(128) NOT NULL DEFAULT '',
 edition VARCHAR(64) NOT NULL DEFAULT '',
 language VARCHAR(16) NOT NULL DEFAULT '',
 kind VARCHAR(16) NOT NULL DEFAULT '',
 count BIGINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY  (id),
 UNIQUE KEY event_key (event_key),
 KEY day_kind (day,kind),
 KEY placement_id (placement_id)
) $c;");
    // Legacy house ads stay approved; third-party rows need a fresh operator approval.
    $wpdb->query("UPDATE {$wpdb->prefix}bd_ad_placements SET approval='approved' WHERE house=1 AND approval='pending'");
    update_option('bd_ads_schema','5',false);
}
register_activation_hook(__FILE__,function(){ bd_ad_install(); if(function_exists('flush_rewrite_rules')) flush_rewrite_rules(false); if(!wp_next_scheduled('bd_ad_schedule_sync')) wp_schedule_event(time()+300,'hourly','bd_ad_schedule_sync'); });
// Existing installs: create the tables once, without a reactivation.
add_action('plugins_loaded',function(){ if(get_option('bd_ads_schema')!=='5') bd_ad_install(); });

/** Rows for the admin screen, newest first. Prepared, bounded. */
function bd_ad_placements_all(int $limit=100,string $edition='',string $language=''): array {
    global $wpdb;
    $limit=max(1,min(500,$limit));
    if($edition!==''||$language!==''){
        $where=['1=1']; $params=[];
        if($edition!==''){ $where[]='edition=%s'; $params[]=$edition; }
        if($language!==''){ $where[]='language=%s'; $params[]=$language; }
        $params[]=$limit;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE ".implode(' AND ',$where)." ORDER BY slot ASC, weight DESC, id DESC LIMIT %d",...$params),ARRAY_A)?:[];
    }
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
    if(!in_array($network,['adsense','house','creative'],true)) return ['error'=>'bad_network'];
    $house=(!empty($in['house'])||$network==='house')?1:0;
    if($proposal){
        $house=0;
        if(($in['network']??'')==='house') $network='house';
        elseif(($in['network']??'')==='creative'||isset($in['creative_url'])||!empty($in['creative_kind'])) $network='creative';
        else $network='adsense';
    }
    $edition=trim((string)($in['edition']??''));
    if($edition!==''&&!bd_ad_desk_ok($edition)) return ['error'=>'no_desk'];
    $language=trim((string)($in['language']??''));
    if(!bd_ad_language_ok($language)) return ['error'=>'bad_language'];
    $campaign=mb_substr(trim((string)($in['campaign']??'')),0,128);
    $unit=trim((string)($in['unit']??''));
    $clickUrl=trim((string)($in['click_url']??''));
    if($clickUrl!==''&&(!preg_match('#^https?://#i',$clickUrl)||mb_strlen($clickUrl)>255)) return ['error'=>'bad_click_url'];
    $creativeKind=in_array((string)($in['creative_kind']??''),['image','video','webgl'],true)?(string)$in['creative_kind']:'';
    $creativeUrl=trim((string)($in['creative_url']??''));
    if($creativeKind==='webgl') $creativeUrl='';
    $isCreative=($network==='creative');
    if($isCreative){
        if($creativeUrl===''&&$creativeKind!=='webgl') return ['error'=>'no_creative'];
        if($clickUrl==='') return ['error'=>'no_click_url'];
    } elseif($network==='house'){
        if($unit===''&&$clickUrl==='') return ['error'=>'no_unit'];
        $linkCheck=$unit!==''?$unit:$clickUrl;
        if(!preg_match('#^https?://#i',$linkCheck)) return ['error'=>'bad_house_url'];
    } else {
        if($unit==='') return ['error'=>'no_unit'];
    }
    if(mb_strlen($unit)>191) return ['error'=>'bad_unit'];
    $weight=(int)($in['weight']??0); $weight=max(-1000,min(1000,$weight));
    $parse=function($v): ?string { $v=trim((string)$v); if($v==='') return null; $t=strtotime($v); return $t===false?null:gmdate('Y-m-d H:i:s',$t); };
    $start=$parse($in['start_at']??'');
    $end=$parse($in['end_at']??'');
    if($start!==null&&$end!==null&&$end<$start) return ['error'=>'bad_window'];
    $floatEnabled=!empty($in['float_enabled'])?1:0;
    $floatSeconds=max(3,min(60,(int)($in['float_seconds']??(int)(bd_ad_settings()['float_seconds']??10))));
    // House ads are first-party and approved on save. Third-party creatives always start pending.
    $approval=$house?'approved':'pending';
    $row=['edition'=>$edition,'language'=>$language,'slot'=>$slot,'size'=>$size,'campaign'=>$campaign,
        'network'=>$network,'unit'=>$unit,'house'=>$house,'active'=>!empty($in['active'])?1:0,'weight'=>$weight,
        'approval'=>$approval,'approved_by'=>$house?$uid:0,'approved_at'=>$house?current_time('mysql'):null,
        'click_url'=>$clickUrl,'creative_kind'=>$creativeKind,'creative_url'=>$creativeUrl,
        'creative_mime'=>mb_substr((string)($in['creative_mime']??''),0,64),'creative_width'=>(int)($in['creative_width']??0),
        'creative_height'=>(int)($in['creative_height']??0),'creative_bytes'=>(int)($in['creative_bytes']??0),
        'float_enabled'=>$floatEnabled,'float_seconds'=>$floatSeconds,'order_id'=>(int)($in['order_id']??0),
        'start_at'=>$start,'end_at'=>$end];
    $id=(int)($in['id']??0);
    if($id>0){
        $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id));
        if($exists<1) return ['error'=>'not_found'];
        $row['id']=$id;
        $wpdb->update("{$wpdb->prefix}bd_ad_placements",$row,['id'=>$id]);
        if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,$proposal?'propose':'save','ok');
        $chk=bd_ad_verify_placement($id,$uid);
        bd_ad_approval_log_add($id,$uid,'revised','',(string)($chk['status']??'pending'));
        return ['ok'=>true,'id'=>$id,'approval'=>$approval,'house'=>$house,'check_status'=>(string)($chk['status']??'pending')];
    }
    $row['created_by']=$uid;
    $row['created_at']=current_time('mysql');
    $ok=$wpdb->insert("{$wpdb->prefix}bd_ad_placements",$row);
    if($ok===false) return ['error'=>'insert_failed'];
    $new=(int)$wpdb->insert_id;
    if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$new,$proposal?'propose':'save','ok');
    $chk=bd_ad_verify_placement($new,$uid);
    bd_ad_approval_log_add($new,$uid,'submitted','',(string)($chk['status']??'pending'));
    return ['ok'=>true,'id'=>$new,'approval'=>$approval,'house'=>$house,'check_status'=>(string)($chk['status']??'pending')];
}
/** Operator save. Third-party rows stay pending until a second operator decision (or the same operator later approves). */
function bd_ad_placement_save(int $uid,array $in): array { return bd_ad_placement_upsert($uid,$in,false); }
/** Hermes/Cowboy proposal: creates a third-party placement in pending approval state. */
function bd_ad_placement_propose(int $uid,array $in): array {
    $in['house']=0; $in['network']='adsense';
    return bd_ad_placement_upsert($uid,$in,true);
}
/** Human approver ids from option bd_ad_approver_ids. */
function bd_ad_approver_ids(): array {
    $raw=get_option('bd_ad_approver_ids',[]); if(!is_array($raw)) return [];
    $out=[]; foreach($raw as $id){ $id=(int)$id; if($id>0) $out[$id]=$id; }
    return array_values($out);
}
/** True when this user may approve or reject ads. Admins only; listed approvers when the list is not empty. */
function bd_ad_can_approve(int $uid): bool {
    if($uid<1||!user_can($uid,'manage_options')) return false;
    $ids=bd_ad_approver_ids();
    if($ids===[]) return true;
    return in_array($uid,$ids,true);
}
/** Add one site administrator to the human approver list (by login or email). */
function bd_ad_approver_add(int $actor,string $login): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $login=trim($login); if($login==='') return ['error'=>'no_user'];
    $u=get_user_by('login',$login);
    if(!$u) $u=get_user_by('email',$login);
    if(!$u) return ['error'=>'no_user'];
    if(!user_can((int)$u->ID,'manage_options')) return ['error'=>'not_admin'];
    $ids=bd_ad_approver_ids();
    if(!in_array((int)$u->ID,$ids,true)) $ids[]=(int)$u->ID;
    update_option('bd_ad_approver_ids',$ids,false);
    if(function_exists('bd_audit')) bd_audit($actor,'ads:approvers','add:'.(int)$u->ID,'ok');
    return ['ok'=>true,'id'=>(int)$u->ID];
}
/** Remove one user from the human approver list. */
function bd_ad_approver_remove(int $actor,int $target): array {
    if(!current_user_can('manage_options')) return ['error'=>'denied'];
    $ids=bd_ad_approver_ids();
    $ids=array_values(array_filter($ids,fn(int $id): bool=>$id!==$target));
    update_option('bd_ad_approver_ids',$ids,false);
    if(function_exists('bd_audit')) bd_audit($actor,'ads:approvers','remove:'.$target,'ok');
    return ['ok'=>true];
}
/** Words and phrases that fail the policy check. */
function bd_ad_policy_terms(): array {
    return ['scam','fraud','phishing','malware','counterfeit','pirated','piracy','porn','escort','casino','gambling','betting','viagra','payday loan','get rich quick','miracle cure','fake news','clickbait']; 
}
/** Log one approval decision. */
function bd_ad_approval_log_add(int $placementId,int $actor,string $decision,string $note='',string $checkStatus=''): void {
    global $wpdb;
    if($placementId<1||$decision==='') return;
    $wpdb->insert("{$wpdb->prefix}bd_ad_approvals",[
        'placement_id'=>$placementId,'actor'=>max(0,$actor),'decision'=>substr($decision,0,24),
        'note'=>mb_substr(trim($note),0,255),'check_status'=>substr($checkStatus,0,16),'created_at'=>current_time('mysql'),
    ]);
}
/** Decision log for one placement, newest first. */
function bd_ad_approval_log(int $placementId,int $limit=20): array {
    global $wpdb; $limit=max(1,min(100,$limit));
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_approvals WHERE placement_id=%d ORDER BY id DESC LIMIT %d",$placementId,$limit),ARRAY_A)?:[];
}
/**
 * Automated ad checks. One list of pass/fail checks with a detail line each.
 * Fail level blocks approval. Warn level is shown but does not block.
 */
function bd_ad_check_placement(array $row): array {
    global $wpdb;
    $checks=[];
    $add=function(string $key,string $label,bool $ok,string $level='fail',string $detail='') use (&$checks): void {
        $checks[]=['key'=>$key,'label'=>$label,'ok'=>$ok,'level'=>$ok?'pass':$level,'detail'=>$detail];
    };
    $slot=(string)($row['slot']??''); $reg=bd_ad_slot_registry();
    $slotOk=isset($reg[$slot]);
    $add('slot','Slot exists',$slotOk,'fail',$slotOk?bd_ad_slot_label($slot):('Unknown slot: '.$slot));
    $size=(string)($row['size']??'');
    $sizeOk=$slotOk&&in_array($size,$reg[$slot]['sizes'],true);
    $add('size','Size fits the slot',$sizeOk,'fail',$sizeOk?$size:('Size '.$size.' is not allowed for '.$slot.' (allowed: '.($slotOk?implode(', ',$reg[$slot]['sizes']):'none').')'));
    $network=(string)($row['network']??'');
    $netOk=in_array($network,['adsense','house','creative'],true);
    $add('network','Network is known',$netOk,'fail',$network!==''?$network:'No network');
    $edition=(string)($row['edition']??'');
    $edOk=true; $edDetail='Any desk';
    if($edition!==''){
        if(function_exists('bd_editions_opt')){
            $edOk=false; foreach((array)bd_editions_opt() as $e){ if((string)($e['code']??'')===$edition){ $edOk=true; break; } }
            $edDetail=$edOk?$edition:('Unknown desk: '.$edition);
        } else { $edDetail=$edition; }
    }
    $add('desk','Desk is valid',$edOk,'fail',$edDetail);
    $language=(string)($row['language']??'');
    $langOk=bd_ad_language_ok($language);
    $add('language','Language is valid',$langOk,'fail',$language===''?'Any language':($langOk?$language:'Bad language code: '.$language));
    $start=trim((string)($row['start_at']??'')); $end=trim((string)($row['end_at']??''));
    $dateOk=true; $dateDetail='Open window'; $dateLevel='fail';
    if($start!==''&&$end!==''&&$end<$start){ $dateOk=false; $dateDetail='End is before start'; }
    elseif($end!==''&&strtotime($end)!==false&&(int)strtotime($end)<current_time('timestamp')){ $dateOk=false; $dateDetail='The end date has passed'; }
    elseif($start!==''||$end!==''||$end!==''){ $dateDetail=($start!==''?$start:'open').' to '.($end!==''?$end:'open'); }
    $add('window','Date window is valid',$dateOk,$dateLevel,$dateDetail);
    $house=!empty($row['house'])||$network==='house';
    $isCreative=$network==='creative';
    $unit=trim((string)($row['unit']??''));
    $clickUrl=trim((string)($row['click_url']??''));
    $creativeUrl=trim((string)($row['creative_url']??''));
    $creativeKind=(string)($row['creative_kind']??($creativeUrl!==''?'image':''));
    if($isCreative){
        $unitOk=($creativeUrl!==''||$creativeKind==='webgl')&&$clickUrl!=='';
        $unitDetail=$unitOk?('Creative ad with click link'.($creativeKind==='webgl'?' (WebGL gradient)':'')):($creativeUrl===''&&$creativeKind!=='webgl'?'Creative ad needs an uploaded file or a gradient card':'Creative ad needs a click link');
    } else {
        $unitOk=$unit!==' ';
        if($house){
            $unitOk=$unit!==''||$clickUrl!=='';
            if($unit!=='') $unitOk=(bool)preg_match('#^https?://#i',$unit);
            $unitDetail=$unitOk?($unit!==''?'House link set':'House click link set'):'House ad needs an http(s) link';
        } else {
            $unitOk=$unit!==''&&(bool)preg_match('/^(ca-)?pub-\d{10,20}$/',$unit);
            $unitDetail=$unitOk?'AdSense unit format is valid':($unit===''?'No ad unit':'AdSense unit must look like ca-pub-1234567890');
        }
    }
    $add('unit','Unit or link is valid',$unitOk,'fail',$unitDetail);
    $linkTarget=$isCreative?$clickUrl:($house?($unit!==''?$unit:$clickUrl):'');
    $linkOk=true; $linkLevel='fail'; $linkDetail='No destination link needed';
    if($linkTarget!==''){
        $linkDetail=$linkTarget; $linkLevel='fail';
        if(!preg_match('#^https?://#i',$linkTarget)){ $linkOk=false; $linkDetail='Link must use http or https'; }
        else {
            $p=wp_parse_url($linkTarget);
            $host=strtolower((string)($p['host']??''));
            if($host===''){ $linkOk=false; $linkDetail='Link has no host'; }
            elseif(isset($p['user'])||isset($p['pass'])){ $linkOk=false; $linkDetail='Link must not include a user name or password'; }
            elseif($host==='localhost'||str_ends_with($host,'.local')||str_ends_with($host,'.localhost')){ $linkOk=false; $linkDetail='Link points to a local host'; }
            elseif(filter_var($host,FILTER_VALIDATE_IP)!==false && filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)===false){ $linkOk=false; $linkDetail='Link points to a private or reserved IP address'; }
            elseif(strtolower((string)($p['scheme']??''))!=='https'){ $linkOk=true; $linkLevel='warn'; $linkDetail='Link uses http, not https'; }
        }
    } elseif($isCreative){ $linkOk=false; $linkDetail='No click link'; }
    $add('link','Destination link is safe',$linkOk,$linkLevel,$linkDetail);
    // Creative file check: real type, slot size and stored bytes.
    $cOk=true; $cDetail='Network ad: no creative file needed';
    if($isCreative){
        if($creativeKind==='webgl'){ $cDetail='WebGL gradient card'; }
        elseif($creativeUrl===''){ $cOk=false; $cDetail='Creative file is missing'; }
        else {
            $path=trailingslashit(bd_ad_upload_dir()['dir']).basename((string)wp_parse_url($creativeUrl,PHP_URL_PATH));
            $mime=(string)($row['creative_mime']??'');
            $isImage=isset(BD_AD_CREATIVE_IMAGE_TYPES[$mime]); $isVideo=isset(BD_AD_CREATIVE_VIDEO_TYPES[$mime]);
            if(!is_file($path)){ $cOk=false; $cDetail='Creative file is not in the upload folder'; }
            elseif(!$isImage&&!$isVideo){ $cOk=false; $cDetail='Creative MIME type is not allowed'; }
            else {
                $bytes=(int)filesize($path); $limit=$isImage?BD_AD_CREATIVE_MAX_IMAGE:BD_AD_CREATIVE_MAX_VIDEO;
                if($bytes<1||$bytes>$limit){ $cOk=false; $cDetail='Creative file size is out of range'; }
                elseif($isImage){
                    $info=@getimagesize($path); $want=bd_ad_parse_size($size);
                    if(!is_array($info)){ $cOk=false; $cDetail='Creative image cannot be read'; }
                    elseif($want!==null&&((int)$info[0]!==$want[0]||(int)$info[1]!==$want[1])){ $cOk=false; $cDetail='Image is '.$info[0].'x'.$info[1].'; slot needs '.$size; }
                    else $cDetail='Image '.$info[0].'x'.$info[1].', '.size_format($bytes);
                } else $cDetail='Video '.$mime.', '.size_format($bytes);
            }
        }
    }
    $add('creative','Creative file is valid',$cOk,'fail',$cDetail);
    $policyHit='';
    $scan=mb_strtolower((string)($row['campaign']??'').' '.$unit.' '.$clickUrl);
    foreach(bd_ad_policy_terms() as $term){ if($term!==''&&mb_stripos($scan,$term)!==false){ $policyHit=$term; break; } }
    $add('policy','Policy text check',$policyHit==='','fail',$policyHit===''?'No policy words found':'Found policy word: '.$policyHit);
    $dupeOk=true; $dupeDetail='No duplicate live placement';
    $dupeKey=$unit!==''?$unit:$clickUrl;
    if($dupeKey!==''&&$slot!==''&&!empty($row['id'])){
        $others=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE slot=%s AND (unit=%s OR click_url=%s) AND id<>%d AND active=1 AND approval='approved'",$slot,$dupeKey,$dupeKey,(int)$row['id']),ARRAY_A)?:[];
        foreach($others as $o){
            if((string)($o['edition']??'')!==''&&$edition!==''&&(string)$o['edition']!==$edition) continue;
            if((string)($o['language']??'')!==''&&$language!==''&&(string)$o['language']!==$language) continue;
            $os=trim((string)($o['start_at']??'')); $oe=trim((string)($o['end_at']??''));
            if($end!==''&&$os!==''&&$os>$end) continue;
            if($start!==''&&$oe!==''&&$oe<$start) continue;
            $dupeOk=false; $dupeDetail='Same unit is already live in this slot (placement #'.(int)$o['id'].')'; break;
        }
    }
    $add('duplicate','No duplicate live placement',$dupeOk,'fail',$dupeDetail);
    $status='pass';
    foreach($checks as $c){
        if($c['ok']) continue;
        if($c['level']==='fail'){ $status='fail'; break; }
        if($c['level']==='warn') $status='warn';
    }
    return ['status'=>$status,'checks'=>$checks,'at'=>current_time('mysql')];
}
/** Store one check result on the placement row. */
function bd_ad_check_store(int $id,array $result,int $uid=0): void {
    global $wpdb;
    $status=(string)($result['status']??'pending');
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",[
        'check_status'=>$status,'check_json'=>wp_json_encode($result),'checked_at'=>current_time('mysql'),
    ],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid>0?$uid:get_current_user_id(),'adplacement:'.$id,'check:'.$status,$status==='fail'?'error':'ok');
}
/** Verify one placement now: run the checks and store the result. */
function bd_ad_verify_placement(int $id,int $uid=0): array {
    global $wpdb;
    if($id<1) return ['error'=>'not_found'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    $result=bd_ad_check_placement($row);
    bd_ad_check_store($id,$result,$uid);
    return ['ok'=>true,'id'=>$id,'status'=>$result['status'],'checks'=>$result['checks'],'at'=>$result['at']];
}
/** Stored check result for one row, decoded. */
function bd_ad_check_result(array $row): ?array {
    $raw=(string)($row['check_json']??'');
    if($raw==='') return null;
    $d=json_decode($raw,true);
    return is_array($d)?$d:null;
}
/**
 * Human approval of a placement. Checks must pass. An approver cannot approve
 * an ad they created or proposed. Approver list is option bd_ad_approver_ids.
 */
function bd_ad_placement_approve(int $id,int $uid,string $note=''): array {
    global $wpdb;
    if(!bd_ad_can_approve($uid)) return ['error'=>'not_approver'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(($row['approval']??'')==='rejected') return ['error'=>'rejected_cannot_approve'];
    if(($row['approval']??'')==='approved') return ['error'=>'already_approved'];
    if((int)($row['created_by']??0)>0&&(int)$row['created_by']===$uid) return ['error'=>'own_placement'];
    $check=bd_ad_check_placement($row);
    bd_ad_check_store($id,$check,$uid);
    if(($check['status']??'fail')==='fail') return ['error'=>'check_failed','id'=>$id,'check'=>$check];
    $note=mb_substr(trim($note),0,255);
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",[
        'approval'=>'approved','approved_by'=>$uid,'approved_at'=>current_time('mysql'),
        'reviewed_by'=>$uid,'review_note'=>$note,
    ],['id'=>$id]);
    bd_ad_approval_log_add($id,$uid,'approved',$note,(string)$check['status']);
    if((int)($row['order_id']??0)>0) $wpdb->update("{$wpdb->prefix}bd_ad_orders",['status'=>'live','updated_at'=>current_time('mysql')],['id'=>(int)$row['order_id']]);
    if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,'approve','ok');
    return ['ok'=>true,'id'=>$id,'approval'=>'approved','check'=>$check];
}
/** Human rejection of a placement. Approver only. */
function bd_ad_placement_reject(int $id,int $uid,string $note=''): array {
    global $wpdb;
    if(!bd_ad_can_approve($uid)) return ['error'=>'not_approver'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    if(($row['approval']??'')==='rejected') return ['error'=>'already_rejected'];
    $note=mb_substr(trim($note),0,255);
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",[
        'approval'=>'rejected','approved_by'=>$uid,'approved_at'=>current_time('mysql'),
        'reviewed_by'=>$uid,'review_note'=>$note,
    ],['id'=>$id]);
    bd_ad_approval_log_add($id,$uid,'rejected',$note,(string)($row['check_status']??''));
    if((int)($row['order_id']??0)>0) $wpdb->update("{$wpdb->prefix}bd_ad_orders",['status'=>'rejected','updated_at'=>current_time('mysql')],['id'=>(int)$row['order_id']]);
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
    $size=(string)($row['size']??'');
    if(!in_array($size,bd_ad_slot_sizes($slot),true)) return '';
    $id=(int)($row['id']??0);
    $network=(string)($row['network']??'');
    $creativeUrl=trim((string)($row['creative_url']??''));
    $creativeKind=(string)($row['creative_kind']??'');
    $clickUrl=trim((string)($row['click_url']??''));
    $label=trim((string)($row['campaign']??'')); if($label==='') $label='Advertisement';
    $href=$id>0?bd_ad_click_url($id):(preg_match('#^https?://#i',$clickUrl)?$clickUrl:'');
    if($network==='creative'&&($creativeUrl!==''||$creativeKind==='webgl')){
        if($href==='') return '';
        $mime=(string)($row['creative_mime']??'');
        if($creativeKind==='webgl'){
            $inner='<span class="bd-ad-gradient" data-ec-gradient-ad="1"><span class="bd-ad-gradient__copy"><strong>'.esc_html($label).'</strong><span class="bd-ad-gradient__cta">Open offer</span></span></span>';
        } elseif(!empty(BD_AD_CREATIVE_IMAGE_TYPES[$mime])){
            $w=(int)($row['creative_width']??0); $h=(int)($row['creative_height']??0);
            $inner='<img class="bd-ad-creative__img" src="'.esc_url($creativeUrl).'" alt="'.esc_attr($label).'"'.($w>0&&$h>0?' width="'.$w.'" height="'.$h.'"':'').' loading="lazy">';
        } elseif(!empty(BD_AD_CREATIVE_VIDEO_TYPES[$mime])){
            $inner='<video class="bd-ad-creative__video" src="'.esc_url($creativeUrl).'" muted loop playsinline preload="none" aria-label="'.esc_attr($label).'"></video>';
        } else return '';
        return '<div class="bd-ad bd-ad-creative" data-placement="'.esc_attr($slot).'" data-size="'.esc_attr($size).'" data-bd-ad-id="'.$id.'">'
            .'<a class="bd-ad-creative__link" href="'.esc_url($href).'" rel="sponsored noopener" aria-label="'.esc_attr($label).'">'.$inner.'</a></div>';
    }
    if(!empty($row['house'])||$network==='house'){
        if($label==='House advertisement'||$label==='Advertisement') $label='House advertisement';
        $url=trim((string)($row['unit']??''));
        if($url===''||!preg_match('#^https?://#i',$url)) $url=$clickUrl!==''?$clickUrl:home_url('/');
        $url=$id>0&&preg_match('#^https?://#i',$url)?bd_ad_click_url($id):$url;
        return '<div class="bd-ad bd-ad-house" data-placement="'.esc_attr($slot).'" data-bd-ad-id="'.$id.'">'
            .'<a class="bd-house-ad" href="'.esc_url($url).'" rel="sponsored noopener">'.esc_html($label).'</a></div>';
    }
    $unit=trim((string)($row['unit']??''));
    if($unit==='') return '';
    $unitName=trim((string)($row['campaign']??''))!==''?(string)$row['campaign']:$slot;
    return '<div class="bd-ad" data-placement="'.esc_attr($slot).'" data-size="'.esc_attr($size).'" data-bd-ad-id="'.$id.'">'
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
add_action('wp_loaded',function(){ if(get_option('bd_ads_rules')!=='2'){ flush_rewrite_rules(false); update_option('bd_ads_rules','2',false); } });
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
require_once __DIR__.'/includes/admin-more.php';

add_action('init',function(){ if(!wp_next_scheduled('bd_ad_schedule_sync')) wp_schedule_event(time()+300,'hourly','bd_ad_schedule_sync'); });
add_action('bd_ad_schedule_sync',function(){ if(function_exists('bd_ad_schedule_check')) bd_ad_schedule_check(true,0); });

// Hermes / MCP commands are registered in includes/hermes.php.
