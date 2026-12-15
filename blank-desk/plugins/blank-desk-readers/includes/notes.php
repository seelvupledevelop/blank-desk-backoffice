<?php
/** Reader notes and highlights on stories. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_reader_notes(int $uid,int $storyId=0): array {
    if($uid<=0) return [];
    $all=get_user_meta($uid,'bd_reader_notes',true);
    if(!is_array($all)) $all=[];
    if($storyId>0){
        $out=[];
        foreach($all as $n){ if((int)($n['story_id']??0)===$storyId) $out[]=$n; }
        return $out;
    }
    return $all;
}
function bd_reader_note_add(int $uid,int $storyId,string $note,string $highlight=''): array {
    if($uid<=0||$storyId<=0) return ['error'=>'bad_input'];
    $note=sanitize_textarea_field($note);
    if($note==='') return ['error'=>'empty'];
    $all=get_user_meta($uid,'bd_reader_notes',true);
    if(!is_array($all)) $all=[];
    $all[]=['story_id'=>$storyId,'note'=>$note,'highlight'=>sanitize_text_field($highlight),'at'=>time()];
    update_user_meta($uid,'bd_reader_notes',$all);
    bd_audit($uid,'reader:'.$uid,'note:added','ok');
    return ['ok'=>true];
}