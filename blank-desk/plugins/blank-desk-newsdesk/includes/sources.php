<?php
/** Desk registry helpers and the source layer: fixture source and real RSS/HTTP source behind one interface. */
declare(strict_types=1);
defined('ABSPATH')||exit;

interface BdNewsSource {
    public function id(): string;
    /** Raw items for one desk and day: url, title, summary, source_name, published_at, section. */
    public function fetch(string $desk, string $day, array $deskConfig): array;
}

function bd_news_editions(): array {
    $eds=get_option('bd_editions',[]);
    if (!is_array($eds) || $eds===[]) {
        if (class_exists('\\EclecticEdition\\BlankDesk\\Editions')) $eds=\EclecticEdition\BlankDesk\Editions::seed();
    }
    return is_array($eds)?$eds:[];
}

function bd_news_desk_config(string $desk): ?array {
    foreach (bd_news_editions() as $e) if (($e['code']??'')===$desk) return $e;
    return null;
}

/** The 36-city local roster, in registry order. */
function bd_news_roster_desks(): array {
    $out=[];
    foreach (bd_news_editions() as $e) {
        if ((string)($e['roster']??'')==='local' && (string)($e['code']??'')!=='') $out[]=(string)$e['code'];
    }
    if (count($out)===36) return $out;
    if (class_exists('\\EclecticEdition\\BlankDesk\\Editions')) {
        return array_map(fn($r)=>(string)$r[0], \EclecticEdition\BlankDesk\Editions::local_cities());
    }
    return $out;
}

/** Other local desks in the same country (nearby fill sources). */
function bd_news_nearby_desks(string $desk): array {
    $me=bd_news_desk_config($desk);
    $country=trim((string)($me['country']??''));
    if ($country==='') return [];
    $out=[];
    foreach (bd_news_roster_desks() as $code) {
        if ($code===$desk) continue;
        $e=bd_news_desk_config($code);
        if ($e && trim((string)($e['country']??''))===$country) $out[]=$code;
    }
    return $out;
}

/**
 * Languages written for a desk: English is always included; one second language is added only
 * when the desk already declares a non-English language in bd_editions (primary_language first,
 * otherwise the first declared non-English language). A desk that declares only English gets ['en'].
 */
function bd_news_desk_languages(string $desk): array {
    $e=bd_news_desk_config($desk);
    if (!$e) return [];
    $declared=array_map('strval',array_keys((array)($e['languages']??[])));
    $primary=(string)($e['primary_language']??'');
    $second='';
    if ($primary!=='' && $primary!=='en' && in_array($primary,$declared,true)) $second=$primary;
    else foreach ($declared as $code) if ($code!=='en') { $second=$code; break; }
    $out=[];
    if ($second!=='') $out[]=$second;
    $out[]='en';
    return array_values(array_unique($out));
}

/** Valid section code for a story, chosen deterministically from the sections registry. */
function bd_news_pick_section(string $desk, string $url): string {
    $sections=get_option('bd_sections',[]);
    if (!is_array($sections) || $sections===[]) {
        if (class_exists('\\EclecticEdition\\BlankDesk\\Sections')) $sections=\EclecticEdition\BlankDesk\Sections::seed();
    }
    $codes=array_values(array_map('strval',array_keys((array)$sections)));
    if ($codes===[]) return 'economy';
    return $codes[(int)(hexdec(substr(hash('sha256',$desk.'|'.$url),0,6)) % count($codes))];
}

function bd_news_norm_text(string $s): string {
    $s=wp_strip_all_tags($s);
    $s=preg_replace('/\s+/u',' ',trim($s))??'';
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}

function bd_news_content_hash(string $title, string $summary): string {
    return hash('sha256',bd_news_norm_text($title)."\n".bd_news_norm_text($summary));
}

/**
 * Drop duplicates by URL hash first, then by text hash (title + summary). Returns the unique items
 * sorted newest first and the raw counters kept in the day log.
 */
