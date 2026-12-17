<?php
/**
 * Blank Desk Ads: first-party statistics and the click route.
 * One aggregate row per day, placement and event kind. No IP and no user agent
 * are stored. Events: impression, view, click, close.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_AD_EVENT_KINDS=['impression','view','click','close'];

/** Record one event. Returns ['ok'=>true] or ['error'=>...]. */
function bd_ad_event_record(string $kind,int $placementId,array $ctx=[]): array {
    global $wpdb;
    if(!in_array($kind,BD_AD_EVENT_KINDS,true)) return ['error'=>'bad_kind'];
    if($placementId<1) return ['error'=>'bad_placement'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$placementId),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    $day=current_time('Y-m-d');
    $slot=(string)($row['slot']??''); $campaign=(string)($row['campaign']??'');
    $edition=(string)($ctx['edition']??$row['edition']??''); $language=(string)($ctx['language']??$row['language']??'');
    $key=hash('sha256',implode('|',[$day,$placementId,$slot,$edition,$language,$campaign,$kind]));
    $ok=$wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->prefix}bd_ad_events (day,event_key,placement_id,slot,campaign,edition,language,kind,count)
         VALUES (%s,%s,%d,%s,%s,%s,%s,%s,1)
         ON DUPLICATE KEY UPDATE count=count+1",$day,$key,$placementId,$slot,$campaign,$edition,$language,$kind
    ));
    return $ok===false?['error'=>'write_failed']:['ok'=>true];
}

/** REST endpoint for the theme beacon. Public, small, no identifiers stored. */
add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','/ad-event',[
        'methods'=>'POST','permission_callback'=>'__return_true',
        'callback'=>function(WP_REST_Request $r): array|WP_Error {
            if(function_exists('bd_consent_allows')&&!bd_consent_allows('ads')){
                return new WP_Error('bd_consent','Ads consent required',['status'=>403]);
            }
            $d=$r->get_json_params(); if(!is_array($d)) $d=$r->get_params();
            $out=bd_ad_event_record((string)($d['kind']??''),(int)($d['placement_id']??0));
            if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],(string)$out['error'],['status'=>400]);
            return $out;
        },
    ]);
});

/** First-party click URL for one placement. Counted, then redirects. */
function bd_ad_click_url(int $placementId): string {
    return home_url('/bd-ad-click/'.max(1,$placementId).'/');
}

/** Rewrite, query var and handler for /bd-ad-click/{id}. */
add_action('init',function(){ add_rewrite_rule('^bd-ad-click/([0-9]+)/?$','index.php?bd_ad_click=$matches[1]','top'); },5);
add_filter('query_vars',function($vars){ $vars=(array)$vars; if(!in_array('bd_ad_click',$vars,true)) $vars[]='bd_ad_click'; return $vars; });
add_action('template_redirect',function(){
    $id=(int)get_query_var('bd_ad_click');
    if($id<1) return;
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    $target='';
    if($row&&($row['approval']??'')==='approved'){
        $t=trim((string)($row['click_url']??''));
        if($t===''&&!empty($row['house'])) $t=trim((string)($row['unit']??''));
        if($t!==''&&preg_match('#^https?://#i',$t)) $target=$t;
        if(!function_exists('bd_consent_allows')||bd_consent_allows('ads')){
            bd_ad_event_record('click',$id,['edition'=>(string)($row['edition']??''),'language'=>(string)($row['language']??'')]);
        }
    }
    if($target==='') $target=home_url('/');
    wp_redirect(esc_url_raw($target),302);
    exit;
},0);

