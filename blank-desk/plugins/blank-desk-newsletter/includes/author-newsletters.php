<?php
/** Per-author (writer) newsletters. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_author_newsletters(): array { $v=get_option('bd_author_newsletters',[]); return is_array($v)?$v:[]; }

function bd_author_newsletter_list(int $authorId): array {
    $out=[];
    foreach(bd_author_newsletters() as $n){
        if(is_array($n) && (int)($n['author_id']??0)===$authorId) $out[]=$n;
    }
    return $out;
}
function bd_author_newsletter_create(int $authorId,string $subject,string $body): array {
    if($authorId<=0) return ['error'=>'no_author'];
    $all=bd_author_newsletters();
    $id=count($all)+1;
    $all[]=['id'=>$id,'author_id'=>$authorId,'subject'=>sanitize_text_field($subject),'body'=>$body,'status'=>'draft','created_at'=>current_time('mysql')];
    update_option('bd_author_newsletters',$all,false);
    bd_audit($authorId,'newsletter:'.$id,'author_draft','ok');
    return ['ok'=>true,'id'=>$id];
}