function bd_news_normalize_dedupe(array $raw): array {
    $seenUrl=[]; $seenText=[]; $unique=[];
    $dupUrl=0; $dupText=0;
    foreach ($raw as $it) {
        $url=trim((string)($it['url']??''));
        $title=trim((string)($it['title']??''));
        if ($url==='' || $title==='') continue;
        $ukey=hash('sha256',$url);
        if (isset($seenUrl[$ukey])) { $dupUrl++; continue; }
        $seenUrl[$ukey]=true;
        $summary=trim((string)($it['summary']??''));
        $chash=bd_news_content_hash($title,$summary);
        if (isset($seenText[$chash])) { $dupText++; continue; }
        $seenText[$chash]=true;
        $published=trim((string)($it['published_at']??''));
        if ($published==='' || strtotime($published)===false) $published='1970-01-01 00:00:00';
        else $published=gmdate('Y-m-d H:i:s',(int)strtotime($published));
        $unique[]=[
            'url'=>$url,
            'title'=>$title,
            'summary'=>$summary,
            'source_name'=>trim((string)($it['source_name']??'')),
            'published_at'=>$published,
            'section'=>trim((string)($it['section']??'')),
            'source_key'=>$ukey,
            'content_hash'=>$chash,
        ];
    }
    usort($unique,function($a,$b){
        $c=strcmp($b['published_at'],$a['published_at']);
        return $c!==0?$c:strcmp($a['url'],$b['url']);
    });
    return [$unique,['fetched'=>count($raw),'dup_url'=>$dupUrl,'dup_text'=>$dupText]];
}

/**
 * Local fixture source. Deterministic per desk and day: 25 unique local stories by default
 * (override with filter bd_news_fixture_count or env BD_NEWS_FIXTURE_COUNT), one text duplicate
 * with a different URL, and three repeated URLs. No network, no credentials.
 */
final class BdNewsFixtureSource implements BdNewsSource {
    public function id(): string { return 'fixture'; }

    public function fetch(string $desk, string $day, array $deskConfig): array {
        $env=getenv('BD_NEWS_FIXTURE_COUNT');
        $default=($env!==false && $env!=='')?(int)$env:25;
        $count=max(0,(int)apply_filters('bd_news_fixture_count',$default,$desk,$day));
        $city=trim((string)($deskConfig['city']??''));
        if ($city==='') $city=(string)($deskConfig['segment']??$desk);
        $topics=['council budget','tram line works','market prices','school places','local derby','river clean-up',
            'library hours','street repairs','new bus route','hospital waiting list','farmers market','fire service drill',
            'harbour festival','parking rules','winter heating help','shop openings','cycling lane','water works',
            'theatre season','waste collection','rail timetable','community garden','night bus','museum exhibit','town hall meeting'];
        $base=(int)strtotime($day.' 06:00:00 UTC');
        $items=[];
        for ($i=0;$i<$count;$i++) {
            $h=hash('sha256',$desk.'|'.$day.'|'.$i);
            $topic=$topics[(int)(hexdec(substr($h,0,6)) % count($topics))];
            $num=$i+1;
            $title=$city.': '.ucfirst($topic).' — local report '.$num;
            $summary='Local report from '.$city.' on '.$day.': '.$topic.' (item '.$num.'). Residents follow the story as it develops.';
            $slug=trim((string)preg_replace('/[^a-z0-9]+/','-',strtolower($city.' '.$topic.' '.$num)),'-');
            $items[]=[
                'url'=>'https://fixture.local/'.$desk.'/'.$day.'/'.($slug!==''?$slug:'story').'.html',
                'title'=>$title,
                'summary'=>$summary,
                'source_name'=>$city.' Local Wire',
                'published_at'=>gmdate('Y-m-d H:i:s',$base+($num*1200)),
                'section'=>bd_news_pick_section($desk,'fixture|'.$desk.'|'.$day.'|'.$i),
            ];
        }
        // One text duplicate: a different URL carrying the same title and summary as story 5.
        if ($count>=5) {
            $dup=$items[4];
            $dup['url']=$items[4]['url'].'?syndicated=1';
            $dup['published_at']=gmdate('Y-m-d H:i:s',$base+60);
            $items[]=$dup;
        }
        // Three repeated URLs from the same feed.
        if ($count>=3) {
            $items[]=$items[0];
            $items[]=$items[1];
            $items[]=$items[2];
        }
        return $items;
    }
}