/** Active placement that wants the floating starter window for this page context. */
function bd_ad_float_placement(array $ctx=[]): ?array {
    global $wpdb;
    $now=current_time('mysql');
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}bd_ad_placements
         WHERE float_enabled=1 AND active=1 AND approval='approved'
           AND (start_at IS NULL OR start_at<=%s) AND (end_at IS NULL OR end_at>=%s)
         ORDER BY weight DESC, id ASC LIMIT 10",$now,$now),ARRAY_A)?:[];
    $edition=(string)($ctx['edition']??''); $language=(string)($ctx['language']??'');
    foreach($rows as $r){
        if(($r['edition']??'')!==''&&$edition!==''&&$r['edition']!==$edition) continue;
        if(($r['language']??'')!==''&&$language!==''&&$r['language']!==$language) continue;
        $settings=bd_ad_settings();
        $seconds=isset($r['float_seconds'])?(int)$r['float_seconds']:(int)($settings['float_seconds']??10);
        if($seconds<3||$seconds>60) $seconds=(int)($settings['float_seconds']??10);
        return [
            'id'=>(int)$r['id'],'campaign'=>(string)$r['campaign'],'slot'=>(string)$r['slot'],
            'watch_seconds'=>$seconds,'creative_kind'=>(string)($r['creative_kind']??''),
            'creative_url'=>(string)($r['creative_url']??''),'click_url'=>bd_ad_click_url((int)$r['id']),
            'logo'=>(string)($r['unit']??'')!==''?(string)$r['unit']:'',
        ];
    }
    return null;
}

/** Aggregate statistics. Args: days, from, to, edition, language, slot, campaign. */
function bd_ad_stats_query(array $args=[]): array {
    global $wpdb;
    $days=max(1,min(365,(int)($args['days']??30)));
    $from=(string)($args['from']??''); $to=(string)($args['to']??'');
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)) $from=gmdate('Y-m-d',current_time('timestamp')-($days-1)*86400);
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)) $to=current_time('Y-m-d');
    $where=['day>=%s','day<=%s']; $params=[$from,$to];
    foreach(['edition','language','slot','campaign'] as $f){
        if(isset($args[$f])&&trim((string)$args[$f])!==''){ $where[]="$f=%s"; $params[]=trim((string)$args[$f]); }
    }
    $sql="SELECT day,edition,language,slot,campaign,
        SUM(CASE WHEN kind='impression' THEN count ELSE 0 END) AS impressions,
        SUM(CASE WHEN kind='view' THEN count ELSE 0 END) AS views,
        SUM(CASE WHEN kind='click' THEN count ELSE 0 END) AS clicks,
        SUM(CASE WHEN kind='close' THEN count ELSE 0 END) AS closes
        FROM {$wpdb->prefix}bd_ad_events WHERE ".implode(' AND ',$where)."
        GROUP BY day,edition,language,slot,campaign ORDER BY day DESC, clicks DESC LIMIT 2000";
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    $tot=['impressions'=>0,'views'=>0,'clicks'=>0,'closes'=>0];
    foreach($rows as &$r){
        foreach($tot as $k=>$v){ $r[$k]=(int)$r[$k]; $tot[$k]+=$r[$k]; }
        $r['ctr']=$r['impressions']>0?round(100*$r['clicks']/$r['impressions'],2):0.0;
    }
    unset($r);
    $tot['ctr']=$tot['impressions']>0?round(100*$tot['clicks']/$tot['impressions'],2):0.0;
    return ['from'=>$from,'to'=>$to,'rows'=>$rows,'totals'=>$tot];
}

/** CSV text for a stats result. */
function bd_ad_stats_csv(array $result): string {
    $fh=fopen('php://temp','r+');
    fputcsv($fh,['day','desk','language','slot','campaign','impressions','views','clicks','closes','ctr_percent']);
    foreach((array)($result['rows']??[]) as $r){
        fputcsv($fh,[$r['day'],$r['edition'],$r['language'],$r['slot'],$r['campaign'],$r['impressions'],$r['views'],$r['clicks'],$r['closes'],$r['ctr']]);
    }
    rewind($fh); $csv=(string)stream_get_contents($fh); fclose($fh);
    return $csv;
}
