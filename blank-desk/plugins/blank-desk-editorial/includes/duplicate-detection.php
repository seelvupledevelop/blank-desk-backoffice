<?php
/** Duplicate detection: warn on near-duplicate titles and help block new duplicates. */
declare(strict_types=1);
defined('ABSPATH')||exit;

/**
 * Normalized keyword set for a title. Accents are removed, common words are dropped.
 *
 * @return array<string|int,true>
 */
function bd_duplicate_title_tokens(string $text): array {
    $text=html_entity_decode(wp_strip_all_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
    if(function_exists('remove_accents')) $text=remove_accents($text);
    $text=mb_strtolower($text,'UTF-8');
    if(!preg_match_all('/[\p{L}\p{N}]+/u',$text,$m)) return [];
    static $stop=null;
    if($stop===null){
        $words='the a an and or of to in on at for from by with as is are was were be been being has have had do does did will would can could should may might must not no new after before during while when where which who whom whose it its this that these those he she they them their his her we you i said says more than over under between into about also then now today year years city officials official report reported according but if les des une pour dans avec par sur aux est sont del della dei degli delle con per tra fra che non una uno gli alle dal nel nella los las para por que uno der die das den dem des ein eine mit von auf aus ist sind und oder nicht kein keine de het een en van voor met zijn wordt worden niet geen os as um uma com por para não que são как что для или при над под его она они это был была были في من على إلى عن مع هذا هذه التي الذي';
        $stop=array_fill_keys(preg_split('/\s+/u',$words)?:[],true);
    }
    $out=[];
    foreach($m[0] as $tok){
        if(isset($stop[$tok])) continue;
        $len=mb_strlen((string)$tok,'UTF-8');
        if($len<3 && !ctype_digit((string)$tok)) continue;
        $out[$tok]=true;
    }
    return $out;
}

/**
 * Shared-term counts for two title token sets.
 *
 * @param array<string|int,true> $a
 * @param array<string|int,true> $b
 * @return array{0:int,1:float,2:float,3:bool}
 */
function bd_duplicate_title_score(array $a,array $b): array {
    if(!$a || !$b) return [0,0.0,0.0,false];
    $shared=0; $number=false;
    foreach($a as $tok=>$_){
        if(!isset($b[$tok])) continue;
        $shared++;
        if(ctype_digit((string)$tok)) $number=true;
    }
    $union=count($a)+count($b)-$shared;
    return [$shared,$shared/max(1,$union),$shared/max(1,min(count($a),count($b))),$number];
}

/**
 * True when two title token sets describe a similar story.
 *
 * @param array<string|int,true> $a
 * @param array<string|int,true> $b
 */
function bd_duplicate_titles_similar(array $a,array $b): bool {
    if(!$a || !$b) return false;
    [$shared,$jaccard,$containment,$sharedNumber]=bd_duplicate_title_score($a,$b);
    if($a==$b && count($a)>=2) return true;
    if(min(count($a),count($b))<=2) return $shared>=2 && $shared===min(count($a),count($b)) && $jaccard>=0.67;
    if($shared>=4 && $jaccard>=0.40) return true;
    if($shared>=3 && $jaccard>=0.50) return true;
    if($shared>=3 && $containment>=0.70) return true;
    if($shared>=2 && $jaccard>=0.40 && $sharedNumber) return true;
    return false;
}

/**
 * Find stories in history that are similar to a title.
 *
 * @return array<int,array<string,mixed>>
 */
function bd_duplicate_candidates(string $title,int $excludeId=0,string $language='',string $storyGroup=''): array {
    global $wpdb;
    $title=trim($title);
    if($title==='') return [];
    $myTokens=bd_duplicate_title_tokens($title);
    if(!$myTokens) return [];
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT p.ID,p.post_title,p.post_status,
          (SELECT pm.meta_value FROM {$wpdb->postmeta} pm WHERE pm.post_id=p.ID AND pm.meta_key='bd_edition' LIMIT 1) AS edition,
          (SELECT pm.meta_value FROM {$wpdb->postmeta} pm WHERE pm.post_id=p.ID AND pm.meta_key='bd_language' LIMIT 1) AS language,
          (SELECT pm.meta_value FROM {$wpdb->postmeta} pm WHERE pm.post_id=p.ID AND pm.meta_key='bd_story_group' LIMIT 1) AS story_group
         FROM {$wpdb->posts} p
         WHERE p.post_type=%s AND p.post_title<>'' AND p.post_status NOT IN ('trash','auto-draft','inherit') AND p.ID<>%d
         ORDER BY p.post_date DESC LIMIT 5000",
        'bd_story',$excludeId
    ),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $rowGroup=(string)($r['story_group']??'');
        $rowLanguage=(string)($r['language']??'');
        // Translations in the same story group are not duplicates.
        if($storyGroup!=='' && $rowGroup===$storyGroup && $language!=='' && $rowLanguage!==$language) continue;
        $otherTokens=bd_duplicate_title_tokens((string)$r['post_title']);
        if(!bd_duplicate_titles_similar($myTokens,$otherTokens)) continue;
        [$shared,$jaccard,$containment]=bd_duplicate_title_score($myTokens,$otherTokens);
        $out[]=[
            'id'=>(int)$r['ID'],
            'title'=>(string)$r['post_title'],
            'similarity'=>round(max($jaccard,$containment)*100,1),
            'shared_terms'=>$shared,
            'jaccard'=>round($jaccard,3),
            'containment'=>round($containment,3),
            'edition'=>(string)($r['edition']??''),
            'language'=>$rowLanguage,
            'status'=>(string)$r['post_status'],
        ];
    }
    usort($out,fn($x,$y)=>[$y['similarity'],$y['shared_terms']]<=>[$x['similarity'],$x['shared_terms']]);
    return $out;
}

function bd_duplicate_check(int $storyId): array {
    $title=get_the_title($storyId);
    return bd_duplicate_candidates($title,$storyId,(string)get_post_meta($storyId,'bd_language',true),(string)get_post_meta($storyId,'bd_story_group',true));
}

add_action('transition_post_status',function($new,$old,$post){
    if($post->post_type!=='bd_story') return;
    if($new!=='publish') return;
    $dups=bd_duplicate_check((int)$post->ID);
    if($dups){
        update_post_meta($post->ID,'bd_duplicate_warning',wp_json_encode($dups));
        bd_audit(get_current_user_id(),'story:'.$post->ID,'duplicate:warning',count($dups).' candidates');
    } else {
        delete_post_meta($post->ID,'bd_duplicate_warning');
    }
},10,3);
