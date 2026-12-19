<?php
/** Media rights and licence tracking on attachments (FU-019). */
declare(strict_types=1);
defined('ABSPATH') || exit;

if (!defined('BD_MEDIA_RIGHTS')) {
    define('BD_MEDIA_RIGHTS', ['unknown','owned','licensed','creative_commons','public_domain','press_agency']);
}

function bd_media_rights(int $attachmentId): string {
    $v=(string)get_post_meta($attachmentId,'bd_media_rights',true);
    return in_array($v,BD_MEDIA_RIGHTS,true)?$v:'unknown';
}
function bd_media_rights_set(int $attachmentId,string $rights,string $licence=''): array {
    if(get_post_type($attachmentId)!=='attachment') return ['error'=>'not_attachment'];
    $rights=sanitize_key($rights);
    if(!in_array($rights,BD_MEDIA_RIGHTS,true)) return ['error'=>'bad_rights'];
    update_post_meta($attachmentId,'bd_media_rights',$rights);
    if($licence!=='') update_post_meta($attachmentId,'bd_media_licence',sanitize_text_field($licence));
    if(function_exists('bd_audit')) bd_audit(get_current_user_id(),"media:$attachmentId",'rights:'.$rights,'ok');
    return ['ok'=>true,'rights'=>$rights];
}
function bd_media_rights_label(string $rights): string {
    $map=['unknown'=>'Unknown','owned'=>'Owned','licensed'=>'Licensed','creative_commons'=>'Creative Commons','public_domain'=>'Public domain','press_agency'=>'Press agency'];
    return $map[$rights]??$rights;
}