/** One real RSS feed URL per edition desk, used when no option or env override is set. */
function bd_news_default_feeds(): array {
    $feeds=[
        'global'=>['https://news.google.com/rss/headlines/section/topic/WORLD?hl=en-US&gl=US&ceid=US:en'],
        'sydney'=>['https://news.google.com/rss/search?q=Sydney+news+when:1d&hl=en-AU&gl=AU&ceid=AU:en'],
        'melbourne'=>['https://news.google.com/rss/search?q=Melbourne+news+when:1d&hl=en-AU&gl=AU&ceid=AU:en'],
        'london'=>['https://news.google.com/rss/search?q=London+news+when:1d&hl=en-GB&gl=GB&ceid=GB:en'],
        'manchester'=>['https://news.google.com/rss/search?q=Manchester+news+when:1d&hl=en-GB&gl=GB&ceid=GB:en'],
        'newyork'=>['https://news.google.com/rss/search?q=New+York+news+when:1d&hl=en-US&gl=US&ceid=US:en'],
        'losangeles'=>['https://news.google.com/rss/search?q=Los+Angeles+news+when:1d&hl=en-US&gl=US&ceid=US:en'],
        'chicago'=>['https://news.google.com/rss/search?q=Chicago+news+when:1d&hl=en-US&gl=US&ceid=US:en'],
        'toronto'=>['https://news.google.com/rss/search?q=Toronto+news+when:1d&hl=en-CA&gl=CA&ceid=CA:en'],
        'paris'=>['https://news.google.com/rss/search?q=Paris+news+when:1d&hl=fr&gl=FR&ceid=FR:fr'],
        'marseille'=>['https://news.google.com/rss/search?q=Marseille+news+when:1d&hl=fr&gl=FR&ceid=FR:fr'],
        'berlin'=>['https://news.google.com/rss/search?q=Berlin+news+when:1d&hl=de&gl=DE&ceid=DE:de'],
        'munich'=>['https://news.google.com/rss/search?q=Munich+news+when:1d&hl=de&gl=DE&ceid=DE:de'],
        'madrid'=>['https://news.google.com/rss/search?q=Madrid+noticias+when:1d&hl=es&gl=ES&ceid=ES:es'],
        'barcelona'=>['https://news.google.com/rss/search?q=Barcelona+noticias+when:1d&hl=es&gl=ES&ceid=ES:es'],
        'rome'=>['https://news.google.com/rss/search?q=Roma+notizie+when:1d&hl=it&gl=IT&ceid=IT:it'],
        'milan'=>['https://news.google.com/rss/search?q=Milano+notizie+when:1d&hl=it&gl=IT&ceid=IT:it'],
        'lisbon'=>['https://news.google.com/rss/search?q=Lisbon+news+when:1d&hl=pt-PT&gl=PT&ceid=PT:pt'],
        'amsterdam'=>['https://news.google.com/rss/search?q=Amsterdam+nieuws+when:1d&hl=nl&gl=NL&ceid=NL:nl'],
        'brussels'=>['https://news.google.com/rss/search?q=Brussel+nieuws+when:1d&hl=nl&gl=BE&ceid=BE:nl'],
        'vienna'=>['https://news.google.com/rss/search?q=Wien+news+when:1d&hl=de&gl=AT&ceid=AT:de'],
        'zurich'=>['https://news.google.com/rss/search?q=Zurich+news+when:1d&hl=de&gl=CH&ceid=CH:de'],
        'stockholm'=>['https://news.google.com/rss/search?q=Stockholm+nyheter+when:1d&hl=sv&gl=SE&ceid=SE:sv'],
        'oslo'=>['https://news.google.com/rss/search?q=Oslo+nyheter+when:1d&hl=no&gl=NO&ceid=NO:no'],
        'copenhagen'=>['https://news.google.com/rss/search?q=Copenhagen+news+when:1d&hl=en-US&gl=US&ceid=US:en'],
        'helsinki'=>['https://news.google.com/rss/search?q=Helsinki+uutiset+when:1d&hl=fi&gl=FI&ceid=FI:fi'],
        'warsaw'=>['https://news.google.com/rss/search?q=Warsaw+news+when:1d&hl=pl&gl=PL&ceid=PL:pl'],
        'prague'=>['https://news.google.com/rss/search?q=Prague+news+when:1d&hl=cs&gl=CZ&ceid=CZ:cs'],
        'budapest'=>['https://news.google.com/rss/search?q=Budapest+news+when:1d&hl=hu&gl=HU&ceid=HU:hu'],
        'athens'=>['https://news.google.com/rss/search?q=Athens+news+when:1d&hl=el&gl=GR&ceid=GR:el'],
        'istanbul'=>['https://news.google.com/rss/search?q=Istanbul+haber+when:1d&hl=tr&gl=TR&ceid=TR:tr'],
        'moscow'=>['https://news.google.com/rss/search?q=Moscow+news+when:1d&hl=ru&gl=RU&ceid=RU:ru'],
        'tokyo'=>['https://news.google.com/rss/search?q=Tokyo+news+when:1d&hl=ja&gl=JP&ceid=JP:ja'],
        'seoul'=>['https://news.google.com/rss/search?q=Seoul+news+when:1d&hl=ko&gl=KR&ceid=KR:ko'],
        'beijing'=>['https://news.google.com/rss/search?q=Beijing+news+when:1d&hl=zh-CN&gl=CN&ceid=CN:zh-Hans'],
        'dubai'=>['https://news.google.com/rss/search?q=Dubai+news+when:1d&hl=ar&gl=AE&ceid=AE:ar'],
        'singapore'=>['https://news.google.com/rss/search?q=Singapore+news+when:1d&hl=en-SG&gl=SG&ceid=SG:en'],
        'italy'=>['https://news.google.com/rss/search?q=Italia+notizie+when:1d&hl=it&gl=IT&ceid=IT:it'],
        'monaco'=>['https://news.google.com/rss/search?q=Monaco+news+when:1d&hl=fr&gl=FR&ceid=FR:fr'],
    ];
    $filtered=apply_filters('bd_news_default_feeds',$feeds);
    return is_array($filtered)?$filtered:$feeds;
}

