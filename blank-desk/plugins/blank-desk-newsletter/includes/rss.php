<?php
/** RSS-to-newsletter: turn a feed into a campaign draft (FU-024). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_nl_rss_fetch(string $url): array {
    $url=esc_url_raw($url); if($url==='') return ['error'=>'bad_url'];
    $resp=wp_remote_get($url,['timeout'=>15]);
    if(is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
    $code=wp_remote_retrieve_response_code($resp);
    if($code<200||$code>=300) return ['error'=>'http_'.$code];
    $body=wp_remote_retrieve_body($resp);
    if($body==='') return ['error'=>'empty'];
    $xml=@simplexml_load_string($body);
    if($xml===false) return ['error'=>'bad_xml'];
    $items=[];
    // RSS 2.0
    foreach($xml->channel->item ?? [] as $it){
        $items[]=['title'=>(string)$it->title,'link'=>(string)$it->link,'desc'=>wp_strip_all_tags((string)$it->description),'date'=>(string)$it->pubDate];
    }
    // Atom
    if(!$items && isset($xml->entry)){
        foreach($xml->entry as $e){
            $link=''; foreach($e->link as $l){ if((string)$l['rel']===''||(string)$l['rel']==='alternate'){ $link=(string)$l['href']; break; } }
            $items[]=['title'=>(string)$e->title,'link'=>$link,'desc'=>wp_strip_all_tags((string)$e->summary),'date'=>(string)$e->updated];
        }
    }
    return ['ok'=>true,'items'=>array_slice($items,0,20)];
}

function bd_nl_rss_draft(string $listKey,string $feedUrl,int $limit=5): array {
    $f=bd_nl_rss_fetch($feedUrl);
    if(isset($f['error'])) return $f;
    $items=array_slice((array)($f['items']??[]),0,max(1,$limit));
    if(!$items) return ['error'=>'no_items'];
    $lines=[];
    foreach($items as $it){
        $title=trim((string)($it['title']??''));
        $link=trim((string)($it['link']??''));
        $desc=trim((string)($it['desc']??''));
        $lines[]='<h3>'.esc_html($title).'</h3>'.($desc!==''?'<p>'.esc_html(wp_trim_words($desc,40)).'</p>':'').($link!==''?'<p><a href="'.esc_url($link).'">Read more</a></p>':'');
    }
    $body=implode("\n",$lines);
    $subject='Latest from '.$feedUrl;
    if(isset($items[0]['title']) && trim((string)$items[0]['title'])!=='') $subject=(string)$items[0]['title'];
    $save=bd_nl_save(['list_key'=>$listKey,'subject'=>substr($subject,0,191),'body'=>$body]);
    if(empty($save['ok'])) return $save;
    return ['ok'=>true,'id'=>(int)$save['id'],'items'=>count($items)];
}