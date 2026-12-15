<?php
/** Content quality signals: reading time, word count, readability (FU-025). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_content_quality_compute(int $id): array {
    if(get_post_type($id)!=='bd_story') return [];
    $content=(string)get_post_field('post_content',$id);
    $blocks=get_post_meta($id,'bd_blocks',true);
    $text=$content;
    if(is_array($blocks)){
        $parts=[]; foreach($blocks as $b){ if(isset($b['text'])) $parts[]=(string)$b['text']; }
        if($parts) $text=implode(' ',$parts);
    }
    $text=wp_strip_all_tags($text);
    $words=str_word_count($text);
    $readingMinutes=(int)ceil(max(1,$words)/200);
    // Flesch-Kincaid reading ease (approx).
    $sentences=preg_split('/[.!?]+/',$text,-1,PREG_SPLIT_NO_EMPTY);
    $sc=max(1,count($sentences));
    $syllables=0;
    foreach(preg_split('/\s+/',$text)?:[] as $w){
        $w=strtolower($w);
        $w=preg_replace('/[^a-z]/','',$w);
        if($w==='') continue;
        $syllables+=max(1,preg_match_all('/[aeiouy]+/',$w));
    }
    $fk=0.0;
    if($words>0){
        $fk=206.835 - (1.015*($words/$sc)) - (84.6*($syllables/max(1,$words)));
    }
    $signals=['word_count'=>$words,'reading_time'=>$readingMinutes,'readability'=>round($fk,1)];
    update_post_meta($id,'bd_word_count',$words);
    update_post_meta($id,'bd_reading_time',$readingMinutes);
    update_post_meta($id,'bd_readability',round($fk,1));
    return $signals;
}
function bd_content_quality_get(int $id): array {
    return [
        'word_count'=>(int)get_post_meta($id,'bd_word_count',true),
        'reading_time'=>(int)get_post_meta($id,'bd_reading_time',true),
        'readability'=>(float)get_post_meta($id,'bd_readability',true),
    ];
}
// Compute on save.
add_action('save_post_bd_story',function(int $id){ if(!wp_is_post_revision($id) && !wp_is_post_autosave($id)) bd_content_quality_compute($id); },10,1);