/**
 * Configured feed list for a desk: option bd_news_feeds (array desk => urls) overrides the default
 * per-desk feed; env BD_NEWS_FEEDS JSON adds more URLs.
 */
function bd_news_feeds_for(string $desk): array {
    $out=[];
    $defaults=bd_news_default_feeds();
    $list=$defaults[$desk]??[];
    if (is_string($list)) $list=[$list];
    foreach ((array)$list as $u) if (is_string($u) && trim($u)!=='') $out[]=trim($u);
    $opt=get_option('bd_news_feeds',[]);
    if (is_array($opt) && array_key_exists($desk,$opt)) {
        $out=[];
        $list=$opt[$desk];
        if (is_string($list)) $list=[$list];
        foreach ((array)$list as $u) if (is_string($u) && trim($u)!=='') $out[]=trim($u);
    }
    $env=getenv('BD_NEWS_FEEDS');
    if (is_string($env) && $env!=='') {
        $map=json_decode($env,true);
        if (is_array($map) && array_key_exists($desk,$map)) {
            $list=$map[$desk];
            if (is_string($list)) $list=[$list];
            foreach ((array)$list as $u) if (is_string($u) && trim($u)!=='') $out[]=trim($u);
        }
    }
    return array_values(array_unique($out));
}

/** Real RSS 2.0 / Atom collection over HTTP. Same interface as the fixture source. */
final class BdNewsRssSource implements BdNewsSource {
    public function id(): string { return 'rss'; }

