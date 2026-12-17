<?php
/**
 * Blank Desk Ads: creative files. One validator checks the real MIME type by
 * file content, the pixel size against the slot size and the file size. Files
 * are stored under uploads/bd-ads with a content hash name and a safe extension.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_AD_CREATIVE_IMAGE_TYPES=['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
const BD_AD_CREATIVE_VIDEO_TYPES=['video/mp4'=>'mp4','video/webm'=>'webm'];
const BD_AD_CREATIVE_MAX_IMAGE=2*1024*1024;
const BD_AD_CREATIVE_MAX_VIDEO=8*1024*1024;

/** Upload folder for ad creative files. Created on first use. */
function bd_ad_upload_dir(): array {
    $u=wp_upload_dir();
    $dir=trailingslashit((string)$u['basedir']).'bd-ads';
    $url=trailingslashit((string)$u['baseurl']).'bd-ads';
    if(!is_dir($dir)) @wp_mkdir_p($dir);
    return ['dir'=>$dir,'url'=>$url];
}

/** Split "728x90" into [728,90]. Null when the shape is wrong. */
function bd_ad_parse_size(string $size): ?array {
    if(!preg_match('/^(\d{2,4})x(\d{2,4})$/',$size,$m)) return null;
    return [(int)$m[1],(int)$m[2]];
}

/**
 * Validate one uploaded creative file against a slot and size.
 * Returns ['ok'=>true,'kind','mime','ext','width','height','bytes','hash']
 * or ['ok'=>false,'error','detail'].
 */
function bd_ad_validate_creative_file(string $path,string $slot,string $size): array {
    if(!is_file($path)||!is_readable($path)) return ['ok'=>false,'error'=>'no_file','detail'=>'The file cannot be read.'];
    $bytes=(int)filesize($path);
    if($bytes<1) return ['ok'=>false,'error'=>'empty_file','detail'=>'The file is empty.'];
    if(!class_exists('finfo')) return ['ok'=>false,'error'=>'no_finfo','detail'=>'The server cannot inspect file types.'];
    $finfo=new finfo(FILEINFO_MIME_TYPE);
    $mime=(string)$finfo->file($path);
    $isImage=isset(BD_AD_CREATIVE_IMAGE_TYPES[$mime]);
    $isVideo=isset(BD_AD_CREATIVE_VIDEO_TYPES[$mime]);
    if(!$isImage&&!$isVideo) return ['ok'=>false,'error'=>'bad_type','detail'=>'Allowed types: PNG, JPG, GIF, WebP, MP4, WebM. Found: '.($mime!==''?$mime:'unknown').'.'];
    $limit=$isImage?BD_AD_CREATIVE_MAX_IMAGE:BD_AD_CREATIVE_MAX_VIDEO;
    if($bytes>$limit) return ['ok'=>false,'error'=>'too_big','detail'=>'File is '.size_format($bytes).'. The limit is '.size_format($limit).'.'];
    $width=0; $height=0;
    if($isImage){
        $info=@getimagesize($path);
        if(!is_array($info)) return ['ok'=>false,'error'=>'bad_image','detail'=>'The image cannot be read.'];
        $width=(int)($info[0]??0); $height=(int)($info[1]??0);
        $want=bd_ad_parse_size($size);
        if($want!==null&&($width!==$want[0]||$height!==$want[1])){
            return ['ok'=>false,'error'=>'bad_dimensions','detail'=>'Image is '.$width.'x'.$height.'. Slot size '.$size.' needs '.$want[0].'x'.$want[1].'.'];
        }
    }
    return [
        'ok'=>true,'kind'=>$isImage?'image':'video','mime'=>$mime,
        'ext'=>BD_AD_CREATIVE_IMAGE_TYPES[$mime]??BD_AD_CREATIVE_VIDEO_TYPES[$mime],
        'width'=>$width,'height'=>$height,'bytes'=>$bytes,'hash'=>hash_file('sha256',$path)?:'',
    ];
}

/** Copy a validated temp file into uploads/bd-ads. Returns the public URL or error. */
function bd_ad_store_creative_file(string $tmpPath,array $check,string $slot): array {
    if(empty($check['ok'])) return ['error'=>'bad_creative'];
    $slot=sanitize_key($slot);
    $u=bd_ad_upload_dir();
    $name=substr((string)$check['hash'],0,24).'-'.substr(md5($slot.'|'.microtime(true)),0,6).'.'.$check['ext'];
    $dest=trailingslashit($u['dir']).$name;
    if(!@copy($tmpPath,$dest)) return ['error'=>'copy_failed'];
    @chmod($dest,0644);
    return ['ok'=>true,'file_url'=>trailingslashit($u['url']).$name,'path'=>$dest];
}

/** Log one uploaded creative in bd_ad_creatives. */
function bd_ad_creative_log(int $orderId,int $placementId,array $check,string $url,int $uid): int {
    global $wpdb;
    $wpdb->insert("{$wpdb->prefix}bd_ad_creatives",[
        'order_id'=>max(0,$orderId),'placement_id'=>max(0,$placementId),'kind'=>(string)$check['kind'],
        'file_url'=>$url,'mime'=>(string)$check['mime'],'width'=>(int)$check['width'],'height'=>(int)$check['height'],
        'bytes'=>(int)$check['bytes'],'hash'=>(string)$check['hash'],'uploaded_by'=>max(0,$uid),'created_at'=>current_time('mysql'),
    ]);
    return (int)$wpdb->insert_id;
}

