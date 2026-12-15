<?php
/** Bookmark folders for saved stories. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_bookmark_folders(int $uid): array {
    if($uid<=0) return [];
    $v=get_user_meta($uid,'bd_bookmark_folders',true);
    return is_array($v)?$v:[];
}
function bd_bookmark_folder_create(int $uid,string $name): array {
    if($uid<=0) return ['error'=>'no_user'];
    $name=sanitize_text_field($name);
    if($name==='') return ['error'=>'empty'];
    $folders=bd_bookmark_folders($uid);
    if(isset($folders[$name])) return ['error'=>'exists'];
    $folders[$name]=[];
    update_user_meta($uid,'bd_bookmark_folders',$folders);
    bd_audit($uid,'reader:'.$uid,'bookmark_folder:created','ok');
    return ['ok'=>true,'name'=>$name];
}
function bd_bookmark_add(int $uid,string $folder,int $storyId): array {
    if($uid<=0||$storyId<=0) return ['error'=>'bad_input'];
    $folders=bd_bookmark_folders($uid);
    if(!isset($folders[$folder])) return ['error'=>'no_folder'];
    if(!in_array($storyId,$folders[$folder],true)) $folders[$folder][]=$storyId;
    update_user_meta($uid,'bd_bookmark_folders',$folders);
    return ['ok'=>true];
}