    public function fetch(string $desk, string $day, array $deskConfig): array {
        $feeds=bd_news_feeds_for($desk);
        if ($feeds===[]) return [];
        $out=[];
        foreach ($feeds as $feed) {
            $resp=wp_remote_get($feed,['timeout'=>15,'user-agent'=>'BlankDesk-Newsdesk/'.BD_NEWS_VERSION]);
            if (is_wp_error($resp)) throw new RuntimeException('feed fetch failed: '.$resp->get_error_message().' '.$feed);
            $code=(int)wp_remote_retrieve_response_code($resp);
            if ($code<200 || $code>=300) throw new RuntimeException('feed HTTP '.$code.' '.$feed);
            foreach ($this->parse((string)wp_remote_retrieve_body($resp),$feed,$day) as $it) $out[]=$it;
        }
        return $out;
    }

    /** Parse an RSS 2.0 or Atom body into raw items for one day. Pure, testable without network. */
    public function parse(string $body, string $feed, string $day): array {
        $xml=@simplexml_load_string($body,'SimpleXMLElement',LIBXML_NOCDATA);
        if (!$xml) throw new RuntimeException('feed is not valid RSS or Atom: '.$feed);
        $sourceName=trim((string)($xml->channel->title??''));
        if ($sourceName==='') $sourceName=(string)wp_parse_url($feed,PHP_URL_HOST);
        $out=[];
        if (!isset($xml->channel) && !isset($xml->entry)) throw new RuntimeException('feed has no RSS channel or Atom entries: '.$feed);
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $url=trim((string)($item->link??''));
                if ($url==='') $url=trim((string)($item->guid??''));
                $title=trim((string)($item->title??''));
                $ts=trim((string)($item->pubDate??''));
                $published=$ts!==''?(int)strtotime($ts):0;
                if ($published>0 && gmdate('Y-m-d',$published)!==$day) continue;
                $out[]=['url'=>$url,'title'=>$title,'summary'=>trim((string)($item->description??'')),
                    'source_name'=>$sourceName,'published_at'=>$published>0?gmdate('Y-m-d H:i:s',$published):'','section'=>''];
            }
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $ns=$entry->children('http://www.w3.org/2005/Atom');
                $url='';
                foreach ($ns->link as $l) {
                    $attr=$l->attributes();
                    $rel=trim((string)($attr['rel']??'alternate'));
                    if ($rel==='alternate' || $rel==='') {
                        $href=trim((string)($attr['href']??''));
                        if ($href!=='') { $url=$href; break; }
                    }
                }
                $title=trim((string)$ns->title);
                $summary=trim((string)($ns->summary??$ns->content??''));
                $ts=trim((string)($ns->updated??$ns->published??''));
                $published=$ts!==''?(int)strtotime($ts):0;
                if ($published>0 && gmdate('Y-m-d',$published)!==$day) continue;
                $out[]=['url'=>$url,'title'=>$title,'summary'=>$summary,
                    'source_name'=>$sourceName,'published_at'=>$published>0?gmdate('Y-m-d H:i:s',$published):'','section'=>''];
            }
        }
        return $out;
    }
}

function bd_news_source_for(string $desk): BdNewsSource {
    $mode=strtolower(trim((string)(getenv('BD_NEWS_SOURCE') ?: get_option('bd_news_source','auto'))));
    if ($mode==='fixture') return new BdNewsFixtureSource();
    if ($mode==='rss') return new BdNewsRssSource();
    return bd_news_feeds_for($desk)!==[]?new BdNewsRssSource():new BdNewsFixtureSource();
}

/** The feed URL stored on a collect job (hashed to the job source_key). */
function bd_news_collect_url(string $desk, string $day, BdNewsSource $source): string {
    if ($source->id()==='rss') {
        $feeds=bd_news_feeds_for($desk);
        return $feeds[0]??('https://rss.local/feed/'.$desk.'/'.$day);
    }
    return 'https://fixture.local/feed/'.$desk.'/'.$day;
}