/** Attach an uploaded file to a placement, validate it against the slot, and verify again. */
function bd_ad_attach_creative_to_placement(int $id,array $file,int $uid): array {
    global $wpdb;
    if(!current_user_can('manage_options')&&!user_can($uid,'manage_options')) return ['error'=>'denied'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_placements WHERE id=%d",$id),ARRAY_A);
    if(!$row) return ['error'=>'not_found'];
    $tmp=(string)($file['tmp_name']??''); $err=(int)($file['error']??UPLOAD_ERR_NO_FILE);
    if($err!==UPLOAD_ERR_OK||$tmp==='') return ['error'=>'no_file'];
    if(!is_uploaded_file($tmp)&&!defined('WP_CLI')) return ['error'=>'no_file'];
    $check=bd_ad_validate_creative_file($tmp,(string)$row['slot'],(string)$row['size']);
    if(empty($check['ok'])) return ['error'=>(string)$check['error'],'detail'=>(string)$check['detail']];
    $stored=bd_ad_store_creative_file($tmp,$check,(string)$row['slot']);
    if(isset($stored['error'])) return $stored;
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",[
        'creative_url'=>(string)$stored['file_url'],'creative_kind'=>(string)$check['kind'],'creative_mime'=>(string)$check['mime'],
        'creative_width'=>(int)$check['width'],'creative_height'=>(int)$check['height'],'creative_bytes'=>(int)$check['bytes'],
    ],['id'=>$id]);
    bd_ad_creative_log(0,$id,$check,(string)$stored['file_url'],$uid);
    bd_ad_verify_placement($id,$uid);
    if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,'creative_upload','ok');
    return ['ok'=>true,'file_url'=>(string)$stored['file_url'],'kind'=>(string)$check['kind'],'mime'=>(string)$check['mime'],'width'=>(int)$check['width'],'height'=>(int)$check['height'],'bytes'=>(int)$check['bytes']];
}

/** Attach an uploaded file to an order. Validated against the order slot and size. */
function bd_ad_attach_creative_to_order(int $orderId,array $file,int $uid): array {
    global $wpdb;
    $order=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_orders WHERE id=%d",$orderId),ARRAY_A);
    if(!$order) return ['error'=>'not_found'];
    $tmp=(string)($file['tmp_name']??''); $err=(int)($file['error']??UPLOAD_ERR_NO_FILE);
    if($err!==UPLOAD_ERR_OK||$tmp==='') return ['error'=>'no_file'];
    if(!is_uploaded_file($tmp)&&!defined('WP_CLI')) return ['error'=>'no_file'];
    $check=bd_ad_validate_creative_file($tmp,(string)$order['slot'],(string)$order['size']);
    if(empty($check['ok'])) return ['error'=>(string)$check['error'],'detail'=>(string)$check['detail']];
    $stored=bd_ad_store_creative_file($tmp,$check,(string)$order['slot']);
    if(isset($stored['error'])) return $stored;
    $update=[
        'creative_url'=>(string)$stored['file_url'],'creative_kind'=>(string)$check['kind'],'creative_mime'=>(string)$check['mime'],
        'creative_width'=>(int)$check['width'],'creative_height'=>(int)$check['height'],'creative_bytes'=>(int)$check['bytes'],
        'updated_at'=>current_time('mysql'),
    ];
    if(($order['payment_state']??'')==='paid'&&in_array((string)$order['status'],['paid','needs_info'],true)) $update['status']='ready';
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",$update,['id'=>$orderId]);
    bd_ad_creative_log($orderId,0,$check,(string)$stored['file_url'],$uid);
    if(function_exists('bd_audit')) bd_audit($uid,'adorder:'.$orderId,'creative_upload','ok');
    return ['ok'=>true,'file_url'=>(string)$stored['file_url'],'kind'=>(string)$check['kind'],'mime'=>(string)$check['mime'],'width'=>(int)$check['width'],'height'=>(int)$check['height'],'bytes'=>(int)$check['bytes']];
}

/** Download a creative file from a public http(s) URL to a temp file. */
function bd_ad_fetch_remote_creative(string $url): array {
    $url=trim($url);
    if($url===''||!preg_match('#^https?://#i',$url)) return ['error'=>'bad_url'];
    $res=wp_remote_get($url,['timeout'=>20,'redirection'=>3,'limit_response_size'=>BD_AD_CREATIVE_MAX_VIDEO+1024]);
    if(is_wp_error($res)) return ['error'=>'download_failed'];
    $code=(int)wp_remote_retrieve_response_code($res);
    if($code<200||$code>=300) return ['error'=>'download_failed'];
    $body=(string)wp_remote_retrieve_body($res);
    if($body===''||strlen($body)>BD_AD_CREATIVE_MAX_VIDEO+1024) return ['error'=>'too_big'];
    $tmp=wp_tempnam('bd-ad-creative');
    if(!$tmp||file_put_contents($tmp,$body)===false) return ['error'=>'tmp_failed'];
    return ['tmp'=>$tmp,'name'=>basename((string)wp_parse_url($url,PHP_URL_PATH))];
}

/** Latest creative files for one order or placement (audit trail). */
function bd_ad_creatives_for(int $orderId=0,int $placementId=0,int $limit=20): array {
    global $wpdb; $limit=max(1,min(100,$limit));
    if($placementId>0) return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_creatives WHERE placement_id=%d ORDER BY id DESC LIMIT %d",$placementId,$limit),ARRAY_A)?:[];
    if($orderId>0) return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_creatives WHERE order_id=%d ORDER BY id DESC LIMIT %d",$orderId,$limit),ARRAY_A)?:[];
    return [];
}
